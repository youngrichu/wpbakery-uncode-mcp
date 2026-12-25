<?php
require __DIR__ . '/bootstrap.php';

$S     = 'WPBakery_Uncode_MCP_Sign_In';
$A     = 'WPBakery_Uncode_MCP_Sign_In_Apps';
$links = get_option( 'permalink_structure' );
$was   = get_option( $S::OPTION );
$db    = $GLOBALS['wpdb'];
$back  = 'https://app.test/cb?x=1';
$app   = array( 'id' => 'https://app.test/about', 'name' => 'Test app' );
$proof = 'abcdefghijklmnopqrstuvwxyz0123456789-._~ABCDEFGHIJ';
$check = $S::encode( hash( 'sha256', $proof, true ) );
$age   = static fn( string $column, int $seconds ) => $db->query( "UPDATE {$S::table()} SET $column = $column - $seconds" );
$user  = static fn( string $role ) => wp_insert_user( array( 'user_login' => 'zs' . wp_rand(), 'user_pass' => 'first-password', 'role' => $role ) );

// The switch.
update_option( 'permalink_structure', '' );
mcp_check( 'needs normal page addresses', mcp_is_error( $S::turn_on(), 'sign_in_unavailable' ) );
update_option( 'permalink_structure', '/%postname%/' );
delete_option( $S::OPTION );
mcp_check( 'off: nothing is listed or ended', array() === $S::all() && 0 === $S::end_all() );
mcp_check( 'can be switched on, twice', true === $S::turn_on() && true === $S::turn_on() && $S::is_on() );
$S::end_all();

$editor = $user( 'editor' );
$allow  = static fn( ?int $who = null ) => $S::allow( $who ?? $editor, $app, $back, $check );
$start  = static fn( ?int $who = null ) => $S::trade( $allow( $who ), $app['id'], $back, $proof );

// Codes.
$code = $allow();
mcp_check( 'an untraded code is not a connection', array() === $S::all() );
$t = $S::trade( $code, $app['id'], $back, $proof );
mcp_check( 'a code gives tokens', is_array( $t ) && 3600 === $t['expires_in'] && array( 'user_id' => $editor, 'name' => 'Test app' ) === $S::person( $t['access'] ), $t );
$stored = (string) wp_json_encode( $db->get_results( "SELECT * FROM {$S::table()}", ARRAY_A ) );
mcp_check( 'only hashes are stored', ! str_contains( $stored, $code ) && ! str_contains( $stored, substr( $t['access'], 7 ) ) && ! str_contains( $stored, substr( $t['refresh'], -43 ) ) && ! str_contains( $stored, explode( '.', $t['refresh'] )[3] ) );
mcp_check( 'using a code twice ends the sign-in', mcp_is_error( $S::trade( $code, $app['id'], $back, $proof ), 'invalid_grant' ) && null === $S::person( $t['access'] ) );
foreach ( array(
	'another app'            => array( 'https://evil.test/a', $back, $proof ),
	'another return address' => array( $app['id'], $back . '2', $proof ),
	'a wrong proof'          => array( $app['id'], $back, strrev( $proof ) ),
	'no proof'               => array( $app['id'], $back, '' ),
) as $what => $args ) {
	$code = $allow();
	mcp_check( "refused: $what", mcp_is_error( $S::trade( $code, ...$args ), 'invalid_grant' ) );
	mcp_check( "and the code is spent: $what", mcp_is_error( $S::trade( $code, $app['id'], $back, $proof ), 'invalid_grant' ) );
}
$code = $allow();
$age( 'created', 61 );
mcp_check( 'a code lasts 60 seconds', mcp_is_error( $S::trade( $code, $app['id'], $back, $proof ), 'invalid_grant' ) );
mcp_check( 'no code, no tokens', mcp_is_error( $S::trade( '', $app['id'], $back, $proof ), 'invalid_grant' ) );

