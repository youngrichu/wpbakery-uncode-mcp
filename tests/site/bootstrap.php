<?php
/**
 * Helpers for tests that run inside a real WordPress site through WP-CLI.
 * They create and delete posts and change theme options, so they refuse to run
 * anywhere that is not marked as a local environment.
 */

if ( ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	fwrite( STDERR, "Site tests only run on a local test site.\n" );
	exit( 1 );
}

wp_set_current_user( 1 );
$GLOBALS['mcp_test_failures'] = 0;
$GLOBALS['mcp_test_posts']    = array();

function mcp_check( string $name, bool $ok, $detail = null ): void {
	echo $ok ? "PASS $name\n" : "FAIL $name" . ( null === $detail ? '' : ' :: ' . substr( (string) wp_json_encode( $detail ), 0, 400 ) ) . "\n";
	if ( ! $ok ) {
		++$GLOBALS['mcp_test_failures'];
	}
}

function mcp_is_error( $value, string $code ): bool {
	return is_wp_error( $value ) && $code === $value->get_error_code();
}

function mcp_page( string $content, string $status = 'draft', array $extra = array() ): int {
	$id = wp_insert_post( wp_slash( array_merge( array( 'post_type' => 'page', 'post_title' => 'MCP test page', 'post_status' => $status, 'post_content' => $content ), $extra ) ) );
	$GLOBALS['mcp_test_posts'][] = $id;
	return $id;
}

function mcp_finish( string $name ): void {
	foreach ( $GLOBALS['mcp_test_posts'] as $id ) {
		wp_delete_post( $id, true );
	}
	echo $GLOBALS['mcp_test_failures'] ? "$name: {$GLOBALS['mcp_test_failures']} FAILED\n" : "$name: ok\n";
	exit( $GLOBALS['mcp_test_failures'] ? 1 : 0 );
}
