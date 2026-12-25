<?php
require __DIR__ . '/bootstrap.php';
require_once WPBAKERY_UNCODE_MCP_DIR . 'includes/admin/class-admin.php';
defined( 'DOING_AJAX' ) || define( 'DOING_AJAX', true );

$C = 'WPBakery_Uncode_MCP_Connections';
$C::remove_all();
$admin = new WPBakery_Uncode_MCP_Admin();
$admin->init();
add_filter( 'wp_die_ajax_handler', static fn() => static function ( $message ) { throw new RuntimeException( (string) $message ); } );
$post = static function ( string $action, array $fields ) {
	$_POST = $_REQUEST = wp_slash( $fields );
	ob_start();
	try {
		do_action( "wp_ajax_$action" );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	return json_decode( (string) ob_get_clean(), true );
};
$nonce = wp_create_nonce( 'wumcp_connections' );

mcp_check( 'connect refuses a bad nonce', null === $post( 'wumcp_connect', array( '_ajax_nonce' => 'bad', 'name' => 'x' ) ) && array() === $C::all() );
$made = $post( 'wumcp_connect', array( '_ajax_nonce' => $nonce, 'name' => "Sam's laptop" ) );
mcp_check( 'connect returns a login once', true === ( $made['success'] ?? null ) && '' !== $made['data']['auth'], $made );
mcp_check( 'connect returns the list row without the login', array( "Sam's laptop", 'admin' ) === array_slice( $made['data']['row'], 0, 2 ) && 4 === count( $made['data']['row'] ) && ! in_array( $made['data']['auth'], $made['data']['row'], true ), $made );

$_GET = array();
ob_start();
$admin->render_page();
$page = (string) ob_get_clean();
mcp_check( 'the page lists the connection', str_contains( $page, 'Sam&#039;s laptop' ) && str_contains( $page, $made['data']['uuid'] ) );
mcp_check( 'the page never holds the login', ! str_contains( $page, $made['data']['auth'] ) );

$item = $C::all()[0];
mcp_check( 'disconnect refuses a bad nonce', null === $post( 'wumcp_disconnect', array( '_ajax_nonce' => 'bad', 'user_id' => 1, 'uuid' => $item['uuid'] ) ) && 1 === count( $C::all() ) );

$subscriber = username_exists( 'mcp-test-subscriber' ) ?: wp_create_user( 'mcp-test-subscriber', wp_generate_password() );
wp_set_current_user( $subscriber );
$theirs = wp_create_nonce( 'wumcp_connections' );
$a      = $post( 'wumcp_connect', array( '_ajax_nonce' => $theirs, 'name' => 'x' ) );
$b      = $post( 'wumcp_disconnect', array( '_ajax_nonce' => $theirs, 'user_id' => 1, 'uuid' => $item['uuid'] ) );
wp_set_current_user( 1 );
wp_delete_user( $subscriber );
mcp_check( 'a subscriber can do neither', false === ( $a['success'] ?? null ) && false === ( $b['success'] ?? null ) && 1 === count( $C::all() ), array( $a, $b ) );

$gone = $post( 'wumcp_disconnect', array( '_ajax_nonce' => $nonce, 'user_id' => 1, 'uuid' => $item['uuid'] ) );
mcp_check( 'disconnect removes it', true === ( $gone['success'] ?? null ) && array() === $C::all(), $gone );

add_filter( 'wp_is_application_passwords_available', '__return_false', 99 );
ob_start();
$admin->render_page();
$page = (string) ob_get_clean();
mcp_check( 'explains before the click when logins are off', str_contains( $page, 'switched off' ) && ! str_contains( $page, 'id="wumcp-connect"' ) );

mcp_finish( 'connect-page-test' );
