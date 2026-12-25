<?php
/**
 * The one place page content is written.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Page_Store {
	/**
	 * Save content, confirm WordPress stored it as sent, and refresh page CSS.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Unescaped content.
	 * @return true|WP_Error
	 */
	public function save_content( int $post_id, string $content ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'invalid_post', __( 'Post not found.', 'wpbakery-uncode-mcp' ) );
		}
		$before = (string) $post->post_content;

		$saved = $this->write_content( $post_id, $content );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		clean_post_cache( $post_id );
		// Filters on content_save_pre, including the ones WordPress adds for limited users, can change it.
		if ( get_post( $post_id )->post_content !== $content ) {
			$this->write_content( $post_id, $before );
			$this->rebuild_css( $post_id );
			return new WP_Error( 'save_mismatch', __( 'WordPress or another plugin changed the content while saving, so the edit was rolled back. Your user may not be allowed to save some of this HTML.', 'wpbakery-uncode-mcp' ) );
		}

		$this->rebuild_css( $post_id );
		return true;
	}

	/**
	 * WPBakery rebuilds page CSS only when its own editor form is submitted.
	 */
	public function rebuild_css( int $post_id ): void {
		if ( ! function_exists( 'wpbakery' ) ) {
			return;
		}
		$builder = wpbakery();
		if ( is_callable( array( $builder, 'buildShortcodesCss' ) ) ) {
			$builder->buildShortcodesCss( $post_id, 'custom' );
			$builder->buildShortcodesCss( $post_id, 'default' );
		} elseif ( is_callable( array( $builder, 'buildShortcodesCustomCss' ) ) ) {
			$builder->buildShortcodesCustomCss( $post_id );
		}
	}

	/**
	 * Clear a supported page cache.
	 *
	 * @param int $post_id Post ID, or 0 for the whole site.
	 */
	public static function clear_cache( int $post_id ): string {
		if ( ! defined( 'LSCWP_V' ) ) {
			return 'no_supported_cache_found_a_cache_may_show_the_old_version';
		}
		$post_id ? do_action( 'litespeed_purge_post', $post_id ) : do_action( 'litespeed_purge_all' );
		return 'cleared';
	}

	/**
	 * @return int|WP_Error
	 */
	private function write_content( int $post_id, string $content ) {
		// wp_update_post() removes one level of slashes.
		return wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $content ),
			),
			true
		);
	}
}
