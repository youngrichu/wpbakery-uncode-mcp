<?php
require __DIR__ . '/bootstrap.php';

$S     = 'WPBakery_Uncode_MCP_Sign_In';
$W     = 'WPBakery_Uncode_MCP_Sign_In_Web';
$C     = 'WPBakery_Uncode_MCP_Connections';
$links = get_option( 'permalink_structure' );
$was   = get_option( $S::OPTION );
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
$S::turn_on();
$S::end_all();
$home  = static fn(): string => untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
$ask   = static fn( string $method, string $path, array $in = array(), string $raw = '' ) => $W::answer( $method, $path, 'GET' === $method ? $in : array(), 'POST' === $method ? $in : array(), $raw );
$json  = static fn( ?array $r ) => json_decode( $r['body'] ?? '', true );
$sent  = static function ( array $r ): array {
	parse_str( (string) wp_parse_url( $r['headers']['Location'] ?? '', PHP_URL_QUERY ), $values );
	return $values;
};

// Discovery, at the root and in a subfolder.
$end = $W::endpoint();
foreach ( array( '', '/shop' ) as $folder ) {
	$move = static fn( $url ) => 'http://site.test' . $folder;
	add_filter( 'option_home', $move, 99 );
	$here = $W::endpoint();
	$r    = $json( $ask( 'GET', "$folder/.well-known/oauth-protected-resource" ) );
	mcp_check( "says who it is '$folder'", $here === $r['resource'] && str_starts_with( $here, "http://site.test$folder/" ) && array( "http://site.test$folder" ) === $r['authorization_servers'], $r );
	mcp_check( "also at the long address '$folder'", $r === $json( $ask( 'GET', '/.well-known/oauth-protected-resource' . wp_parse_url( $here, PHP_URL_PATH ) ) ) );
	foreach ( array( "$folder/.well-known/oauth-authorization-server", "$folder/.well-known/openid-configuration", "/.well-known/oauth-authorization-server$folder" ) as $path ) {
		$r = $json( $ask( 'GET', $path ) );
		mcp_check( "the door at $path", "http://site.test$folder" === $r['issuer'] && array( 'S256' ) === $r['code_challenge_methods_supported'] && true === $r['client_id_metadata_document_supported'] && array( 'none' ) === $r['token_endpoint_auth_methods_supported'] && "http://site.test$folder/wumcp-sign-in/token" === $r['token_endpoint'], $r );
	}
	remove_filter( 'option_home', $move, 99 );
}
mcp_check( 'other addresses are left to WordPress', null === $ask( 'GET', '/.well-known/security.txt' ) && null === $ask( 'GET', '/about-wumcp-sign-in' ) && null === $ask( 'GET', $home() . '/wumcp-sign-in/other' ) );

// The app introduces itself.
$page  = $home() . '/wumcp-sign-in';
$back  = 'https://app.test/cb';
$proof = str_repeat( 'proof-1234', 5 );
$r     = $ask( 'POST', "$page/register", array(), (string) wp_json_encode( array( 'client_name' => 'Zed <i>app</i>', 'redirect_uris' => array( $back, 'http://localhost/cb' ) ) ) );
$app   = $json( $r )['client_id'] ?? '';
mcp_check( 'registers', 201 === $r['status'] && '' !== $app && 'no-store' === $r['headers']['Cache-Control'], $r );
mcp_check( 'or says what is wrong', 400 === $ask( 'POST', "$page/register", array(), 'nonsense' )['status'] );
$want = array( 'response_type' => 'code', 'client_id' => $app, 'redirect_uri' => $back, 'code_challenge' => $S::encode( hash( 'sha256', $proof, true ) ), 'code_challenge_method' => 'S256', 'state' => 'a b&c', 'resource' => $end );

