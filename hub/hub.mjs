#!/usr/bin/env node
/**
 * WP Hub. AI apps start it without a command; people use `install` and `page`.
 */
import { copyFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { DIR } from './store.mjs';

const FILES = [ 'hub.mjs', 'store.mjs', 'remote.mjs', 'image.mjs', 'mcp.mjs', 'page.mjs', 'page.html', 'page.js', 'tools.json' ];
const [ , , command ] = process.argv;

if ( 'install' === command ) {
	mkdirSync( DIR, { recursive: true, mode: 0o700 } );
	for ( const file of FILES ) {
		const from = fileURLToPath( new URL( file, import.meta.url ) );
		if ( from !== join( DIR, file ) ) {
			copyFileSync( from, join( DIR, file ) );
		}
	}
	console.log( `Installed in ${ DIR }\nIf an AI app is already using WP Hub, restart that app to get this version.` );
}
if ( 'install' === command || 'page' === command ) {
	const { open } = await import( './page.mjs' );
	await open();
} else if ( ! command && ! process.stdin.isTTY ) {
	const { serve } = await import( './mcp.mjs' );
	await serve();
	process.exit( 0 );
} else {
	console.log( 'WP Hub\n\n  node hub.mjs install   Install or update, then open the page\n  node hub.mjs page      Open the page' );
}
