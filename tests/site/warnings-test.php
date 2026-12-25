<?php
require __DIR__ . '/bootstrap.php';

$adapter = \WP\MCP\Core\McpAdapter::instance();
rest_get_server();
$server = $adapter->get_server( 'wpbakery-uncode-mcp-server' );
$about  = $server ? (string) $server->get_server_description() : '';
mcp_check( 'the instructions ask for a warning and a yes', str_contains( $about, 'warn' ) && str_contains( $about, 'yes' ) && str_contains( $about, 'theme settings' ) && str_contains( $about, 'preview' ) && str_contains( $about, 'publish' ), $about );

$warns = static function ( string $slug ): ?bool {
	$ability = wp_get_ability( 'wpbakery-uncode-mcp/' . $slug );
	return $ability ? str_contains( $ability->get_description(), 'get a yes' ) : null;
};
foreach ( array( 'update-theme-settings', 'update-theme-css-js', 'update-theme-option-path', 'upsert-theme-css-block', 'restore-last-snapshot', 'restore-theme-options-snapshot', 'publish-page', 'update-menu', 'set-menu-location' ) as $slug ) {
	mcp_check( "$slug warns", true === $warns( $slug ), $warns( $slug ) );
}
foreach ( array( 'list-theme-settings', 'get-theme-options', 'create-theme-options-snapshot', 'get-page', 'apply-content-ops', 'create-page', 'get-menus', 'set-page-layout' ) as $slug ) {
	mcp_check( "$slug does not", false === $warns( $slug ), $warns( $slug ) );
}

mcp_finish( 'warnings-test' );
