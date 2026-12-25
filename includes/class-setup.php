<?php
/**
 * First steps on a new site: opens the setup page once, and gets the MCP Adapter.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Setup {
	const WELCOME = 'wumcp_welcome';
	const PROBLEM = 'wumcp_setup_problem_';
	const ADAPTER = 'mcp-adapter';

	public static function register_hooks(): void {
		register_activation_hook( WPBAKERY_UNCODE_MCP_DIR . 'wpbakery-uncode-mcp.php', array( self::class, 'activated' ) );
		add_action( 'admin_init', array( self::class, 'welcome' ) );
		add_action( 'admin_post_wumcp_adapter', array( self::class, 'handle_adapter' ) );
		add_filter( 'plugin_action_links_' . WPBAKERY_UNCODE_MCP_BASENAME, array( self::class, 'settings_link' ) );
	}

	public static function page_url(): string {
		return admin_url( 'options-general.php?page=wpbakery-uncode-mcp' );
	}

	/** @param bool $network Whether for all sites of a network. */
	public static function activated( $network = false ): void {
		if ( ! $network ) {
			set_transient( self::WELCOME, get_current_user_id(), 5 * MINUTE_IN_SECONDS );
		}
	}

	/** Opens the setup page for the person who just activated the plugin. */
	public static function welcome(): void {
		$who = (int) get_transient( self::WELCOME );
		if ( ! $who || get_current_user_id() !== $who || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( self::WELCOME );
		// Several plugins at once: WordPress has its own page to show for that.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * @param string[] $links Links under the plugin's name.
	 * @return string[]
	 */
	public static function settings_link( $links ): array {
		return array_merge( array( '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'wpbakery-uncode-mcp' ) . '</a>' ), (array) $links );
	}

	public static function has_adapter(): bool {
		return class_exists( '\\WP\\MCP\\Core\\McpAdapter' );
	}

	public static function may_add_adapter(): bool {
		return current_user_can( 'activate_plugins' ) && ( '' !== self::find_adapter() || current_user_can( 'install_plugins' ) );
	}

	/** What went wrong last time, shown once. */
	public static function take_problem(): string {
		$key     = self::PROBLEM . get_current_user_id();
		$problem = (string) get_transient( $key );
		delete_transient( $key );
		return $problem;
	}

	public static function handle_adapter(): void {
		check_admin_referer( 'wumcp_adapter' );
		$done = self::may_add_adapter() ? self::add_adapter() : new WP_Error( 'forbidden', __( 'Your account cannot install plugins here. Ask an administrator.', 'wpbakery-uncode-mcp' ) );
		if ( is_wp_error( $done ) ) {
			set_transient( self::PROBLEM . get_current_user_id(), $done->get_error_message(), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Installs the MCP Adapter from WordPress.org if needed, and activates it.
	 *
	 * @return true|WP_Error
	 */
	public static function add_adapter() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = self::find_adapter();
		if ( '' === $file ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			$about = plugins_api( 'plugin_information', array( 'slug' => self::ADAPTER, 'fields' => array( 'sections' => false ) ) );
			if ( is_wp_error( $about ) ) {
				return $about;
			}
			$skin   = new WP_Ajax_Upgrader_Skin();
			$result = ( new Plugin_Upgrader( $skin ) )->install( $about->download_link );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $skin->get_errors()->has_errors() ) {
				return new WP_Error( 'adapter_install', $skin->get_error_messages() );
			}
			$file = true === $result ? self::find_adapter() : '';
			if ( '' === $file ) {
				return new WP_Error( 'adapter_install', __( 'This host does not let WordPress install plugins by itself.', 'wpbakery-uncode-mcp' ) );
			}
		}
		$done = activate_plugin( $file, '', is_plugin_active_for_network( WPBAKERY_UNCODE_MCP_BASENAME ) );
		return is_wp_error( $done ) ? $done : true;
	}

	/** The adapter's main file, whatever its folder is called, or ''. */
	private static function find_adapter(): string {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_clean_plugins_cache( false );
		foreach ( get_plugins() as $file => $about ) {
			if ( self::ADAPTER . '.php' === basename( $file ) && 'mcp-adapter' === $about['TextDomain'] ) {
				return $file;
			}
		}
		return '';
	}
}
