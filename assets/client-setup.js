/**
 * Turns a site's MCP address and login headers into what each AI app needs.
 * Pure text in, text out: no page access, so tests/client-setup-test.cjs can run it.
 */
( function () {
	const json = ( value ) => JSON.stringify( value, null, 2 );
	const pairs = ( headers ) => Object.entries( headers );

	const apps = {
		'claude-code': ( { name, endpoint, headers } ) => ( {
			intro: 'Run this in a terminal, inside the folder where you work on this site. Then start Claude Code there.',
			text: `claude mcp add --transport http ${ name } "${ endpoint }"` + pairs( headers ).map( ( [ key, value ] ) => ` --header "${ key }: ${ value }"` ).join( '' ),
			// No login in it, so the site can be there in every folder.
			...( pairs( headers ).length ? {} : {
				intro: 'Run these two lines in a terminal, one after the other. The second opens the browser: log in to WordPress and click Allow. Every person and every site needs this only once.',
				text: `claude mcp add --transport http --scope user ${ name } "${ endpoint }"\nclaude mcp login ${ name }`,
			} ),
		} ),
		'claude-desktop': ( { name, endpoint, headers } ) => {
			const [ first, ...extra ] = pairs( headers );
			if ( ! first ) {
				return {
					intro: 'Add this site as a custom connector in Claude.',
					text: [
						'1. In Claude, open the connectors page, click "+ Add", then "Add custom connector".',
						`2. Name it ${ name } and enter this address:`,
						`   ${ endpoint }`,
						'3. Click "Add", then "Connect". Log in to WordPress in the window that opens, and click "Allow".',
					].join( '\n' ),
				};
			}
			const lines = [
				'1. In Claude, open the connectors page, click "+ Add", then "Add custom connector".',
				`2. Name it ${ name } and enter this address:`,
				`   ${ endpoint }`,
				'3. For "Sign-in method", choose "API key".',
			];
			if ( 'Authorization' === first[ 0 ] ) {
				lines.push( '4. For "Send as", choose "Authorization (no prefix)" and paste this as the key:', `   ${ first[ 1 ] }` );
			} else {
				lines.push( `4. For "Send as", choose "Custom header", name it ${ first[ 0 ] }, and paste this as the key:`, `   ${ first[ 1 ] }` );
			}
			extra.forEach( ( [ key, value ] ) => lines.push( `   Under "Other options", click "Add extra header" and add ${ key }:`, `   ${ value }` ) );
			lines.push( '5. Click "Add".' );
			if ( 'Authorization' !== first[ 0 ] || extra.length ) {
				lines.push( '', 'This site needs a header that Claude may refuse until Anthropic support approves it. Claude Code has no such limit.' );
			}
			return { intro: 'Add this site as a custom connector in Claude.', text: lines.join( '\n' ) };
		},
		cursor: ( { name, endpoint, headers } ) => ( {
			intro: 'Add this to .cursor/mcp.json in the project folder. If the file already lists servers, add only the inner entry.',
			text: json( { mcpServers: { [ name ]: { url: endpoint, headers } } } ),
		} ),
		codex: ( { name, endpoint, headers } ) => ( {
			intro: 'Add this to the end of ~/.codex/config.toml, then restart Codex.',
			text: `[mcp_servers.${ name }]\nurl = ${ JSON.stringify( endpoint ) }\nhttp_headers = { ${ pairs( headers ).map( ( pair ) => pair.map( ( part ) => JSON.stringify( part ) ).join( ' = ' ) ).join( ', ' ) } }`,
		} ),
		hub: ( site ) => ( {
			intro: 'Open WP Hub on your Mac, and paste this code on its page, not in the terminal.',
			text: 'wphub1_' + btoa( String.fromCharCode( ...new TextEncoder().encode( JSON.stringify( site ) ) ) ).replaceAll( '+', '-' ).replaceAll( '/', '_' ).replaceAll( '=', '' ),
		} ),
		other: ( { name, endpoint, headers } ) => ( {
			intro: 'Most apps accept this format. Some call the address "serverUrl" instead of "url".',
			text: json( { mcpServers: { [ name ]: { type: 'http', url: endpoint, headers } } } ),
		} ),
	};

	/**
	 * Claude Desktop and claude.ai connect from Anthropic's servers, not from this computer.
	 *
	 * @param {string} endpoint MCP address.
	 * @return {string} Why they cannot reach it, or ''.
	 */
	function desktopProblem( endpoint ) {
		const { protocol, port, hostname } = new URL( endpoint );
		const local = 'localhost' === hostname || hostname.startsWith( '[' ) || ! hostname.includes( '.' ) || /\.(test|local|localhost|invalid|internal)$/.test( hostname ) ||
			/^(127|10|192\.168|169\.254|172\.(1[6-9]|2\d|3[01]))\.[\d.]+$/.test( hostname );
		if ( local ) {
			return 'Claude Desktop and claude.ai connect over the internet, so they cannot reach a site on your own computer or network. Use Claude Code here instead.';
		}
		if ( 'https:' !== protocol || port ) {
			return 'Claude Desktop and claude.ai only connect to sites on HTTPS and the standard port. Use Claude Code here instead.';
		}
		return '';
	}

	globalThis.wumcpSetup = {
		build( app, site ) {
			if ( ! Object.hasOwn( apps, app ) ) {
				throw new Error( `Unknown app: ${ app }` );
			}
			return apps[ app ]( site );
		},
		desktopProblem,
	};
} )();