// Renewal.
$t = $start();
$n = $S::renew( $t['refresh'], $app['id'] );
mcp_check( 'renewal gives new tokens', is_array( $n ) && $n['access'] !== $t['access'] && $n['refresh'] !== $t['refresh'] && null === $S::person( $t['access'] ) && null !== $S::person( $n['access'] ) );
$again = $S::renew( $t['refresh'], $app['id'] );
mcp_check( 'asking twice gives the same tokens', $again['access'] === $n['access'] && $again['refresh'] === $n['refresh'], $again );
mcp_check( 'another app cannot renew', mcp_is_error( $S::renew( $n['refresh'], 'https://evil.test/a' ), 'invalid_grant' ) && null !== $S::person( $n['access'] ) );
mcp_check( 'a changed token does nothing', mcp_is_error( $S::renew( substr( $n['refresh'], 0, -1 ) . ( str_ends_with( $n['refresh'], 'A' ) ? 'Q' : 'A' ), $app['id'] ), 'invalid_grant' ) && null !== $S::person( $n['access'] ) );
$age( 'access_expires', 61 );
mcp_check( 'the old one, a minute later, ends the sign-in', mcp_is_error( $S::renew( $t['refresh'], $app['id'] ), 'invalid_grant' ) && null === $S::person( $n['access'] ) && array() === $S::all() );
$a = $start();
$b = $S::renew( $a['refresh'], $app['id'] );
$c = $S::renew( $b['refresh'], $app['id'] );
mcp_check( 'one from two renewals ago ends it at once', mcp_is_error( $S::renew( $a['refresh'], $app['id'] ), 'invalid_grant' ) && null === $S::person( $c['access'] ) );

// Time.
$t = $start();
$age( 'access_expires', 3601 );
mcp_check( 'a working token lasts an hour, then renews', null === $S::person( $t['access'] ) && is_array( $t = $S::renew( $t['refresh'], $app['id'] ) ) );
$age( 'last_used', 90 * DAY_IN_SECONDS + 5 );
mcp_check( 'unused for 90 days: over', null === $S::person( $t['access'] ) && mcp_is_error( $S::renew( $t['refresh'], $app['id'] ), 'invalid_grant' ) && array() === $S::all() );
$t = $start();
$age( 'last_used', 80 * DAY_IN_SECONDS );
$S::person( $t['access'] );
mcp_check( 'using it starts the 90 days again', time() - $S::all()[0]['last_used'] < 5 );
$S::end_all();

// People.
$t = $start();
get_user_by( 'id', $editor )->set_role( 'subscriber' );
mcp_check( 'losing the role stops it at once', null === $S::person( $t['access'] ) && mcp_is_error( $S::renew( $t['refresh'], $app['id'] ), 'invalid_grant' ) );
get_user_by( 'id', $editor )->set_role( 'editor' );
$S::end_all();
mcp_check( 'a subscriber gets nothing', mcp_is_error( $start( $sub = $user( 'subscriber' ) ), 'invalid_grant' ) );
$t = $start();
wp_set_password( 'first-password', $editor );
mcp_check( 'the same password in a new format keeps it', null !== $S::person( $t['access'] ) );
wp_update_user( array( 'ID' => $editor, 'first_name' => 'Zed' ) );
mcp_check( 'a profile edit keeps it', null !== $S::person( $t['access'] ) );
wp_update_user( array( 'ID' => $editor, 'user_pass' => 'second-password' ) );
mcp_check( 'a new password ends it', null === $S::person( $t['access'] ) );
$t = $start();
wp_set_password( 'third-password', $editor );
mcp_check( 'also when reset', null === $S::person( $t['access'] ) );
$other = $user( 'editor' );
$t     = $start( $other );
$mine  = $start();
$uuid  = array_column( $S::all(), 'uuid', 'user_id' );
mcp_check( 'ending needs the right person', false === $S::end( $editor, $uuid[ $other ] ) && null !== $S::person( $t['access'] ) );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $other );
mcp_check( 'a deleted account ends its own only', null === $S::person( $t['access'] ) && null !== $S::person( $mine['access'] ) );
$S::give_back( $mine['access'], 'https://evil.test/a' );
mcp_check( 'another app cannot sign it out', null !== $S::person( $mine['access'] ) );
$S::give_back( $mine['refresh'], $app['id'] );
mcp_check( 'the app can sign out', null === $S::person( $mine['access'] ) );
$t = $start();
mcp_check( 'switching off ends all', 1 === $S::turn_off() && ! $S::is_on() );
$S::turn_on();
mcp_check( 'and on again does not bring them back', null === $S::person( $t['access'] ) );

