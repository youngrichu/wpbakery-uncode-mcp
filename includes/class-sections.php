<?php
/**
 * Ready-made sections: templates saved in WPBakery, and Uncode's Wireframes.
 * Both are read from the site. Nothing of Uncode's is part of this plugin.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Sections {
	/** Settings that hold numbers of things on a site, by what they point to. */
	const POINTERS = array(
		'image' => array( 'media', 'medias', 'image', 'images', 'back_image', 'icon_image', 'media_before', 'media_after', 'media_lightbox', 'custom_avatar' ),
		'menu'  => array( 'nav_menu' ),
		'other' => array( 'order_ids', 'ajax_filters_content_block_id' ),
	);

	/** @var array[]|null Wireframes by id. */
	private static $wireframes = null;

	/** @var WPBakery_Uncode_MCP_Content_Tree */
	private $tree;

	public function __construct( WPBakery_Uncode_MCP_Content_Tree $tree ) {
		$this->tree = $tree;
	}

	/**
	 * @param array $args search, group, source, limit and offset, all optional.
	 */
	public function find( array $args ): array {
		$all    = $this->saved() + self::wireframes();
		$words  = preg_split( '/\s+/u', mb_strtolower( trim( (string) ( $args['search'] ?? '' ) ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$group  = mb_strtolower( trim( (string) ( $args['group'] ?? '' ) ) );
		$source = (string) ( $args['source'] ?? '' );
		$note   = self::wireframes() ? array() : array( 'note' => __( 'The Uncode Wireframes plugin is not active on this site, so only saved templates are listed.', 'wpbakery-uncode-mcp' ) );

		if ( ! $words && '' === $group && '' === $source ) {
			$groups = array_count_values( array_column( $all, 'group' ) );
			return array(
				'groups' => array_map( static fn( $name, $count ) => compact( 'name', 'count' ), array_keys( $groups ), $groups ),
				'hint'   => __( 'Call again with a group or a search to see the sections.', 'wpbakery-uncode-mcp' ),
			) + $note;
		}

		$matches = array_filter(
			$all,
			static function ( array $one ) use ( $words, $group, $source ): bool {
				if ( ( '' !== $group && mb_strtolower( $one['group'] ) !== $group ) || ( '' !== $source && $one['source'] !== $source ) ) {
					return false;
				}
				$text = mb_strtolower( $one['name'] . ' ' . $one['group'] );
				foreach ( $words as $word ) {
					if ( ! str_contains( $text, $word ) ) {
						return false;
					}
				}
				return true;
			}
		);
		$limit = WPBakery_Uncode_MCP_Finder::limit( $args );
		$from  = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$shown = array();
		foreach ( array_slice( $matches, $from, $limit, true ) as $id => $one ) {
			unset( $one['content'] );
			$shown[] = array( 'section_id' => (string) $id ) + array_filter( $one );
		}
		return array(
			'sections' => $shown,
			'total'    => count( $matches ),
			'more'     => count( $matches ) > $from + $limit,
		) + $note;
	}

	/**
	 * A section ready to go into a page.
	 *
	 * @param string $id     From find().
	 * @param string $beside Content it is going into, so ids stay unique.
	 * @return array{name: string, content: string, missing: array}|WP_Error
	 */
	public function get( string $id, string $beside = '' ) {
		$one = str_starts_with( $id, 'saved:' ) ? $this->saved()[ $id ] ?? null : self::wireframes()[ $id ] ?? null;
		if ( ! $one ) {
			return new WP_Error( 'unknown_section', __( 'There is no section with that id. Use find-sections to get one.', 'wpbakery-uncode-mcp' ) );
		}
		if ( $one['needs_plugin'] ) {
			/* translators: %s: plugin name */
			return new WP_Error( 'missing_plugin', sprintf( __( 'This section needs the plugin %s, which is not active on this site.', 'wpbakery-uncode-mcp' ), $one['needs_plugin'] ) );
		}

		$nodes = array_values( array_filter( $this->tree->parse( $one['content'] )['nodes'], static fn( $node ) => WPBakery_Uncode_MCP_Content_Tree::TEXT_TAG !== $node['tag'] ) );
		if ( ! $nodes ) {
			return new WP_Error( 'empty_section', __( 'This section has no WPBakery elements in it.', 'wpbakery-uncode-mcp' ) );
		}
		$missing = array();
		$nodes   = $this->tree->assign_paths( $nodes );
		if ( 'wireframe' === $one['source'] ) {
			$nodes = $this->drop_borrowed( $nodes, self::imported(), $missing );
		}
		preg_match_all( '/\bel_id="([^"]+)"/', $beside, $used );
		return array(
			'name'    => $one['name'],
			'content' => $this->tree->serialize( $this->fresh_ids( $nodes, array_flip( $used[1] ) ) ),
			'missing' => $missing,
		);
	}

	/** @return array<string, array> */
	private function saved(): array {
		$out       = array();
		$templates = apply_filters( 'vc_get_user_templates', get_option( 'wpb_js_templates' ) );
		foreach ( is_array( $templates ) ? $templates : array() as $key => $template ) {
			if ( is_array( $template ) && is_string( $template['template'] ?? null ) ) {
				$out[ "saved:$key" ] = self::entry( 'saved', (string) ( $template['name'] ?? $key ), __( 'Saved templates', 'wpbakery-uncode-mcp' ), $template['template'] );
			}
		}
		return $out;
	}

	private static function entry( string $source, string $name, string $group, string $content ): array {
		return array(
			'name'               => html_entity_decode( $name, ENT_QUOTES ),
			'group'              => html_entity_decode( $group, ENT_QUOTES ),
			'source'             => $source,
			'content'            => trim( $content ),
			'needs_plugin'       => '',
			'for_content_blocks' => false,
			'picture'            => '',
		);
	}

	/** @return array<string, array> */
	private static function wireframes(): array {
		if ( null !== self::$wireframes ) {
			return self::$wireframes;
		}
		self::$wireframes = array();
		if ( ! class_exists( 'UNCDWF_Dynamic' ) || ! function_exists( 'uncode_wf_add_wireframes' ) || ! function_exists( 'visual_composer' ) ) {
			return array();
		}
		try {
			// Uncode does this when its editor opens: it matches colours and font sizes to the site's.
			new UNCDWF_Dynamic();
			uncode_wf_add_wireframes();
			$templates = visual_composer()->templatesPanelEditor()->getDefaultTemplates();
		} catch ( Throwable $error ) {
			return array();
		}
		foreach ( is_array( $templates ) ? $templates : array() as $template ) {
			if ( ! is_array( $template ) || ! preg_match( '#/thumbnails/(.+)\.\w+$#', (string) ( $template['image_path'] ?? '' ), $file ) ) {
				continue;
			}
			$id = $base = 'wireframe:' . $file[1];
			for ( $n = 2; isset( self::$wireframes[ $id ] ); $n++ ) {
				$id = "$base-$n";
			}
			$one                       = self::entry( 'wireframe', (string) $template['name'], (string) $template['cat_name'], (string) $template['content'] );
			$one['for_content_blocks'] = ! empty( $template['is_content_block'] );
			$one['picture']            = (string) $template['image_path'];
			foreach ( (array) ( $template['dependency'] ?? array() ) as $plugin ) {
				if ( ! UNCDWF_Dynamic::has_dependency( $plugin ) ) {
					$one['needs_plugin'] = array( 'cf7' => 'Contact Form 7', 'woocommerce' => 'WooCommerce' )[ $plugin ] ?? (string) $plugin;
				}
			}
			self::$wireframes[ $id ] = $one;
		}
		return self::$wireframes;
	}

	/**
	 * Every line of sample text in the Wireframes, tidied the way Leftovers tidies a page.
	 *
	 * @return array<string, true>
	 */
	public static function sample_lines(): array {
		static $lines = null;
		if ( null === $lines ) {
			$lines = array();
			$tree  = new WPBakery_Uncode_MCP_Content_Tree();
			foreach ( self::wireframes() as $one ) {
				foreach ( WPBakery_Uncode_MCP_Leftovers::lines( $tree->parse( $one['content'] )['nodes'] ) as $line ) {
					$lines[ mb_strtolower( $line ) ] = true;
				}
			}
		}
		return $lines;
	}

	/**
	 * What Uncode added to this site for its Wireframes: sample images, menus and forms.
	 *
	 * @return array{image: int[], menu: int[], form: int[]}
	 */
	public static function imported(): array {
		$ids = static fn( string $name ): array => array_map( 'intval', array_column( array_filter( (array) get_option( "uncode_wireframes_$name", array() ), 'is_array' ), 'id' ) );
		return array(
			'image' => array_values( array_filter( $ids( 'placeholders' ), static fn( $id ) => 'attachment' === get_post_type( $id ) ) ),
			'menu'  => array_values( array_filter( $ids( 'menus' ), static fn( $id ) => (bool) wp_get_nav_menu_object( $id ) ) ),
			'form'  => array_values( array_filter( $ids( 'forms' ), static fn( $id ) => 'wpcf7_contact_form' === get_post_type( $id ) ) ),
			'other' => array(),
		);
	}

	/**
	 * Wireframes carry numbers from the theme author's own site. Here they could be anything.
	 */
	private function drop_borrowed( array $nodes, array $allowed, array &$missing ): array {
		foreach ( $nodes as $i => $node ) {
			if ( WPBakery_Uncode_MCP_Content_Tree::TEXT_TAG === $node['tag'] ) {
				continue;
			}
			$pointers = self::POINTERS + array( 'form' => 'contact-form-7' === $node['tag'] ? array( 'id' ) : array() );
			if ( 'uncode_block' === $node['tag'] ) {
				$pointers['other'][] = 'id';
			}
			foreach ( $pointers as $kind => $names ) {
				foreach ( $names as $name ) {
					$value = (string) ( $node['attrs'][ $name ] ?? '' );
					if ( ! preg_match( '/^\d+(,\d+)*$/', $value ) ) {
						continue;
					}
					$kept = array_intersect( array_map( 'intval', explode( ',', $value ) ), $allowed[ $kind ] );
					if ( $kept ) {
						$node['attrs'][ $name ] = implode( ',', $kept );
						continue;
					}
					unset( $node['attrs'][ $name ] );
					if ( 'other' !== $kind ) {
						$missing[] = array(
							'path'    => $node['path'],
							'element' => $node['tag'],
							'setting' => $name,
							'needs'   => $kind,
						);
					}
				}
			}
			if ( isset( $node['attrs']['loop'] ) ) {
				$node['attrs']['loop'] = (string) preg_replace( '/(^|\|)(by_id|tax_query|authors|categories|tags):[^|]*/', '', $node['attrs']['loop'] );
			}
			$node['children'] = $this->drop_borrowed( $node['children'] ?? array(), $allowed, $missing );
			$nodes[ $i ]      = $node;
		}
		return $nodes;
	}

	/**
	 * The same section can go into a page twice, so ids that styles and tabs hang on are made new.
	 *
	 * @param array<string, mixed> $used el_id values already on the page.
	 */
	private function fresh_ids( array $nodes, array $used ): array {
		foreach ( $nodes as $i => $node ) {
			if ( WPBakery_Uncode_MCP_Content_Tree::TEXT_TAG === $node['tag'] ) {
				continue;
			}
			if ( isset( $node['attrs']['uncode_shortcode_id'] ) ) {
				$node['attrs']['uncode_shortcode_id'] = (string) wp_rand( 100000, 999999 );
			}
			if ( isset( $node['attrs']['tab_id'] ) ) {
				$node['attrs']['tab_id'] = time() . '-' . $i . '-' . wp_rand( 100000, 999999 );
			}
			if ( isset( $used[ $node['attrs']['el_id'] ?? '' ] ) ) {
				$node['attrs']['el_id'] = preg_replace( '/-\d+$/', '', $node['attrs']['el_id'] ) . '-' . wp_rand( 100000, 999999 );
			}
			$node['children'] = $this->fresh_ids( $node['children'] ?? array(), $used );
			$nodes[ $i ]      = $node;
		}
		return $nodes;
	}
}
