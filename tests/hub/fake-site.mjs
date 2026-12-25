// A small stand-in for a WordPress site with the plugin. `answer` can take over any request.
import { createServer } from 'node:http';
import { after } from 'node:test';
import { endpoint } from './helpers.mjs';

export async function fakeSite( { version = 'v0.7.0', auth, tools = {}, answer } = {} ) {
	const seen = [];
	let sessions = new Set(), count = 0;
	const server = createServer( async ( req, res ) => {
		let raw = '';
		for await ( const chunk of req ) {
			raw += chunk;
		}
		const body = raw ? JSON.parse( raw ) : {};
		seen.push( { method: req.method, rpc: body.method, tool: body.params?.name, args: body.params?.arguments, headers: req.headers } );
		const send = ( status, data, headers = {} ) => {
			res.writeHead( status, { 'Content-Type': 'application/json', ...headers } );
			res.end( JSON.stringify( data ) );
		};
		const result = ( value, headers ) => send( 200, { jsonrpc: '2.0', id: body.id, result: value }, headers );
		const error = ( status, code, message ) => send( status, { jsonrpc: '2.0', id: body.id, error: { code, message } } );
		if ( answer?.( { req, res, body, send } ) ) {
			return;
		}
		if ( auth && req.headers.authorization !== auth ) {
			return send( 401, { code: 'rest_forbidden', message: 'No.' } );
		}
		if ( 'DELETE' === req.method ) {
			sessions.delete( req.headers[ 'mcp-session-id' ] );
			return result( {} );
		}
		if ( 'initialize' === body.method ) {
			const id = `s${ ++count }`;
			sessions.add( id );
			return result( { serverInfo: { name: 'x', version } }, { 'Mcp-Session-Id': id } );
		}
		if ( ! sessions.has( req.headers[ 'mcp-session-id' ] ) ) {
			return error( 404, -32005, 'Session not found' );
		}
		const tool = tools[ body.params.name.replace( 'wpbakery-uncode-mcp-', '' ) ];
		if ( ! tool ) {
			return error( 404, -32003, 'Tool not found' );
		}
		const value = await tool( body.params.arguments );
		result( value?.content ? value : { content: [ { type: 'text', text: JSON.stringify( value ) } ] } );
	} );
	await new Promise( ( done ) => server.listen( 0, '127.0.0.1', done ) );
	after( () => {
		server.closeAllConnections();
		server.close();
	} );
	const origin = `http://127.0.0.1:${ server.address().port }`;
	return { origin, url: endpoint( origin ), seen, forget: () => ( sessions = new Set() ) };
}
