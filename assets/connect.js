/**
 * Settings page: connect an AI app, test the connection, disconnect, set up by hand.
 *
 * Logins live only in this page's memory. A staging password is never sent to
 * WordPress code, only to the site's own address as part of the test.
 */
( function () {
	const config = window.wumcpConfig;
	const $ = ( id ) => document.getElementById( id );
	const basic = ( user, pass ) => 'Basic ' + btoa( String.fromCharCode( ...new TextEncoder().encode( `${ user }:${ pass }` ) ) );
	const el = ( tag, props = {}, ...children ) => {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children );
		return node;
	};
	const button = ( label, onClick, primary = false ) => {
		const node = el( 'button', { type: 'button', className: primary ? 'button button-primary' : 'button', textContent: label } );
		node.addEventListener( 'click', () => onClick( node ) );
		return node;
	};

	/* Tools tab */
	const setAllTools = ( on ) => document.querySelectorAll( '.wpbakery-uncode-mcp-tool input[type=checkbox]' ).forEach( ( box ) => ( box.checked = on ) );
	$( 'wpbakery-mcp-enable-all' )?.addEventListener( 'click', () => setAllTools( true ) );
	$( 'wpbakery-mcp-disable-all' )?.addEventListener( 'click', () => setAllTools( false ) );
	if ( ! $( 'wumcp-connections' ) ) {
		return;
	}

	async function post( action, fields ) {
		let reply;
		try {
			const response = await fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action, _ajax_nonce: config.nonce, ...fields } ) } );
			reply = await response.json();
		} catch {
			throw new Error( 'WordPress did not answer. Reload the page and try again.' );
		}
		if ( ! reply?.success ) {
			throw new Error( reply?.data?.message || 'This page is out of date. Reload it and try again.' );
		}
		return reply.data;
	}

	/* Staging password */
	const useServerAuth = $( 'wumcp-use-server-auth' );
	const showServerAuth = () => ( $( 'wumcp-server-auth' ).hidden = ! useServerAuth.checked );
	useServerAuth.addEventListener( 'change', showServerAuth );
	showServerAuth();

	function loginHeaders( auth ) {
		const user = $( 'wumcp-server-user' ).value.trim();
		const pass = $( 'wumcp-server-pass' ).value;
		return useServerAuth.checked && user && pass
			? { Authorization: basic( user, pass ), 'X-WP-Authorization': auth }
			: { Authorization: auth };
	}

	/* Copyable setup */
	function setupBlock( app, headers ) {
		const { intro, text } = window.wumcpSetup.build( app, { name: config.siteName, endpoint: config.endpoint, headers, settings: config.settings } );
		const code = el( 'pre', { className: 'wpbakery-uncode-mcp-code is-wrapped', textContent: text, tabIndex: 0 } );
		const copy = button( 'Copy', async () => {
			try {
				await navigator.clipboard.writeText( text );
				copy.textContent = 'Copied';
			} catch {
				// No clipboard on plain http pages.
				window.getSelection().selectAllChildren( code );
				copy.textContent = 'Selected: press Ctrl+C or Cmd+C';
			}
			setTimeout( () => ( copy.textContent = 'Copy' ), 4000 );
		} );
		return el( 'div', {}, el( 'p', { textContent: intro } ), code, copy );
	}

	/* Connection test: what the AI app will do, without this browser's own WordPress login. */
	async function call( headers, method, body ) {
		const response = await fetch( config.endpoint, {
			method,
			credentials: 'omit',
			cache: 'no-store',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', ...headers },
			body: body && JSON.stringify( { jsonrpc: '2.0', ...body } ),
		} );
		const text = await response.text();
		let data = null;
		try {
			data = JSON.parse( text );
		} catch {}
		return { status: response.status, session: response.headers.get( 'Mcp-Session-Id' ), data };
	}

	async function tryHeaders( headers ) {
		const hello = await call( headers, 'POST', { id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'connection-test', version: '1' } } } );
		if ( 200 !== hello.status || ! hello.data?.result ) {
			return { reply: hello };
		}
		const inSession = hello.session ? { ...headers, 'Mcp-Session-Id': hello.session } : headers;
		const list = await call( inSession, 'POST', { id: 2, method: 'tools/list', params: {} } );
		if ( hello.session ) {
			await call( inSession, 'DELETE' ).catch( () => {} );
		}
		const tools = list.data?.result?.tools;
		return Array.isArray( tools ) ? { headers, tools: tools.length } : { reply: list };
	}

	async function test( auth ) {
		const headers = loginHeaders( auth );
		let result;
		try {
			result = await tryHeaders( headers );
			// WordPress answered but saw no login: the host dropped the usual header.
			if ( 401 === result.reply?.status && 'rest_forbidden' === result.reply.data?.code && ! headers[ 'X-WP-Authorization' ] ) {
				const second = await tryHeaders( { 'X-WP-Authorization': auth } );
				result = second.headers ? second : result;
			}
		} catch {
			return { headers, untested: true };
		}
		if ( result.headers ) {
			return result;
		}

		const { status, data } = result.reply;
		if ( 401 === status && ! data ) {
			const had = useServerAuth.checked;
			useServerAuth.checked = true;
			showServerAuth();
			return { problem: had ? 'The staging username or password was not accepted. Check them below, then test again.' : 'This site asks for a second password before WordPress loads, usually a staging password. Enter it below, then test again.' };
		}
		if ( 401 === status && 'rest_forbidden' === data.code ) {
			return { problem: 'The login did not reach WordPress. The web server or a security plugin is removing it. Ask the host to let the "Authorization" header through.' };
		}
		const said = data?.message || data?.error?.message;
		if ( 404 === status ) {
			return { problem: 'The plugin\'s address was not found. Check that the WordPress MCP Adapter is active, then save Settings > Permalinks once.' };
		}
		if ( ! data ) {
			return { problem: `Something in front of WordPress blocked the request (status ${ status }). This is usually a firewall or security plugin.` };
		}
		return { problem: `WordPress refused the connection (status ${ status })${ said ? ': ' + said : '.' }` };
	}

	/* Connect */
	const connect = $( 'wumcp-connect' );
	const result = $( 'wumcp-result' );
	const nameField = $( 'wumcp-name' );
	const chosen = () => document.querySelector( 'input[name="wumcp-app"]:checked' );

	function appChanged() {
		const problem = 'claude-desktop' === chosen().value ? window.wumcpSetup.desktopProblem( config.endpoint ) : '';
		$( 'wumcp-app-note' ).textContent = problem;
		$( 'wumcp-app-note' ).hidden = ! problem;
		connect.disabled = !! problem;
	}

	async function check( made, app ) {
		result.replaceChildren( el( 'p', { textContent: 'Testing the connection…' } ) );
		const outcome = await test( 'Basic ' + made.auth );
		if ( outcome.problem ) {
			result.replaceChildren(
				el( 'div', { className: 'wpbakery-uncode-mcp-warning', textContent: 'Not working yet. ' + outcome.problem } ),
				el( 'p', { className: 'wpbakery-uncode-mcp-actions' },
					button( 'Test again', () => check( made, app ), true ),
					button( 'Remove this connection', async ( node ) => {
						node.disabled = true;
						await disconnect( document.querySelector( `.wumcp-disconnect[data-uuid="${ made.uuid }"]` ) );
						node.disabled = false;
					} )
				)
			);
			return;
		}
		result.replaceChildren(
			el( 'p', {}, el( 'strong', { textContent: outcome.untested
				? 'Connection created, but this browser could not test it. That can happen when the admin area and the site use different addresses. Try it in your app.'
				: `The site accepted the connection. ${ outcome.tools } tools available.` } ) ),
			el( 'p', { textContent: 'Copy this now. It holds a login, so treat it as a secret. It is shown only once.' } ),
			setupBlock( app, outcome.headers )
		);
	}

	if ( connect ) {
		document.querySelectorAll( 'input[name="wumcp-app"]' ).forEach( ( radio ) => radio.addEventListener( 'change', () => {
			nameField.value = radio.dataset.label;
			appChanged();
		} ) );
		appChanged();

		connect.addEventListener( 'click', async () => {
			const app = chosen().value;
			connect.disabled = true;
			try {
				const made = await post( 'wumcp_connect', { name: nameField.value } );
				addRow( made );
				result.dataset.uuid = made.uuid;
				await check( made, app );
			} catch ( error ) {
				result.replaceChildren( el( 'div', { className: 'wpbakery-uncode-mcp-warning', textContent: error.message } ) );
			}
			appChanged();
		} );
	}

	/* Browser sign-in */
	const signIn = $( 'wumcp-sign-in' );
	const signInSwitch = $( 'wumcp-sign-in-switch' );
	const say = ( text ) => $( 'wumcp-sign-in-result' ).replaceChildren( el( 'div', { className: 'wpbakery-uncode-mcp-warning', textContent: text } ) );
	document.querySelectorAll( '.wumcp-address' ).forEach( ( place ) => {
		const app = place.dataset.app;
		const problem = 'claude-desktop' === app ? window.wumcpSetup.desktopProblem( config.endpoint ) : '';
		place.append( problem ? el( 'p', { textContent: problem } ) : setupBlock( app, {} ) );
	} );

	/** Asks the addresses an app needs, from outside WordPress. Returns what is wrong, or ''. */
	async function signInProblem() {
		const ask = async ( url, options = {} ) => {
			const response = await fetch( url, { credentials: 'omit', cache: 'no-store', ...options } );
			const text = await response.text();
			let data = null;
			try {
				data = JSON.parse( text );
			} catch {}
			return { status: response.status, data, pointer: response.headers.get( 'WWW-Authenticate' ) || '' };
		};
		try {
			const [ about, door, token, closed ] = await Promise.all( [
				ask( config.signIn.about ),
				ask( config.signIn.door ),
				ask( config.signIn.token, { method: 'POST', body: new URLSearchParams( { grant_type: 'refresh_token', refresh_token: 'test' } ) } ),
				ask( config.endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer connection-test' }, body: '{"jsonrpc":"2.0","id":1,"method":"ping"}' } ),
			] );
			if ( [ about, door, token, closed ].some( ( { status, data } ) => 401 === status && ! data ) ) {
				return 'This site asks for a second password before WordPress loads, usually a staging password. Browser sign-in cannot work with that. Use the Connect button instead.';
			}
			if ( about.data?.resource !== config.endpoint || ! door.data?.token_endpoint ) {
				return 'The web server does not let WordPress answer addresses that start with /.well-known/. Ask the host to allow them.';
			}
			if ( 'invalid_grant' !== token.data?.error ) {
				return 'Something in front of WordPress blocks the sign-in address, usually a firewall or security plugin. Allow addresses that start with /wumcp-sign-in/.';
			}
			if ( 401 !== closed.status || ! closed.pointer ) {
				return 'The plugin\'s address does not answer as expected. Check that the WordPress MCP Adapter is active, then save Settings > Permalinks once.';
			}
			return closed.pointer.includes( 'invalid_token' ) ? '' : 'The login does not reach WordPress, because the web server removes it. Ask the host to let the "Authorization" header through.';
		} catch {
			return 'This browser could not reach the sign-in addresses. Open this page at the same address as the site itself, then try again.';
		}
	}

	signInSwitch?.addEventListener( 'click', async () => {
		const turnOn = '1' !== signIn.dataset.on;
		const count = Number( signInSwitch.dataset.count );
		if ( ! turnOn && count && ! signInSwitch.dataset.sure ) {
			signInSwitch.dataset.sure = '1';
			say( `This ends ${ 1 === count ? '1 sign-in' : count + ' sign-ins' }. Those people have to sign in again if you turn it back on. Click "Turn off" again to go ahead.` );
			return;
		}
		signInSwitch.disabled = true;
		try {
			await post( 'wumcp_sign_in', { on: turnOn ? '1' : '0' } );
			const problem = turnOn ? await signInProblem() : '';
			if ( ! problem ) {
				window.location.reload();
				return;
			}
			await post( 'wumcp_sign_in', { on: '0' } );
			say( 'Not turned on. ' + problem );
		} catch ( error ) {
			say( error.message );
		}
		signInSwitch.disabled = false;
	} );

	/* List */
	function addRow( { user_id: userId, uuid, row } ) {
		const remove = el( 'button', { type: 'button', className: 'button wumcp-disconnect', textContent: 'Disconnect' } );
		Object.assign( remove.dataset, { user: userId, uuid } );
		$( 'wumcp-connections' ).tBodies[ 0 ].prepend( el( 'tr', {}, ...row.map( ( cell ) => el( 'td', { textContent: cell } ) ), el( 'td', {}, remove ) ) );
		showList();
	}

	function showList() {
		const empty = 0 === $( 'wumcp-connections' ).tBodies[ 0 ].rows.length;
		$( 'wumcp-connections' ).hidden = empty;
		$( 'wumcp-no-connections' ).hidden = ! empty;
	}

	async function disconnect( node ) {
		if ( ! node ) {
			return;
		}
		node.disabled = true;
		try {
			await post( 'wumcp_disconnect', { user_id: node.dataset.user, uuid: node.dataset.uuid } );
			node.closest( 'tr' ).remove();
			if ( result?.dataset.uuid === node.dataset.uuid ) {
				result.replaceChildren();
			}
			showList();
		} catch ( error ) {
			node.disabled = false;
			node.textContent = error.message;
		}
	}

	$( 'wumcp-connections' ).addEventListener( 'click', ( event ) => {
		const node = event.target.closest( '.wumcp-disconnect' );
		if ( ! node ) {
			return;
		}
		if ( node.dataset.sure ) {
			disconnect( node );
			return;
		}
		node.dataset.sure = '1';
		node.textContent = 'Click again to disconnect';
		setTimeout( () => {
			delete node.dataset.sure;
			if ( ! node.disabled ) {
				node.textContent = 'Disconnect';
			}
		}, 4000 );
	} );

	/* By hand */
	$( 'wpbakery-mcp-generate' ).addEventListener( 'click', () => {
		const username = $( 'wpbakery-mcp-username' ).value.trim();
		const password = $( 'wpbakery-mcp-password' );
		const grid = $( 'wpbakery-mcp-config-grid' );
		if ( ! username || ! password.value.trim() ) {
			grid.replaceChildren( el( 'p', { textContent: 'Enter the username and application password first.' } ) );
			return;
		}
		const headers = loginHeaders( basic( username, password.value.trim() ) );
		password.value = '';
		grid.replaceChildren( ...Object.entries( config.apps ).flatMap( ( [ app, label ] ) => [ el( 'h3', { textContent: label } ), setupBlock( app, headers ) ] ) );
	} );
} )();
