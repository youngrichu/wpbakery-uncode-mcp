<?php
/**
 * Default MCP tool catalog.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpbakery_uncode_mcp_default_disabled_tools(): array {
	return array(
		'wpbakery-uncode-mcp/build-shortcode',
		'wpbakery-uncode-mcp/insert-shortcode',
		'wpbakery-uncode-mcp/remove-shortcode',
		'wpbakery-uncode-mcp/list-shortcodes',
		'wpbakery-uncode-mcp/update-page-content',
		'wpbakery-uncode-mcp/get-wpbakery-inner-api-status',
		'wpbakery-uncode-mcp/update-wpbakery-element-param',
		'wpbakery-uncode-mcp/set-wpbakery-element-visibility',
		'wpbakery-uncode-mcp/set-wpbakery-output-debug',
		// Built on guessed setting names; list-theme-settings and update-theme-settings replace them.
		'wpbakery-uncode-mcp/update-theme-options',
		'wpbakery-uncode-mcp/discover-theme-option-keys',
		'wpbakery-uncode-mcp/update-navigation-style',
		'wpbakery-uncode-mcp/update-menu-layout',
		'wpbakery-uncode-mcp/update-megamenu-visuals',
		'wpbakery-uncode-mcp/update-menu-cta-settings',
		'wpbakery-uncode-mcp/update-logo-settings',
		'wpbakery-uncode-mcp/update-logo-links',
		'wpbakery-uncode-mcp/sync-logo-variants',
		'wpbakery-uncode-mcp/validate-theme-mapping',
		'wpbakery-uncode-mcp/apply-brand-setup',
		'wpbakery-uncode-mcp/apply-style-presets',
		'wpbakery-uncode-mcp/preview-preset-impact',
		'wpbakery-uncode-mcp/run-theme-ops-batch',
		'wpbakery-uncode-mcp/update-header-layout',
		'wpbakery-uncode-mcp/update-footer-layout',
		'wpbakery-uncode-mcp/update-global-typography',
	);
}

function wpbakery_uncode_mcp_get_disabled_tools(): array {
	$stored = get_option( WPBAKERY_UNCODE_MCP_DISABLED_TOOLS_OPTION, '__missing__' );
	if ( '__missing__' === $stored || false === $stored || ! is_array( $stored ) ) {
		return wpbakery_uncode_mcp_default_disabled_tools();
	}
	return $stored;
}
