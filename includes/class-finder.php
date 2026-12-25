<?php
/**
 * Finds pages by name, and where a Content Block is used.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Finder {
	/** What the page tools work with. The last two exist only with Uncode. */
	const TYPES    = array( 'page', 'post', 'portfolio', 'uncodeblock' );
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/** @var WPBakery_Uncode_MCP_Page_Store */
	private $pages;

	public function __construct( WPBakery_Uncode_MCP_Page_Store $pages ) {
		$this->pages = $pages;
	}

	/** How many to return, from what was asked for. */
	public static function limit( array $args ): int {
		return min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) );
	}

	/**
	 * SQL that keeps rows where every word is in at least one of the columns.
	 *
	 * @param string[] $columns Column names, from code and never from input.
	 */
	public static function words_sql( string $search, array $columns ): string {
		global $wpdb;
		$sql = '';
		foreach ( preg_split( '/\s+/u', trim( $search ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $word ) {
			$like  = $wpdb->prepare( '%s', '%' . $wpdb->esc_like( $word ) . '%' );
			$sql  .= ' AND (' . implode( ' OR ', array_map( static fn( $column ) => "$column LIKE $like", $columns ) ) . ')';
		}
		return $sql;
	}

	/**
	 * @param array $args search, type, status, limit and offset, all optional.
	 */
	public function pages( array $args ): array {
		global $wpdb;
		$types = array_values( array_filter( self::TYPES, static fn( $type ) => post_type_exists( $type ) && current_user_can( get_post_type_object( $type )->cap->edit_posts ) ) );
		if ( ! empty( $args['type'] ) ) {
			$types = array_values( array_intersect( $types, array( $args['type'] ) ) );
		}
		$statuses = empty( $args['status'] ) ? self::STATUSES : array_values( array_intersect( self::STATUSES, array( $args['status'] ) ) );
		if ( ! $types || ! $statuses ) {
			return array( 'pages' => array(), 'more' => false );
		}

		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( preg_match( '#^(https?:/)?/#i', $search ) ) {
			// A page's address: its last part is the page's own name in it.
			$search = basename( (string) wp_parse_url( $search, PHP_URL_PATH ) );
		}

		$where = array();
		foreach ( $types as $type ) {
			$one = $wpdb->prepare( 'p.post_type = %s', $type );
			if ( ! current_user_can( get_post_type_object( $type )->cap->edit_others_posts ) ) {
				$one .= $wpdb->prepare( ' AND p.post_author = %d', get_current_user_id() );
			}
			$where[] = "($one)";
		}
		$sql = 'SELECT p.ID FROM ' . $wpdb->posts . ' p WHERE (' . implode( ' OR ', $where ) . ')'
			. $wpdb->prepare( ' AND p.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')', $statuses ) // phpcs:ignore WordPress.DB
			. self::words_sql( $search, array( 'p.post_title', 'p.post_name' ) );
		$copies = array_filter(
			array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s", WPBakery_Uncode_MCP_Page_Store::COPY_OF ) ) ), // phpcs:ignore WordPress.DB
			fn( $id ) => $this->pages->live_id( $id ) !== $id
		);
		if ( $copies ) {
			$sql .= ' AND p.ID NOT IN (' . implode( ',', $copies ) . ')';
		}
		$limit = self::limit( $args );
		$ids   = $wpdb->get_col( $sql . $wpdb->prepare( ' ORDER BY p.post_modified DESC, p.ID DESC LIMIT %d OFFSET %d', $limit + 1, max( 0, (int) ( $args['offset'] ?? 0 ) ) ) ); // phpcs:ignore WordPress.DB
		$found = array();
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$post = get_post( (int) $id );
			if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
				$found[] = array(
					'post_id'  => $post->ID,
					'title'    => $post->post_title,
					'type'     => $post->post_type,
					'status'   => $post->post_status,
					'modified' => (string) get_post_modified_time( 'c', true, $post ),
					'has_wpbakery' => str_contains( $post->post_content, '[vc_' ),
				) + $this->pages->describe( $post->ID );
			}
		}
		return array(
			'pages' => $found,
			'more'  => count( $ids ) > $limit,
		);
	}

	/**
	 * Where a Content Block shows, because changing it changes all of them.
	 *
	 * @return array{theme_settings: string[], pages: int}
	 */
	public static function block_uses( int $block_id ): array {
		global $wpdb;
		$option   = function_exists( 'ot_options_id' ) ? get_option( ot_options_id() ) : array();
		$schema   = ( new WPBakery_Uncode_MCP_Theme_Settings() )->schema();
		$settings = array();
		foreach ( is_array( $option ) ? $option : array() as $key => $value ) {
			if ( is_scalar( $value ) && (string) $block_id === (string) $value && 'custom-post-type-select' === ( $schema[ $key ]['type'] ?? '' ) ) {
				$settings[] = (string) $key;
			}
		}
		$pages = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key LIKE %s AND m.meta_value = %s
				WHERE p.post_status IN ('publish','private','future') AND p.ID <> %d AND (m.meta_id IS NOT NULL OR p.post_content LIKE %s)",
				$wpdb->esc_like( '_uncode_' ) . '%block%',
				(string) $block_id,
				$block_id,
				'%' . $wpdb->esc_like( '[uncode_block id="' . $block_id . '"' ) . '%'
			)
		);
		return array(
			'theme_settings' => $settings,
			'pages'          => $pages,
		);
	}
}
