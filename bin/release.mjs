#!/usr/bin/env node
// Puts the version on main out as a GitHub release, which sites then offer as an update.
// Usage: node bin/release.mjs          check everything and build the files, publish nothing
//        node bin/release.mjs publish  the same, then publish
import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const SLUG = 'wpbakery-uncode-mcp';
const REPO = `youngrichu/${ SLUG }`;
process.chdir( join( import.meta.dirname, '..' ) );
const run = ( command, ...args ) => execFileSync( command, args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] } ).trim();
const stop = ( message ) => {
	console.error( message );
	process.exit( 1 );
};

const main = readFileSync( `${ SLUG }.php`, 'utf8' );
const header = ( name ) => main.match( new RegExp( `^ \\* ${ name }: *(\\S+)`, 'm' ) )?.[ 1 ] ?? stop( `No "${ name }" in ${ SLUG }.php.` );
const version = header( 'Version' );
const tag = `v${ version }`;
const notes = readFileSync( 'CHANGELOG.md', 'utf8' ).split( /^## /m ).find( ( part ) => part.startsWith( `${ version }\n` ) )?.slice( version.length ).trim();
if ( ! notes ) {
	stop( `CHANGELOG.md has nothing about ${ version }.` );
}

const publish = 'publish' === process.argv[ 2 ];
if ( publish ) {
	// Sites get what everyone can see on GitHub, and nothing else.
	if ( run( 'git', 'rev-parse', 'HEAD' ) !== run( 'git', 'ls-remote', 'origin', 'refs/heads/main' ).split( '\t' )[ 0 ] ) {
		stop( 'This is not the commit that is on GitHub main. Merge and push first.' );
	}
	if ( run( 'git', 'ls-remote', 'origin', `refs/tags/${ tag }` ) ) {
		stop( `${ version } is already released. Raise the version first.` );
	}
}

const folder = mkdtempSync( join( tmpdir(), 'wumcp-release-' ) );
const zip = join( folder, `${ SLUG }.zip` );
copyFileSync( run( 'sh', 'bin/build-zip.sh', folder ), zip );
const about = join( folder, 'update.json' );
writeFileSync( about, JSON.stringify( { version, requires: header( 'Requires at least' ), requires_php: header( 'Requires PHP' ), tested: header( 'Tested up to' ), notes }, null, 2 ) + '\n' );
const text = join( folder, 'notes.md' );
writeFileSync( text, notes + '\n' );

if ( ! publish ) {
	console.log( `${ version } is ready to release, nothing published. Files: ${ folder }` );
	process.exit();
}
console.log( run( 'gh', 'release', 'create', tag, zip, about, '--repo', REPO, '--target', run( 'git', 'rev-parse', 'HEAD' ), '--title', version, '--notes-file', text ) );
