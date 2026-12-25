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
	/** On the copy: the live page it belongs to. */
	const COPY_OF = '_wumcp_copy_of';
	/** On the live page: its waiting copy, and what the page looked like when the copy was made. */
	const WAITING = '_wumcp_waiting_copy';
	const BASE    = '_wumcp_base_hash';
	/** On the live page: earlier versions, oldest first. */
	const VERSIONS     = '_wumcp_versions';
	const MAX_VERSIONS = 10;
	/** On the live page: the exact version whose leftovers the user was last asked about. */
	const HELD = '_wumcp_leftovers_seen';

	/** Visitors see these now, or will without anyone pressing publish again. */
	const LIVE_STATUSES = array( 'publish', 'private', 'future' );

	public static function register_hooks(): void {
		add_filter( 'display_post_states', array( __CLASS__, 'label_copy' ), 10, 2 );
	}

	/**
	 * @param string[] $states Labels shown next to a title in wp-admin.
	 * @param WP_Post  $post Post.
	 * @return string[]
	 */
	public static function label_copy( $states, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return $states;
		}
		$store = new self();
		$live  = $store->live_id( $post->ID );
		if ( $live !== $post->ID ) {
			/* translators: %d: page ID */
			$states['wumcp_waiting'] = sprintf( __( 'AI changes waiting for page %d', 'wpbakery-uncode-mcp' ), $live );
		}
		return $states;
	}

	/** The live page for a waiting copy; any other post is its own. */
	public function live_id( int $post_id ): int {
		$live = (int) get_post_meta( $post_id, self::COPY_OF, true );
		return $live && $this->waiting_copy( $live ) === $post_id ? $live : $post_id;
	}

	/** @return int Copy ID, or 0. A copy that was trashed or published by hand no longer counts. */
	public function waiting_copy( int $live_id ): int {
		$copy = (int) get_post_meta( $live_id, self::WAITING, true );
		if ( ! $copy || ! in_array( get_post_status( $copy ), array( 'draft', 'pending' ), true ) ) {
			return 0;
		}
		return (int) get_post_meta( $copy, self::COPY_OF, true ) === $live_id ? $copy : 0;
	}

	/** Where to read from: the waiting copy when there is one, so later edits build on earlier ones. */
	public function read_target( int $post_id ): int {
		return $this->waiting_copy( $post_id ) ?: $post_id;
	}

	/**
	 * Where to write. Live pages get a waiting copy.
	 *
	 * @return int|WP_Error
	 */
	public function edit_target( int $post_id ) {
		$copy = $this->waiting_copy( $post_id );
		if ( $copy || ! in_array( get_post_status( $post_id ), self::LIVE_STATUSES, true ) ) {
			return $copy ?: $post_id;
		}

		$live    = get_post( $post_id );
		$copy_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $live->post_type,
					'post_status'  => 'draft',
					'post_title'   => $live->post_title,
					'post_excerpt' => $live->post_excerpt,
					'post_parent'  => $live->post_parent,
				)
			),
			true
		);
		if ( is_wp_error( $copy_id ) ) {
			return $copy_id;
		}
		$state = $this->state( $post_id );
		$saved = $this->apply_state( $copy_id, $state );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $copy_id, true );
			return $saved;
		}
		update_post_meta( $copy_id, self::COPY_OF, $post_id );
		update_post_meta( $post_id, self::WAITING, $copy_id );
		update_post_meta( $post_id, self::BASE, $this->hash( $state ) );
		return $copy_id;
	}

	/**
	 * Save an edit where it belongs: on the draft itself, or on a live page's waiting copy.
	 *
	 * @param int $edits How many edits this save holds, for the change log.
	 * @return true|WP_Error
	 */
	public function save_edit( int $post_id, string $content, int $edits = 1, string $about = '' ) {
		$had_copy = (bool) $this->waiting_copy( $post_id );
		$target   = $this->edit_target( $post_id );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$before = (string) get_post( $target )->post_content;
		$saved  = $this->save_content( $target, $content );
		if ( true === $saved && (string) get_post( $target )->post_content !== $before ) {
			WPBakery_Uncode_MCP_Change_Log::note_page( $this->live_id( $post_id ), $this->edit_result( $post_id ), $edits, false, $about );
		}
		if ( is_wp_error( $saved ) && ! $had_copy && $target !== $post_id ) {
			$this->remove_copy( $post_id, $target );
		}
		return $saved;
	}

	/** Where an edit ended up, in the change log's words. */
	public function edit_result( int $post_id ): string {
		$live   = $this->live_id( $post_id );
		$target = $this->read_target( $live );
		if ( $target !== $live ) {
			return 'waiting';
		}
		return in_array( get_post_status( $target ), self::LIVE_STATUSES, true ) ? 'live' : 'draft';
	}

	/**
	 * @return array{live_post_id: int, waiting: bool, preview_url: string}
	 */
	public function describe( int $post_id ): array {
		$live   = $this->live_id( $post_id );
		$target = $this->read_target( $live );
		$is_live = in_array( get_post_status( $target ), self::LIVE_STATUSES, true );
		$type    = (string) get_post_type( $live );
		// Content Blocks have no address of their own, so the editor is the only place to look at one.
		$url     = ! is_post_type_viewable( $type ) ? get_edit_post_link( $target, 'raw' ) : ( $is_live ? get_permalink( $target ) : get_preview_post_link( $target ) );
		return array(
			'live_post_id' => $live,
			'waiting'      => $target !== $live,
			'preview_url'  => (string) $url,
		) + ( 'uncodeblock' === $type ? array( 'used_by' => WPBakery_Uncode_MCP_Finder::block_uses( $live ) ) : array() );
	}

	/**
	 * A new draft with the content and settings of a page. Changes waiting on that page are left out.
	 *
	 * @return int|WP_Error
	 */
	public function copy( int $post_id, string $title = '' ) {
		$from = get_post( $this->live_id( $post_id ) );
		if ( ! $from || ! in_array( $from->post_type, WPBakery_Uncode_MCP_Finder::TYPES, true ) ) {
			return new WP_Error( 'invalid_post', __( 'Only pages, posts, portfolio items and Content Blocks can be copied.', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $from->ID ) || ! current_user_can( get_post_type_object( $from->post_type )->cap->create_posts ) ) {
			return new WP_Error( 'cannot_create', __( 'Your WordPress user is not allowed to copy this page.', 'wpbakery-uncode-mcp' ) );
		}
		/* translators: %s: page title */
		$title = '' === $title ? sprintf( __( '%s (copy)', 'wpbakery-uncode-mcp' ), $from->post_title ) : $title;
		$id    = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $from->post_type,
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_excerpt' => $from->post_excerpt,
					'post_parent'  => $from->post_parent,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$saved = $this->apply_state( $id, $this->state( $from->ID ) );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $id, true );
			return $saved;
		}
		foreach ( get_object_taxonomies( $from->post_type, 'objects' ) as $name => $taxonomy ) {
			$terms = $taxonomy->show_ui || 'post_format' === $name ? wp_get_object_terms( $from->ID, $name, array( 'fields' => 'ids' ) ) : array();
			if ( $terms && ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $id, $terms, $name );
			}
		}
		/* translators: %s: page title */
		WPBakery_Uncode_MCP_Change_Log::note_page( $id, 'draft', 0, true, sprintf( __( 'copied from "%s"', 'wpbakery-uncode-mcp' ), $from->post_title ) );
		return $id;
	}

	/**
	 * @param int $media_id Image, or 0 for none. On a live page it waits like any other edit.
	 * @return true|WP_Error
	 */
	public function set_featured_image( int $post_id, int $media_id ) {
		if ( $media_id && ! wp_attachment_is_image( $media_id ) && 'image/svg+xml' !== get_post_mime_type( $media_id ) ) {
			return new WP_Error( 'not_an_image', __( 'There is no image with that id in the media library.', 'wpbakery-uncode-mcp' ) );
		}
		$old = (int) get_post_meta( $this->read_target( $post_id ), '_thumbnail_id', true );
		if ( $old === $media_id ) {
			return true;
		}
		$target = $this->edit_target( $post_id );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$media_id ? update_post_meta( $target, '_thumbnail_id', $media_id ) : delete_post_meta( $target, '_thumbnail_id' );
		$name = static fn( int $id ): string => $id ? wp_basename( (string) get_attached_file( $id ) ) : '';
		WPBakery_Uncode_MCP_Change_Log::note_settings(
			'page',
			array(
				'_thumbnail_id' => array(
					'label' => __( 'Featured image', 'wpbakery-uncode-mcp' ),
					'old'   => $name( $old ),
					'new'   => $name( $media_id ),
				),
			),
			$this->edit_result( $post_id ),
			$this->live_id( $post_id )
		);
		return true;
	}

	/**
	 * Publish a draft, or apply waiting changes to the live page.
	 *
	 * @param bool $anyway The user saw the leftovers and wants to publish. Counts only for the version they were asked about.
	 * @return array|WP_Error
	 */
	public function publish( int $post_id, bool $anyway = false ) {
		$live = $this->live_id( $post_id );
		$post = get_post( $live );
		if ( ! $post || 'revision' === $post->post_type ) {
			return new WP_Error( 'invalid_post', __( 'Post not found.', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! $this->can_publish( $post ) ) {
			return $this->cannot_publish();
		}

		$copy   = $this->waiting_copy( $live );
		$before = $this->state( $live );
		if ( $copy ) {
			if ( get_post_meta( $live, self::BASE, true ) !== $this->hash( $before ) ) {
				return new WP_Error( 'page_changed', __( 'The live page changed after these edits began, so nothing was published. Discard the waiting changes and make them again on the current page.', 'wpbakery-uncode-mcp' ) );
			}
			$held = $this->hold( $live, $copy, $anyway );
			if ( $held ) {
				return $held;
			}
			$applied = $this->apply_state( $live, $this->state( $copy ) );
			if ( is_wp_error( $applied ) ) {
				return $applied;
			}
			$this->remove_copy( $live, $copy );
		} elseif ( in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			$held = $this->hold( $live, 0, $anyway );
			if ( $held ) {
				return $held;
			}
			$result = $this->set_status( $live, 'publish' );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			return new WP_Error( 'nothing_to_publish', __( 'This page has no waiting changes.', 'wpbakery-uncode-mcp' ) );
		}

		$versions   = $this->versions( $live );
		$versions[] = array(
			'time'   => gmdate( 'c' ),
			'user'   => get_current_user_id(),
			'status' => $post->post_status,
			'state'  => $before,
			'after'  => $this->hash( $this->state( $live ) ),
		);
		update_post_meta( $live, self::VERSIONS, wp_slash( array_slice( $versions, -self::MAX_VERSIONS ) ) );
		delete_post_meta( $live, self::HELD );
		WPBakery_Uncode_MCP_Change_Log::note_page( $live, 'published' );

		return array(
			'success' => true,
			'post_id' => $live,
			'status'  => get_post_status( $live ),
			'url'     => (string) get_permalink( $live ),
			'cache'   => self::clear_cache( $live ),
		);
	}

	/**
	 * @return array|WP_Error
	 */
	public function discard( int $post_id ) {
		$live = $this->live_id( $post_id );
		if ( ! current_user_can( 'edit_post', $live ) ) {
			return new WP_Error( 'cannot_edit', __( 'You are not allowed to edit this page.', 'wpbakery-uncode-mcp' ) );
		}
		$copy = $this->waiting_copy( $live );
		if ( ! $copy ) {
			return new WP_Error( 'nothing_waiting', __( 'This page has no waiting changes.', 'wpbakery-uncode-mcp' ) );
		}
		$this->remove_copy( $live, $copy );
		WPBakery_Uncode_MCP_Change_Log::note_page( $live, 'discarded' );
		return array(
			'success' => true,
			'post_id' => $live,
		);
	}

	/**
	 * @return array|WP_Error
	 */
	public function undo( int $post_id ) {
		$live = $this->live_id( $post_id );
		$post = get_post( $live );
		if ( ! $post ) {
			return new WP_Error( 'invalid_post', __( 'Post not found.', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! $this->can_publish( $post ) ) {
			return $this->cannot_publish();
		}
		$versions = $this->versions( $live );
		$last     = array_pop( $versions );
		if ( ! $last ) {
			return new WP_Error( 'nothing_to_undo', __( 'There is no earlier published version to go back to.', 'wpbakery-uncode-mcp' ) );
		}
		if ( $this->hash( $this->state( $live ) ) !== $last['after'] ) {
			return new WP_Error( 'page_changed', __( 'The page was changed after the last publish, so undo stopped to keep that work.', 'wpbakery-uncode-mcp' ) );
		}

		$applied = $this->apply_state( $live, $last['state'] );
		if ( is_wp_error( $applied ) ) {
			return $applied;
		}
		if ( $last['status'] !== $post->post_status ) {
			$result = $this->set_status( $live, $last['status'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( $versions ) {
			update_post_meta( $live, self::VERSIONS, wp_slash( $versions ) );
		} else {
			delete_post_meta( $live, self::VERSIONS );
		}
		WPBakery_Uncode_MCP_Change_Log::note_page( $live, 'undone' );

		return array(
			'success'      => true,
			'post_id'      => $live,
			'status'       => get_post_status( $live ),
			'restored_to'  => $last['time'],
			'undos_left'   => count( $versions ),
			'cache'        => self::clear_cache( $live ),
		);
	}

	/**
	 * What to say instead of publishing, when something looks unfinished.
	 *
	 * @param int $copy Waiting copy, or 0 for a draft.
	 */
	private function hold( int $live, int $copy, bool $anyway ): ?array {
		$state = $this->state( $copy ?: $live );
		$image = static fn( array $from ): int => (int) ( $from['meta']['_thumbnail_id'][0] ?? 0 );
		$found = WPBakery_Uncode_MCP_Leftovers::find( $state['content'], $image( $state ) );
		if ( $found && $copy ) {
			$now   = $this->state( $live );
			$found = WPBakery_Uncode_MCP_Leftovers::new_ones( $found, WPBakery_Uncode_MCP_Leftovers::find( $now['content'], $image( $now ) ) );
		}
		$hash = $this->hash( $state );
		if ( ! $found || ( $anyway && get_post_meta( $live, self::HELD, true ) === $hash ) ) {
			return null;
		}
		update_post_meta( $live, self::HELD, $hash );
		return array(
			'success'   => false,
			'published' => false,
			'post_id'   => $live,
			'leftovers' => $found,
			'message'   => __( 'Nothing was published yet. This page still has the leftovers listed here. Show them to the user and offer to fix them. If they want to publish as it is, call publish-page again with publish_anyway set to true.', 'wpbakery-uncode-mcp' ),
		);
	}

	/** Content and the page settings that travel with it. */
	private function state( int $post_id ): array {
		clean_post_cache( $post_id );
		$meta = array();
		foreach ( (array) get_post_meta( $post_id ) as $key => $rows ) {
			if ( self::is_page_setting( (string) $key ) ) {
				$meta[ $key ] = array_map( 'maybe_unserialize', $rows );
			}
		}
		ksort( $meta );
		return array(
			'content' => (string) get_post( $post_id )->post_content,
			'meta'    => $meta,
		);
	}

	/**
	 * @return true|WP_Error
	 */
	private function apply_state( int $post_id, array $state ) {
		$saved = $this->save_content( $post_id, $state['content'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
			if ( self::is_page_setting( (string) $key ) ) {
				delete_post_meta( $post_id, $key );
			}
		}
		foreach ( $state['meta'] as $key => $rows ) {
			foreach ( $rows as $value ) {
				add_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
		return true;
	}

	private static function is_page_setting( string $key ): bool {
		// WPBakery regenerates these from content.
		if ( 0 === strpos( $key, '_wpb_shortcodes_' ) ) {
			return false;
		}
		return (bool) preg_match( '/^(_?uncode_|_wpb_|_vc_)/', $key ) || in_array( $key, array( '_wp_page_template', '_thumbnail_id' ), true );
	}

	private function hash( array $state ): string {
		return hash( 'sha256', (string) maybe_serialize( $state ) );
	}

	private function versions( int $live ): array {
		$versions = get_post_meta( $live, self::VERSIONS, true );
		return is_array( $versions ) ? $versions : array();
	}

	private function remove_copy( int $live, int $copy ): void {
		delete_post_meta( $live, self::WAITING );
		delete_post_meta( $live, self::BASE );
		wp_delete_post( $copy, true );
	}

	/**
	 * @return true|WP_Error
	 */
	private function set_status( int $post_id, string $status ) {
		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $status,
			),
			true
		);
		return is_wp_error( $result ) ? $result : true;
	}

	private function can_publish( WP_Post $post ): bool {
		$type = get_post_type_object( $post->post_type );
		return $type && current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->publish_posts );
	}

	private function cannot_publish(): WP_Error {
		return new WP_Error( 'cannot_publish', __( 'Your WordPress user is not allowed to publish this page.', 'wpbakery-uncode-mcp' ) );
	}

	/**
	 * Uncode drops colour settings that say nothing new whenever a page is saved.
	 * Doing the same first keeps that apart from a save that went wrong.
	 */
	public static function as_stored( string $content ): string {
		$clean = 'uncode_get_clean_dynamic_css_shortcode_content';
		return function_exists( $clean ) && false !== has_filter( 'content_save_pre', $clean ) ? wp_unslash( (string) $clean( wp_slash( $content ) ) ) : $content;
	}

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
		$before  = (string) $post->post_content;
		$content = self::as_stored( $content );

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
