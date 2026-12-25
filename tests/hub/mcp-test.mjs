import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { createInterface } from 'node:readline';
import test, { after } from 'node:test';
import { fakeSite } from './fake-site.mjs';
import { basic, code, dir, store } from './helpers.mjs';

// The real program, started the way an AI app starts it.
const child = spawn( process.execPath, [ new URL( '../../hub/hub.mjs', import.meta.url ).pathname ], { stdio: [ 'pipe', 'pipe', 'inherit' ] } );
after( () => child.kill() );
const waiting = new Map(), extra = [];
createInterface( { input: child.stdout } ).on( 'line', ( line ) => {
	const message = JSON.parse( line );
	( waiting.get( message.id ) ?? ( ( m ) => extra.push( m ) ) )( message );
} );
let id = 0;
const rpc = ( method, params ) => new Promise( ( done ) => {
	waiting.set( ++id, done );
	child.stdin.write( JSON.stringify( { jsonrpc: '2.0', id, method, params } ) + '\n' );
} );
const call = async ( name, args ) => {
	const { result } = await rpc( 'tools/call', { name, arguments: args } );
	return { text: result.content[ 0 ].text, isError: result.isError };
};

test( 'introduces itself', async () => {
	const { result } = await rpc( 'initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 't', version: '1' } } );
	child.stdin.write( '{"jsonrpc":"2.0","method":"notifications/initialized"}\n' );
	assert.equal( result.protocolVersion, '2025-06-18' );
	assert.match( result.instructions, /ask which/i );
	assert.match( result.instructions, /get a yes/ );
	assert.equal( ( await rpc( 'initialize', { protocolVersion: '1999-01-01' } ) ).result.protocolVersion, '2025-11-25' );
	assert.deepEqual( ( await rpc( 'ping' ) ).result, {} );
	assert.equal( ( await rpc( 'nope' ) ).error.code, -32601 );
} );

test( 'every site tool requires a site, and names stay short', async () => {
	const { tools } = ( await rpc( 'tools/list', {} ) ).result;
	assert.equal( tools.length, 38 );
	assert.deepEqual( Object.keys( tools.find( ( tool ) => 'add-media' === tool.name ).inputSchema.properties ), [ 'site', 'file', 'url', 'title', 'alt' ] );
	for ( const tool of tools ) {
		assert( ( 'mcp__wp-hub__' + tool.name ).length <= 64 );
		if ( 'list-sites' !== tool.name ) {
			assert.equal( tool.inputSchema.required[ 0 ], 'site' );
			assert.equal( tool.inputSchema.properties.site.type, 'string' );
		}
	}
	assert( tools.find( ( tool ) => 'create-page' === tool.name ).inputSchema.required.includes( 'title' ) );
} );

test( 'no sites yet', async () => {
	assert.match( ( await call( 'list-sites', {} ) ).text, /No sites yet/ );
	assert.match( ( await call( 'get-page', { site: 'x' } ) ).text, /No sites yet/ );
} );

test( 'sites added while running work at once, and a call needs a known site', async () => {
	const tools = { 'get-page': ( args ) => ( { args } ), 'list-changes': () => ( { changes: [] } ) };
	const one = await fakeSite( { tools } ), two = await fakeSite( { tools: { ...tools, 'get-page': () => new Promise( ( done ) => setTimeout( done, 300, { slow: true } ) ) } } );
	for ( const [ name, fake ] of [ [ 'one', one ], [ 'two', two ] ] ) {
		await store.addSite( code( { name, endpoint: fake.url, headers: { Authorization: basic( name ) } } ) );
	}
	for ( const args of [ {}, { site: 'three' }, { site: '' }, { site: 5 }, undefined ] ) {
		const answer = await call( 'get-page', args );
		assert( answer.isError );
		assert.match( answer.text, /one, two/ );
	}
	assert.equal( one.seen.length + two.seen.length, 0 );

	const order = [];
	const [ slow, fast ] = await Promise.all( [
		call( 'get-page', { site: 'two', post_id: 1 } ).finally( () => order.push( 'two' ) ),
		call( 'get-page', { site: 'ONE', post_id: 1 } ).finally( () => order.push( 'one' ) ),
	] );
	assert.deepEqual( order, [ 'one', 'two' ] );
	assert.match( fast.text, /^Site: one \(127\.0\.0\.1:\d+\)/ );
	assert( fast.text.includes( '{"args":{"post_id":1}}' ), 'the site field is not passed on' );
	assert.match( slow.text, /^Site: two/ );

	const list = JSON.parse( ( await call( 'list-sites', {} ) ).text );
	assert.deepEqual( list.sites.map( ( site ) => [ site.name, site.status ] ), [ [ 'one', 'Connected' ], [ 'two', 'Connected' ] ] );
	assert( ! JSON.stringify( list ).includes( 'Basic' ) );
	assert.match( ( await call( 'build-shortcode', { site: 'one' } ) ).text, /no tool/i );
	assert.match( ( await call( 'create-page', { site: 'one', title: 'x' } ) ).text, /^Site: one[^]*switched off/ );
} );

test( 'sends an image, not where it was, and nothing else', async () => {
	const fake = await fakeSite( { tools: { 'add-media': ( args ) => ( { args } ) } } );
	await store.addSite( code( { name: 'pics', endpoint: fake.url, headers: { Authorization: basic( 'pics' ) } } ) );
	const gif = join( dir, 'logo.gif' ), text = join( dir, 'secret.gif' );
	writeFileSync( gif, 'GIF89a' );
	writeFileSync( text, 'password' );
	const refused = await call( 'add-media', { site: 'pics', file: text } );
	assert( refused.isError );
	assert.match( refused.text, /Nothing was sent/ );
	assert.equal( fake.seen.length, 0 );
	await call( 'add-media', { site: 'pics', file: gif, alt: 'Logo' } );
	assert.deepEqual( fake.seen.at( -1 ).args, { alt: 'Logo', name: 'logo.gif', data: Buffer.from( 'GIF89a' ).toString( 'base64' ) } );
	await call( 'add-media', { site: 'pics', name: 'x', data: 'eA==', url: 'https://a.test/a.png' } );
	assert.deepEqual( fake.seen.at( -1 ).args, { url: 'https://a.test/a.png' } );
} );

test( 'survives a broken line, and ends its sessions and itself with the app', async () => {
	const fake = await fakeSite( { tools: { 'get-page': () => ( {} ) } } );
	await store.addSite( code( { name: 'last', endpoint: fake.url, headers: { Authorization: basic( 'last' ) } } ) );
	child.stdin.write( 'not json\n' );
	await call( 'get-page', { site: 'last' } );
	assert.equal( extra[ 0 ].error.code, -32700 );
	const ended = new Promise( ( done ) => child.on( 'exit', done ) );
	child.stdin.end();
	assert.equal( await ended, 0 );
	assert.equal( fake.seen.at( -1 ).method, 'DELETE' );
} );
