<?php
/**
 * Finds out which app is asking to sign in, and where it may send people back to.
 *
 * New way: the app's id is a web address that describes it, so its owner is known.
 * Old way: the app describes itself, and gets an id back that holds that description
 * with this site's seal. Nothing is stored for it, and nothing in it is verified.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Sign_In_Apps {
	const SEALED       = 'wumcp.';
	const MAX_SIZE     = 20480;
	const MAX_RETURNS  = 20;
	const APP_SCHEMES  = array( 'cursor', 'vscode', 'vscode-insiders' );
	const LOCAL_HOSTS  = array( 'localhost', '127.0.0.1', '[::1]' );

	/**
	 * @param string $id Id the app sent. An address is fetched, so only call this for someone who may use sign-in.
	 * @return array{id: string, name: string, returns: string[], owner: string}|WP_Error owner is '' when not verified.
	 */
	public static function find( string $id ) {
		$app = str_starts_with( $id, self::SEALED ) ? self::unseal( $id ) : self::fetch( $id );
		return $app ?? new WP_Error( 'unknown_app', __( 'This site does not know the app that sent you here. Start again from the app.', 'wpbakery-uncode-mcp' ) );
	}

	/**
	 * Old way: an app introduces itself.
	 *
	 * @param mixed $about Decoded JSON it sent.
	 * @return array|WP_Error The answer.
	 */
	public static function register( $about ) {
		$app = self::check( $about );
		if ( is_wp_error( $app ) ) {
			return $app;
		}
		$body = WPBakery_Uncode_MCP_Sign_In::encode( (string) wp_json_encode( array( 'n' => $app['name'], 'r' => $app['returns'] ), JSON_UNESCAPED_SLASHES ) );
		$id   = self::SEALED . $body . '.' . WPBakery_Uncode_MCP_Sign_In::derive( 'app', $body );
		if ( strlen( $id ) > 3000 ) {
			return new WP_Error( 'invalid_client_metadata', 'Too many or too long redirect_uris.' );
		}
		return array(
			'client_id'                  => $id,
			'client_id_issued_at'        => time(),
			'client_name'                => $app['name'],
			'redirect_uris'              => $app['returns'],
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => 'none',
		);
	}

	/** Whether the app may send people to this address. */
	public static function may_return( array $app, string $address ): bool {
		if ( in_array( $address, $app['returns'], true ) ) {
			return true;
		}
		// An app on the person's own computer picks a free port each time.
		$plain = static function ( string $url ): string {
			$parts = wp_parse_url( $url );
			return is_array( $parts ) && self::is_local( $url ) ? $parts['host'] . '|' . ( $parts['path'] ?? '' ) . '|' . ( $parts['query'] ?? '' ) : '';
		};
		$wanted = self::is_return_address( $address ) ? $plain( $address ) : '';
		return '' !== $wanted && in_array( $wanted, array_map( $plain, $app['returns'] ), true );
	}

	/** An address on the person's own computer. */
	public static function is_local( string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && 'http' === ( $parts['scheme'] ?? '' ) && in_array( $parts['host'] ?? '', self::LOCAL_HOSTS, true );
	}

	private static function is_return_address( string $url ): bool {
		if ( '' === $url || strlen( $url ) > 1000 || 1 === preg_match( '/[^\x21-\x7e]|[\\\\<>"#]/', $url ) ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || '' === ( $parts['host'] ?? '' ) ) {
			return false;
		}
		return 'https' === ( $parts['scheme'] ?? '' ) || self::is_local( $url ) || in_array( $parts['scheme'] ?? '', self::APP_SCHEMES, true );
	}

	/**
	 * @param mixed $about Description of an app, from anywhere.
	 * @return array{name: string, returns: string[]}|WP_Error
	 */
	private static function check( $about ) {
		$returns = is_array( $about ) && is_array( $about['redirect_uris'] ?? null ) ? array_values( $about['redirect_uris'] ) : array();
		if ( ! $returns || count( $returns ) > self::MAX_RETURNS || array_filter( $returns, static fn( $url ) => ! is_string( $url ) || ! self::is_return_address( $url ) ) ) {
			return new WP_Error( 'invalid_redirect_uri', 'redirect_uris must be https addresses, or http on localhost.' );
		}
		$name = is_string( $about['client_name'] ?? null ) ? wp_check_invalid_utf8( $about['client_name'], true ) : '';
		// Hidden and direction-changing characters could make one name look like another.
		$name = trim( (string) preg_replace( '/[\p{C}\s]+/u', ' ', $name ) );
		return array(
			'name'    => '' === $name ? __( 'Unnamed app', 'wpbakery-uncode-mcp' ) : mb_substr( $name, 0, 60 ),
			'returns' => $returns,
		);
	}

	private static function unseal( string $id ): ?array {
		$parts = explode( '.', $id );
		if ( 3 !== count( $parts ) || ! hash_equals( WPBakery_Uncode_MCP_Sign_In::derive( 'app', $parts[1] ), $parts[2] ) ) {
			return null;
		}
		$about = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL-safe id.
		return is_array( $about ) ? array( 'id' => $id, 'name' => $about['n'], 'returns' => $about['r'], 'owner' => '' ) : null;
	}

	/** @return array|WP_Error|null */
	private static function fetch( string $id ) {
		$parts = wp_parse_url( $id );
		$host  = is_array( $parts ) ? strtolower( $parts['host'] ?? '' ) : '';
		if ( strlen( $id ) > 500 || 1 === preg_match( '/[^\x21-\x7e]|[\\\\#]/', $id ) || 'https' !== ( $parts['scheme'] ?? '' ) || ! str_contains( $host, '.' ) || in_array( $parts['path'] ?? '/', array( '', '/' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return null;
		}
		$key   = 'wumcp_app_' . hash( 'sha256', $id );
		$about = get_transient( $key );
		if ( ! is_array( $about ) ) {
			$failed = new WP_Error( 'app_not_checked', sprintf( /* translators: %s: web address */ __( 'This site could not check the app at %s, so it cannot let it in. Try again in a few minutes. If it keeps happening, the host may be blocking outgoing requests.', 'wpbakery-uncode-mcp' ), $host ) );
			if ( ! self::is_public( $host ) ) {
				return $failed;
			}
			$reply = wp_safe_remote_get( $id, array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => self::MAX_SIZE + 1, 'headers' => array( 'Accept' => 'application/json' ), 'user-agent' => 'WordPress MCP sign-in' ) );
			$body  = is_wp_error( $reply ) || 200 !== wp_remote_retrieve_response_code( $reply ) ? '' : wp_remote_retrieve_body( $reply );
			$about = '' !== $body && strlen( $body ) <= self::MAX_SIZE ? json_decode( $body, true ) : null;
			if ( ! is_array( $about ) || ( $about['client_id'] ?? null ) !== $id || is_wp_error( self::check( $about ) ) ) {
				return $failed;
			}
			$about = array_intersect_key( $about, array( 'client_name' => 1, 'redirect_uris' => 1 ) );
			set_transient( $key, $about, DAY_IN_SECONDS );
		}
		$app = self::check( $about );
		return is_wp_error( $app ) ? null : array( 'id' => $id, 'owner' => $host ) + $app;
	}

	/** Not an address inside the host's own network. */
	private static function is_public( string $host ): bool {
		$found = array();
		if ( function_exists( 'dns_get_record' ) ) {
			foreach ( (array) @dns_get_record( $host, DNS_A | DNS_AAAA ) as $record ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Warns when a name is unknown.
				$found[] = $record['ip'] ?? $record['ipv6'] ?? '';
			}
		}
		$found   = array_filter( $found );
		$found   = $found ? $found : array_filter( (array) gethostbynamel( $host ) );
		$private = array_filter( $found, static fn( $ip ) => false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
		return $found && ! $private;
	}
}
