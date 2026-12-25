<?php
/**
 * Logins that AI apps use to reach this plugin's MCP address.
 *
 * Each one is a WordPress Application Password carrying our APP_ID. WordPress
 * hashes it, records when it was last used and stops it when it is deleted, so
 * nothing is stored here.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Connections {
	/** Marks our passwords. Changing it would lift the limit on existing ones. */
	const APP_ID = '5d0c6f1e-3b7a-4c52-9e84-7a1f2b9d6c30';
	const ROUTE  = '/mcp/wpbakery-uncode-mcp-server';

	/**
	 * Called as the plugin file loads, so the limit holds even when WPBakery or
	 * the MCP Adapter is missing and the rest of the plugin does not start.
	 */
	public static function register_hooks(): void {
		add_action( 'wp_authenticate_application_password_errors', array( self::class, 'limit_to_plugin' ), 10, 3 );
		register_deactivation_hook( WPBAKERY_UNCODE_MCP_DIR . 'wpbakery-uncode-mcp.php', array( self::class, 'remove_all' ) );
	}

	/**
	 * Refuses our passwords anywhere but the plugin's own address.
	 *
	 * Uses the route WordPress itself will serve, not the request URL, which can
	 * hold any text.
	 *
	 * @param WP_Error $error Error object that WordPress checks afterwards.
	 * @param mixed    $user  User signing in.
	 * @param array    $item  Application Password details.
	 */
	public static function limit_to_plugin( $error, $user, $item ): void {
		if ( self::APP_ID !== ( $item['app_id'] ?? '' ) ) {
			return;
		}

		if ( ! self::on_our_route() ) {
			$error->add( 'connection_limited', __( 'This login only works with the WPBakery + Uncode MCP address.', 'wpbakery-uncode-mcp' ), array( 'status' => 403 ) );
		}
	}

	/** Whether WordPress is answering at the plugin's own address. */
	public static function on_our_route(): bool {
		$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		return defined( 'REST_REQUEST' ) && REST_REQUEST && is_string( $route ) && self::ROUTE === untrailingslashit( $route );
	}

	/**
	 * Why the current user cannot connect an app here, or '' when they can.
	 */
	public static function unavailable_reason(): string {
		if ( is_multisite() && ! array_key_exists( WPBAKERY_UNCODE_MCP_BASENAME, (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) {
			return __( 'On WordPress multisite, logins are shared between all sites. Activate this plugin for the whole network first, so its logins stay limited to it everywhere.', 'wpbakery-uncode-mcp' );
		}
		if ( wp_is_application_passwords_available_for_user( get_current_user_id() ) ) {
			return '';
		}
		if ( ! wp_is_application_passwords_supported() ) {
			return __( 'WordPress only allows app logins over HTTPS. Set up HTTPS for this site first.', 'wpbakery-uncode-mcp' );
		}
		if ( defined( 'WORDFENCE_VERSION' ) ) {
			return __( 'App logins are switched off, most likely by Wordfence. Go to Wordfence > All Options > Brute Force Protection, turn off "Disable WordPress application passwords", save, then reload this page.', 'wpbakery-uncode-mcp' );
		}
		return __( 'App logins (WordPress Application Passwords) are switched off, usually by a security plugin or the host. Allow them for your user, then reload this page.', 'wpbakery-uncode-mcp' );
	}

	/**
	 * @param string $name Label shown in the connection list.
	 * @return array{uuid: string, name: string, auth: string}|WP_Error auth is the only copy of the login.
	 */
	public static function create( string $name ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Only an administrator can connect an AI app.', 'wpbakery-uncode-mcp' ) );
		}
		$reason = self::unavailable_reason();
		if ( '' !== $reason ) {
			return new WP_Error( 'connections_unavailable', $reason );
		}

		$user = wp_get_current_user();
		$name = trim( sanitize_text_field( $name ) );
		$made = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array(
				'name'   => '' === $name ? __( 'AI app', 'wpbakery-uncode-mcp' ) : $name,
				'app_id' => self::APP_ID,
			)
		);
		if ( is_wp_error( $made ) ) {
			return $made;
		}

		return array(
			'uuid' => $made[1]['uuid'],
			'name' => $made[1]['name'],
			'auth' => base64_encode( $user->user_login . ':' . $made[0] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Basic auth format.
		);
	}

	/**
	 * Connections of every user the current user may edit, newest first.
	 *
	 * @return array<int, array{user_id: int, user: string, uuid: string, name: string, created: int, last_used: int, kind: string}> kind is button or sign_in.
	 */
	public static function all(): array {
		$list = array();
		foreach ( self::find() as $found ) {
			list( $user_id, $item ) = $found;
			if ( ! current_user_can( 'edit_user', $user_id ) ) {
				continue;
			}
			$user   = get_userdata( $user_id );
			$list[] = array(
				'user_id'   => $user_id,
				'user'      => $user ? $user->display_name : '',
				'uuid'      => (string) $item['uuid'],
				'name'      => (string) $item['name'],
				'created'   => (int) $item['created'],
				'last_used' => (int) $item['last_used'],
				'kind'      => 'button',
			);
		}
		foreach ( WPBakery_Uncode_MCP_Sign_In::all() as $sign_in ) {
			if ( current_user_can( 'edit_user', $sign_in['user_id'] ) ) {
				$list[] = $sign_in;
			}
		}
		usort( $list, static fn( $a, $b ) => $b['created'] <=> $a['created'] );
		return $list;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function disconnect( int $user_id, string $uuid ) {
		// People may always end their own browser sign-ins.
		$allowed = get_current_user_id() === $user_id && $user_id || current_user_can( 'manage_options' ) && current_user_can( 'edit_user', $user_id );
		if ( $allowed && WPBakery_Uncode_MCP_Sign_In::end( $user_id, $uuid ) ) {
			return true;
		}
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return new WP_Error( 'forbidden', __( 'You cannot remove this connection.', 'wpbakery-uncode-mcp' ) );
		}
		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! $item || self::APP_ID !== ( $item['app_id'] ?? '' ) ) {
			return new WP_Error( 'connection_not_found', __( 'That connection no longer exists.', 'wpbakery-uncode-mcp' ) );
		}
		return WP_Application_Passwords::delete_application_password( $user_id, $uuid );
	}

	/**
	 * Deletes every connection. Runs on deactivation, because without the plugin
	 * nothing would limit these logins to its address.
	 *
	 * @return int How many were deleted.
	 */
	public static function remove_all(): int {
		$removed = WPBakery_Uncode_MCP_Sign_In::end_all();
		foreach ( self::find() as $found ) {
			$removed += true === WP_Application_Passwords::delete_application_password( $found[0], $found[1]['uuid'] ) ? 1 : 0;
		}
		return $removed;
	}

	/**
	 * Short name for this site in an AI app, so several sites do not clash.
	 */
	public static function site_name( string $url ): string {
		$parts = wp_parse_url( $url );
		$host  = preg_replace( '/^www\./', '', strtolower( (string) ( $parts['host'] ?? '' ) ) );
		$name  = $host . '-' . ( $parts['port'] ?? '' ) . '-' . strtolower( $parts['path'] ?? '' );
		$name  = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $name ), '-' );
		$name  = trim( substr( $name, 0, 30 ), '-' );
		return '' === $name ? 'wordpress-site' : $name;
	}

	/**
	 * @return array<int, array{0: int, 1: array}> User id and password details of each connection.
	 */
	private static function find(): array {
		$found = array();
		$users = get_users(
			array(
				'blog_id'  => 0,
				'fields'   => 'ID',
				'meta_key' => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		foreach ( $users as $user_id ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
				if ( self::APP_ID === ( $item['app_id'] ?? '' ) ) {
					$found[] = array( (int) $user_id, $item );
				}
			}
		}
		return $found;
	}
}
