/**
 * Talks to one site at a time, with that site's login and no other.
 */
import { loginFor, requireSafeAddress, webLink } from './store.mjs';

const PREFIX = 'wpbakery-uncode-mcp-';
const NEEDS = '0.6.0'; // To be connected at all.
const HAS_ALL = '0.7.0'; // To have every tool the hub offers.
const SESSION_NOT_FOUND = -32005;
const TOOL_NOT_FOUND = -32003;

export const LABELS = {
	ok: 'Connected',
	refused: 'Login refused',
	unreachable: 'Cannot be reached',
	blocked: 'Blocked by a firewall',
	update: `Update plugin to ${ NEEDS }`,
};

export class SiteError extends Error {
	constructor( status, fix ) {
		super( fix );
		this.status = status;
	}
}

const RECONNECT = 'On the site, open Settings > WPBakery MCP, choose WP Hub, click Connect, and add the new code here.';

async function request( site, headers, method, body, signal ) {
	let response, text;
	try {
		response = await fetch( site.url, {
			method,
			signal,
			redirect: 'manual', // Following one could hand the login to another address.
			headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', ...headers },
			body: body && JSON.stringify( { jsonrpc: '2.0', ...body } ),
		} );
		text = await response.text();
	} catch ( error ) {
		throw new SiteError( 'unreachable', signal.aborted
			? 'The site did not answer in time.'
			: `The site did not answer (${ error.cause?.code || error.message }). Check that its address opens in a browser.` );
	}
	let data = null;
	try {
		data = JSON.parse( text );
	} catch {}
	return { status: response.status, session: response.headers.get( 'Mcp-Session-Id' ), data };
}

/** What a failed answer means and how to fix it. */
function problem( { status, data } ) {
	if ( status >= 300 && status < 400 ) {
		return new SiteError( 'unreachable', `The site's address has moved, and the login is only sent to the address it was made for. ${ RECONNECT }` );
	}
	if ( 401 === status && ! data ) {
		return new SiteError( 'refused', `The site asks for a staging password that is missing or has changed. ${ RECONNECT }` );
	}
	if ( data && ( 401 === status || 403 === status ) ) {
		return new SiteError( 'refused', `The login was disconnected, or its user is no longer an administrator. ${ RECONNECT }` );
	}
	if ( 404 === status ) {
		return new SiteError( 'unreachable', 'The plugin did not answer. Check that WPBakery, WordPress MCP Adapter and MCP Tools for WPBakery + Uncode are active on the site.' );
	}
	if ( status >= 500 && ! [ 520, 521, 522, 523, 524 ].includes( status ) || data ) {
		return new SiteError( 'unreachable', `The site had an error (status ${ status }). Check that it opens in a browser.` );
	}
	return new SiteError( 'blocked', `Something in front of WordPress answered instead (status ${ status }). This is usually a firewall or security plugin. Allow this address there: /mcp/wpbakery-uncode-mcp-server` );
}

/* Sessions, kept while the program runs. The login is part of the key, so a new login starts a new one. */

const sessions = new Map();

function openSession( site, headers, signal ) {
	const key = site.url + JSON.stringify( headers );
	if ( ! sessions.has( key ) ) {
		const opening = ( async () => {
			await requireSafeAddress( new URL( site.url ) ).catch( ( error ) => {
				throw new SiteError( 'unreachable', error.message );
			} );
			const reply = await request( site, headers, 'POST', { id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'wp-hub', version: '1' } } }, signal );
			if ( 200 !== reply.status || ! reply.data?.result ) {
				throw problem( reply );
			}
			const version = String( reply.data.result.serverInfo?.version ?? '' ).match( /\d+(\.\d+)*/ )?.[ 0 ] ?? '';
			return { site, version, headers: reply.session ? { ...headers, 'Mcp-Session-Id': reply.session } : headers };
		} )();
		sessions.set( key, opening );
		opening.catch( () => sessions.delete( key ) );
	}
	return { key, opening: sessions.get( key ) };
}

/** Tell the sites this program is done. */
export async function closeSessions() {
	const open = [ ...sessions.values() ];
	sessions.clear();
	await Promise.allSettled( open.map( async ( opening ) => {
		const { site, headers } = await opening;
		await request( site, headers, 'DELETE', null, AbortSignal.timeout( 1500 ) );
	} ) );
}

async function login( site ) {
	try {
		return await loginFor( site );
	} catch ( error ) {
		throw new SiteError( 'refused', `${ error.message } Unlock the keychain and try again. If that does not help: ${ RECONNECT }` );
	}
}

const older = ( a, b ) => a.localeCompare( b, 'en', { numeric: true } ) < 0;

