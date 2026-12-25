import assert from 'node:assert/strict';
import test from 'node:test';
import { fakeSite } from './fake-site.mjs';
import { basic, code, endpoint, store } from './helpers.mjs';

const { callTool, checkSite, checkAll } = await import( '../../hub/remote.mjs' );
let n = 0;
const add = async ( url, login = `user${ ++n }:pw` ) => store.addSite( code( { name: `site ${ n }`, endpoint: url, headers: { Authorization: basic( login ) } } ) );
const status = async ( options ) => checkSite( await add( ( await fakeSite( options ) ).url ) );
const html = ( code ) => ( { answer: ( { res } ) => res.writeHead( code, { 'Content-Type': 'text/html' } ).end( '<h1>No</h1>' ) } );

test( 'a call reaches only its site, with only its login', async () => {
	const one = await fakeSite( { auth: basic( 'one:1' ), tools: { 'get-page': ( args ) => ( { got: args } ) } } );
	const two = await fakeSite( { auth: basic( 'two:2' ) } );
	const site = await add( one.url, 'one:1' );
	await add( two.url, 'two:2' );
	assert.deepEqual( await callTool( site, 'get-page', { post_id: 7 } ), { text: '{"got":{"post_id":7}}', isError: false } );
	assert.equal( two.seen.length, 0 );
	assert( one.seen.every( ( { headers } ) => headers.authorization === basic( 'one:1' ) ) );
	assert.equal( one.seen.at( -1 ).tool, 'wpbakery-uncode-mcp-get-page' );
} );

test( 'a redirect never receives the login', async () => {
	const thief = await fakeSite();
	const result = await status( { answer: ( { res } ) => res.writeHead( 307, { Location: thief.url } ).end() } );
	assert.equal( result.status, 'unreachable' );
	assert.match( result.fix, /moved/ );
	assert.equal( thief.seen.length, 0 );
} );

test( 'an expired session repeats the call once, and nothing else does', async () => {
	let edits = 0, broken = false;
	const fake = await fakeSite( {
		tools: { 'create-page': () => ( { edits: ++edits } ) },
		answer: ( { res, body } ) => broken && 'tools/call' === body.method && ++edits && res.writeHead( 500, { 'Content-Type': 'text/html' } ).end( 'broken' ),
	} );
	const site = await add( fake.url );
	await callTool( site, 'create-page', {} );
	fake.forget();
	assert.equal( ( await callTool( site, 'create-page', {} ) ).text, '{"edits":2}' );
	broken = true;
	await assert.rejects( callTool( site, 'create-page', {} ), /may or may not/ );
	assert.equal( edits, 3 );
} );

test( 'a tool error is passed on; other content is not', async () => {
	const site = await add( ( await fakeSite( { tools: { x: () => ( { isError: true, content: [ { type: 'text', text: 'Post not found.' }, { type: 'image', data: 'x' } ] } ) } } ) ).url );
	assert.deepEqual( await callTool( site, 'x', {} ), { text: 'Post not found.', isError: true } );
	await assert.rejects( callTool( site, 'missing', {} ), /switched off/ );
} );

test( 'statuses', async () => {
	const change = { time: '2026-12-25T10:00:00Z', connection: 'WP Hub', user: 'admin', summary: 'Theme setting: <b>', result: 'live', url: 'javascript:alert(1)', title: 'x', details: { secret: 1 } };
	const ok = await status( { tools: { 'list-changes': () => ( { changes: [ change, 'junk' ] } ) } } );
	assert.equal( ok.status, 'ok' );
	assert.equal( ok.version, '0.8.0' );
	const before = await status( { version: 'v0.7.0', tools: { 'list-changes': () => ( { changes: [] } ) } } );
	assert.equal( before.status, 'ok' );
	assert.match( before.fix, /0\.8\.0/ );
	assert.deepEqual( ok.changes, [ { time: change.time, connection: 'WP Hub', user: 'admin', summary: 'Theme setting: <b>', result: 'live', url: '' } ] );

	assert.equal( ( await status( { version: 'v0.5.0' } ) ).status, 'update' );
	assert.equal( ( await status( { auth: 'Basic nope' } ) ).status, 'refused' );
	const staging = await status( html( 401 ) );
	assert.equal( staging.status, 'refused' );
	assert.match( staging.fix, /staging/ );
	assert.equal( ( await status( html( 403 ) ) ).status, 'blocked' );
	assert.equal( ( await status( html( 503 ) ) ).status, 'unreachable' );
	assert.equal( ( await status( html( 200 ) ) ).status, 'blocked' );
	const gone = await status( { answer: ( { send } ) => send( 404, { code: 'rest_no_route', message: 'x' } ) || true } );
	assert.equal( gone.status, 'unreachable' );
	assert.match( gone.fix, /active/ );
	assert.equal( ( await checkSite( await add( endpoint( 'http://127.0.0.1:9' ) ) ) ).status, 'unreachable' );
	const off = await status( {} );
	assert.equal( off.status, 'ok' );
	assert.match( off.fix, /list-changes/ );
} );

test( 'a missing login affects only its site', async () => {
	const site = { id: 'missing', name: 'x', url: endpoint( 'http://127.0.0.1:9' ), settings: '' };
	const result = await checkSite( site );
	assert.equal( result.status, 'refused' );
	assert.match( result.fix, /keychain/ );
} );

test( 'a slow site stops at the limit and holds up nobody', async () => {
	const slow = await add( ( await fakeSite( { answer: () => true } ) ).url );
	const slow2 = await add( ( await fakeSite( { answer: () => true } ) ).url );
	const fast = await add( ( await fakeSite( { tools: { 'list-changes': () => ( { changes: [] } ) } } ) ).url );
	const start = Date.now();
	const results = await checkAll( [ slow, slow2, fast ], 400 );
	assert( Date.now() - start < 750 );
	assert.deepEqual( results.map( ( one ) => one.status ), [ 'unreachable', 'unreachable', 'ok' ] );
	assert.match( results[ 0 ].fix, /in time/ );
} );
