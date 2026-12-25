<?php
require __DIR__ . '/bootstrap.php';

$C = 'WPBakery_Uncode_MCP_Connections';
$C::remove_all();

// Signs in with a login the way WordPress does for an API request to $route.
$sign_in = static function ( string $login, string $password, ?string $route ) {
	defined( 'REST_REQUEST' ) || define( 'REST_REQUEST', true );
	$GLOBALS['wp']->query_vars = null === $route ? array() : array( 'rest_route' => $route );
	return wp_authenticate_application_password( null, $login, $password );
};

$made = $C::create( 'Claude <b>Code</b>' );
mcp_check( 'create returns a login', is_array( $made ) && 'Claude Code' === $made['name'], $made );
list( $login, $password ) = explode( ':', (string) base64_decode( $made['auth'] ), 2 );
$stored = wp_json_encode( array( get_user_meta( 1 ), $GLOBALS['wpdb']->get_col( "SELECT option_value FROM {$GLOBALS['wpdb']->options}" ) ) );
mcp_check( 'the login is not stored', ! str_contains( $stored, $password ) && ! str_contains( $stored, $made['auth'] ) );

$ok = $sign_in( $login, $password, $C::ROUTE );
mcp_check( 'works on the plugin address', $ok instanceof WP_User && 1 === $ok->ID, $ok );
mcp_check( 'works with a trailing slash', $sign_in( $login, $password, $C::ROUTE . '/' ) instanceof WP_User );
foreach ( array( '/wp/v2/users/me', '/batch/v1', '/mcp/other-server', $C::ROUTE . '/more', '/wp/v2/users' . $C::ROUTE, null ) as $route ) {
	mcp_check( 'refused on ' . ( $route ?? 'no route' ), mcp_is_error( $sign_in( $login, $password, $route ), 'connection_limited' ) );
}

list( $by_hand, $hand_item ) = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'MCP test by hand' ) );
mcp_check( 'a password made by hand works elsewhere', $sign_in( $login, $by_hand, '/wp/v2/users/me' ) instanceof WP_User );

$all = $C::all();
mcp_check( 'the list shows only ours', 1 === count( $all ) && $made['uuid'] === $all[0]['uuid'] && 1 === $all[0]['user_id'] && $all[0]['created'] > 0 && $all[0]['last_used'] > 0, $all );
mcp_check( 'the list holds no password data', ! str_contains( (string) wp_json_encode( $all ), 'password' ) );

mcp_check( 'cannot disconnect a password that is not ours', mcp_is_error( $C::disconnect( 1, $hand_item['uuid'] ), 'connection_not_found' ) && null !== WP_Application_Passwords::get_user_application_password( 1, $hand_item['uuid'] ) );
mcp_check( 'disconnect works', true === $C::disconnect( 1, $made['uuid'] ) );
mcp_check( 'access stops at once', is_wp_error( $sign_in( $login, $password, $C::ROUTE ) ) );

$C::create( 'One' );
$C::create( 'Two' );
mcp_check( 'remove_all removes ours only', 2 === $C::remove_all() && array() === $C::all() && null !== WP_Application_Passwords::get_user_application_password( 1, $hand_item['uuid'] ) );
mcp_check( 'deactivating removes connections', false !== has_action( 'deactivate_wpbakery-uncode-mcp/wpbakery-uncode-mcp.php' ) );
WP_Application_Passwords::delete_application_password( 1, $hand_item['uuid'] );

$subscriber = username_exists( 'mcp-test-subscriber' ) ?: wp_create_user( 'mcp-test-subscriber', wp_generate_password() );
wp_set_current_user( $subscriber );
mcp_check( 'a subscriber cannot connect', mcp_is_error( $C::create( 'Nope' ), 'forbidden' ) );
wp_set_current_user( 1 );
wp_delete_user( $subscriber );

mcp_check( 'ready on this site', '' === $C::unavailable_reason(), $C::unavailable_reason() );
add_filter( 'wp_is_application_passwords_available', '__return_false', 99 );
mcp_check( 'says why when passwords are off', '' !== $C::unavailable_reason() && mcp_is_error( $C::create( 'Nope' ), 'connections_unavailable' ) );
remove_filter( 'wp_is_application_passwords_available', '__return_false', 99 );

foreach ( array( 'https://www.example.com' => 'example-com', 'https://example.com/shop/' => 'example-com-shop', 'http://localhost:8099' => 'localhost-8099' ) as $url => $name ) {
	mcp_check( "name for $url", $name === $C::site_name( $url ), $C::site_name( $url ) );
}
mcp_check( 'names stay short', strlen( $C::site_name( 'https://a-very-long-subdomain.of-some-client.example.com/site' ) ) <= 30 );

mcp_finish( 'connections-test' );
