/**
 * Reads an image from this Mac for add-media. Anything that is not an image stops here and is never sent.
 */
import { open, stat } from 'node:fs/promises';
import { homedir } from 'node:os';
import { basename, isAbsolute } from 'node:path';

const MOST = 50 * 1024 * 1024;

/** What the contents say it is, whatever the name says. */
function isImage( bytes ) {
	const at = ( from, to ) => bytes.toString( 'latin1', from, to );
	return at( 0, 3 ) === '\xff\xd8\xff' ||
		at( 0, 8 ) === '\x89PNG\r\n\x1a\n' ||
		[ 'GIF87a', 'GIF89a' ].includes( at( 0, 6 ) ) ||
		( 'RIFF' === at( 0, 4 ) && 'WEBP' === at( 8, 12 ) ) ||
		( 'ftyp' === at( 4, 8 ) && [ 'avif', 'avis' ].includes( at( 8, 12 ) ) ) ||
		isSvg( bytes );
}

/** The whole file is one drawing: only the usual opening lines come before it, and nothing after. */
function isSvg( bytes ) {
	const text = bytes.toString( 'utf8' ).trim();
	return /^(\s|<\?xml[^>]*\?>|<!--(?:(?!-->)[^])*-->|<!DOCTYPE\s+svg[^>[]*(\[[^\]]*\]\s*)?>)*<svg[\s>]/i.test( text ) && /<\/svg>\s*(<!--(?:(?!-->)[^])*-->\s*)*$/i.test( text );
}

/**
 * @return {Promise<{name: string, data: string}>} The name without its folder, and the contents as base64.
 */
export async function readImage( path ) {
	const full = String( path ).replace( /^~(?=\/)/, homedir() );
	if ( ! isAbsolute( full ) ) {
		throw new Error( 'Give the full path of the file, such as /Users/name/Desktop/photo.jpg. Nothing was sent.' );
	}
	let file, about;
	try {
		// Looked at before opening, because opening a pipe would wait forever.
		about = await stat( full );
		file = about.isFile() ? await open( full, 'r' ) : null;
	} catch ( error ) {
		throw new Error( `${ 'ENOENT' === error.code ? 'There is no such file' : 'The file could not be opened. macOS may be keeping the AI app out of that folder' }: ${ full }. Nothing was sent.` );
	}
	if ( ! file ) {
		throw new Error( 'That is not a file. Nothing was sent.' );
	}
	try {
		if ( about.size > MOST ) {
			throw new Error( 'The image is larger than 50 MB. Make it smaller first. Nothing was sent.' );
		}
		const bytes = await file.readFile();
		if ( ! isImage( bytes ) ) {
			throw new Error( 'That is not a JPG, PNG, GIF, WebP, AVIF or SVG image. Nothing was sent.' );
		}
		return { name: basename( full ), data: bytes.toString( 'base64' ) };
	} finally {
		await file.close();
	}
}