// Who sees what.
wp_set_current_user( 0 );
$r = $ask( 'GET', $page, $want );
mcp_check( 'first log in, then come back', 303 === $r['status'] && str_starts_with( $r['headers']['Location'], wp_login_url() ) && str_contains( $sent( $r )['redirect_to'], 'state=a%20b%26c' ), $r );
$editor = wp_insert_user( array( 'user_login' => 'zw' . wp_rand(), 'user_pass' => 'x', 'display_name' => 'Sara "S"', 'role' => 'editor' ) );
$sub    = wp_insert_user( array( 'user_login' => 'zw' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
$r = $ask( 'GET', $page, $want );
mcp_check( 'someone who cannot edit gets no button', 400 === $r['status'] && ! str_contains( $r['body'], '<button' ) && str_contains( $r['body'], 'cannot edit pages' ) );
wp_set_current_user( $editor );
$r = $ask( 'GET', $page, $want );
mcp_check( 'the page names app, person and place', str_contains( $r['body'], 'Zed &lt;i&gt;app&lt;/i&gt;' ) && str_contains( $r['body'], 'Sara &quot;S&quot; (Editor)' ) && str_contains( $r['body'], '<strong>app.test</strong>' ) && str_contains( $r['body'], 'could not be verified' ), $r['body'] );
mcp_check( 'and what an editor can do', str_contains( $r['body'], 'edit and publish pages' ) && ! str_contains( $r['body'], 'theme settings' ) );
mcp_check( 'it cannot be framed or cached', 'DENY' === $r['headers']['X-Frame-Options'] && str_contains( $r['headers']['Content-Security-Policy'], "frame-ancestors 'none'" ) && 'no-store' === $r['headers']['Cache-Control'] );
mcp_check( 'an app on this computer is named so', str_contains( $ask( 'GET', $page, array( 'redirect_uri' => 'http://localhost:9999/cb' ) + $want )['body'], 'an app on this computer' ) );
wp_set_current_user( 1 );
mcp_check( 'an admin sees more', str_contains( $ask( 'GET', $page, $want )['body'], 'theme settings and menus' ) );
wp_set_current_user( $editor );

// Never sent to an address that is not the app's.
foreach ( array( 'https://app.test/cb2', 'https://app.test.evil.test/cb', 'https://evil.test/', '', 'javascript:alert(1)' ) as $bad ) {
	$r = $ask( 'GET', $page, array( 'redirect_uri' => $bad ) + $want );
	mcp_check( 'stays here, not ' . wp_json_encode( $bad ), 400 === $r['status'] && ! isset( $r['headers']['Location'] ) );
}
mcp_check( 'nor for an unknown app', 400 === $ask( 'GET', $page, array( 'client_id' => 'wumcp.x.y' ) + $want )['status'] );
foreach ( array( 'code_challenge_method' => array( 'plain', 'invalid_request' ), 'code_challenge' => array( 'short', 'invalid_request' ), 'response_type' => array( 'token', 'unsupported_response_type' ), 'resource' => array( 'https://other.test/mcp', 'invalid_target' ) ) as $key => $case ) {
	$r = $sent( $ask( 'GET', $page, array( $key => $case[0] ) + $want ) );
	mcp_check( "tells the app about $key", $case[1] === ( $r['error'] ?? '' ) && 'a b&c' === $r['state'] && home_url() === $r['iss'], $r );
}
$less = $want;
unset( $less['code_challenge'], $less['code_challenge_method'] );
mcp_check( 'PKCE is required', 'invalid_request' === ( $sent( $ask( 'GET', $page, $less ) )['error'] ?? '' ) );

// Allow and Cancel.
$form = static function () use ( $ask, $page, $want ): array {
	preg_match_all( '/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $ask( 'GET', $page, $want )['body'], $found );
	return array_combine( $found[1], array_map( static fn( $value ) => html_entity_decode( $value, ENT_QUOTES ), $found[2] ) );
};
$fields = $form();
$count  = static fn() => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$S::table()}" );
$before = $count();
mcp_check( 'no click from elsewhere', ! isset( $ask( 'POST', $page, array( 'answer' => 'allow', '_wpnonce' => 'x' ) + $fields )['headers']['Location'] ) );
mcp_check( 'nor for a changed address', ! isset( $ask( 'POST', $page, array( 'answer' => 'allow', 'redirect_uri' => 'http://localhost:1/cb' ) + $fields )['headers']['Location'] ) );
$r = $ask( 'POST', $page, array( 'answer' => 'cancel' ) + $fields );
mcp_check( 'cancel goes back with nothing', 'access_denied' === $sent( $r )['error'] && str_starts_with( $r['headers']['Location'], "$back?" ) && $before === $count(), $r );
$r    = $ask( 'POST', $page, array( 'answer' => 'allow' ) + $fields );
$code = $sent( $r )['code'] ?? '';
mcp_check( 'allow goes back with a code', '' !== $code && 'a b&c' === $sent( $r )['state'] && home_url() === $sent( $r )['iss'], $r );

// Tokens.
$trade = array( 'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $app, 'redirect_uri' => $back, 'code_verifier' => $proof, 'resource' => $end );
mcp_check( 'not for another site', 'invalid_target' === $json( $ask( 'POST', "$page/token", array( 'resource' => 'https://other.test/' ) + $trade ) )['error'] );
mcp_check( 'only by POST', 405 === $ask( 'GET', "$page/token", $trade )['status'] );
$t = $json( $ask( 'POST', "$page/token", $trade ) );
mcp_check( 'tokens', 'Bearer' === ( $t['token_type'] ?? '' ) && 3600 === $t['expires_in'] && ! empty( $t['refresh_token'] ), $t );
mcp_check( 'a spent code', 'invalid_grant' === $json( $ask( 'POST', "$page/token", array( 'code' => 'zzz' ) + $trade ) )['error'] );
$t = $json( $ask( 'POST', "$page/token", array( 'grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $app ) ) );
mcp_check( 'renewed', ! empty( $t['access_token'] ), $t );
mcp_check( 'nothing else is on offer', 'unsupported_grant_type' === $json( $ask( 'POST', "$page/token", array( 'grant_type' => 'password' ) ) )['error'] );

// Where a token works.
$arrive = static function ( string $header, ?string $route ) use ( $W ) {
	$_SERVER['HTTP_AUTHORIZATION'] = $header;
	defined( 'REST_REQUEST' ) || define( 'REST_REQUEST', true );
	$GLOBALS['wp']->query_vars = null === $route ? array() : array( 'rest_route' => $route );
	return $W::let_in( false );
};
mcp_check( 'in at the plugin address', $editor === $arrive( 'Bearer ' . $t['access_token'], $C::ROUTE ) );
foreach ( array( '/wp/v2/users/me', '/batch/v1', $C::ROUTE . '/x', null ) as $route ) {
	mcp_check( 'nowhere else: ' . ( $route ?? 'no route' ), false === $arrive( 'Bearer ' . $t['access_token'], $route ) );
}
mcp_check( 'only a working token', false === $arrive( 'Bearer ' . $t['refresh_token'], $C::ROUTE ) && false === $arrive( 'Bearer nope', $C::ROUTE ) && false === $arrive( 'Basic ' . $t['access_token'], $C::ROUTE ) );
mcp_check( 'someone already logged in stays that person', 1 === $W::let_in( 1 ) );
$arrive( 'Bearer ' . $t['access_token'], $C::ROUTE );
wp_set_current_user( $editor );
WPBakery_Uncode_MCP_Change_Log::run( 'x', static function () { WPBakery_Uncode_MCP_Change_Log::note_menu( 'Zmenu', 'z', 'live' ); }, array() );
mcp_check( 'the change log names the app', 'Zed <i>app</i>' === WPBakery_Uncode_MCP_Change_Log::entries( array( 'limit' => 1 ) )[0]['connection'] );

// The pointer.
wp_set_current_user( 0 );
$knock = static function ( string $route, string $header = '' ): string {
	$_SERVER['HTTP_AUTHORIZATION'] = $header;
	$request = new WP_REST_Request( 'POST', $route );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body( '{"jsonrpc":"2.0","id":1,"method":"ping"}' );
	$response = rest_do_request( $request );
	$response = apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), rest_get_server(), $request );
	return $response->get_status() . ' ' . ( $response->get_headers()['WWW-Authenticate'] ?? '' );
};
mcp_check( 'the closed door points to sign-in', str_starts_with( $r = $knock( $C::ROUTE ), '401 Bearer resource_metadata="' . home_url( '/.well-known/oauth-protected-resource' ) . '"' ), $r );
mcp_check( 'and says when a token is bad', str_contains( $knock( $C::ROUTE, 'Bearer nope' ), 'error="invalid_token"' ) );
mcp_check( 'other doors do not', ! str_contains( $r = $knock( '/wp/v2/users/me' ), 'Bearer' ), $r );

// The list.
wp_set_current_user( $editor );
$list = $C::all();
mcp_check( 'people see their own', 1 === count( $list ) && 'sign_in' === $list[0]['kind'] && $editor === $list[0]['user_id'], $list );
wp_set_current_user( $sub );
mcp_check( 'not those of others, and cannot end them', array() === $C::all() && is_wp_error( $C::disconnect( $editor, $list[0]['uuid'] ) ) && 1 === count( $S::all() ) );
wp_set_current_user( $editor );
mcp_check( 'people can end their own', true === $C::disconnect( $editor, $list[0]['uuid'] ) && array() === $S::all() );
wp_set_current_user( 1 );
$fresh = $S::trade( $S::allow( $editor, array( 'id' => 'a', 'name' => 'A' ), $back, $want['code_challenge'] ), 'a', $back, $proof );
mcp_check( 'an admin can end anyone\'s', true === $C::disconnect( $editor, $S::all()[0]['uuid'] ) && null === $S::person( $fresh['access'] ) );
$S::trade( $S::allow( $editor, array( 'id' => 'a', 'name' => 'A' ), $back, $want['code_challenge'] ), 'a', $back, $proof );
$C::remove_all();
mcp_check( 'deactivating ends them', array() === $S::all() );

$S::turn_off();
wp_set_current_user( 0 );
mcp_check( 'off: no pointer', '401 ' === $knock( $C::ROUTE ) );
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );
wp_delete_user( $sub );
unset( $_SERVER['HTTP_AUTHORIZATION'] );
$GLOBALS['wp_rewrite']->set_permalink_structure( (string) $links );
false === $was ? null : $S::turn_on();
mcp_finish( 'sign-in-web-test' );
