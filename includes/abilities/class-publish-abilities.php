<?php
/**
 * Abilities that make page changes live, drop them, or reverse them.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Publish_Abilities {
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
			'wpbakery-uncode-mcp/publish-page',
			'wpbakery-uncode-mcp/discard-page-changes',
			'wpbakery-uncode-mcp/undo-last-publish',
		);
	}

	/**
	 * @param array|null $input Request input.
	 */
	public function check_permission( $input = null ): bool {
		$post_id = absint( $input['post_id'] ?? 0 );
		return $post_id > 0 ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
	}

	public function register(): void {
		$this->register_one(
			'publish-page',
			__( 'Publish Page', 'wpbakery-uncode-mcp' ),
			__( 'Makes a draft, or the waiting changes to a live page, visible to visitors. Call only when the user has explicitly asked to publish this page.', 'wpbakery-uncode-mcp' ),
			'publish_page'
		);
		$this->register_one(
			'discard-page-changes',
			__( 'Discard Page Changes', 'wpbakery-uncode-mcp' ),
			__( 'Deletes the waiting changes to a live page for good. The live page stays as it is. Call only when the user asks.', 'wpbakery-uncode-mcp' ),
			'discard_page_changes'
		);
		$this->register_one(
			'undo-last-publish',
			__( 'Undo Last Publish', 'wpbakery-uncode-mcp' ),
			__( 'Puts a page back to how it was before its last publish-page call, at once and for visitors. Call only when the user asks.', 'wpbakery-uncode-mcp' ),
			'undo_last_publish'
		);
	}

	private function register_one( string $slug, string $label, string $description, string $method ): void {
		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/' . $slug,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => function ( $input ) use ( $method ) {
					$post_id = absint( $input['post_id'] ?? 0 );
					if ( $post_id <= 0 ) {
						return new WP_Error( 'missing_post_id', __( 'post_id is required.', 'wpbakery-uncode-mcp' ) );
					}
					return $this->data->$method( $post_id );
				},
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}
}
