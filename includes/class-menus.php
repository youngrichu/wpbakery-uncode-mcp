<?php
/**
 * Reads and changes navigation menus.
 *
 * A menu is read into a plain array, its "state": item id => parent, order, texts and settings.
 * Changes are made to that array, and write() makes the database match it, touching only items
 * that differ. Undo is the same write with an earlier state.
 *
 * wp_update_nav_menu_item() is avoided on purpose: Uncode hooks into it and empties an item's
 * icon, image, button and mega menu settings unless the call comes from the menu screen.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Menus {
	const KEEP    = 10;
	const HISTORY = 'wpbakery_uncode_mcp_menu_history';
	const EXTRAS  = array( 'icon', 'media', 'megamenu', 'button', 'badge_text' );

	/** Every menu with its items, and the places a theme offers. */
	public static function all(): array {
		$menus = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[] = array(
				'menu_id'  => $menu->term_id,
				'name'     => self::name( $menu ),
				'shown_in' => self::shown_in( $menu->term_id ),
				'items'    => self::tree( self::read( $menu->term_id ) ),
			);
		}
		$places = array();
		foreach ( get_registered_nav_menus() as $slug => $label ) {
			$menu     = wp_get_nav_menu_object( get_nav_menu_locations()[ $slug ] ?? 0 );
			$places[] = array(
				'location' => $slug,
				'label'    => $label,
				'menu'     => $menu ? self::name( $menu ) : '',
			);
		}
		return array(
			'menus'     => $menus,
			'locations' => $places,
		);
	}

	/**
	 * @param string $wanted Id or exact name.
	 * @return WP_Term|WP_Error
	 */
	public static function find( string $wanted ) {
		$wanted = trim( $wanted );
		$menus  = wp_get_nav_menus();
		$found  = array_filter( $menus, static fn( $menu ) => (string) $menu->term_id === $wanted );
		$found  = $found ? $found : array_filter( $menus, static fn( $menu ) => 0 === strcasecmp( self::name( $menu ), $wanted ) );
		if ( 1 === count( $found ) ) {
			return reset( $found );
		}
		$names = array_map( static fn( $menu ) => self::name( $menu ) . ' (' . $menu->term_id . ')', $found ? $found : $menus );
		return new WP_Error(
			$found ? 'ambiguous_menu' : 'unknown_menu',
			$found
				/* translators: %s: list of menus */
				? sprintf( __( 'More than one menu has that name. Use the id: %s.', 'wpbakery-uncode-mcp' ), implode( ', ', $names ) )
				/* translators: %s: list of menus */
				: sprintf( __( 'There is no such menu. This site has: %s.', 'wpbakery-uncode-mcp' ), $names ? implode( ', ', $names ) : __( 'none', 'wpbakery-uncode-mcp' ) )
		);
	}

	/**
	 * Change a menu, or make one. Without the right confirm code nothing is saved.
	 *
	 * @param array $args menu or new_menu, changes, confirm.
	 * @return array|WP_Error
	 */
	public static function update( array $args ) {
		$new     = trim( (string) ( $args['new_menu'] ?? '' ) );
		$changes = array_values( (array) ( $args['changes'] ?? array() ) );
		$menu    = null;
		if ( '' !== $new ) {
			if ( ! empty( $args['menu'] ) ) {
				return new WP_Error( 'menu_or_new', __( 'Give either menu or new_menu, not both.', 'wpbakery-uncode-mcp' ) );
			}
			if ( ! is_wp_error( self::find( $new ) ) || 'ambiguous_menu' === self::find( $new )->get_error_code() ) {
				return new WP_Error( 'menu_exists', __( 'There is already a menu with that name.', 'wpbakery-uncode-mcp' ) );
			}
		} else {
			$menu = self::find( (string) ( $args['menu'] ?? '' ) );
			if ( is_wp_error( $menu ) ) {
				return $menu;
			}
			if ( ! $changes ) {
				return new WP_Error( 'no_changes', __( 'Say what to change.', 'wpbakery-uncode-mcp' ) );
			}
		}

		$before = $menu ? self::read( $menu->term_id ) : array();
		$after  = self::change( $before, $changes );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		list( $after, $about ) = $after;
		if ( $menu && self::hash( $after ) === self::hash( $before ) ) {
			return array( 'unchanged' => true, 'items' => self::tree( $before ) );
		}

		$code   = self::code( array( $menu ? $menu->term_id : $new, self::hash( $before ), $changes ) );
		$asked  = self::asked( $args, $code );
		$result = array(
			'menu'     => $menu ? self::name( $menu ) : $new,
			'shown_in' => $menu ? self::shown_in( $menu->term_id ) : array(),
			'before'   => self::tree( $before ),
			'after'    => self::tree( $after ),
		);
		if ( true !== $asked ) {
			return is_wp_error( $asked ) ? $asked : $result + $asked;
		}

		if ( ! $menu ) {
			$id = wp_create_nav_menu( wp_slash( $new ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			array_unshift( $about, __( 'created', 'wpbakery-uncode-mcp' ) );
		}
		$id    = $menu ? $menu->term_id : $id;
		$saved = self::write( $id, $after );
		if ( is_wp_error( $saved ) ) {
			$menu ? self::write( $id, $before ) : wp_delete_nav_menu( $id );
			return $saved;
		}
		self::remember( "menu:$id", $menu ? $before : null, self::hash( self::read( $id ) ) );
		self::note( $id, implode( '; ', $about ), 'live' );
		return array(
			'saved'    => true,
			'menu_id'  => $id,
			'menu'     => $result['menu'],
			'shown_in' => $result['shown_in'],
			'items'    => self::tree( self::read( $id ) ),
			'cache'    => WPBakery_Uncode_MCP_Page_Store::clear_cache( 0 ),
		);
	}

	/**
	 * Choose the menu for a place of the theme.
	 *
	 * @param array $args location, menu (empty for none), confirm.
	 * @return array|WP_Error
	 */
	public static function set_place( array $args ) {
		$place = self::place( (string) ( $args['location'] ?? '' ) );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$wanted = trim( (string) ( $args['menu'] ?? '' ) );
		$menu   = '' === $wanted ? null : self::find( $wanted );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$old = (int) ( get_nav_menu_locations()[ $place ] ?? 0 );
		$new = $menu ? $menu->term_id : 0;
		if ( $old === $new ) {
			return array( 'unchanged' => true );
		}
		$result = array(
			'location' => $place,
			'before'   => self::name( $old ),
			'after'    => self::name( $new ),
		);
		$own    = 'primary' === $place ? self::own_menus() : array();
		if ( $own ) {
			/* translators: %s: names of theme settings */
			$result['note'] = sprintf( __( 'These theme settings choose a menu for one kind of page and win over this place: %s.', 'wpbakery-uncode-mcp' ), implode( ', ', array_keys( $own ) ) );
		}
		$asked = self::asked( $args, self::code( array( $place, $old, $new ) ) );
		if ( true !== $asked ) {
			return is_wp_error( $asked ) ? $asked : $result + $asked;
		}
		self::put_place( $place, $new );
		self::remember( "place:$place", $old, (string) $new );
		self::note_place( $place, $old, $new, 'live' );
		return array( 'saved' => true ) + $result + array( 'cache' => WPBakery_Uncode_MCP_Page_Store::clear_cache( 0 ) );
	}

	/**
	 * Go back to before the last AI change, unless something changed since.
	 *
	 * @param array $args menu or location.
	 * @return array|WP_Error
	 */
	public static function undo( array $args ) {
		$changed = new WP_Error( 'changed_since', __( 'It was changed again after the last AI change, so undoing would lose that. Nothing was undone.', 'wpbakery-uncode-mcp' ) );
		if ( ! empty( $args['location'] ) ) {
			$place = self::place( (string) $args['location'] );
			if ( is_wp_error( $place ) ) {
				return $place;
			}
			$last = self::last( "place:$place" );
			if ( is_wp_error( $last ) ) {
				return $last;
			}
			$now = (int) ( get_nav_menu_locations()[ $place ] ?? 0 );
			if ( (string) $now !== $last['after'] ) {
				return $changed;
			}
			if ( $last['before'] && ! wp_get_nav_menu_object( $last['before'] ) ) {
				return new WP_Error( 'menu_gone', __( 'The menu that was here before has been deleted.', 'wpbakery-uncode-mcp' ) );
			}
			self::put_place( $place, $last['before'] );
			self::forget_last( "place:$place" );
			self::note_place( $place, $now, $last['before'], 'restored' );
			return array(
				'undone'    => true,
				'location'  => $place,
				'menu'      => self::name( $last['before'] ),
				'more_undo' => count( self::history( "place:$place" ) ),
				'cache'     => WPBakery_Uncode_MCP_Page_Store::clear_cache( 0 ),
			);
		}

		$menu = self::find( (string) ( $args['menu'] ?? '' ) );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$id   = $menu->term_id;
		$last = self::last( "menu:$id" );
		if ( is_wp_error( $last ) ) {
			return $last;
		}
		$now = self::read( $id );
		if ( self::hash( $now ) !== $last['after'] ) {
			return $changed;
		}
		$result = array( 'undone' => true, 'menu' => self::name( $menu ) );
		if ( null === $last['before'] ) {
			$shown = self::shown_in( $id );
			if ( $shown ) {
				/* translators: %s: where the menu is shown */
				return new WP_Error( 'menu_in_use', sprintf( __( 'Undoing this would delete the menu, and it is shown in: %s. Choose another menu there first.', 'wpbakery-uncode-mcp' ), implode( ', ', $shown ) ) );
			}
			self::note( $id, __( 'creation undone', 'wpbakery-uncode-mcp' ), 'restored' );
			wp_delete_nav_menu( $id );
			self::forget_last( "menu:$id" );
			return $result + array( 'menu_deleted' => true );
		}
		$saved = self::write( $id, $last['before'] );
		if ( is_wp_error( $saved ) ) {
			self::write( $id, $now );
			return $saved;
		}
		self::forget_last( "menu:$id" );
		self::note( $id, __( 'last change undone', 'wpbakery-uncode-mcp' ), 'restored' );
		return $result + array(
			'items'     => self::tree( self::read( $id ) ),
			'more_undo' => count( self::history( "menu:$id" ) ),
			'cache'     => WPBakery_Uncode_MCP_Page_Store::clear_cache( 0 ),
		);
	}

	/** @param WP_Term|int $menu Menu, its id, or 0. */
	public static function name( $menu ): string {
		$menu = wp_get_nav_menu_object( $menu );
		return $menu ? html_entity_decode( $menu->name, ENT_QUOTES ) : '';
	}

	/* State */

	/**
	 * @return array<int|string, array> Item id => item, in menu order.
	 */
	private static function read( int $menu ): array {
		$ids = get_objects_in_term( $menu, 'nav_menu' );
		$ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
		update_meta_cache( 'post', $ids );
		$state = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
				continue;
			}
			$meta = array();
			foreach ( (array) get_post_meta( $id ) as $key => $rows ) {
				$meta[ $key ] = array_map( 'maybe_unserialize', $rows );
			}
			$parent = (int) ( $meta['_menu_item_menu_item_parent'][0] ?? 0 );
			unset( $meta['_menu_item_menu_item_parent'], $meta['_menu_item_orphaned'], $meta['_edit_lock'], $meta['_edit_last'] );
			ksort( $meta );
			$state[ $id ] = array(
				'parent'  => $parent,
				'order'   => (int) $post->menu_order,
				'title'   => $post->post_title,
				'excerpt' => $post->post_excerpt,
				'content' => $post->post_content,
				'status'  => $post->post_status,
				'meta'    => $meta,
			);
		}
		uksort( $state, static fn( $a, $b ) => array( $state[ $a ]['order'], $a ) <=> array( $state[ $b ]['order'], $b ) );
		return $state;
	}

	/**
	 * Make the menu match a state.
	 *
	 * @return true|WP_Error
	 */
	private static function write( int $menu, array $state ) {
		$now = self::read( $menu );
		$ids = array(); // Id in the state => id in the database.
		foreach ( $state as $key => $item ) {
			$ids[ $key ] = $key;
			if ( isset( $now[ $key ] ) ) {
				continue;
			}
			// An item that was removed gets its old id back, because styles may point at it.
			$free = is_int( $key ) && ! get_post( $key ) ? array( 'import_id' => $key ) : array();
			$id   = wp_insert_post( wp_slash( self::fields( $item ) ) + array( 'post_type' => 'nav_menu_item' ) + $free, true );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$ids[ $key ] = $id;
			wp_set_object_terms( $id, array( $menu ), 'nav_menu' );
		}
		foreach ( $state as $key => $item ) {
			$id  = $ids[ $key ];
			$old = $now[ $key ] ?? null;
			if ( $old && self::fields( $old ) !== self::fields( $item ) ) {
				$saved = wp_update_post( array( 'ID' => $id ) + wp_slash( self::fields( $item ) ), true );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
			$parent = $item['parent'] ? (int) ( $ids[ $item['parent'] ] ?? $item['parent'] ) : 0;
			if ( ! $old || $old['parent'] !== $parent ) {
				update_post_meta( $id, '_menu_item_menu_item_parent', (string) $parent );
			}
			$had = $old['meta'] ?? array();
			foreach ( array_diff_key( $had, $item['meta'] ) as $name => $rows ) {
				delete_post_meta( $id, $name );
			}
			foreach ( $item['meta'] as $name => $rows ) {
				if ( ! isset( $had[ $name ] ) || $had[ $name ] !== $rows ) {
					delete_post_meta( $id, $name );
					foreach ( $rows as $value ) {
						// A link without a page points at itself.
						$value = '_menu_item_object_id' === $name && 'self' === $value ? (string) $id : $value;
						add_post_meta( $id, $name, wp_slash( $value ) );
					}
				}
			}
		}
		foreach ( array_diff_key( $now, $state ) as $id => $item ) {
			wp_delete_post( $id, true );
		}
		clean_term_cache( $menu, 'nav_menu' );
		do_action( 'wp_update_nav_menu', $menu ); // Tells cache plugins, as the menu screen does.

		$shape = static fn( array $tree ) => wp_json_encode( self::plain( $tree ) );
		if ( $shape( self::tree( self::read( $menu ) ) ) !== $shape( self::tree( $state ) ) ) {
			return new WP_Error( 'menu_save_mismatch', __( 'WordPress saved the menu differently, so it was put back.', 'wpbakery-uncode-mcp' ) );
		}
		return true;
	}

	private static function fields( array $item ): array {
		return array(
			'post_title'   => $item['title'],
			'post_excerpt' => $item['excerpt'],
			'post_content' => $item['content'],
			'post_status'  => $item['status'],
			'menu_order'   => $item['order'],
		);
	}

	private static function hash( array $state ): string {
		return hash( 'sha256', (string) maybe_serialize( $state ) );
	}

	/** Titles, addresses and nesting, for comparing what was asked with what was saved. */
	private static function plain( array $tree ): array {
		return array_map( static fn( $item ) => array( $item['title'], $item['url'], self::plain( $item['items'] ?? array() ) ), $tree );
	}

	/**
	 * What people see: titles, addresses and nesting.
	 */
	private static function tree( array $state, $parent = 0, int $depth = 0 ): array {
		$out = array();
		foreach ( $state as $id => $item ) {
			// An item whose parent is gone shows at the top.
			$under = isset( $state[ $item['parent'] ] ) ? $item['parent'] : 0;
			if ( $under !== $parent ) {
				continue;
			}
			$row   = array( 'item_id' => $id ) + self::describe( $item );
			$below = $depth < 20 ? self::tree( $state, $id, $depth + 1 ) : array();
			$out[] = $row + ( $below ? array( 'items' => $below ) : array() );
		}
		return $out;
	}

	private static function describe( array $item ): array {
		$meta   = static fn( string $name ) => $item['meta'][ '_menu_item_' . $name ][0] ?? '';
		$type   = (string) $meta( 'type' );
		$object = (int) $meta( 'object_id' );
		$title  = $item['title'];
		$row    = array();
		if ( 'post_type' === $type ) {
			$post  = get_post( $object );
			$title = '' === $title && $post ? $post->post_title : $title;
			$url   = $post ? (string) get_permalink( $post ) : '';
			$row   = array( 'page_id' => $object );
			if ( ! $post || 'publish' !== $post->post_status ) {
				$row['problem'] = $post ? __( 'This page is not published, so visitors cannot open it.', 'wpbakery-uncode-mcp' ) : __( 'This page no longer exists.', 'wpbakery-uncode-mcp' );
			}
		} elseif ( 'taxonomy' === $type ) {
			$term  = get_term( $object );
			$found = $term instanceof WP_Term;
			$title = '' === $title && $found ? $term->name : $title;
			$url   = $found ? get_term_link( $term ) : '';
			$url   = is_wp_error( $url ) ? '' : $url;
		} elseif ( 'post_type_archive' === $type ) {
			$url = (string) get_post_type_archive_link( (string) $meta( 'object' ) );
		} else {
			$url = (string) $meta( 'url' );
		}
		$extras = array_values( array_filter( self::EXTRAS, static fn( $name ) => ! in_array( $meta( $name ), array( '', '0', false ), true ) ) );
		return array(
			'title' => html_entity_decode( $title, ENT_QUOTES ),
			'url'   => $url,
		) + $row + ( $extras ? array( 'uncode_settings' => $extras ) : array() );
	}

	/* Changes */

	/**
	 * @return array|WP_Error The new state and a list of what was done.
	 */
	private static function change( array $state, array $changes ) {
		$first = $state;
		$about = array();
		$name  = static function ( $id ) use ( &$state ): string {
			return '"' . self::describe( $state[ $id ] )['title'] . '"';
		};
		$item  = static function ( array $change ) use ( &$state ) {
			$id = (int) ( $change['item_id'] ?? 0 );
			/* translators: %d: menu item id */
			return isset( $state[ $id ] ) ? $id : new WP_Error( 'unknown_item', sprintf( __( 'There is no item %d in this menu. Take ids from get-menus.', 'wpbakery-uncode-mcp' ), $id ) );
		};

		foreach ( $changes as $change ) {
			$change = (array) $change;
			$action = (string) ( $change['action'] ?? '' );
			if ( 'add' === $action ) {
				$id = 'new:' . ( '' === (string) ( $change['key'] ?? '' ) ? count( $state ) . '-' . count( $about ) : $change['key'] );
				if ( isset( $state[ $id ] ) ) {
					return new WP_Error( 'key_used_twice', __( 'Two added items have the same key.', 'wpbakery-uncode-mcp' ) );
				}
				$new = self::new_item( $change );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$state[ $id ] = $new;
				$state        = self::place_item( $state, $id, $change );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				/* translators: %s: menu item */
				$about[] = sprintf( __( '%s added', 'wpbakery-uncode-mcp' ), $name( $id ) );
				continue;
			}

			$id = $item( $change );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$old = $name( $id );
			if ( 'edit' === $action ) {
				if ( ! isset( $change['title'] ) && ! isset( $change['url'] ) ) {
					return new WP_Error( 'nothing_to_edit', __( 'Give a new title or url for the item.', 'wpbakery-uncode-mcp' ) );
				}
				if ( isset( $change['url'] ) ) {
					if ( 'custom' !== ( $state[ $id ]['meta']['_menu_item_type'][0] ?? '' ) ) {
						return new WP_Error( 'not_a_link', __( 'This item follows its page, so its address cannot be set. Remove it and add a new one.', 'wpbakery-uncode-mcp' ) );
					}
					$url = self::link( (string) $change['url'] );
					if ( is_wp_error( $url ) ) {
						return $url;
					}
					if ( $url !== $state[ $id ]['meta']['_menu_item_url'][0] ) {
						$state[ $id ]['meta']['_menu_item_url'] = array( $url );
						/* translators: %s: menu item */
						$about[] = sprintf( __( '%s has a new address', 'wpbakery-uncode-mcp' ), $old );
					}
				}
				if ( isset( $change['title'] ) ) {
					$title = trim( (string) $change['title'] );
					if ( '' === $title ) {
						return new WP_Error( 'no_title', __( 'An item needs a title.', 'wpbakery-uncode-mcp' ) );
					}
					if ( self::describe( $state[ $id ] )['title'] !== $title ) {
						$state[ $id ]['title'] = $title;
						/* translators: 1: old title, 2: new title */
						$about[] = sprintf( __( '%1$s renamed to %2$s', 'wpbakery-uncode-mcp' ), $old, $name( $id ) );
					}
				}
			} elseif ( 'move' === $action ) {
				$state = self::place_item( $state, $id, $change );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				/* translators: %s: menu item */
				$about[] = sprintf( __( '%s moved', 'wpbakery-uncode-mcp' ), $old );
			} elseif ( 'remove' === $action ) {
				$below = self::below( $state, $id );
				if ( ! empty( $change['with_items'] ) ) {
					$state = array_diff_key( $state, array_flip( $below ), array( $id => 1 ) );
				} else {
					// The items under it take its place, as on the menu screen.
					foreach ( $state as $other => $data ) {
						if ( $data['parent'] === $id ) {
							$state[ $other ]['parent'] = $state[ $id ]['parent'];
						}
					}
					unset( $state[ $id ] );
				}
				$about[] = $below && ! empty( $change['with_items'] )
					/* translators: 1: menu item, 2: number of items */
					? sprintf( _n( '%1$s and %2$d item under it removed', '%1$s and %2$d items under it removed', count( $below ), 'wpbakery-uncode-mcp' ), $old, count( $below ) )
					/* translators: %s: menu item */
					: sprintf( __( '%s removed', 'wpbakery-uncode-mcp' ), $old );
			} else {
				return new WP_Error( 'unknown_action', __( 'The action must be add, edit, move or remove.', 'wpbakery-uncode-mcp' ) );
			}
		}

		// Number again only when the order itself changed, so other items are not saved for nothing.
		$orders = array_column( $state, 'order' );
		$sorted = $orders;
		sort( $sorted );
		if ( array_keys( $first ) !== array_keys( $state ) && ( $orders !== $sorted || ( $sorted && $sorted[0] < 1 ) || count( array_unique( $orders ) ) !== count( $orders ) ) ) {
			$order = 0;
			foreach ( $state as $id => $data ) {
				$state[ $id ]['order'] = ++$order;
			}
		}
		return array( $state, $about );
	}

	/** Every item under one, at any depth. */
	private static function below( array $state, $id ): array {
		$found = array( $id );
		do {
			$count = count( $found );
			foreach ( $state as $other => $item ) {
				if ( in_array( $item['parent'], $found, true ) && ! in_array( $other, $found, true ) ) {
					$found[] = $other;
				}
			}
		} while ( count( $found ) > $count );
		return array_values( array_diff( $found, array( $id ) ) );
	}

	/**
	 * Put an item, with everything under it, at its place in the order.
	 *
	 * @param array $change parent_id or parent_key, and position among the items there.
	 * @return array|WP_Error
	 */
	private static function place_item( array $state, $id, array $change ) {
		$parent = $state[ $id ]['parent'];
		if ( ! empty( $change['parent_key'] ) ) {
			$parent = 'new:' . $change['parent_key'];
		} elseif ( isset( $change['parent_id'] ) ) {
			$parent = (int) $change['parent_id'];
		}
		if ( $parent && ! isset( $state[ $parent ] ) ) {
			return new WP_Error( 'unknown_parent', __( 'The item to put it under is not in this menu.', 'wpbakery-uncode-mcp' ) );
		}
		$moving = array_merge( array( $id ), self::below( $state, $id ) );
		if ( in_array( $parent, $moving, true ) ) {
			return new WP_Error( 'under_itself', __( 'An item cannot go under itself.', 'wpbakery-uncode-mcp' ) );
		}
		$state[ $id ]['parent'] = $parent;

		$part  = array_intersect_key( $state, array_flip( $moving ) );
		$rest  = array_diff_key( $state, $part );
		$group = array_keys( array_filter( $rest, static fn( $item ) => $item['parent'] === $parent ) );
		$at    = isset( $change['position'] ) ? max( 0, (int) $change['position'] ) : count( $group );
		if ( isset( $group[ $at ] ) ) {
			$offset = array_search( $group[ $at ], array_keys( $rest ), true );
		} else {
			// Last there: after the parent and everything already under it.
			$offset = count( $rest );
			if ( $parent ) {
				$keys   = array_keys( $rest );
				$offset = 1 + max( array_map( static fn( $key ) => array_search( $key, $keys, true ), array_merge( array( $parent ), self::below( $rest, $parent ) ) ) );
			}
		}
		// The item itself goes before the ones under it.
		$part = array( $id => $part[ $id ] ) + $part;
		return array_slice( $rest, 0, $offset, true ) + $part + array_slice( $rest, $offset, null, true );
	}

	/** @return array|WP_Error */
	private static function new_item( array $change ) {
		$title = trim( (string) ( $change['title'] ?? '' ) );
		$page  = absint( $change['page_id'] ?? 0 );
		if ( $page ) {
			$post = get_post( $page );
			if ( ! $post || ! is_post_type_viewable( $post->post_type ) ) {
				return new WP_Error( 'unknown_page', __( 'There is no page with that id that can be linked.', 'wpbakery-uncode-mcp' ) );
			}
			if ( 'publish' !== $post->post_status ) {
				return self::not_published( $post );
			}
			$kind = array( 'post_type', $post->post_type, (string) $page, '' );
			// Left empty, the item follows the title of the page.
			$title = $title === $post->post_title ? '' : $title;
		} else {
			$url = self::link( (string) ( $change['url'] ?? '' ) );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
			if ( '' === $title ) {
				return new WP_Error( 'no_title', __( 'A link needs a title.', 'wpbakery-uncode-mcp' ) );
			}
			$kind = array( 'custom', 'custom', 'self', $url );
		}
		return array(
			'parent'  => 0,
			'order'   => 0,
			'title'   => $title,
			'excerpt' => '',
			'content' => '',
			'status'  => 'publish',
			'meta'    => array(
				'_menu_item_classes'   => array( array( '' ) ),
				'_menu_item_object'    => array( $kind[1] ),
				'_menu_item_object_id' => array( $kind[2] ),
				'_menu_item_target'    => array( '' ),
				'_menu_item_type'      => array( $kind[0] ),
				'_menu_item_url'       => array( $kind[3] ),
				'_menu_item_xfn'       => array( '' ),
			),
		);
	}

	/** @return string|WP_Error */
	private static function link( string $url ) {
		$url   = trim( $url );
		$clean = sanitize_url( $url );
		if ( '' === $clean ) {
			return new WP_Error( 'bad_url', __( 'Give the id of a page, or a web address.', 'wpbakery-uncode-mcp' ) );
		}
		$id   = '#' === $url[0] ? 0 : url_to_postid( $clean );
		$post = $id ? get_post( $id ) : null;
		return $post && ! in_array( $post->post_status, array( 'publish', 'inherit' ), true ) ? self::not_published( $post ) : $clean;
	}

	private static function not_published( WP_Post $post ): WP_Error {
		/* translators: %s: page title */
		return new WP_Error( 'page_not_published', sprintf( __( '"%s" is not published, so visitors would get an error. Publish it first.', 'wpbakery-uncode-mcp' ), $post->post_title ) );
	}

	/* Places */

	/** @return string|WP_Error */
	private static function place( string $wanted ) {
		$places = get_registered_nav_menus();
		foreach ( $places as $slug => $label ) {
			if ( 0 === strcasecmp( $slug, $wanted ) || 0 === strcasecmp( $label, $wanted ) ) {
				return (string) $slug;
			}
		}
		/* translators: %s: list of menu places */
		return new WP_Error( 'unknown_location', sprintf( __( 'The theme has no such place. It has: %s.', 'wpbakery-uncode-mcp' ), implode( ', ', array_keys( $places ) ) ) );
	}

	private static function put_place( string $place, int $menu ): void {
		$places = get_nav_menu_locations();
		if ( $menu ) {
			$places[ $place ] = $menu;
		} else {
			unset( $places[ $place ] );
		}
		set_theme_mod( 'nav_menu_locations', $places );
	}

	/** @return string[] Places and theme settings that show a menu. */
	private static function shown_in( int $menu ): array {
		$labels = get_registered_nav_menus();
		$places = array_keys( array_filter( get_nav_menu_locations(), static fn( $id ) => (int) $id === $menu ) );
		$places = array_map( static fn( $slug ) => $labels[ $slug ] ?? null, $places );
		/* translators: %s: name of a theme setting */
		$own = array_map( static fn( $name ) => sprintf( __( 'theme setting %s', 'wpbakery-uncode-mcp' ), $name ), array_keys( self::own_menus(), $menu, true ) );
		return array_merge( array_values( array_filter( $places ) ), $own );
	}

	/** @return array<string, int> Uncode's settings that give one kind of page its own menu. */
	private static function own_menus(): array {
		$name    = function_exists( 'ot_options_id' ) ? (string) ot_options_id() : 'option_tree';
		$options = get_option( $name, array() );
		$own     = array();
		foreach ( is_array( $options ) ? $options : array() as $key => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value && preg_match( '/^_uncode_[a-z0-9_-]+_menu$/', (string) $key ) ) {
				$menu = wp_get_nav_menu_object( $value );
				if ( $menu ) {
					$own[ $key ] = $menu->term_id;
				}
			}
		}
		return $own;
	}

	/* Asking first */

	private static function code( array $about ): string {
		return substr( hash( 'sha256', (string) wp_json_encode( $about ) ), 0, 12 );
	}

	/** @return true|array|WP_Error True to save, or what to answer. */
	private static function asked( array $args, string $code ) {
		$given = (string) ( $args['confirm'] ?? '' );
		if ( $code === $given ) {
			return true;
		}
		if ( '' !== $given ) {
			return new WP_Error( 'confirm_mismatch', __( 'Nothing was saved: the menu or the request is no longer the same as when you showed it to the user. Call again without confirm, and show the new result.', 'wpbakery-uncode-mcp' ) );
		}
		return array(
			'saved'   => false,
			'confirm' => $code,
			'next'    => __( 'Nothing is saved yet. This shows on the whole live site at once. Show the user before and after, and get a yes. Then call again with the same input and this confirm code.', 'wpbakery-uncode-mcp' ),
		);
	}

	/* Undo */

	private static function history( string $key ): array {
		$all = get_option( self::HISTORY, array() );
		return is_array( $all ) && is_array( $all[ $key ] ?? null ) ? $all[ $key ] : array();
	}

	/** @param array|int|null $before State or menu id before the change, null for a new menu. */
	private static function remember( string $key, $before, string $after ): void {
		$all         = (array) get_option( self::HISTORY, array() );
		$all[ $key ] = array_slice( array_merge( self::history( $key ), array( compact( 'before', 'after' ) ) ), -self::KEEP );
		foreach ( array_keys( $all ) as $other ) {
			if ( str_starts_with( $other, 'menu:' ) && ! wp_get_nav_menu_object( (int) substr( $other, 5 ) ) ) {
				unset( $all[ $other ] );
			}
		}
		update_option( self::HISTORY, $all, false );
	}

	/** @return array|WP_Error */
	private static function last( string $key ) {
		$history = self::history( $key );
		return $history ? end( $history ) : new WP_Error( 'nothing_to_undo', __( 'There is no AI change left to undo here.', 'wpbakery-uncode-mcp' ) );
	}

	private static function forget_last( string $key ): void {
		$all         = (array) get_option( self::HISTORY, array() );
		$all[ $key ] = array_slice( self::history( $key ), 0, -1 );
		update_option( self::HISTORY, array_filter( $all ), false );
	}

	private static function note( int $menu, string $about, string $result ): void {
		/* translators: %s: menu name */
		WPBakery_Uncode_MCP_Change_Log::note_menu( sprintf( __( 'Menu "%s"', 'wpbakery-uncode-mcp' ), self::name( $menu ) ), $about, $result );
	}

	private static function note_place( string $place, int $old, int $new, string $result ): void {
		$none = __( '(none)', 'wpbakery-uncode-mcp' );
		WPBakery_Uncode_MCP_Change_Log::note_menu(
			/* translators: %s: place in the theme */
			sprintf( __( 'Menu place "%s"', 'wpbakery-uncode-mcp' ), get_registered_nav_menus()[ $place ] ?? $place ),
			( $old ? self::name( $old ) : $none ) . ' → ' . ( $new ? self::name( $new ) : $none ),
			$result
		);
	}
}
