<?php
/**
 * New versions, shown on Dashboard > Updates like any other plugin.
 *
 * bin/release.mjs puts the zip and a small update.json on a GitHub release. WordPress
 * asks here because of the "Update URI" line in the main file.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Updates {
	const REPO = 'https://github.com/youngrichu/wpbakery-uncode-mcp';
	const SLUG = 'wpbakery-uncode-mcp';

	public static function register_hooks(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'offer' ), 10, 3 );
		add_filter( 'plugins_api', array( self::class, 'details' ), 10, 3 );
	}

	/**
	 * @param array|false $update      What another plugin already answered.
	 * @param array       $plugin_data Header of the plugin asked about.
	 * @param string      $plugin_file Plugin asked about.
	 * @return array|false
	 */
	public static function offer( $update, $plugin_data, $plugin_file ) {
		if ( WPBAKERY_UNCODE_MCP_BASENAME !== $plugin_file ) {
			return $update;
		}
		$latest = self::latest();
		return $latest ? array(
			'id'           => self::REPO,
			'slug'         => self::SLUG,
			'version'      => $latest['version'],
			'url'          => self::REPO,
			'package'      => $latest['package'],
			'requires'     => $latest['requires'],
			'requires_php' => $latest['requires_php'],
			'tested'       => $latest['tested'],
		) : $update;
	}

	/**
	 * The "View details" window. Without this WordPress would look on WordPress.org.
	 *
	 * @param mixed  $result What another plugin already answered.
	 * @param string $action What is asked.
	 * @param object $args   About which plugin.
	 * @return mixed
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$latest = self::latest();
		if ( ! $latest ) {
			return new WP_Error( 'wumcp_no_details', __( 'GitHub could not be reached. Try again later.', 'wpbakery-uncode-mcp' ) );
		}
		return (object) array(
			'name'          => 'MCP Tools for WPBakery + Uncode',
			'slug'          => self::SLUG,
			'version'       => $latest['version'],
			'author'        => 'Habtamu Endalamaw',
			'homepage'      => self::REPO,
			'requires'      => $latest['requires'],
			'requires_php'  => $latest['requires_php'],
			'tested'        => $latest['tested'],
			'download_link' => $latest['package'],
			'sections'      => array( 'changelog' => wpautop( esc_html( $latest['notes'] ) ) ),
		);
	}

	/** @return array<string, string>|null Null when GitHub gives no usable answer. */
	private static function latest(): ?array {
		// WordPress would otherwise send this site's address along.
		$reply = wp_safe_remote_get( self::REPO . '/releases/latest/download/update.json', array( 'timeout' => 8, 'user-agent' => 'WordPress plugin update', 'limit_response_size' => 50000 ) );
		$data  = is_wp_error( $reply ) || 200 !== wp_remote_retrieve_response_code( $reply ) ? null : json_decode( wp_remote_retrieve_body( $reply ), true );
		if ( ! is_array( $data ) || ! is_string( $data['version'] ?? null ) || 1 !== preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] ) ) {
			return null;
		}
		$latest = array( 'version' => $data['version'] );
		foreach ( array( 'requires', 'requires_php', 'tested', 'notes' ) as $key ) {
			$latest[ $key ] = is_string( $data[ $key ] ?? null ) ? $data[ $key ] : '';
		}
		// Never taken from the file, so it can only be a release of this plugin.
		$latest['package'] = self::REPO . "/releases/download/v{$latest['version']}/" . self::SLUG . '.zip';
		return $latest;
	}
}
