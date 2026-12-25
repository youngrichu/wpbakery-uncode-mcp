<?php
require __DIR__ . '/bootstrap.php';
require_once WPBAKERY_UNCODE_MCP_DIR . 'includes/admin/class-admin.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$S    = 'WPBakery_Uncode_MCP_Setup';
$U    = 'WPBakery_Uncode_MCP_Updates';
$file = WPBAKERY_UNCODE_MCP_BASENAME;

// Updates. GitHub's answers are made up here.
$reply = array( 'version' => '99.1.0', 'requires' => '6.9', 'requires_php' => '8.0', 'tested' => '7.1', 'notes' => "- One <b>\n- Two", 'package' => 'https://evil.test/x.zip' );
$asked = array();
$fake  = static function ( $x, $args, $url ) use ( &$reply, &$asked ) {
	if ( ! str_starts_with( $url, 'https://github.com/' ) ) {
		return $x;
	}
	$asked[] = array( $url, $args['user-agent'] );
	return $reply instanceof WP_Error ? $reply : array( 'response' => array( 'code' => is_int( $reply ) ? $reply : 200 ), 'body' => is_array( $reply ) ? wp_json_encode( $reply ) : 'x', 'headers' => array(), 'cookies' => array() );
};
add_filter( 'pre_http_request', $fake, 1, 3 );
$offer = apply_filters( 'update_plugins_github.com', false, get_plugin_data( WPBAKERY_UNCODE_MCP_DIR . 'wpbakery-uncode-mcp.php' ), $file, array() );
mcp_check( 'offers the release from its own page', '99.1.0' === $offer['version'] && 'https://github.com/youngrichu/wpbakery-uncode-mcp/releases/download/v99.1.0/wpbakery-uncode-mcp.zip' === $offer['package'], $offer );
mcp_check( 'asks without naming this site', 1 === count( $asked ) && ! str_contains( $asked[0][1], 'http' ), $asked );
mcp_check( 'other plugins are left alone', false === apply_filters( 'update_plugins_github.com', false, array(), 'other/other.php', array() ) && 1 === count( $asked ) );
mcp_check( 'the main file sends WordPress here', $U::REPO === get_plugin_data( WPBAKERY_UNCODE_MCP_DIR . 'wpbakery-uncode-mcp.php' )['UpdateURI'] );
require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
$about = plugins_api( 'plugin_information', array( 'slug' => 'wpbakery-uncode-mcp' ) );
mcp_check( 'the details window has the changes as text', ! is_wp_error( $about ) && str_contains( $about->sections['changelog'], 'One &lt;b&gt;' ), $about );
foreach ( array( 'no release yet' => 404, 'no connection' => new WP_Error( 'x', 'x' ), 'nonsense' => 200, 'a strange version' => array( 'version' => '1.0/../../evil' ) ) as $what => $reply ) {
	mcp_check( "no offer: $what", false === apply_filters( 'update_plugins_github.com', false, array(), $file, array() ) );
}
mcp_check( 'and the details window says so', is_wp_error( plugins_api( 'plugin_information', array( 'slug' => 'wpbakery-uncode-mcp' ) ) ) );
remove_filter( 'pre_http_request', $fake, 1 );

// The first visit.
$went = '';
$stop = static function ( $url ) use ( &$went ) {
	$went = $url;
	throw new RuntimeException( 'redirect' );
};
add_filter( 'wp_redirect', $stop, 0 ); // Before WP-CLI's own.
$visit = static function ( callable $do ) use ( &$went ): string {
	$went = '';
	try {
		$do();
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	return $went;
};
$S::activated();
$editor = wp_insert_user( array( 'user_login' => 'zu' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
wp_set_current_user( $editor );
mcp_check( 'nobody else is taken to the setup page', '' === $visit( array( $S, 'welcome' ) ) );
wp_set_current_user( 1 );
mcp_check( 'whoever activated it is', $S::page_url() === $visit( array( $S, 'welcome' ) ) );
mcp_check( 'only once', '' === $visit( array( $S, 'welcome' ) ) );
$S::activated( true );
mcp_check( 'not for a whole network', '' === $visit( array( $S, 'welcome' ) ) );

// The adapter button.
add_filter( 'wp_die_handler', static fn() => static function ( $message ) { throw new RuntimeException( is_scalar( $message ) ? (string) $message : 'died' ); } );
$press = static function ( string $nonce ) use ( $visit, $S ): string {
	$_POST = $_REQUEST = array( '_wpnonce' => $nonce );
	return $visit( array( $S, 'handle_adapter' ) );
};
mcp_check( 'the button needs its own nonce', '' === $press( 'bad' ) );
wp_set_current_user( $editor );
mcp_check( 'and someone who may install plugins', $S::page_url() === $press( wp_create_nonce( 'wumcp_adapter' ) ) && str_contains( $S::take_problem(), 'cannot install' ) && '' === $S::take_problem() );
wp_set_current_user( 1 );
mcp_check( 'an adapter that is there is only activated', true === $S::add_adapter() && $S::has_adapter() );

ob_start();
$_GET = array();
( new WPBakery_Uncode_MCP_Admin() )->render_page();
$page = (string) ob_get_clean();
mcp_check( 'a complete site has no install button', str_contains( $page, 'This site is ready.' ) && ! str_contains( $page, 'value="wumcp_adapter"' ) );
mcp_check( 'the plugins page links here', str_contains( $S::settings_link( array() )[0], 'options-general.php' ) );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );
mcp_finish( 'setup-test' );
