import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, truncateSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { dir } from './helpers.mjs';
import { readImage } from '../../hub/image.mjs';

const put = ( name, content ) => {
	writeFileSync( join( dir, name ), content );
	return join( dir, name );
};
const latin = ( text ) => Buffer.from( text, 'latin1' );
const svg = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>';

test( 'accepts each kind of image by its contents', async () => {
	const kinds = {
		'a.jpg': latin( '\xff\xd8\xff\xe0rest' ), 'a.png': latin( '\x89PNG\r\n\x1a\nrest' ), 'a.gif': latin( 'GIF89arest' ),
		'a.webp': latin( 'RIFF\0\0\0\0WEBPrest' ), 'a.avif': latin( '\0\0\0\x20ftypavifrest' ), 'a.svg': svg,
		'b.svg': `\ufeff<?xml version="1.0"?>\n<!-- Illustrator -->\n<!DOCTYPE svg PUBLIC "x" "y">\n${ svg }\n`, 'wrong-ending.txt': latin( 'GIF89arest' ),
	};
	for ( const [ name, content ] of Object.entries( kinds ) ) {
		const image = await readImage( put( name, content ) );
		assert.equal( image.name, name );
		assert( Buffer.from( image.data, 'base64' ).equals( Buffer.from( content ) ), name );
	}
} );

test( 'refuses anything else, and says nothing was sent', async () => {
	mkdirSync( join( dir, 'folder.png' ) );
	const big = put( 'big.png', latin( '\x89PNG\r\n\x1a\n' ) );
	truncateSync( big, 51 * 1024 * 1024 );
	const bad = [
		put( 'key.png', '-----BEGIN PRIVATE KEY-----' ), put( 'empty.png', '' ), put( 'page.svg', `<html>${ svg }</html>` ),
		put( 'notes.svg', `secret\n${ svg }` ), put( 'after.svg', `${ svg }\nsecret` ),
		join( dir, 'folder.png' ), join( dir, 'missing.png' ), big, 'photo.png', '../photo.png', '',
	];
	for ( const path of bad ) {
		await assert.rejects( readImage( path ), /Nothing was sent/, path );
	}
} );

test( 'does not wait for a pipe', { timeout: 5000 }, async () => {
	const pipe = join( dir, 'pipe.png' );
	execFileSync( 'mkfifo', [ pipe ] );
	await assert.rejects( readImage( pipe ), /Nothing was sent/ );
} );
