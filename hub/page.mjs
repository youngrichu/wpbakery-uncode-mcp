/**
 * The page: which sites there are, whether they are connected, what AI apps changed.
 * Reachable only from this Mac, and only with the random key in its address.
 */
import { spawn } from 'node:child_process';
import { randomBytes, timingSafeEqual } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { join } from 'node:path';
import { checkSite } from './remote.mjs';
import { addSite, DIR, listSites, removeSite, renameSite } from './store.mjs';

const asset = ( name ) => readFileSync( new URL( name, import.meta.url ) );
const FILES = {
	'': { type: 'text/html; charset=utf-8', body: asset( 'page.html' ) },
	'page.js': { type: 'text/javascript; charset=utf-8', body: asset( 'page.js' ) },
};
const SAFETY = {
	'Content-Security-Policy': "default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
	'Referrer-Policy': 'no-referrer',
	'X-Content-Type-Options': 'nosniff',
	'Cache-Control': 'no-store',
};

/** What to paste into each AI app. One time per app, whatever sites are added later. */
function setup() {
	const program = join( DIR, 'hub.mjs' );
	// Homebrew's own folder for node changes with every update; these do not.
	const node = [ '/opt/homebrew/bin/node', '/usr/local/bin/node' ].find( ( path ) => existsSync( path ) ) ?? process.execPath;
	const entry = { command: node, args: [ program ] };
	const json = JSON.stringify( { mcpServers: { 'wp-hub': entry } }, null, 2 );
	return [
		{ app: 'Claude Code', how: 'Run this in a terminal.', text: `claude mcp add --scope user wp-hub -- "${ node }" "${ program }"` },
		{ app: 'Claude Desktop', how: 'In Claude, open Settings > Developer > Edit Config and add this. If the file already lists servers, add only the inner entry. Then restart Claude.', text: json },
		{ app: 'Cursor', how: 'Add this to ~/.cursor/mcp.json. If the file already lists servers, add only the inner entry.', text: json },
		{ app: 'Codex', how: 'Add this to the end of ~/.codex/config.toml, then restart Codex.', text: `[mcp_servers.wp-hub]\ncommand = ${ JSON.stringify( node ) }\nargs = [ ${ JSON.stringify( program ) } ]` },
	];
}

const ACTIONS = {
	'GET api/sites': () => ( {
		sites: listSites().map( ( { id, name, url, settings } ) => ( { id, name, address: new URL( url ).host, settings } ) ),
		setup: setup(),
		installed: existsSync( join( DIR, 'hub.mjs' ) ),
	} ),
	'GET api/check': ( { id } ) => {
		const site = listSites().find( ( one ) => one.id === id );
		if ( ! site ) {
			throw new Error( 'That site is not in the hub any more.' );
		}
		return checkSite( site );
	},
	'POST api/add': async ( { code } ) => {
		const { id, name } = await addSite( code );
		return { id, name };
	},
	'POST api/rename': ( { id, name } ) => ( { name: renameSite( id, name ).name } ),
	'POST api/remove': async ( { id } ) => {
		await removeSite( id );
		return {};
	},
};

async function readBody( req ) {
	let raw = '';
	for await ( const chunk of req ) {
		raw += chunk;
		if ( raw.length > 20000 ) {
			throw new Error( 'That is too long.' );
		}
	}
	const body = JSON.parse( raw || '{}' );
	return body && 'object' === typeof body ? body : {};
}

export async function startPage() {
	const key = randomBytes( 32 ).toString( 'base64url' );
	let origin;
	const allowed = ( given ) => given.length === key.length && timingSafeEqual( Buffer.from( given ), Buffer.from( key ) );

	const server = createServer( async ( req, res ) => {
		const send = ( status, type, body ) => res.writeHead( status, { ...SAFETY, 'Content-Type': type } ).end( body );
		const json = ( status, data ) => res.writeHead( status, { ...SAFETY, 'Content-Type': 'application/json' } ).end( JSON.stringify( data ) );
		const [ , given, path, query ] = req.url.match( /^\/([\w-]+)\/([\w./-]*)(?:\?(.*))?$/ ) ?? [];
		// The Host check stops other websites that point their own name at this Mac.
		if ( ! given || ! allowed( given ) || `http://${ req.headers.host }` !== origin ) {
			return send( 404, 'text/plain', 'Not found' );
		}
		if ( 'GET' === req.method && Object.hasOwn( FILES, path ) ) {
			return send( 200, FILES[ path ].type, FILES[ path ].body );
		}
		const name = `${ req.method } ${ path }`;
		if ( ! Object.hasOwn( ACTIONS, name ) ) {
			return send( 404, 'text/plain', 'Not found' );
		}
		if ( 'POST' === req.method && req.headers.origin !== origin ) {
			return json( 403, { error: 'Refused.' } );
		}
		try {
			json( 200, await ACTIONS[ name ]( 'POST' === req.method ? await readBody( req ) : Object.fromEntries( new URLSearchParams( query ) ) ) );
		} catch ( error ) {
			json( 400, { error: error.message } );
		}
	} );
	await new Promise( ( resolve, reject ) => server.once( 'error', reject ).listen( 0, '127.0.0.1', resolve ) );
	origin = `http://127.0.0.1:${ server.address().port }`;
	return {
		url: `${ origin }/${ key }/`,
		close: () => {
			server.closeAllConnections();
			server.close();
		},
	};
}

export async function open() {
	const { url } = await startPage();
	// Opened through a private file, so the key does not show in the process list.
	mkdirSync( DIR, { recursive: true, mode: 0o700 } );
	const file = join( DIR, 'open.html' );
	writeFileSync( file, `<!DOCTYPE html><meta charset="utf-8"><meta name="referrer" content="no-referrer"><meta http-equiv="refresh" content="0;url=${ url }"><title>WP Hub</title>`, { mode: 0o600 } );
	if ( ! process.env.WP_HUB_NO_BROWSER ) {
		spawn( '/usr/bin/open', [ file ], { stdio: 'ignore' } );
	}
	console.log( `WP Hub is open at ${ url }\nKeep this window open while you use the page. Press Ctrl+C to stop it. AI apps do not need it.` );
}
