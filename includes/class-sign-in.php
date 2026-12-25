<?php
/**
 * Browser sign-ins: which app may work as which person, and the tokens for it.
 *
 * Tokens are random, or derived from an earlier one with the site's secret keys.
 * Only their hashes are stored, so a copy of the database holds nothing usable.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Sign_In {
	const OPTION         = 'wpbakery_uncode_mcp_sign_in';
	const CAPABILITY     = 'edit_pages';
	const CODE_LIFE      = 60;
	const ACCESS_LIFE    = HOUR_IN_SECONDS;
	const UNUSED_LIFE    = 90 * DAY_IN_SECONDS;
	const REPEAT_WINDOW  = 60;
	const ACCESS_PREFIX  = 'wumcpa.';
	const REFRESH_PREFIX = 'wumcpr.';

	public static function register_hooks(): void {
		add_action( 'wp_set_password', array( self::class, 'password_set' ), 10, 3 );
		add_action( 'deleted_user', array( self::class, 'end_all_of' ) );
		add_action( 'remove_user_from_blog', array( self::class, 'end_all_of' ) );
	}

	public static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'wumcp_sign_ins';
	}

	public static function is_on(): bool {
		return '1' === get_option( self::OPTION );
	}

	/** Why this site cannot offer browser sign-in, or ''. */
	public static function unavailable_reason(): string {
		if ( ! str_starts_with( home_url(), 'https://' ) && 'local' !== wp_get_environment_type() ) {
			return __( 'Browser sign-in needs HTTPS. Set up HTTPS for this site first.', 'wpbakery-uncode-mcp' );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return __( 'Browser sign-in needs normal page addresses. Go to Settings > Permalinks, choose any option except Plain, and save.', 'wpbakery-uncode-mcp' );
		}
		return '';
	}

	/** @return true|WP_Error */
	public static function turn_on() {
		$reason = self::unavailable_reason();
		if ( '' !== $reason ) {
			return new WP_Error( 'sign_in_unavailable', $reason );
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid varchar(36) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(100) NOT NULL DEFAULT '',
			client varchar(64) NOT NULL DEFAULT '',
			return_to varchar(64) NOT NULL DEFAULT '',
			challenge varchar(64) NOT NULL DEFAULT '',
			code_hash varchar(64) NOT NULL DEFAULT '',
			code_used tinyint(1) NOT NULL DEFAULT 0,
			generation int(10) unsigned NOT NULL DEFAULT 0,
			access_hash varchar(64) NOT NULL DEFAULT '',
			access_expires bigint(20) unsigned NOT NULL DEFAULT 0,
			refresh_hash varchar(64) NOT NULL DEFAULT '',
			previous_hash varchar(64) NOT NULL DEFAULT '',
			created bigint(20) unsigned NOT NULL DEFAULT 0,
			last_used bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY uuid (uuid),
			KEY code_hash (code_hash),
			KEY access_hash (access_hash)
			) $charset;"
		);
		$quiet = $wpdb->suppress_errors();
		$ready = null !== $wpdb->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		if ( ! $ready ) {
			return new WP_Error( 'sign_in_table', __( 'WordPress could not make the database table for sign-ins.', 'wpbakery-uncode-mcp' ) );
		}
		update_option( self::OPTION, '1' );
		return true;
	}

	/** Also ends every sign-in. */
	public static function turn_off(): int {
		$ended = self::end_all();
		delete_option( self::OPTION );
		return $ended;
	}

	/* Allowing an app */

	/**
	 * The person clicked Allow.
	 *
	 * @param array $app       id and name of the app.
	 * @param string $return_to Address the code is sent to.
	 * @param string $challenge PKCE challenge.
	 * @return string Code the app trades for tokens. Not stored.
	 */
	public static function allow( int $user_id, array $app, string $return_to, string $challenge ): string {
		self::clean_up();
		$code = self::random();
		self::insert(
			array(
				'uuid'      => wp_generate_uuid4(),
				'user_id'   => $user_id,
				'name'      => mb_substr( $app['name'], 0, 100 ),
				'client'    => self::hash( $app['id'] ),
				'return_to' => self::hash( $return_to ),
				'challenge' => $challenge,
				'code_hash' => self::hash( $code ),
				'created'   => time(),
			)
		);
		return $code;
	}

	/**
	 * Trade a code for tokens.
	 *
	 * @param string|null $return_to Must be the same as before, when the app sends it.
	 * @return array|WP_Error
	 */
	public static function trade( string $code, string $client, ?string $return_to, string $verifier ) {
		$row = '' === $code ? null : self::row( 'code_hash', self::hash( $code ) );
		if ( ! $row ) {
			return self::dead();
		}
		// Only one request can use the code, even when two arrive together.
		global $wpdb;
		$first = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET code_used = 1 WHERE id = %d AND code_used = 0', $row['id'] ) ); // phpcs:ignore WordPress.DB
		$right = $first
			&& time() - (int) $row['created'] <= self::CODE_LIFE
			&& hash_equals( $row['client'], self::hash( $client ) )
			&& ( null === $return_to || hash_equals( $row['return_to'], self::hash( $return_to ) ) )
			&& 1 === preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier )
			&& hash_equals( $row['challenge'], self::encode( hash( 'sha256', $verifier, true ) ) )
			&& user_can( (int) $row['user_id'], self::CAPABILITY );
		if ( ! $right ) {
			// A second use means someone else may have the code, so what it gave ends too.
			self::remove( (int) $row['id'] );
			return self::dead();
		}
		$refresh = self::refresh_token( $row['uuid'], 1, self::random() );
		$access  = self::access_token( $refresh );
		self::change(
			(int) $row['id'],
			array(
				'generation'     => 1,
				'access_hash'    => self::hash( $access ),
				'access_expires' => time() + self::ACCESS_LIFE,
				'refresh_hash'   => self::hash( $refresh ),
				'last_used'      => time(),
			)
		);
		return array( 'access' => $access, 'refresh' => $refresh, 'expires_in' => self::ACCESS_LIFE );
	}

	/**
	 * Trade a renewal token for new tokens.
	 *
	 * @return array|WP_Error
	 */
	public static function renew( string $token, string $client ) {
		$parts = self::read_refresh( $token );
		$row   = $parts ? self::row( 'uuid', $parts['uuid'] ) : null;
		if ( ! $row || ! self::is_alive( $row ) || ! hash_equals( $row['client'], self::hash( $client ) ) ) {
			return self::dead();
		}
		$hash = self::hash( $token );
		// The next token follows from this one, so asking twice gives the same answer twice.
		$refresh = self::refresh_token( $row['uuid'], $parts['generation'] + 1, self::derive( 'next', $token ) );
		$access  = self::access_token( $refresh );
		$answer  = array( 'access' => $access, 'refresh' => $refresh );

		if ( hash_equals( $row['refresh_hash'], $hash ) ) {
			global $wpdb;
			$done = $wpdb->query( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					'UPDATE ' . self::table() . ' SET generation = %d, access_hash = %s, access_expires = %d, refresh_hash = %s, previous_hash = %s, last_used = %d WHERE id = %d AND refresh_hash = %s', // phpcs:ignore WordPress.DB
					$parts['generation'] + 1,
					self::hash( $access ),
					time() + self::ACCESS_LIFE,
					self::hash( $refresh ),
					$hash,
					time(),
					$row['id'],
					$hash
				)
			);
			if ( 1 === $done ) {
				return $answer + array( 'expires_in' => self::ACCESS_LIFE );
			}
			$row = self::row( 'uuid', $parts['uuid'] );
		}
		$left = $row ? (int) $row['access_expires'] - time() : 0;
		if ( $row && hash_equals( $row['previous_hash'], $hash ) && $left >= self::ACCESS_LIFE - self::REPEAT_WINDOW ) {
			return $answer + array( 'expires_in' => $left );
		}
		// A real but old token: it may have been copied, so nobody keeps access.
		if ( $row ) {
			self::remove( (int) $row['id'] );
		}
		return self::dead();
	}

	/** Who a token stands for, or null. */
	public static function person( string $token ): ?array {
		if ( ! str_starts_with( $token, self::ACCESS_PREFIX ) ) {
			return null;
		}
		$row = self::row( 'access_hash', self::hash( $token ) );
		if ( ! $row || (int) $row['access_expires'] < time() || ! self::is_alive( $row ) ) {
			return null;
		}
		if ( time() - (int) $row['last_used'] >= MINUTE_IN_SECONDS ) {
			self::change( (int) $row['id'], array( 'last_used' => time() ) );
		}
		return array( 'user_id' => (int) $row['user_id'], 'name' => $row['name'] );
	}

	/** The app itself signs out, with either token. */
	public static function give_back( string $token, string $client ): void {
		$parts = self::read_refresh( $token );
		$row   = $parts ? self::row( 'uuid', $parts['uuid'] ) : ( '' === $token ? null : self::row( 'access_hash', self::hash( $token ) ) );
		if ( $row && ( '' === $client || hash_equals( $row['client'], self::hash( $client ) ) ) ) {
			self::remove( (int) $row['id'] );
		}
	}

	/* Listing and ending */

	/** @return array<int, array> Finished sign-ins in the shape Connections::all() uses. */
	public static function all(): array {
		if ( ! self::is_on() ) {
			return array();
		}
		self::clean_up();
		$rows = (array) $GLOBALS['wpdb']->get_results( 'SELECT * FROM ' . self::table() . " WHERE refresh_hash <> '' ORDER BY id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map(
			static function ( array $row ): array {
				$user = get_userdata( (int) $row['user_id'] );
				return array(
					'user_id'   => (int) $row['user_id'],
					'user'      => $user ? $user->display_name : '',
					'uuid'      => $row['uuid'],
					'name'      => $row['name'],
					'created'   => (int) $row['created'],
					'last_used' => (int) $row['last_used'],
					'kind'      => 'sign_in',
				);
			},
			$rows
		);
	}

	/** @return bool Whether there was one. */
	public static function end( int $user_id, string $uuid ): bool {
		$row = self::is_on() && '' !== $uuid ? self::row( 'uuid', $uuid ) : null;
		if ( ! $row || (int) $row['user_id'] !== $user_id ) {
			return false;
		}
		self::remove( (int) $row['id'] );
		return true;
	}

	public static function end_all(): int {
		if ( ! self::is_on() ) {
			return 0;
		}
		$count = count( self::all() );
		$GLOBALS['wpdb']->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB
		return $count;
	}

	/** @param int $user_id Person. */
	public static function end_all_of( $user_id ): void {
		if ( self::is_on() ) {
			$GLOBALS['wpdb']->delete( self::table(), array( 'user_id' => (int) $user_id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * A changed password ends that person's sign-ins. WordPress also comes here to save the
	 * same password in a newer format when someone logs in, and that changes nothing.
	 *
	 * @param string $password New password.
	 * @param int    $user_id  Person.
	 * @param mixed  $old      WP_User from before.
	 */
	public static function password_set( $password, $user_id, $old = null ): void {
		if ( $old instanceof WP_User && wp_check_password( $password, $old->user_pass ) ) {
			return;
		}
		self::end_all_of( $user_id );
	}

	/* Inside */

	private static function is_alive( array $row ): bool {
		return '' !== $row['refresh_hash']
			&& time() - (int) $row['last_used'] <= self::UNUSED_LIFE
			&& user_can( (int) $row['user_id'], self::CAPABILITY );
	}

	/** Codes nobody traded, and sign-ins nobody used. */
	private static function clean_up(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . " WHERE (refresh_hash = '' AND created < %d) OR (refresh_hash <> '' AND last_used < %d)", time() - 10 * MINUTE_IN_SECONDS, time() - self::UNUSED_LIFE ) ); // phpcs:ignore WordPress.DB
	}

	private static function row( string $column, string $value ): ?array {
		global $wpdb;
		if ( '' === $value || ! in_array( $column, array( 'uuid', 'code_hash', 'access_hash' ), true ) ) {
			return null;
		}
		$quiet = $wpdb->suppress_errors();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE $column = %s", $value ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		return $row ? $row : null;
	}

	private static function insert( array $row ): void {
		$GLOBALS['wpdb']->insert( self::table(), $row ); // phpcs:ignore WordPress.DB
	}

	private static function change( int $id, array $row ): void {
		$GLOBALS['wpdb']->update( self::table(), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}

	private static function remove( int $id ): void {
		$GLOBALS['wpdb']->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}

	private static function dead(): WP_Error {
		return new WP_Error( 'invalid_grant', 'This sign-in is no longer valid. Sign in again.' );
	}

	/* Tokens */

	private static function refresh_token( string $uuid, int $generation, string $value ): string {
		$body = $uuid . '.' . $generation . '.' . $value;
		return self::REFRESH_PREFIX . $body . '.' . self::derive( 'seal', $body );
	}

	/** @return array{uuid: string, generation: int}|null Null unless this site made the token. */
	private static function read_refresh( string $token ): ?array {
		if ( 1 !== preg_match( '/^' . preg_quote( self::REFRESH_PREFIX, '/' ) . '(([0-9a-f-]{36})\.(\d{1,9})\.[\w-]{43})\.([\w-]{43})$/D', $token, $part ) || ! hash_equals( self::derive( 'seal', $part[1] ), $part[4] ) ) {
			return null;
		}
		return array( 'uuid' => $part[2], 'generation' => (int) $part[3] );
	}

	private static function access_token( string $refresh ): string {
		return self::ACCESS_PREFIX . self::derive( 'access', $refresh );
	}

	/** Cannot be worked out without the site's secret keys. */
	public static function derive( string $use, string $text ): string {
		return self::encode( hash_hmac( 'sha256', $use . '|' . $text, wp_salt( 'auth' ) . 'wumcp-sign-in', true ) );
	}

	private static function random(): string {
		return self::encode( random_bytes( 32 ) );
	}

	private static function hash( string $value ): string {
		return hash( 'sha256', $value );
	}

	public static function encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe tokens.
	}
}
