<?php
/**
 * Registers all MCP abilities.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Ability_Registrar {
	/**
	 * @var WPBakery_Uncode_MCP_Data
	 */
	private $data;

	/**
	 * @var WPBakery_Uncode_MCP_Shortcode_Service
	 */
	private $shortcode_service;

	/**
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * @param WPBakery_Uncode_MCP_Data              $data Data service.
	 * @param WPBakery_Uncode_MCP_Shortcode_Service $shortcode_service Shortcode service.
	 */
	public function __construct( WPBakery_Uncode_MCP_Data $data, WPBakery_Uncode_MCP_Shortcode_Service $shortcode_service ) {
		$this->data              = $data;
		$this->shortcode_service = $shortcode_service;
	}

	/**
	 * @return string[]
	 */
	public function register_all(): array {
		$pages = new WPBakery_Uncode_MCP_Page_Abilities( $this->data );
		$pages->register();
		$this->ability_names = array_merge( $this->ability_names, $pages->get_ability_names() );

		$publish = new WPBakery_Uncode_MCP_Publish_Abilities( $this->data );
		$publish->register();
		$this->ability_names = array_merge( $this->ability_names, $publish->get_ability_names() );

		$building = new WPBakery_Uncode_MCP_Building_Abilities( $this->data );
		$building->register();
		$this->ability_names = array_merge( $this->ability_names, $building->get_ability_names() );

		$menus = new WPBakery_Uncode_MCP_Menu_Abilities( $this->data );
		$menus->register();
		$this->ability_names = array_merge( $this->ability_names, $menus->get_ability_names() );

		$changes = new WPBakery_Uncode_MCP_Change_Log_Abilities();
		$changes->register();
		$this->ability_names = array_merge( $this->ability_names, $changes->get_ability_names() );

		$content = new WPBakery_Uncode_MCP_Content_Abilities( $this->data );
		$content->register();
		$this->ability_names = array_merge( $this->ability_names, $content->get_ability_names() );

		$shortcodes = new WPBakery_Uncode_MCP_Shortcode_Abilities( $this->data, $this->shortcode_service );
		$shortcodes->register();
		$this->ability_names = array_merge( $this->ability_names, $shortcodes->get_ability_names() );

		$wpbakery_api = new WPBakery_Uncode_MCP_WPBakery_Api_Abilities( $this->data );
		$wpbakery_api->register();
		$this->ability_names = array_merge( $this->ability_names, $wpbakery_api->get_ability_names() );

		$uncode_meta = new WPBakery_Uncode_MCP_Uncode_Meta_Abilities( $this->data );
		$uncode_meta->register();
		$this->ability_names = array_merge( $this->ability_names, $uncode_meta->get_ability_names() );

		$theme_options = new WPBakery_Uncode_MCP_Theme_Options_Abilities( $this->data );
		$theme_options->register();
		$this->ability_names = array_merge( $this->ability_names, $theme_options->get_ability_names() );

		$theme_settings = new WPBakery_Uncode_MCP_Theme_Settings_Abilities( $this->data );
		$theme_settings->register();
		$this->ability_names = array_merge( $this->ability_names, $theme_settings->get_ability_names() );

		$composer = new WPBakery_Uncode_MCP_Composer_Abilities( $this->data );
		$composer->register();
		$this->ability_names = array_merge( $this->ability_names, $composer->get_ability_names() );

		// Disabled tools are never registered, so they must not be exposed to the MCP server either.
		$this->ability_names = array_filter( $this->ability_names, 'wpbakery_uncode_mcp_is_tool_enabled' );

		$this->ability_names = apply_filters( 'wpbakery_uncode_mcp_ability_names', $this->ability_names );

		return array_values( array_unique( $this->ability_names ) );
	}
}
