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
mcp_check( 'connect returns the list row without the login', array( "Sam's laptop", 'admin' ) === array_slice( $made['data']['row'], 0, 2 ) && 5 === count( $made['data']['row'] ) && ! in_array( $made['data']['auth'], $made['data']['row'], true ), $made );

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

// Browser sign-in.
$S      = 'WPBakery_Uncode_MCP_Sign_In';
$links  = get_option( 'permalink_structure' );
$was_on = $S::is_on();
$draw   = static function () use ( $admin ): string {
	ob_start();
	$admin->render_page();
	return (string) ob_get_clean();
};
$S::turn_off();
update_option( 'permalink_structure', '' );
$r = $post( 'wumcp_sign_in', array( '_ajax_nonce' => $nonce, 'on' => '1' ) );
mcp_check( 'says why it cannot be on', false === $r['success'] && str_contains( $r['data']['message'], 'Permalinks' ) && ! str_contains( $draw(), 'id="wumcp-sign-in-switch"' ), $r );
update_option( 'permalink_structure', '/%postname%/' );
mcp_check( 'the switch refuses a bad nonce', null === $post( 'wumcp_sign_in', array( '_ajax_nonce' => 'bad', 'on' => '1' ) ) && ! $S::is_on() );
$editor = wp_insert_user( array( 'user_login' => 'zc' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
wp_set_current_user( $editor );
$r = $post( 'wumcp_sign_in', array( '_ajax_nonce' => wp_create_nonce( 'wumcp_connections' ), 'on' => '1' ) );
mcp_check( 'and an editor', false === $r['success'] && ! $S::is_on() );
wp_set_current_user( 1 );
mcp_check( 'an admin can switch it on', true === $post( 'wumcp_sign_in', array( '_ajax_nonce' => $nonce, 'on' => '1' ) )['success'] && $S::is_on() );
$proof = str_repeat( 'x', 43 );
$S::trade( $S::allow( $editor, array( 'id' => 'a', 'name' => 'Zed <app>' ), 'b', $S::encode( hash( 'sha256', $proof, true ) ) ), 'a', 'b', $proof );
$page = $draw();
mcp_check( 'the list shows how it was connected', str_contains( $page, '<td>Zed &lt;app&gt;</td>' ) && str_contains( $page, '<td>Browser sign-in</td>' ) && str_contains( $page, 'data-count="1"' ) );
$profile = static function ( int $id ) use ( $admin ): string {
	ob_start();
	$admin->render_profile( get_userdata( $id ) );
	return (string) ob_get_clean();
};
mcp_check( 'a profile shows only its own', str_contains( $profile( $editor ), 'Zed &lt;app&gt;' ) && '' === $profile( 1 ) );
mcp_check( 'switching off ends them', true === $post( 'wumcp_sign_in', array( '_ajax_nonce' => $nonce, 'on' => '0' ) )['success'] && ! $S::is_on() );
wp_delete_user( $editor );
update_option( 'permalink_structure', $links );
$was_on ? $S::turn_on() : null;

// Tools tab.
$_GET['tab'] = 'tools';
$page        = $draw();
$_GET        = array();
rest_get_server();
$missing = array_filter( array_keys( wp_get_abilities() ), static fn( $name ) => str_starts_with( $name, 'wpbakery-uncode-mcp/' ) && ! str_contains( $page, 'value="' . $name . '"' ) );
mcp_check( 'every tool can be switched off', ! $missing, array_values( $missing ) );

add_filter( 'wp_is_application_passwords_available', '__return_false', 99 );
ob_start();
$admin->render_page();
$page = (string) ob_get_clean();
mcp_check( 'explains before the click when logins are off', str_contains( $page, 'switched off' ) && ! str_contains( $page, 'id="wumcp-connect"' ) );

mcp_finish( 'connect-page-test' );
