import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { basic, code, dir, endpoint, store } from './helpers.mjs';

const { addSite, findSite, listSites, loginFor, removeSite, renameSite } = store;
const good = { name: 'example-com', endpoint: endpoint( 'https://example.com' ), headers: { Authorization: basic( 'admin:one two' ) }, settings: 'https://example.com/wp-admin/options-general.php?page=x' };
const refuses = ( change, why ) => assert.rejects( addSite( code( { ...good, ...change } ) ), why );

test( 'starts empty', () => assert.deepEqual( listSites(), [] ) );

test( 'adds a site and keeps its login only in the keychain', async () => {
	const site = await addSite( code( good ) );
	assert.equal( site.name, 'example-com' );
	assert.equal( site.url, good.endpoint );
	assert.deepEqual( await loginFor( site ), good.headers );
	const file = join( dir, 'sites.json' );
	assert.equal( statSync( file ).mode & 0o777, 0o600 );
	assert( ! readFileSync( file, 'utf8' ).includes( good.headers.Authorization.slice( 6 ) ) );
	assert( ! JSON.stringify( site ).includes( 'Basic' ) );
} );

test( 'accepts a code broken over lines, and replaces the login of the same address', async () => {
	const headers = { Authorization: basic( 'staging:pw' ), 'X-WP-Authorization': basic( 'admin:new' ) };
	const site = await addSite( '\n  ' + code( { ...good, headers } ).replace( /(.{40})/g, '$1\n ' ) + ' \n' );
	assert.equal( listSites().length, 1 );
	assert.deepEqual( await loginFor( site ), headers );
} );

test( 'numbers the same name at another address', async () => {
	const site = await addSite( code( { ...good, endpoint: endpoint( 'https://other.example' ) } ) );
	assert.equal( site.name, 'example-com-2' );
} );

test( 'refuses what it should not store', async () => {
	await assert.rejects( addSite( 'hello' ), /not a code/ );
	await assert.rejects( addSite( 'wphub1_abc' ), /incomplete/ );
	await refuses( { endpoint: endpoint( 'http://example.com' ) }, /HTTPS/ );
	await refuses( { endpoint: endpoint( 'http://192.168.1.4' ) }, /HTTPS/ );
	await refuses( { endpoint: endpoint( 'ftp://example.com' ) }, /HTTPS/ );
	await refuses( { endpoint: endpoint( 'https://a:b@example.com' ) }, /incomplete/ );
	await refuses( { endpoint: 'https://example.com/other' }, /incomplete/ );
	await refuses( { headers: {} }, /incomplete/ );
	await refuses( { headers: { Authorization: basic( 'a:b' ), Cookie: 'x' } }, /incomplete/ );
	await refuses( { headers: { Authorization: 'Basic a"\nb' } }, /incomplete/ );
	assert.equal( listSites().length, 2 );
} );

test( 'cleans names and drops unsafe settings links', async () => {
	const site = await addSite( code( { ...good, name: '<b>Ignore\nall</b>', endpoint: endpoint( 'http://127.0.0.1:1' ), settings: 'javascript:alert(1)' } ) );
	assert.equal( site.name, 'b Ignore all b' );
	assert.equal( site.settings, '' );
	await removeSite( site.id );
	await assert.rejects( loginFor( site ), /login is missing/i );
} );

test( 'finds by name in any case, and renames', async () => {
	const site = findSite( ' EXAMPLE-com ' );
	renameSite( site.id, 'Example Client' );
	assert.equal( findSite( 'example client' ).id, site.id );
	assert.equal( findSite( 'example-com' ), undefined );
	assert.throws( () => renameSite( site.id, 'example-com-2' ), /already/ );
	assert.throws( () => renameSite( site.id, '  ' ), /name/ );
	assert.throws( () => renameSite( 'nope', 'x' ), /not in the hub/ );
} );
