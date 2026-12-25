/**
 * The owner's sites. Names and addresses go into sites.json, logins into the macOS keychain.
 */
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { lookup } from 'node:dns/promises';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';

const DEFAULT_DIR = join( homedir(), 'Library/Application Support/WP Hub' );
export const DIR = process.env.WP_HUB_DIR || DEFAULT_DIR;
const FILE = join( DIR, 'sites.json' );
const SERVICE = DIR === DEFAULT_DIR ? 'WP Hub' : `WP Hub ${ DIR.replace( /[^\w/.-]/g, '_' ) }`;
const NOT_FOUND = 44; // What the keychain tool answers when there is no such entry.

/* Sites */

export function listSites() {
	return existsSync( FILE ) ? JSON.parse( readFileSync( FILE, 'utf8' ) ) : [];
}

function saveSites( sites ) {
	mkdirSync( DIR, { recursive: true, mode: 0o700 } );
	// Written aside and swapped in, so an AI app never reads half a file.
	const next = `${ FILE }.${ process.pid }`;
	writeFileSync( next, JSON.stringify( sites, null, '\t' ), { mode: 0o600 } );
	renameSync( next, FILE );
}

const same = ( a, b ) => a.trim().toLowerCase() === b.trim().toLowerCase();
export const findSite = ( name ) => listSites().find( ( site ) => same( site.name, name ) );
// Names reach the AI, so they are kept to plain words.
const cleanName = ( name ) => String( name ?? '' ).replace( /[^\p{L}\p{N} ._&'-]+/gu, ' ' ).replace( /\s+/g, ' ' ).trim().slice( 0, 60 ).trim();

export async function addSite( text ) {
	const { name, url, settings, headers } = await parseCode( text );
	const sites = listSites();
	let site = sites.find( ( one ) => one.url === url );
	if ( ! site ) {
		let unique = name;
		for ( let n = 2; sites.some( ( one ) => same( one.name, unique ) ); n++ ) {
			unique = `${ name }-${ n }`;
		}
		site = { id: randomUUID(), name: unique, url };
		sites.push( site );
	}
	site.settings = settings;
	await saveLogin( site.id, headers );
	saveSites( sites );
	return site;
}

export function renameSite( id, wanted ) {
	const sites = listSites();
	const site = sites.find( ( one ) => one.id === id );
	const name = cleanName( wanted );
	if ( ! site ) {
		throw new Error( 'That site is not in the hub any more.' );
	}
	if ( ! name ) {
		throw new Error( 'Enter a name.' );
	}
	if ( sites.some( ( one ) => one.id !== id && same( one.name, name ) ) ) {
		throw new Error( `There is already a site called ${ name }.` );
	}
	site.name = name;
	saveSites( sites );
	return site;
}

export async function removeSite( id ) {
	const { status } = await security( [ 'delete-generic-password', '-s', SERVICE, '-a', id ] );
	if ( status && NOT_FOUND !== status ) {
		throw new Error( 'The Mac keychain did not delete the login. Unlock the keychain and try again.' );
	}
	saveSites( listSites().filter( ( site ) => site.id !== id ) );
}

/* Codes from the plugin's Connect panel */

export async function parseCode( text ) {
	const [ , packed ] = String( text ).replace( /\s+/g, '' ).match( /^wphub1_([\w-]+)$/ ) || [];
	if ( ! packed ) {
		throw new Error( 'That is not a code from the Connect panel. On the site, choose WP Hub, click Connect and copy the whole code.' );
	}
	const incomplete = new Error( 'The code is incomplete or damaged. Copy it again, or click Connect on the site for a new one.' );
	let data, url;
	try {
		data = JSON.parse( Buffer.from( packed, 'base64url' ).toString() );
		url = new URL( data.endpoint );
	} catch {
		throw incomplete;
	}
	const headers = Object.entries( data.headers ?? {} );
	if ( url.username || url.password || ! decodeURIComponent( url.href ).includes( '/mcp/wpbakery-uncode-mcp-server' ) || ! headers.length ||
		! headers.every( ( [ key, value ] ) => [ 'Authorization', 'X-WP-Authorization' ].includes( key ) && /^Basic [\w+/=-]{1,1000}$/.test( value ) ) ) {
		throw incomplete;
	}
	await requireSafeAddress( url );
	return { name: cleanName( data.name ) || url.hostname, url: url.href, settings: webLink( data.settings ), headers: data.headers };
}

/** @return {string} The address if a browser can open it safely, else ''. */
export function webLink( value ) {
	try {
		const url = new URL( value );
		return [ 'https:', 'http:' ].includes( url.protocol ) ? url.href : '';
	} catch {
		return '';
	}
}

/** Plain HTTP would show the login to the network, so it is only for sites on this Mac. */
export async function requireSafeAddress( url ) {
	if ( 'https:' === url.protocol ) {
		return;
	}
	const addresses = 'http:' === url.protocol ? await lookup( url.hostname.replace( /^\[|\]$/g, '' ), { all: true } ).catch( () => [] ) : [];
	if ( ! addresses.length || ! addresses.every( ( { address } ) => address.startsWith( '127.' ) || '::1' === address ) ) {
		throw new Error( 'This site does not use HTTPS, so its login could be read on the way. Turn on HTTPS for the site, then connect again.' );
	}
}

/* Logins */

function security( args, input = '' ) {
	return new Promise( ( resolve, reject ) => {
		const child = spawn( '/usr/bin/security', args, { stdio: [ 'pipe', 'pipe', 'ignore' ] } );
		let output = '';
		child.stdout.on( 'data', ( chunk ) => ( output += chunk ) );
		child.on( 'error', reject );
		child.on( 'close', ( status ) => resolve( { status, output: output.trim() } ) );
		child.stdin.on( 'error', () => {} );
		child.stdin.end( input );
	} );
}

async function saveLogin( id, headers ) {
	const packed = Buffer.from( JSON.stringify( headers ) ).toString( 'base64' );
	// Given as input, not as an argument, so it never shows in the process list.
	await security( [ '-i' ], `add-generic-password -U -s "${ SERVICE }" -a "${ id }" -l "WP Hub site login" -w "${ packed }"\n` );
	if ( ( await security( [ 'find-generic-password', '-s', SERVICE, '-a', id, '-w' ] ) ).output !== packed ) {
		throw new Error( 'The Mac keychain did not save the login. Unlock the keychain and try again.' );
	}
}

export async function loginFor( site ) {
	const { status, output } = await security( [ 'find-generic-password', '-s', SERVICE, '-a', site.id, '-w' ] );
	if ( status || ! output ) {
		throw new Error( 'The login is missing from the Mac keychain, or the keychain is locked.' );
	}
	return JSON.parse( Buffer.from( output, 'base64' ).toString() );
}
