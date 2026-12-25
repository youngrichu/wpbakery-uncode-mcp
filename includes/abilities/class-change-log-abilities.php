<?php
/**
 * Read the change log.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Change_Log_Abilities {
	/**
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array( 'wpbakery-uncode-mcp/list-changes' );
	}

	public function check_manage_options_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function register(): void {
		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/list-changes',
			array(
				'label'               => __( 'List Changes', 'wpbakery-uncode-mcp' ),
				'description'         => __( 'Use when the user asks what AI apps changed on this site, when, or from which connection. Newest first, across all connections, not only this one. Does not include edits people made in wp-admin.', 'wpbakery-uncode-mcp' ),
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => array( $this, 'execute_list' ),
				'permission_callback' => array( $this, 'check_manage_options_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'default'    => array(),
					'properties' => array(
						'post_id'  => array( 'type' => 'integer', 'description' => __( 'Only changes to this page.', 'wpbakery-uncode-mcp' ) ),
						'after_id' => array( 'type' => 'integer', 'description' => __( 'Only changes newer than this entry id.', 'wpbakery-uncode-mcp' ) ),
						'limit'    => array( 'type' => 'integer', 'description' => __( 'At most 100. Default 20.', 'wpbakery-uncode-mcp' ) ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * @param array|null $input Input payload.
	 */
	public function execute_list( $input = null ): array {
		$input   = (array) $input;
		$limit   = min( 100, max( 1, (int) ( $input['limit'] ?? 20 ) ) );
		$changes = WPBakery_Uncode_MCP_Change_Log::entries(
			array(
				'post_id'  => absint( $input['post_id'] ?? 0 ),
				'after_id' => absint( $input['after_id'] ?? 0 ),
				'limit'    => $limit + 1,
			)
		);
		return array(
			'site'           => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'plugin_version' => WPBAKERY_UNCODE_MCP_VERSION,
			'changes'        => array_slice( $changes, 0, $limit ),
			'more'           => count( $changes ) > $limit,
		);
	}
}
