<?php
/**
 * Uninstall cleanup for MCP Tools for WPBakery + Uncode.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wpbakery_uncode_mcp_clean = static function (): void {
	global $wpdb;
	delete_option( 'wpbakery_uncode_mcp_disabled_tools' );
	delete_option( 'wpbakery_uncode_mcp_disabled_elements' );
	delete_option( 'wpbakery_uncode_mcp_output_debug' );
	delete_option( 'wpbakery_uncode_mcp_theme_option_snapshots' );
	delete_option( 'wpbakery_uncode_mcp_change_log_version' );
	delete_option( 'wpbakery_uncode_mcp_menu_history' );
	delete_option( 'wpbakery_uncode_mcp_sign_in' );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wumcp_sign_ins" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wumcp_changes" ); // phpcs:ignore WordPress.DB
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpbakery_uncode_mcp_site ) {
		switch_to_blog( $wpbakery_uncode_mcp_site );
		$wpbakery_uncode_mcp_clean();
		restore_current_blog();
	}
} else {
	$wpbakery_uncode_mcp_clean();
}