// Apps, old way.
$made = $A::register( array( 'client_name' => " My\u{202E}  <b>app</b> ", 'redirect_uris' => array( $back, 'http://localhost/cb' ), 'scope' => 'x' ) );
$app2 = is_wp_error( $made ) ? $made : $A::find( $made['client_id'] );
mcp_check( 'an app can introduce itself, unverified', ! is_wp_error( $app2 ) && 'My <b>app</b>' === $app2['name'] && '' === $app2['owner'] && 'none' === $made['token_endpoint_auth_method'], $made );
mcp_check( 'a changed id is refused', mcp_is_error( $A::find( substr( $made['client_id'], 0, -1 ) . ( str_ends_with( $made['client_id'], 'A' ) ? 'B' : 'A' ) ), 'unknown_app' ) );
foreach ( array( 'http://app.test/cb', 'javascript:alert(1)', 'https://u:p@app.test/', 'https://app.test/#x', "https://app.test/\r\nX: y", 'data:text/html,x', 'https:///x', '//app.test/', 'http://localhost.evil.test/', 7 ) as $bad ) {
	mcp_check( 'no return to ' . wp_json_encode( $bad ), mcp_is_error( $A::register( array( 'redirect_uris' => array( $back, $bad ) ) ), 'invalid_redirect_uri' ) );
}
mcp_check( 'nothing at all is refused', mcp_is_error( $A::register( null ), 'invalid_redirect_uri' ) && mcp_is_error( $A::register( array( 'redirect_uris' => array() ) ), 'invalid_redirect_uri' ) );
foreach ( array( $back => true, $back . '&y=1' => false, 'https://app.test/cb' => false, 'https://app.test.evil.test/cb?x=1' => false, 'http://localhost:5123/cb' => true, 'http://127.0.0.1:5123/cb' => false, 'http://localhost:5123/cb/..' => false, 'http://localhost:5123@evil.test/cb' => false, 'https://localhost:5123/cb' => false ) as $url => $yes ) {
	mcp_check( ( $yes ? 'may' : 'may not' ) . " return to $url", $yes === $A::may_return( $app2, $url ) );
}

// Apps, new way. Answers are made up here, so nothing leaves this site.
$id    = 'https://example.com/oauth/app.json';
$reply = array( 'client_id' => $id, 'client_name' => 'Claude', 'redirect_uris' => array( $back ) );
$calls = array();
$fake  = static function ( $x, $args, $url ) use ( &$reply, &$calls ) {
	$calls[] = array( $url, $args );
	return is_array( $reply ) && isset( $reply['response'] ) ? $reply : array( 'response' => array( 'code' => 200 ), 'body' => is_string( $reply ) ? $reply : wp_json_encode( $reply ), 'headers' => array(), 'cookies' => array() );
};
add_filter( 'pre_http_request', $fake, 10, 3 );
$fresh = static function () use ( $A, $id ) {
	delete_transient( 'wumcp_app_' . hash( 'sha256', $id ) );
	return $A::find( $id );
};
$got = $fresh();
if ( mcp_is_error( $got, 'app_not_checked' ) && ! $calls ) {
	echo "PASS (skipped: no DNS here, so app addresses cannot be tested)\n";
} else {
	mcp_check( 'an app is known by its address', 'Claude' === $got['name'] && 'example.com' === $got['owner'] && 0 === $calls[0][1]['redirection'] && true === $calls[0][1]['reject_unsafe_urls'], $got );
	$A::find( $id );
	mcp_check( 'and asked for once a day', 1 === count( $calls ) );
	$good = $reply;
	foreach ( array(
		'for another id' => array( 'client_id' => $id . 'x' ) + $good,
		'without return addresses' => array( 'redirect_uris' => array() ) + $good,
		'that is not JSON' => '<html>',
		'that is too long' => wp_json_encode( $good + array( 'z' => str_repeat( 'x', 21000 ) ) ),
		'that redirects' => array( 'response' => array( 'code' => 302 ), 'body' => wp_json_encode( $good ), 'headers' => array( 'location' => $id ), 'cookies' => array() ),
	) as $what => $reply ) {
		mcp_check( "no description $what", mcp_is_error( $fresh(), 'app_not_checked' ) );
	}
}
$calls = array();
foreach ( array( 'http://example.com/a', 'https://example.com', 'https://example.com:8443/a', 'https://localhost/a', 'https://127.0.0.1/a', 'https://10.0.0.5/a', 'https://169.254.169.254/latest/meta-data', 'https://u@example.com/a', '', 'x', 'wumcp.a.b' ) as $bad ) {
	mcp_check( 'never asks ' . wp_json_encode( $bad ), is_wp_error( $A::find( $bad ) ) && ! $calls );
}
remove_filter( 'pre_http_request', $fake, 10 );
delete_transient( 'wumcp_app_' . hash( 'sha256', $id ) );

$S::end_all();
wp_delete_user( $editor );
wp_delete_user( $sub );
update_option( 'permalink_structure', $links );
false === $was ? $S::turn_off() : null;
mcp_finish( 'sign-in-test' );
