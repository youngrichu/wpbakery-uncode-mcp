<?php
/**
 * A page's own header, menu and footer, in place of the ones the site uses by default.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Layout {
	const PARTS = array( 'header', 'menu', 'footer' );

	/** Uncode's settings behind each part. */
	const SETTINGS = array(
		'header' => array( '_uncode_header_type', '_uncode_blocks_list' ),
		'menu'   => array( '_uncode_specific_menu', '_uncode_specific_menu_remove' ),
		'footer' => array( '_uncode_specific_footer_block' ),
	);

	/**
	 * @param string $wanted Name or id, "default" or "none".
	 * @return array<string, string>|WP_Error Page settings to save.
	 */
	public static function settings( string $part, string $wanted ) {
		$wanted = trim( $wanted );
		$word   = strtolower( $wanted );
		if ( 'menu' === $part ) {
			if ( in_array( $word, array( 'default', 'none' ), true ) ) {
				return array(
					'_uncode_specific_menu'        => '',
					'_uncode_specific_menu_remove' => 'none' === $word ? 'on' : 'off',
				);
			}
			$menu = WPBakery_Uncode_MCP_Menus::find( $wanted );
			return is_wp_error( $menu ) ? $menu : array(
				'_uncode_specific_menu'        => (string) $menu->term_id,
				'_uncode_specific_menu_remove' => 'off',
			);
		}

		$id = in_array( $word, array( 'default', 'none' ), true ) ? 0 : self::block( $wanted );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$plain = 'none' === $word ? 'none' : '';
		return 'footer' === $part
			? array( '_uncode_specific_footer_block' => $id ? (string) $id : $plain )
			: array( '_uncode_header_type' => $id ? 'header_uncodeblock' : $plain ) + ( $id ? array( '_uncode_blocks_list' => (string) $id ) : array() );
	}

	/** What a page has now, by name. */
	public static function describe( int $post_id ): array {
		$get   = static fn( string $key ): string => (string) get_post_meta( $post_id, $key, true );
		$block = static fn( string $id ): string => ( 'uncodeblock' === get_post_type( (int) $id ) ? get_the_title( (int) $id ) : __( 'missing Content Block', 'wpbakery-uncode-mcp' ) ) . " ($id)";
		$type  = $get( '_uncode_header_type' );
		$menu  = $get( '_uncode_specific_menu' );
		$foot  = $get( '_uncode_specific_footer_block' );
		$name  = WPBakery_Uncode_MCP_Menus::name( ctype_digit( $menu ) ? (int) $menu : 0 );
		return array(
			// Other kinds, such as header_basic or a slider, are given as Uncode names them.
			'header' => 'header_uncodeblock' === $type ? $block( $get( '_uncode_blocks_list' ) ) : ( '' === $type ? 'default' : $type ),
			'menu'   => 'on' === $get( '_uncode_specific_menu_remove' ) ? 'none' : ( '' === $menu ? 'default' : ( '' === $name ? $menu : "$name ($menu)" ) ),
			'footer' => in_array( $foot, array( '', 'none' ), true ) ? ( $foot ? 'none' : 'default' ) : $block( $foot ),
		);
	}

	/** @return int|WP_Error */
	private static function block( string $wanted ) {
		$found = array();
		if ( ctype_digit( $wanted ) && 'uncodeblock' === get_post_type( (int) $wanted ) ) {
			$found = array( get_post( (int) $wanted ) );
		} elseif ( '' !== $wanted ) {
			$found = get_posts(
				array(
					'post_type'   => 'uncodeblock',
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'title'       => $wanted,
					'numberposts' => 20,
				)
			);
		}
		// A waiting copy of a block is not a block of its own.
		$pages = new WPBakery_Uncode_MCP_Page_Store();
		$found = array_values( array_filter( $found, static fn( $post ) => $pages->live_id( $post->ID ) === $post->ID ) );
		$ready = array_values( array_filter( $found, static fn( $post ) => 'publish' === $post->post_status ) );
		if ( 1 === count( $ready ) ) {
			return $ready[0]->ID;
		}
		if ( $ready ) {
			/* translators: %s: list of ids */
			return new WP_Error( 'ambiguous_block', sprintf( __( 'More than one Content Block has that name. Use the id: %s.', 'wpbakery-uncode-mcp' ), implode( ', ', wp_list_pluck( $ready, 'ID' ) ) ) );
		}
		return $found
			? new WP_Error( 'block_not_published', __( 'That Content Block is not published. Publish it first.', 'wpbakery-uncode-mcp' ) )
			: new WP_Error( 'unknown_block', __( 'There is no such Content Block. Look for it with find-pages, type uncodeblock.', 'wpbakery-uncode-mcp' ) );
	}
}