/**
 * @return {Promise<{text: string, isError: boolean}>} What the tool answered.
 */
export async function callTool( site, tool, args, ms = 120000 ) {
	const signal = AbortSignal.timeout( ms );
	const headers = await login( site );
	for ( let attempt = 1; ; attempt++ ) {
		const { key, opening } = openSession( site, headers, signal );
		const session = await opening;
		let reply;
		try {
			reply = await request( site, session.headers, 'POST', { id: 2, method: 'tools/call', params: { name: PREFIX + tool, arguments: args } }, signal );
		} catch ( error ) {
			throw new SiteError( error.status, `${ error.message } The change may or may not have been made, so check before trying again.` );
		}
		const code = reply.data?.error?.code;
		if ( SESSION_NOT_FOUND === code && 1 === attempt ) {
			// The site stopped before running the tool, so repeating cannot change anything twice.
			sessions.delete( key );
			continue;
		}
		if ( TOOL_NOT_FOUND === code ) {
			throw new SiteError( 'ok', older( session.version, HAS_ALL )
				? `This site has version ${ session.version || 'unknown' } of the plugin, which may not have ${ tool }. Update it to ${ HAS_ALL }.`
				: `${ tool } is switched off on this site. It can be switched on under Settings > WPBakery MCP > Tools.` );
		}
		if ( reply.data?.error?.message ) {
			return { text: String( reply.data.error.message ), isError: true };
		}
		if ( 200 !== reply.status || ! reply.data?.result ) {
			const { status, message } = problem( reply );
			throw new SiteError( status, `${ message } The change may or may not have been made, so check before trying again.` );
		}
		const { content, isError } = reply.data.result;
		const text = ( Array.isArray( content ) ? content : [] ).filter( ( part ) => 'text' === part?.type ).map( ( part ) => String( part.text ) ).join( '\n' );
		return { text, isError: true === isError };
	}
}

/**
 * Never throws: a site that fails is an answer too.
 */
export async function checkSite( site, ms = 10000 ) {
	let timer;
	// Also covers waiting for the keychain.
	const limit = new Promise( ( resolve, reject ) => {
		timer = setTimeout( () => reject( new SiteError( 'unreachable', 'The site did not answer in time.' ) ), ms );
	} );
	const outcome = { status: 'ok', fix: '', version: '', changes: [] };
	try {
		await Promise.race( [ limit, look( site, ms, outcome ) ] );
	} catch ( error ) {
		outcome.status = error.status ?? 'unreachable';
		outcome.fix = error.message;
	} finally {
		clearTimeout( timer );
	}
	return { ...outcome, label: LABELS[ outcome.status ] };
}

export const checkAll = ( sites, ms ) => Promise.all( sites.map( ( site ) => checkSite( site, ms ) ) );

async function look( site, ms, outcome ) {
	const { opening } = openSession( site, await login( site ), AbortSignal.timeout( ms ) );
	outcome.version = ( await opening ).version;
	if ( older( outcome.version, NEEDS ) ) {
		throw new SiteError( 'update', `The site has version ${ outcome.version || 'unknown' }. Update MCP Tools for WPBakery + Uncode there.` );
	}
	if ( older( outcome.version, HAS_ALL ) ) {
		outcome.fix = `Works, but newer tools are missing. Update MCP Tools for WPBakery + Uncode to ${ HAS_ALL } there.`;
	}
	let answer;
	try {
		answer = await callTool( site, 'list-changes', { limit: 50 }, ms );
	} catch ( error ) {
		if ( 'ok' !== error.status ) {
			throw new SiteError( error.status, error.message.replace( / The change may or may not.*$/, '' ) );
		}
		outcome.fix = 'Switch on list-changes under Settings > WPBakery MCP > Tools to see changes here.';
		return;
	}
	if ( answer.isError ) {
		outcome.fix = `The site could not list its changes: ${ answer.text.slice( 0, 200 ) }`;
		return;
	}
	try {
		outcome.changes = JSON.parse( answer.text ).changes.filter( ( one ) => one && 'object' === typeof one ).slice( 0, 50 ).map( tidy );
	} catch {
		outcome.fix = 'The site answered, but its list of changes could not be read.';
	}
}

/** Only what the page shows, as plain short text. */
function tidy( change ) {
	const text = ( value, most ) => String( value ?? '' ).slice( 0, most );
	return {
		time: Number.isNaN( Date.parse( change.time ) ) ? '' : new Date( change.time ).toISOString().replace( '.000', '' ),
		connection: text( change.connection, 200 ),
		user: text( change.user, 200 ),
		summary: text( change.summary, 600 ),
		result: text( change.result, 20 ),
		url: webLink( change.url ),
	};
}
