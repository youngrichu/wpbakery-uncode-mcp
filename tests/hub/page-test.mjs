import assert from 'node:assert/strict';
import { execFile, spawn } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { request } from 'node:http';
import { join } from 'node:path';
import test, { after } from 'node:test';
import { promisify } from 'node:util';
import { fakeSite } from './fake-site.mjs';
import { basic, code, dir, endpoint, store } from './helpers.mjs';

const { startPage } = await import( '../../hub/page.mjs' );
const page = await startPage();
after( () => page.close() );
const { origin, port } = new URL( page.url );
const get = ( path ) => fetch( new URL( path, page.url ) );
const post = async ( path, body, headers = { Origin: origin } ) => {
	const response = await fetch( new URL( path, page.url ), { method: 'POST', headers, body: JSON.stringify( body ) } );
	return { status: response.status, data: await response.json().catch( () => null ) };
};
// fetch() will not send a false Host header.
const withHost = ( Host ) => new Promise( ( done ) => request( page.url, { headers: { Host } }, ( res ) => done( res.resume().statusCode ) ).end() );

const headers = { Authorization: basic( 'admin:very secret' ) };
const site = await fakeSite( { auth: headers.Authorization, tools: { 'list-changes': () => ( { changes: [ { time: '2026-12-25T10:00:00Z', summary: '<b>x</b>', url: 'javascript:alert(1)' } ] } ) } } );

test( 'opens only with its key, address and own page', async () => {
	assert.match( page.url, /^http:\/\/127\.0\.0\.1:\d+\/[\w-]{32,}\/$/ );
	const response = await get( '' );
	assert.equal( response.status, 200 );
	assert.match( response.headers.get( 'content-security-policy' ), /default-src 'none'/ );
	assert.equal( response.headers.get( 'referrer-policy' ), 'no-referrer' );
	assert.equal( ( await get( 'page.js' ) ).status, 200 );
	for ( const path of [ '/', '/api/sites', '/wrong/', '/wrong/api/sites' ] ) {
		assert.equal( ( await fetch( origin + path ) ).status, 404, path );
	}
	assert.equal( ( await get( 'sites.json' ) ).status, 404 );
	assert.equal( ( await get( '..%2fstore.mjs' ) ).status, 404 );
	assert.equal( await withHost( `evil.example:${ port }` ), 404 );
	assert.equal( ( await post( 'api/remove', { id: 'x' }, { Origin: 'https://evil.example' } ) ).status, 403 );
	assert.equal( ( await post( 'api/remove', { id: 'x' }, {} ) ).status, 403 );
} );

test( 'adds, checks, renames and removes, and never shows a login', async () => {
	assert.match( ( await post( 'api/add', { code: 'nope' } ) ).data.error, /not a code/ );
	const made = await post( 'api/add', { code: code( { name: 'client', endpoint: site.url, headers, settings: 'https://client.example/wp-admin/' } ) } );
	assert.equal( made.status, 200 );
	const id = made.data.id;
	assert.equal( ( await post( 'api/rename', { id, name: 'Example Client' } ) ).status, 200 );
	const list = await ( await get( 'api/sites' ) ).text();
	const check = await ( await get( `api/check?id=${ id }` ) ).json();
	assert.equal( JSON.parse( list ).sites[ 0 ].name, 'Example Client' );
	assert.equal( check.label, 'Connected' );
	assert.equal( check.changes[ 0 ].summary, '<b>x</b>' );
	assert.equal( check.changes[ 0 ].url, '' );
	for ( const text of [ JSON.stringify( made.data ), list, JSON.stringify( check ) ] ) {
		assert( ! text.includes( headers.Authorization.slice( 6 ) ) && ! text.includes( 'very secret' ) );
	}
	assert.equal( ( await get( 'api/check?id=nope' ) ).status, 400 );
	assert.equal( ( await post( 'api/remove', { id } ) ).status, 200 );
	assert.deepEqual( store.listSites(), [] );
} );

test( 'no login in the process list while saving', async () => {
	const seen = [];
	const secret = Buffer.from( JSON.stringify( headers ) ).toString( 'base64' ).slice( 0, 30 );
	let saving = true;
	const watch = ( async () => {
		while ( saving ) {
			seen.push( ( await promisify( execFile )( '/bin/ps', [ '-axww', '-o', 'args' ], { maxBuffer: 1e8 } ) ).stdout );
		}
	} )();
	for ( let i = 0; i < 8; i++ ) {
		await store.addSite( code( { name: 'ps', endpoint: endpoint( 'https://ps.example' ), headers } ) );
	}
	saving = false;
	await watch;
	assert( seen.some( ( text ) => text.includes( '/usr/bin/security' ) ), 'the check saw the keychain tool running' );
	assert( ! seen.some( ( text ) => text.includes( secret ) || text.includes( headers.Authorization.slice( 6 ) ) ) );
} );

test( 'install copies a program that runs from its own folder', async () => {
	const hub = new URL( '../../hub/', import.meta.url ).pathname;
	const child = spawn( process.execPath, [ join( hub, 'hub.mjs' ), 'install' ], { env: { ...process.env, WP_HUB_NO_BROWSER: '1' } } );
	let output = '';
	await new Promise( ( done ) => child.stdout.on( 'data', ( chunk ) => ( output += chunk ).includes( '127.0.0.1' ) && done() ) );
	child.kill();
	assert.match( output, /Installed in/ );
	for ( const file of readdirSync( hub ) ) {
		assert.equal( readFileSync( join( dir, file ), 'utf8' ), readFileSync( join( hub, file ), 'utf8' ), file );
	}
	assert.equal( statSync( join( dir, 'open.html' ) ).mode & 0o777, 0o600 );
	const run = promisify( execFile )( process.execPath, [ join( dir, 'hub.mjs' ) ] );
	run.child.stdin.end( '{"jsonrpc":"2.0","id":1,"method":"tools/list"}\n' );
	assert.equal( JSON.parse( ( await run ).stdout ).result.tools.length, 26 );

	const { setup, installed } = await ( await get( 'api/sites' ) ).json();
	assert( installed );
	const command = setup.find( ( one ) => 'Claude Code' === one.app ).text;
	const node = command.match( / -- "([^"]+)"/ )[ 1 ];
	assert( existsSync( node ) && ! node.includes( 'Cellar' ) );
	assert( command.endsWith( `"${ join( dir, 'hub.mjs' ) }"` ) );
	assert.deepEqual( JSON.parse( setup.find( ( one ) => 'Cursor' === one.app ).text ).mcpServers[ 'wp-hub' ], { command: node, args: [ join( dir, 'hub.mjs' ) ] } );
} );
