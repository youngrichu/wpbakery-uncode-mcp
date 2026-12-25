<?php
/**
 * Abilities that use Uncode's own setting names.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Theme_Settings_Abilities {
	/**
	 * @var WPBakery_Uncode_MCP_Data
	 */
	private $data;

	public function __construct( WPBakery_Uncode_MCP_Data $data ) {
		$this->data = $data;
	}

	/**
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'wpbakery-uncode-mcp/list-theme-settings',
			'wpbakery-uncode-mcp/update-theme-settings',
		);
	}

	public function check_manage_options_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function register(): void {
		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/list-theme-settings',
			array(
				'label'               => __( 'List Theme Settings', 'wpbakery-uncode-mcp' ),
				'description'         => __( 'Use to find Uncode Theme Options by section or search text, with current values and allowed choices. Call with no input to see the sections.', 'wpbakery-uncode-mcp' ),
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => array( $this, 'execute_list' ),
				'permission_callback' => array( $this, 'check_manage_options_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'default'    => array(),
					'properties' => array(
						'section' => array( 'type' => 'string', 'description' => __( 'Section title or id, such as Navbar, Footer, Typography or Customize.', 'wpbakery-uncode-mcp' ) ),
						'search'  => array( 'type' => 'string' ),
						'limit'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);

		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/update-theme-settings',
			array(
				'label'               => __( 'Update Theme Settings', 'wpbakery-uncode-mcp' ),
				'description'         => __( 'Changes Uncode Theme Options across the whole live site at once. Use ids and choices from list-theme-settings. A snapshot is saved first; restore-last-snapshot reverses the change.', 'wpbakery-uncode-mcp' ),
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => array( $this, 'execute_update' ),
				'permission_callback' => array( $this, 'check_manage_options_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'changes' => array( 'type' => 'object', 'description' => __( 'Setting id => new value.', 'wpbakery-uncode-mcp' ) ),
					),
					'required'   => array( 'changes' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * @param array|null $input Input payload.
	 * @return array|WP_Error
	 */
	public function execute_list( $input = null ) {
		$input = (array) $input;
		return $this->data->list_theme_settings( trim( (string) ( $input['section'] ?? '' ) ), trim( (string) ( $input['search'] ?? '' ) ), (int) ( $input['limit'] ?? 60 ) );
	}

	/**
	 * @param array $input Input payload.
	 * @return array|WP_Error
	 */
	public function execute_update( $input ) {
		return $this->data->update_theme_settings( (array) ( $input['changes'] ?? array() ) );
	}
}
