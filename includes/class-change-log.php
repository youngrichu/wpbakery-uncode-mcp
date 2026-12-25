<?php
/**
 * A readable record of what AI apps changed on this site.
 *
 * Code that saves a change calls a note_*() method once the save has worked.
 * run() wraps every tool, and turns the notes made during a call into entries.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Change_Log {
	const KEEP            = 500;
	const MAX_TEXT        = 200;
	const MAX_CHANGES     = 50;
	const VERSION         = '1';
	const VERSION_OPTION  = 'wpbakery_uncode_mcp_change_log_version';

	/** @var array<string, array> Changes made by the tool that is running, by target. */
	private static $notes = array();

	/** @var string Name of the login used for this request. */
	private static $connection = '';

	/**
	 * Called as the plugin file loads, before WordPress works out who is signing in.
	 */
	public static function register_hooks(): void {
		add_action(
			'application_password_did_authenticate',
			static function ( $user, $item ): void {
				self::$connection = (string) ( $item['name'] ?? '' );
			},
			10,
			2
		);
	}

	/** For a browser sign-in, which WordPress knows nothing about. */
	public static function set_connection( string $name ): void {
		self::$connection = $name;
	}

	public static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'wumcp_changes';
	}

	/**
	 * Create the table when it is not there yet. Cheap enough for every load.
	 */
	public static function install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $GLOBALS['wpdb']->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			connection varchar(200) NOT NULL DEFAULT '',
			user_name varchar(200) NOT NULL DEFAULT '',
			tool varchar(100) NOT NULL DEFAULT '',
			target varchar(20) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title text NOT NULL,
			result varchar(20) NOT NULL DEFAULT '',
			details longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id)
			) $charset;"
		);
		$quiet = $GLOBALS['wpdb']->suppress_errors();
		$ready = null !== $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore WordPress.DB
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		if ( $ready ) {
			update_option( self::VERSION_OPTION, self::VERSION );
		}
	}

	/**
	 * @param string $target  theme, page or builder.
	 * @param array  $changes Setting id => array( label, old, new ).
	 * @param string $result  draft, waiting, live or restored.
	 * @param int    $post_id Page the settings belong to, if any.
	 */
	public static function note_settings( string $target, array $changes, string $result, int $post_id = 0 ): void {
		if ( ! $changes ) {
			return;
		}
		$note = &self::note( $target, $post_id );
		foreach ( $changes as $id => $change ) {
			// Several saves in one call count as one change, from the first value to the last.
			$change['old']          = array_key_exists( $id, $note['changes'] ) ? $note['changes'][ $id ]['old'] : $change['old'];
			$note['changes'][ $id ] = $change;
		}
		$note['result'] = $result;
	}

	/**
	 * @param int    $post_id The live page or draft, not its waiting copy.
	 * @param string $result  draft, waiting, published, discarded or undone.
	 * @param string $about   What was done, in place of a number of edits.
	 */
	public static function note_page( int $post_id, string $result, int $edits = 0, bool $created = false, string $about = '' ): void {
		$note            = &self::note( 'page', $post_id );
		$note['edits']  += $edits;
		$note['created'] = $note['created'] || $created;
		$note['about']   = '' === $about ? $note['about'] : $about;
		$note['result']  = $result;
	}

	/** An image added to the media library. */
	public static function note_image( int $id ): void {
		$note           = &self::note( 'image', $id );
		$note['result'] = 'added';
	}

	/** A menu, or a place in the theme that shows one. */
	public static function note_menu( string $title, string $about, string $result ): void {
		$note           = &self::note( 'menu', 0, $title );
		$note['about']  = mb_strlen( $about ) > self::MAX_TEXT ? mb_substr( $about, 0, self::MAX_TEXT ) . '…' : $about;
		$note['result'] = $result;
	}

	private static function &note( string $target, int $post_id, string $title = '' ): array {
		$key = "$target:$post_id:$title";
		if ( ! isset( self::$notes[ $key ] ) ) {
			self::$notes[ $key ] = array(
				'target'  => $target,
				'post_id' => $post_id,
				'title'   => $title,
				'result'  => '',
				'edits'   => 0,
				'created' => false,
				'about'   => '',
				'changes' => array(),
			);
		}
		return self::$notes[ $key ];
	}

	/**
	 * Run a tool and record what it changed, even when it fails part way.
	 *
	 * @return mixed What the tool returned.
	 */
	public static function run( string $tool, callable $callback, array $args ) {
		self::$notes = array();
		$logged      = true;
		try {
			$result = $callback( ...$args );
		} finally {
			foreach ( self::$notes as $note ) {
				$logged = self::store( $tool, $note ) && $logged;
			}
			self::$notes = array();
		}
		if ( ! $logged && is_array( $result ) ) {
			$result['change_logged'] = false;
		}
		return $result;
	}

	private static function store( string $tool, array $note ): bool {
		global $wpdb;
		$user    = wp_get_current_user();
		$changes = array();
		foreach ( array_slice( $note['changes'], 0, self::MAX_CHANGES, true ) as $id => $change ) {
			$row       = array(
				'id'    => (string) $id,
				'label' => self::cut( (string) $change['label'] )['text'],
			);
			$changes[] = $row + ( self::is_secret( $id . ' ' . $change['label'] )
				? array( 'hidden' => true )
				: array(
					'old' => self::value( $change['old'] ),
					'new' => self::value( $change['new'] ),
				) );
		}

		$quiet = $wpdb->suppress_errors();
		$saved = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created'    => gmdate( 'Y-m-d H:i:s' ),
				'connection' => mb_substr( self::$connection, 0, 200 ),
				'user_name'  => mb_substr( (string) $user->user_login, 0, 200 ),
				'tool'       => mb_substr( $tool, 0, 100 ),
				'target'     => $note['target'],
				'post_id'    => $note['post_id'],
				'title'      => 'image' === $note['target']
					? wp_basename( (string) get_attached_file( $note['post_id'] ) )
					: ( $note['post_id'] ? (string) get_post_field( 'post_title', $note['post_id'], 'raw' ) : $note['title'] ),
				'result'     => $note['result'],
				'details'    => (string) wp_json_encode(
					array(
						'created' => $note['created'],
						'edits'   => $note['edits'],
						'about'   => $note['about'],
						'changes' => $changes,
						'total'   => count( $note['changes'] ),
					),
					JSON_INVALID_UTF8_SUBSTITUTE
				),
			)
		);
		if ( $saved ) {
			$table  = self::table();
			$oldest = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table ORDER BY id DESC LIMIT 1 OFFSET %d", self::KEEP ) ); // phpcs:ignore WordPress.DB
			if ( $oldest ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id <= %d", $oldest ) ); // phpcs:ignore WordPress.DB
			}
		}
		$wpdb->suppress_errors( $quiet );
		if ( ! $saved ) {
			// The table may be gone, for example after a partial restore. Check it on the next load.
			delete_option( self::VERSION_OPTION );
		}
		return (bool) $saved;
	}

	/**
	 * @param array $query post_id, after_id, limit and offset, all optional.
	 * @return array<int, array> Newest first.
	 */
	public static function entries( array $query = array() ): array {
		global $wpdb;
		$table = self::table();
		$where = 'id > %d';
		$args  = array( (int) ( $query['after_id'] ?? 0 ) );
		if ( ! empty( $query['post_id'] ) ) {
			$where .= ' AND post_id = %d';
			$args[] = (int) $query['post_id'];
		}
		$args[] = max( 1, (int) ( $query['limit'] ?? 50 ) );
		$args[] = max( 0, (int) ( $query['offset'] ?? 0 ) );
		$quiet  = $wpdb->suppress_errors();
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		return array_map( array( self::class, 'entry' ), $rows );
	}

	public static function count(): int {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		return $count;
	}

	private static function entry( array $row ): array {
		$details = json_decode( $row['details'], true );
		$details = is_array( $details ) ? $details : array();
		$post_id = (int) $row['post_id'];
		$status  = $post_id ? get_post_status( $post_id ) : false;
		$entry   = array(
			'id'         => (int) $row['id'],
			'time'       => str_replace( ' ', 'T', $row['created'] ) . 'Z',
			'connection' => $row['connection'],
			'user'       => $row['user_name'],
			'tool'       => $row['tool'],
			'target'     => $row['target'],
			'post_id'    => $post_id,
			'title'      => $row['title'],
			'url'        => $status && 'trash' !== $status ? (string) ( 'publish' === $status ? get_permalink( $post_id ) : get_preview_post_link( $post_id ) ) : '',
			'result'     => $row['result'],
			'details'    => $details + array(
				'created' => false,
				'edits'   => 0,
				'about'   => '',
				'changes' => array(),
				'total'   => 0,
			),
		);

		if ( 'image' === $row['target'] ) {
			$entry['url'] = $status ? (string) wp_get_attachment_url( $post_id ) : '';
		}
		$entry['summary'] = self::summary( $entry );
		return $entry;
	}

	/**
	 * One plain line, used by the Changes tab and by AI apps. Not escaped.
	 */
	private static function summary( array $entry ): string {
		$details = $entry['details'];
		$parts   = array();
		if ( $details['about'] ) {
			$parts[] = $details['about'];
		} elseif ( $details['created'] ) {
			$parts[] = __( 'created', 'wpbakery-uncode-mcp' );
		} elseif ( $details['edits'] ) {
			/* translators: %d: number of edits */
			$parts[] = sprintf( _n( '%d edit', '%d edits', $details['edits'], 'wpbakery-uncode-mcp' ), $details['edits'] );
		}
		foreach ( $details['created'] ? array() : array_slice( $details['changes'], 0, 3 ) as $change ) {
			$parts[] = $change['label'] . ( empty( $change['hidden'] )
				? ' ' . self::short( $change['old'] ) . ' → ' . self::short( $change['new'] )
				: ' ' . __( 'changed (value hidden)', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! $details['created'] && $details['total'] > 3 ) {
			/* translators: %d: number of settings */
			$parts[] = sprintf( __( 'and %d more', 'wpbakery-uncode-mcp' ), $details['total'] - 3 );
		}

		if ( 'page' === $entry['target'] ) {
			/* translators: %s: page title */
			$name = sprintf( __( 'Page "%s"', 'wpbakery-uncode-mcp' ), $entry['title'] );
		} elseif ( 'image' === $entry['target'] ) {
			/* translators: %s: file name */
			return sprintf( __( 'Image "%s"', 'wpbakery-uncode-mcp' ), $entry['title'] );
		} elseif ( 'menu' === $entry['target'] ) {
			$name = $entry['title'];
		} elseif ( 'builder' === $entry['target'] ) {
			$name = __( 'Page builder', 'wpbakery-uncode-mcp' );
		} else {
			$name = _n( 'Theme setting', 'Theme settings', max( 1, $details['total'] ), 'wpbakery-uncode-mcp' );
		}
		return $name . ( $parts ? ': ' . implode( '; ', $parts ) : '' );
	}

	private static function short( array $value ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $value['text'] ) );
		if ( '' === $text ) {
			return __( '(empty)', 'wpbakery-uncode-mcp' );
		}
		return mb_strlen( $text ) > 40 ? mb_substr( $text, 0, 40 ) . '…' : $text;
	}

	private static function is_secret( string $name ): bool {
		return 1 === preg_match( '/key|token|secret|password/i', $name );
	}

	/**
	 * @param mixed $value Setting value.
	 * @return array{text: string, length: int}
	 */
	private static function value( $value ): array {
		if ( is_array( $value ) ) {
			$value = wp_json_encode( self::hide_secrets( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		} elseif ( is_bool( $value ) ) {
			$value = $value ? 'on' : 'off';
		}
		return self::cut( is_scalar( $value ) ? (string) $value : '' );
	}

	private static function hide_secrets( array $value ): array {
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && self::is_secret( $key ) ) {
				$value[ $key ] = __( '(hidden)', 'wpbakery-uncode-mcp' );
			} elseif ( is_array( $item ) ) {
				$value[ $key ] = self::hide_secrets( $item );
			}
		}
		return $value;
	}

	private static function cut( string $text ): array {
		return array(
			'text'   => mb_substr( $text, 0, self::MAX_TEXT ),
			'length' => mb_strlen( $text ),
		);
	}
}
