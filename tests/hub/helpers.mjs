// Each test file gets its own empty data folder, and with it its own keychain entries.
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after } from 'node:test';
import '../../assets/client-setup.js';

export const dir = mkdtempSync( join( tmpdir(), 'wp-hub-test-' ) );
process.env.WP_HUB_DIR = dir;
export const store = await import( '../../hub/store.mjs' );

export const basic = ( text ) => 'Basic ' + Buffer.from( text ).toString( 'base64' );
export const code = ( site ) => globalThis.wumcpSetup.build( 'hub', { settings: '', ...site } ).text;
export const endpoint = ( origin ) => `${ origin }/index.php?rest_route=/mcp/wpbakery-uncode-mcp-server`;

after( async () => {
	for ( const site of store.listSites() ) {
		await store.removeSite( site.id );
	}
	rmSync( dir, { recursive: true, force: true } );
} );
