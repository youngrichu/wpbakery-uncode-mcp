<?php
/**
 * hub/tools.json is the hub's own copy of the tools and instructions, so a hacked
 * site cannot change what AI apps are told. Rewrite it with UPDATE_HUB_TOOLS=1.
 */
require __DIR__ . '/bootstrap.php';

$prefix = 'wpbakery-uncode-mcp-';
$off    = array_map( static fn( $name ) => str_replace( '/', '-', $name ), wpbakery_uncode_mcp_default_disabled_tools() );
$url    = '/mcp/wpbakery-uncode-mcp-server';
$sid    = '';
$ask    = static function ( string $method, array $params ) use ( $url, &$sid ) {
	$request = new WP_REST_Request( 'POST', $url );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_header( 'accept', 'application/json, text/event-stream' );
	$request->set_header( 'mcp-session-id', $sid );
	$request->set_body( wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params ) ) );
	$response = apply_filters( 'rest_post_dispatch', rest_ensure_response( rest_do_request( $request ) ), rest_get_server(), $request );
	$sid      = $response->get_headers()['Mcp-Session-Id'] ?? $sid;
	return json_decode( wp_json_encode( $response->get_data() ) )->result ?? null;
};
$hello = $ask( 'initialize', array( 'protocolVersion' => '2025-06-18', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'test', 'version' => '1' ) ) );
$tools = array();
foreach ( $ask( 'tools/list', array() )->tools as $tool ) {
	if ( in_array( $tool->name, $off, true ) ) {
		continue;
	}
	// Newer adapters add an empty default, which says nothing.
	unset( $tool->outputSchema, $tool->inputSchema->default );
	$tool->inputSchema->properties ??= new stdClass();
	$tool->name = substr( $tool->name, strlen( $prefix ) );
	$tools[] = $tool;
}
usort( $tools, static fn( $a, $b ) => strcmp( $a->name, $b->name ) );
$json = wp_json_encode( array( 'instructions' => $hello->instructions, 'tools' => $tools ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
$file = dirname( __DIR__, 2 ) . '/hub/tools.json';

$standard = array_diff( wpbakery_uncode_mcp_get_disabled_tools(), wpbakery_uncode_mcp_default_disabled_tools() );
mcp_check( 'the tools can be read', count( $tools ) > 30 );
mcp_check( 'this site has every default tool on', array() === $standard, $standard );
if ( getenv( 'UPDATE_HUB_TOOLS' ) && ! $standard ) {
	file_put_contents( $file, $json );
}
mcp_check( 'the hub copy matches the plugin', is_file( $file ) && json_decode( file_get_contents( $file ), true ) == json_decode( $json, true ), 'run again with UPDATE_HUB_TOOLS=1' );
mcp_check( 'no tool has its own site field', ! array_filter( $tools, static fn( $tool ) => isset( $tool->inputSchema->properties->site ) ) );
mcp_finish( 'hub-tools-test' );
