<?php
/**
 * The web side of browser sign-in: the addresses apps look for, the page where a person
 * clicks Allow, and letting a token in on the plugin's own MCP address.
 *
 * These addresses are not part of the WordPress API on purpose. Security plugins often
 * close that API to people who are not logged in, and an app without a token is one.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Sign_In_Web {
	const PAGE  = '/wumcp-sign-in';
	const SCOPE = 'edit';
	const ASKED = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );

	public static function register_hooks(): void {
		add_action( 'init', array( self::class, 'serve' ), 0 );
		add_filter( 'determine_current_user', array( self::class, 'let_in' ), 21 );
		add_filter( 'rest_post_dispatch', array( self::class, 'point_to_sign_in' ), 10, 3 );
	}

	/** The one address tokens are for. */
	public static function endpoint(): string {
		return rest_url( ltrim( WPBakery_Uncode_MCP_Connections::ROUTE, '/' ) );
	}

	private static function issuer(): string {
		return untrailingslashit( home_url() );
	}

	/* Tokens on the MCP address */

	/**
	 * @param int|false $user_id Who WordPress found so far.
	 * @return int|false
	 */
	public static function let_in( $user_id ) {
		$token = $user_id ? '' : self::sent_token();
		if ( '' === $token || ! WPBakery_Uncode_MCP_Sign_In::is_on() || ! WPBakery_Uncode_MCP_Connections::on_our_route() ) {
			return $user_id;
		}
		$person = WPBakery_Uncode_MCP_Sign_In::person( $token );
		if ( ! $person ) {
			return $user_id;
		}
		WPBakery_Uncode_MCP_Change_Log::set_connection( $person['name'] );
		return $person['user_id'];
	}

	private static function sent_token(): string {
		$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared by hash.
		return is_string( $header ) && 1 === preg_match( '/^Bearer +([\w.~+\/-]+=*)$/iD', trim( $header ), $found ) ? $found[1] : '';
	}

	/**
	 * Tells an app that is not logged in where to sign in.
	 *
	 * @param mixed           $response Answer.
	 * @param WP_REST_Server  $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function point_to_sign_in( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && 401 === $response->get_status() && WPBakery_Uncode_MCP_Connections::ROUTE === untrailingslashit( $request->get_route() ) && WPBakery_Uncode_MCP_Sign_In::is_on() ) {
			$error = '' === self::sent_token() ? '' : 'error="invalid_token", ';
			$response->header( 'WWW-Authenticate', sprintf( 'Bearer %sresource_metadata="%s", scope="%s"', $error, home_url( '/.well-known/oauth-protected-resource' ), self::SCOPE ) );
			$response->header( 'Access-Control-Expose-Headers', 'WWW-Authenticate', false );
		}
		return $response;
	}

	/* Web addresses */

	public static function serve(): void {
		if ( ! WPBakery_Uncode_MCP_Sign_In::is_on() ) {
			return;
		}
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared with fixed paths.
		if ( ! str_contains( $path, '/.well-known/' ) && ! str_contains( $path, self::PAGE ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- Checked in allow_page() for the one form a person uses.
		$answer = self::answer(
			(string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$path,
			array_filter( wp_unslash( $_GET ), 'is_string' ),
			array_filter( wp_unslash( $_POST ), 'is_string' ),
			str_ends_with( untrailingslashit( $path ), '/register' ) ? (string) file_get_contents( 'php://input', false, null, 0, 20000 ) : ''
		);
		// phpcs:enable
		if ( ! $answer ) {
			return;
		}
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		status_header( $answer['status'] );
		nocache_headers();
		foreach ( $answer['headers'] as $name => $value ) {
			header( "$name: $value" );
		}
		echo $answer['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, or HTML escaped in page().
		exit;
	}

	/**
	 * @return array{status: int, headers: array<string, string>, body: string}|null Null when the address is not ours.
	 */
	public static function answer( string $method, string $path, array $query, array $post, string $raw ): ?array {
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$path = untrailingslashit( $path );
		$mcp  = untrailingslashit( (string) wp_parse_url( self::endpoint(), PHP_URL_PATH ) );

		$about_site = array( "$home/.well-known/oauth-protected-resource", "/.well-known/oauth-protected-resource$mcp" );
		$about_door = array( "$home/.well-known/oauth-authorization-server", "$home/.well-known/openid-configuration", "/.well-known/oauth-authorization-server$home", "/.well-known/openid-configuration$home" );
		$open       = array( "$home" . self::PAGE . '/token', "$home" . self::PAGE . '/register', "$home" . self::PAGE . '/revoke' );
		if ( 'OPTIONS' === $method && in_array( $path, array_merge( $about_site, $about_door, $open ), true ) ) {
			return self::json( 204, null, array( 'Access-Control-Allow-Methods' => 'GET, POST', 'Access-Control-Allow-Headers' => 'Content-Type, Authorization, MCP-Protocol-Version' ) );
		}
		if ( in_array( $path, $about_site, true ) ) {
			return self::json(
				200,
				array(
					'resource'                 => self::endpoint(),
					'authorization_servers'    => array( self::issuer() ),
					'scopes_supported'         => array( self::SCOPE ),
					'bearer_methods_supported' => array( 'header' ),
					'resource_name'            => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				)
			);
		}
		if ( in_array( $path, $about_door, true ) ) {
			return self::json(
				200,
				array(
					'issuer'                                => self::issuer(),
					'authorization_endpoint'                => home_url( self::PAGE . '/' ),
					'token_endpoint'                        => home_url( self::PAGE . '/token' ),
					'registration_endpoint'                 => home_url( self::PAGE . '/register' ),
					'revocation_endpoint'                   => home_url( self::PAGE . '/revoke' ),
					'scopes_supported'                      => array( self::SCOPE ),
					'response_types_supported'              => array( 'code' ),
					'response_modes_supported'              => array( 'query' ),
					'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
					'token_endpoint_auth_methods_supported' => array( 'none' ),
					'code_challenge_methods_supported'      => array( 'S256' ),
					'client_id_metadata_document_supported' => true,
					'authorization_response_iss_parameter_supported' => true,
				)
			);
		}
		if ( $home . self::PAGE === $path ) {
			return self::allow_page( $method, 'POST' === $method ? $post : $query );
		}
		if ( ! in_array( $path, $open, true ) ) {
			return null;
		}
		if ( 'POST' !== $method ) {
			return self::json( 405, array( 'error' => 'invalid_request' ), array( 'Allow' => 'POST' ) );
		}
		if ( str_ends_with( $path, '/register' ) ) {
			$made = WPBakery_Uncode_MCP_Sign_In_Apps::register( json_decode( $raw, true ) );
			return is_wp_error( $made ) ? self::refuse( $made->get_error_code(), $made->get_error_message() ) : self::json( 201, $made );
		}
		if ( str_ends_with( $path, '/revoke' ) ) {
			WPBakery_Uncode_MCP_Sign_In::give_back( $post['token'] ?? '', $post['client_id'] ?? '' );
			return self::json( 200, array() );
		}
		return self::token( $post );
	}

	private static function token( array $post ): array {
		if ( ! self::is_for_us( $post ) ) {
			return self::refuse( 'invalid_target', 'The resource is not the MCP address of this site.' );
		}
		$client = $post['client_id'] ?? '';
		$type   = $post['grant_type'] ?? '';
		if ( 'authorization_code' === $type ) {
			$made = WPBakery_Uncode_MCP_Sign_In::trade( $post['code'] ?? '', $client, $post['redirect_uri'] ?? null, $post['code_verifier'] ?? '' );
		} elseif ( 'refresh_token' === $type ) {
			$made = WPBakery_Uncode_MCP_Sign_In::renew( $post['refresh_token'] ?? '', $client );
		} else {
			return self::refuse( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
		}
		return is_wp_error( $made ) ? self::refuse( $made->get_error_code(), $made->get_error_message() ) : self::json(
			200,
			array(
				'access_token'  => $made['access'],
				'token_type'    => 'Bearer',
				'expires_in'    => $made['expires_in'],
				'refresh_token' => $made['refresh'],
				'scope'         => self::SCOPE,
			)
		);
	}

	/** Older apps leave the resource out. A different one is always refused. */
	private static function is_for_us( array $asked ): bool {
		return ! isset( $asked['resource'] ) || untrailingslashit( $asked['resource'] ) === untrailingslashit( self::endpoint() );
	}

	private static function refuse( string $error, string $about ): array {
		return self::json( 400, array( 'error' => $error, 'error_description' => $about ) );
	}

	private static function json( int $status, ?array $body, array $headers = array() ): array {
		return array(
			'status'  => $status,
			'headers' => $headers + array( 'Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'Access-Control-Allow-Origin' => '*' ),
			'body'    => null === $body ? '' : (string) wp_json_encode( $body ? $body : new stdClass(), JSON_UNESCAPED_SLASHES ),
		);
	}

	/* The page */

	private static function allow_page( string $method, array $sent ): array {
		$asked = array_intersect_key( $sent, array_flip( self::ASKED ) );
		$here  = home_url( self::PAGE . '/' ) . '?' . http_build_query( $asked, '', '&', PHP_QUERY_RFC3986 );
		if ( ! is_user_logged_in() ) {
			return self::go( wp_login_url( $here ) );
		}
		$user = wp_get_current_user();
		if ( ! current_user_can( WPBakery_Uncode_MCP_Sign_In::CAPABILITY ) ) {
			/* translators: %s: person */
			return self::problem( sprintf( __( 'You are logged in as %s. That account cannot edit pages here, so it cannot connect an AI app. Ask an administrator of this site.', 'wpbakery-uncode-mcp' ), $user->display_name ), $here );
		}

		// Until the app and its return address are known to be right, nobody is sent anywhere.
		$app = WPBakery_Uncode_MCP_Sign_In_Apps::find( $asked['client_id'] ?? '' );
		if ( is_wp_error( $app ) ) {
			return self::problem( $app->get_error_message() );
		}
		$return_to = $asked['redirect_uri'] ?? '';
		if ( ! WPBakery_Uncode_MCP_Sign_In_Apps::may_return( $app, $return_to ) ) {
			return self::problem( __( 'The app asked to send you to an address that is not its own, so this was stopped. Nothing was connected.', 'wpbakery-uncode-mcp' ) );
		}
		$back = static function ( array $values ) use ( $asked, $return_to ): array {
			$values += isset( $asked['state'] ) ? array( 'state' => $asked['state'] ) : array();
			$values += array( 'iss' => self::issuer() );
			return self::go( $return_to . ( str_contains( $return_to, '?' ) ? '&' : '?' ) . http_build_query( $values, '', '&', PHP_QUERY_RFC3986 ) );
		};
		// Anyone can describe an app, so nobody is sent to its address without a click, not even with an error.
		if ( 'code' !== ( $asked['response_type'] ?? '' ) || 'S256' !== ( $asked['code_challenge_method'] ?? '' ) || 1 !== preg_match( '/^[\w-]{43}$/D', $asked['code_challenge'] ?? '' ) ) {
			return self::problem( __( 'The app asked for a kind of sign-in this site does not offer. Update the app, or use the Connect button on the plugin\'s settings page.', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! self::is_for_us( $asked ) ) {
			return self::problem( __( 'The app asked to sign in to a different site, so this was stopped. Check the address you gave the app.', 'wpbakery-uncode-mcp' ) );
		}

		// The nonce belongs to this app, address and request, so it cannot be moved to another.
		$action = 'wumcp_sign_in|' . hash( 'sha256', $app['id'] . '|' . $return_to . '|' . $asked['code_challenge'] );
		if ( 'POST' === $method ) {
			if ( ! wp_verify_nonce( $sent['_wpnonce'] ?? '', $action ) ) {
				return self::problem( __( 'This page was open too long. Start again from the app.', 'wpbakery-uncode-mcp' ) );
			}
			if ( 'allow' !== ( $sent['answer'] ?? '' ) ) {
				return $back( array( 'error' => 'access_denied' ) );
			}
			return $back( array( 'code' => WPBakery_Uncode_MCP_Sign_In::allow( $user->ID, $app, $return_to, $asked['code_challenge'] ) ) );
		}
		return self::ask( $app, $return_to, $asked, $user, $here, wp_create_nonce( $action ) );
	}

	private static function ask( array $app, string $return_to, array $asked, WP_User $user, string $here, string $nonce ): array {
		$role   = wp_roles()->roles[ reset( $user->roles ) ]['name'] ?? '';
		$person = $user->display_name . ( '' === $role ? '' : ' (' . translate_user_role( $role ) . ')' );
		$local  = WPBakery_Uncode_MCP_Sign_In_Apps::is_local( $return_to );
		$target = $local ? __( 'an app on this computer', 'wpbakery-uncode-mcp' ) : (string) wp_parse_url( $return_to, PHP_URL_HOST );
		$can    = array(
			current_user_can( 'publish_pages' ) ? __( 'edit and publish pages', 'wpbakery-uncode-mcp' ) : __( 'edit pages', 'wpbakery-uncode-mcp' ),
			current_user_can( 'upload_files' ) ? __( 'add images', 'wpbakery-uncode-mcp' ) : '',
			current_user_can( 'manage_options' ) ? __( 'change theme settings and menus', 'wpbakery-uncode-mcp' ) : '',
		);
		$fields = '';
		foreach ( $asked + array( '_wpnonce' => $nonce ) as $name => $value ) {
			$fields .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		$list = '';
		foreach ( array_filter( $can ) as $line ) {
			$list .= '<li>' . esc_html( $line ) . '</li>';
		}
		$owner = '' === $app['owner']
			? '<p class="warning">' . esc_html__( 'This app could not be verified. Continue only if you just started this yourself.', 'wpbakery-uncode-mcp' ) . '</p>'
			/* translators: %s: web address */
			: '<p>' . sprintf( esc_html__( 'Verified: this app belongs to %s.', 'wpbakery-uncode-mcp' ), '<strong>' . esc_html( $app['owner'] ) . '</strong>' ) . '</p>';
		return self::page(
			200,
			'<h1>' . sprintf(
				/* translators: 1: app, 2: person */
				esc_html__( '%1$s wants to edit this site as %2$s', 'wpbakery-uncode-mcp' ),
				'<bdi>' . esc_html( $app['name'] ) . '</bdi>',
				'<bdi>' . esc_html( $person ) . '</bdi>'
			) . '</h1>'
			. '<p>' . esc_html__( 'It can do what your account can do here:', 'wpbakery-uncode-mcp' ) . '</p><ul>' . $list . '</ul>'
			. $owner
			/* translators: %s: web address */
			. '<p>' . sprintf( esc_html__( 'You will return to: %s', 'wpbakery-uncode-mcp' ), '<strong>' . esc_html( $target ) . '</strong>' ) . '</p>'
			// Any program on the computer can use another app's id, so the check above is not enough here.
			. ( $local && '' !== $app['owner'] ? '<p>' . esc_html__( 'Continue only if you just started this yourself.', 'wpbakery-uncode-mcp' ) . '</p>' : '' )
			. '<form method="post" action="' . esc_url( home_url( self::PAGE . '/' ) ) . '">' . $fields
			. '<button name="answer" value="allow" class="main">' . esc_html__( 'Allow', 'wpbakery-uncode-mcp' ) . '</button>'
			. '<button name="answer" value="cancel">' . esc_html__( 'Cancel', 'wpbakery-uncode-mcp' ) . '</button></form>'
			. self::someone_else( $here )
			. '<p class="small">' . esc_html__( 'You can end this at any time in WordPress, on your profile page.', 'wpbakery-uncode-mcp' ) . '</p>'
		);
	}

	private static function someone_else( string $here ): string {
		/* translators: %s: person */
		return '<p class="small">' . esc_html( sprintf( __( 'Not %s?', 'wpbakery-uncode-mcp' ), wp_get_current_user()->display_name ) ) . ' <a href="' . esc_url( wp_logout_url( $here ) ) . '">' . esc_html__( 'Log in as someone else', 'wpbakery-uncode-mcp' ) . '</a></p>';
	}

	private static function problem( string $text, string $here = '' ): array {
		return self::page( 400, '<h1>' . esc_html__( 'Not connected', 'wpbakery-uncode-mcp' ) . '</h1><p>' . esc_html( $text ) . '</p>' . ( '' === $here ? '' : self::someone_else( $here ) ) );
	}

	private static function go( string $url ): array {
		return array( 'status' => 303, 'headers' => array( 'Location' => $url, 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store' ), 'body' => '' );
	}

	/** @param string $content Escaped HTML. */
	private static function page( int $status, string $content ): array {
		$css = ':root{color-scheme:light dark;--back:#f0f0f1;--card:#fff;--text:#1d2327;--line:#c3c4c7;--main:#2271b1;--main-text:#fff;--warn:#fcf0e3;--warn-line:#b45309}'
			. '@media(prefers-color-scheme:dark){:root{--back:#101214;--card:#1d2125;--text:#eceff2;--line:#50575e;--main:#72aee6;--main-text:#101214;--warn:#3a2a14;--warn-line:#f0a04b}}'
			. '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;background:var(--back);color:var(--text);font:16px/1.5 system-ui,sans-serif}'
			. 'main{width:100%;max-width:460px;padding:28px;background:var(--card);border:1px solid var(--line);border-radius:10px;overflow-wrap:anywhere}'
			. 'header{margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--line)}h1{margin:0 0 16px;font-size:22px;line-height:1.3}p,ul{margin:0 0 12px}ul{padding-left:22px}'
			. '.warning{padding:10px 14px;background:var(--warn);border-left:4px solid var(--warn-line)}form{display:flex;flex-wrap:wrap;gap:10px;margin:22px 0}'
			. 'button{flex:1 1 140px;min-height:46px;padding:0 18px;font:inherit;color:inherit;background:none;border:1px solid var(--line);border-radius:6px;cursor:pointer}'
			. 'button.main{background:var(--main);border-color:var(--main);color:var(--main-text);font-weight:600}button:focus-visible,a:focus-visible{outline:3px solid var(--main);outline-offset:2px}'
			. 'a{color:var(--main)}.small{font-size:14px;margin-bottom:6px}';
		$name = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST ) . untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return array(
			'status'  => $status,
			'headers' => array(
				'Content-Type'            => 'text/html; charset=utf-8',
				'Cache-Control'           => 'no-store',
				// No form-action: browsers would then block the way back to the app.
				'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-" . base64_encode( hash( 'sha256', $css, true ) ) . "'; base-uri 'none'; frame-ancestors 'none'", // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSP hash.
				'X-Frame-Options'         => 'DENY',
				'X-Content-Type-Options'  => 'nosniff',
				'Referrer-Policy'         => 'no-referrer',
			),
			'body'    => '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="robots" content="noindex"><title>'
				. esc_html( sprintf( /* translators: %s: site name */ __( 'Connect an app to %s', 'wpbakery-uncode-mcp' ), $name ) ) . '</title><style>' . $css . '</style></head><body><main><header><strong>' . esc_html( $name ) . '</strong><br>' . esc_html( $host ) . '</header>' . $content . '</main></body></html>',
		);
	}
}
