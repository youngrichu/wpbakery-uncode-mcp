/* Everything from a site is put on the page as text, never as HTML. */
( function () {
	const $ = ( id ) => document.getElementById( id );
	const el = ( tag, props = {}, ...children ) => {
		const { label, ...rest } = props;
		const node = Object.assign( document.createElement( tag ), rest );
		if ( label ) {
			node.dataset.label = label;
		}
		node.append( ...children );
		return node;
	};
	const button = ( text, onClick, props = {} ) => {
		const node = el( 'button', { type: 'button', className: 'link', textContent: text, ...props } );
		node.addEventListener( 'click', () => onClick( node ) );
		return node;
	};
	const link = ( href, text ) => ( href ? el( 'a', { href, target: '_blank', rel: 'noreferrer', textContent: text } ) : text );
	const when = ( time ) => ( time ? new Date( time ).toLocaleString( undefined, { dateStyle: 'medium', timeStyle: 'short' } ) : '' );
	const RESULTS = { draft: 'Draft', waiting: 'Waiting to be published', published: 'Published', discarded: 'Discarded', undone: 'Undone', live: 'Live', restored: 'Restored', added: 'Added' };

	let sites = [], round = 0;
	const checks = new Map();

	async function api( path, body ) {
		let response, data;
		try {
			response = await fetch( `api/${ path }`, body && { method: 'POST', body: JSON.stringify( body ) } );
			data = await response.json();
		} catch {
			throw new Error( 'WP Hub is not running any more. Open it again from the terminal.' );
		}
		if ( ! response.ok ) {
			throw new Error( data.error );
		}
		return data;
	}

	function showSites() {
		$( 'sites' ).hidden = ! sites.length;
		$( 'no-sites' ).hidden = !! sites.length;
		// With no sites there is nothing to check or list.
		$( 'add' ).hidden = $( 'refresh' ).hidden = $( 'checked' ).hidden = $( 'changes-section' ).hidden = ! sites.length;
		$( 'sites' ).tBodies[ 0 ].replaceChildren( ...sites.map( ( site ) => {
			const check = checks.get( site.id );
			const last = check?.changes[ 0 ];
			return el( 'tr', {},
				el( 'th', { scope: 'row' }, site.name, el( 'div', { className: 'quiet', textContent: site.address } ) ),
				el( 'td', { label: 'Status' },
					el( 'span', { className: check ? ( 'ok' === check.status ? 'ok' : 'bad' ) : 'quiet', textContent: check?.label ?? 'Checking…' } ),
					...( check?.fix ? [ el( 'div', { className: 'quiet', textContent: check.fix } ), ...( site.settings ? [ link( site.settings, 'Open its settings' ) ] : [] ) ] : [] )
				),
				el( 'td', { label: 'Last AI change' }, ...( last ? [ last.summary, el( 'div', { className: 'quiet', textContent: when( last.time ) } ) ] : [ '-' ] ) ),
				el( 'td', { className: 'actions' },
					button( 'Rename', () => ask( 'rename', site ), { ariaLabel: `Rename ${ site.name }` } ),
					button( 'Remove', () => ask( 'remove', site ), { ariaLabel: `Remove ${ site.name }` } )
				)
			);
		} ) );
	}

	function showChanges() {
		const chosen = $( 'filter' ).value;
		$( 'filter' ).replaceChildren( new Option( 'All sites', '' ), ...sites.map( ( site ) => new Option( site.name, site.id, false, site.id === chosen ) ) );
		const only = $( 'filter' ).value;
		const rows = sites.filter( ( site ) => ! only || site.id === only )
			.flatMap( ( site ) => ( checks.get( site.id )?.changes ?? [] ).map( ( change ) => ( { ...change, site: site.name } ) ) )
			.sort( ( a, b ) => b.time.localeCompare( a.time ) );
		$( 'changes' ).hidden = ! rows.length;
		$( 'no-changes' ).hidden = !! rows.length;
		$( 'changes' ).tBodies[ 0 ].replaceChildren( ...rows.map( ( change ) => el( 'tr', {},
			el( 'td', { label: 'When' }, when( change.time ) ),
			el( 'td', { label: 'Site' }, change.site ),
			el( 'td', { label: 'Connection' }, change.connection || change.user ),
			el( 'td', { label: 'What' }, link( change.url, change.summary ) ),
			el( 'td', { label: 'Result' }, RESULTS[ change.result ] ?? change.result )
		) ) );
	}

	function show() {
		showSites();
		showChanges();
	}

	async function refresh() {
		const mine = ++round;
		$( 'refresh' ).disabled = true;
		$( 'checked' ).textContent = 'Checking…';
		try {
			const data = await api( 'sites' );
			$( 'problem' ).hidden = true;
			sites = data.sites;
			checks.clear();
			show();
			showSetup( data );
			await Promise.all( sites.map( async ( site ) => {
				const check = await api( `check?id=${ encodeURIComponent( site.id ) }` ).catch( ( error ) => ( { status: 'unreachable', label: 'Not checked', fix: error.message, changes: [] } ) );
				if ( mine === round ) {
					checks.set( site.id, check );
					show();
				}
			} ) );
		} catch ( error ) {
			$( 'problem' ).textContent = error.message;
			$( 'problem' ).hidden = false;
		}
		if ( mine === round ) {
			$( 'refresh' ).disabled = false;
			$( 'checked' ).textContent = `Last checked ${ new Date().toLocaleTimeString( undefined, { timeStyle: 'medium' } ) }`;
		}
	}

	function showSetup( { setup, installed } ) {
		$( 'not-installed' ).hidden = installed;
		if ( $( 'setup' ).childElementCount ) {
			return;
		}
		$( 'setup' ).replaceChildren( ...setup.map( ( { app, how, text } ) => {
			const code = el( 'pre', { textContent: text, tabIndex: 0 } );
			const copy = button( 'Copy', async () => {
				await navigator.clipboard.writeText( text ).then( () => ( copy.textContent = 'Copied' ), () => {
					window.getSelection().selectAllChildren( code );
					copy.textContent = 'Selected: press Cmd+C';
				} );
				setTimeout( () => ( copy.textContent = 'Copy' ), 3000 );
			}, { className: '' } );
			return el( 'details', {}, el( 'summary', { textContent: app } ), el( 'p', { textContent: how } ), code, copy );
		} ) );
	}

	/* Add, rename, remove */
	let current;
	function ask( what, site ) {
		current = site;
		const dialog = $( `${ what }-dialog` );
		dialog.querySelector( 'form' ).reset();
		dialog.querySelector( '[role=alert]' ).hidden = true;
		if ( 'rename' === what ) {
			dialog.querySelector( 'input' ).value = site.name;
		}
		if ( 'remove' === what ) {
			$( 'remove-title' ).textContent = `Remove ${ site.name }?`;
			$( 'remove-link' ).hidden = ! site.settings;
			$( 'remove-link' ).href = site.settings;
		}
		dialog.showModal();
	}
	function send( form, what, done ) {
		const submit = form.querySelector( '.main' );
		const alert = form.querySelector( '[role=alert]' );
		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			submit.disabled = true;
			alert.hidden = true;
			try {
				await api( what, { id: current?.id, ...Object.fromEntries( new FormData( form ) ) } );
				done();
				refresh();
			} catch ( error ) {
				alert.textContent = error.message;
				alert.hidden = false;
			}
			submit.disabled = false;
		} );
	}
	send( $( 'first-site' ), 'add', () => $( 'first-site' ).reset() );
	for ( const what of [ 'add', 'rename', 'remove' ] ) {
		const dialog = $( `${ what }-dialog` );
		dialog.querySelector( '[value=cancel]' ).addEventListener( 'click', () => dialog.close() );
		// The code holds a login, so it does not stay on the page.
		dialog.addEventListener( 'close', () => dialog.querySelector( 'form' ).reset() );
		send( dialog.querySelector( 'form' ), what, () => dialog.close() );
	}

	$( 'add' ).addEventListener( 'click', () => ask( 'add' ) );
	$( 'refresh' ).addEventListener( 'click', refresh );
	$( 'filter' ).addEventListener( 'change', showChanges );
	refresh();
} )();
