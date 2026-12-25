<?php
/**
 * hub/tools.json is the hub's own copy of the tools and instructions, so a hacked
 * site cannot change what AI apps are told. Rewrite it with UPDATE_HUB_TOOLS=1.
 */
require __DIR__ . '/bootstrap.php';

$prefix = 'wpbakery-uncode-mcp-';
$off    = array_map( static fn( $name ) => str_replace( '/', '-', $name ), wpbakery_uncode_mcp_default_disabled_tools() );
$server = \WP\MCP\Core\McpAdapter::instance()->get_server( 'wpbakery-uncode-mcp-server' );
if ( ! $server ) {
	do_action( 'rest_api_init' );
	$server = \WP\MCP\Core\McpAdapter::instance()->get_server( 'wpbakery-uncode-mcp-server' );
}
$tools = array();
foreach ( $server->get_tools() as $tool ) {
	$tool = $tool->toArray();
	if ( in_array( $tool['name'], $off, true ) ) {
		continue;
	}
	unset( $tool['outputSchema'] );
	$tool['name'] = substr( $tool['name'], strlen( $prefix ) );
	$tools[]      = $tool;
}
usort( $tools, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );
$json = wp_json_encode( array( 'instructions' => $server->get_server_description(), 'tools' => $tools ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
$file = dirname( __DIR__, 2 ) . '/hub/tools.json';

$standard = array_diff( wpbakery_uncode_mcp_get_disabled_tools(), wpbakery_uncode_mcp_default_disabled_tools() );
mcp_check( 'this site has every default tool on', array() === $standard, $standard );
if ( getenv( 'UPDATE_HUB_TOOLS' ) && ! $standard ) {
	file_put_contents( $file, $json );
}
mcp_check( 'the hub copy matches the plugin', is_file( $file ) && file_get_contents( $file ) === $json, 'run again with UPDATE_HUB_TOOLS=1' );
mcp_check( 'no tool has its own site field', ! array_filter( $tools, static fn( $tool ) => isset( $tool['inputSchema']['properties']['site'] ) ) );
mcp_finish( 'hub-tools-test' );
