<?php
/**
 * Admin settings page for WPBakery + Uncode MCP.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-tool-catalog.php';

class WPBakery_Uncode_MCP_Admin {
	const PAGE_SLUG = 'wpbakery-uncode-mcp';
	const SETTINGS_GROUP = 'wpbakery_uncode_mcp_settings';

	/**
	 * @var string
	 */
	private $hook_suffix = '';

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wumcp_connect', array( $this, 'handle_connect' ) );
		add_action( 'wp_ajax_wumcp_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'wp_ajax_wumcp_sign_in', array( $this, 'handle_sign_in' ) );
		add_action( 'show_user_profile', array( $this, 'render_profile' ) );
		add_action( 'admin_post_wumcp_end_sign_in', array( $this, 'handle_end_own' ) );
	}

	public function add_settings_page(): void {
		$this->hook_suffix = add_options_page(
			__( 'MCP Tools for WPBakery + Uncode', 'wpbakery-uncode-mcp' ),
			__( 'WPBakery MCP', 'wpbakery-uncode-mcp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			WPBAKERY_UNCODE_MCP_DISABLED_TOOLS_OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_disabled_tools' ),
			)
		);
	}

	/**
	 * @param mixed $input Raw enabled tools list from form.
	 * @return array
	 */
	public function sanitize_disabled_tools( $input ): array {
		$enabled = array();
		if ( is_array( $input ) ) {
			$enabled = array_map( 'sanitize_text_field', $input );
		}

		$all = $this->get_all_tool_slugs();
		return array_values( array_diff( $all, $enabled ) );
	}

	public function enqueue_assets( string $hook ): void {
		if ( $hook !== $this->hook_suffix ) {
			return;
		}

		wp_add_inline_style( 'wp-admin', '.wpbakery-uncode-mcp-wrap .card{max-width:none}.wpbakery-uncode-mcp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px}.wpbakery-uncode-mcp-code{white-space:pre;overflow:auto;background:#0f172a;color:#e2e8f0;padding:12px;border-radius:8px;font-size:12px}.wpbakery-uncode-mcp-kv{display:grid;grid-template-columns:180px 1fr;gap:8px;align-items:center}.wpbakery-uncode-mcp-tool{display:flex;gap:12px;padding:8px 0;border-bottom:1px solid #eee}.wpbakery-uncode-mcp-tool:last-child{border-bottom:none}.wpbakery-uncode-mcp-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.wpbakery-uncode-mcp-password-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.wpbakery-uncode-mcp-password-row input{flex:1 1 280px}.wpbakery-uncode-mcp-warning{margin-top:12px;padding:12px 14px;border-left:4px solid #b45309;background:#fff7ed;color:#7c2d12;border-radius:6px}.wpbakery-uncode-mcp-scroll{overflow-x:auto}.wpbakery-uncode-mcp-changes td{overflow-wrap:anywhere}@media(max-width:600px){.wpbakery-uncode-mcp-changes thead{display:none}.wpbakery-uncode-mcp-changes td{display:block;padding:4px 10px}}.wpbakery-uncode-mcp-wrap [hidden]{display:none}.wpbakery-uncode-mcp-wrap .card{padding:16px;margin-top:12px}.wpbakery-uncode-mcp-apps{display:flex;gap:8px 20px;flex-wrap:wrap;margin:12px 0}@media(max-width:600px){.wpbakery-uncode-mcp-kv{grid-template-columns:1fr}}.wpbakery-uncode-mcp-wrap .card{min-width:0;box-sizing:border-box}.wpbakery-uncode-mcp-code.is-wrapped{white-space:pre-wrap;overflow-wrap:anywhere}' );

		wp_enqueue_script( 'wumcp-client-setup', WPBAKERY_UNCODE_MCP_URL . 'assets/client-setup.js', array(), WPBAKERY_UNCODE_MCP_VERSION, true );
		wp_enqueue_script( 'wumcp-connect', WPBAKERY_UNCODE_MCP_URL . 'assets/connect.js', array( 'wumcp-client-setup' ), WPBAKERY_UNCODE_MCP_VERSION, true );
		wp_add_inline_script(
			'wumcp-connect',
			'window.wumcpConfig = ' . wp_json_encode(
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'wumcp_connections' ),
					'endpoint' => rest_url( ltrim( WPBakery_Uncode_MCP_Connections::ROUTE, '/' ) ),
					'apps'     => $this->apps(),
					'settings' => admin_url( 'options-general.php?page=' . self::PAGE_SLUG ),
					'siteName' => WPBakery_Uncode_MCP_Connections::site_name( home_url() ),
					'signIn'   => array(
						'about' => home_url( '/.well-known/oauth-protected-resource' ),
						'door'  => home_url( '/.well-known/oauth-authorization-server' ),
						'token' => home_url( WPBakery_Uncode_MCP_Sign_In_Web::PAGE . '/token' ),
					),
				)
			) . ';',
			'before'
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab      = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'connection'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$disabled = wpbakery_uncode_mcp_get_disabled_tools();
		$endpoint         = rest_url( 'mcp/wpbakery-uncode-mcp-server' );
		$has_server_basic_auth = isset( $_SERVER['PHP_AUTH_USER'] ) || isset( $_SERVER['PHP_AUTH_PW'] );
		?>
		<div class="wrap wpbakery-uncode-mcp-wrap">
			<h1><?php esc_html_e( 'MCP Tools for WPBakery + Uncode', 'wpbakery-uncode-mcp' ); ?></h1>
			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=connection' ) ); ?>" class="nav-tab <?php echo esc_attr( 'connection' === $tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Connection', 'wpbakery-uncode-mcp' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=changes' ) ); ?>" class="nav-tab <?php echo esc_attr( 'changes' === $tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Changes', 'wpbakery-uncode-mcp' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=tools' ) ); ?>" class="nav-tab <?php echo esc_attr( 'tools' === $tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Tools', 'wpbakery-uncode-mcp' ); ?></a>
			</h2>

			<?php if ( 'changes' === $tab ) : ?>
				<?php $this->render_changes(); ?>
			<?php elseif ( 'tools' === $tab ) : ?>
				<form method="post" action="options.php" class="card" style="padding:16px;">
					<?php settings_fields( self::SETTINGS_GROUP ); ?>
					<p><?php esc_html_e( 'Toggle MCP tools on/off. Disabled tools are not registered in the MCP server.', 'wpbakery-uncode-mcp' ); ?></p>
					<div class="wpbakery-uncode-mcp-actions">
						<button type="button" class="button" id="wpbakery-mcp-enable-all"><?php esc_html_e( 'Enable All', 'wpbakery-uncode-mcp' ); ?></button>
						<button type="button" class="button" id="wpbakery-mcp-disable-all"><?php esc_html_e( 'Disable All', 'wpbakery-uncode-mcp' ); ?></button>
					</div>
					<?php foreach ( $this->get_tool_groups() as $group_label => $tools ) : ?>
						<h3><?php echo esc_html( $group_label ); ?></h3>
						<?php foreach ( $tools as $slug ) : ?>
							<?php $enabled = ! in_array( $slug, $disabled, true ); ?>
							<label class="wpbakery-uncode-mcp-tool">
								<input type="checkbox" name="<?php echo esc_attr( WPBAKERY_UNCODE_MCP_DISABLED_TOOLS_OPTION ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $enabled ); ?> />
								<span><code><?php echo esc_html( $slug ); ?></code></span>
							</label>
						<?php endforeach; ?>
					<?php endforeach; ?>
					<?php submit_button( __( 'Save Changes', 'wpbakery-uncode-mcp' ) ); ?>
				</form>
			<?php else : ?>
				<?php if ( $this->render_checklist() ) : ?>
				<?php $this->render_sign_in(); ?>
				<?php $this->render_connect_panel( $endpoint, $has_server_basic_auth ); ?>
				<?php $this->render_connections(); ?>
				<?php $this->render_manual_setup( $endpoint ); ?>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @return array<string, string> Ids used by assets/client-setup.js => labels.
	 */
	private function apps(): array {
		return array(
			'claude-code'    => 'Claude Code',
			'claude-desktop' => 'Claude Desktop / web',
			'cursor'         => 'Cursor',
			'codex'          => 'Codex',
			'hub'            => 'WP Hub',
			'other'          => __( 'Other', 'wpbakery-uncode-mcp' ),
		);
	}

	public function handle_connect(): void {
		check_ajax_referer( 'wumcp_connections' );
		$made = WPBakery_Uncode_MCP_Connections::create( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) );
		if ( is_wp_error( $made ) ) {
			wp_send_json_error( array( 'message' => $made->get_error_message() ) );
		}

		nocache_headers();
		$row = array();
		foreach ( WPBakery_Uncode_MCP_Connections::all() as $connection ) {
			if ( $made['uuid'] === $connection['uuid'] ) {
				$row = $this->connection_cells( $connection );
			}
		}
		wp_send_json_success( $made + array( 'user_id' => get_current_user_id(), 'row' => $row ) );
	}

	public function handle_disconnect(): void {
		check_ajax_referer( 'wumcp_connections' );
		$done = WPBakery_Uncode_MCP_Connections::disconnect( absint( $_POST['user_id'] ?? 0 ), sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) ) );
		// Already gone is what was asked for.
		if ( is_wp_error( $done ) && 'connection_not_found' !== $done->get_error_code() ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
		}
		wp_send_json_success();
	}

	/**
	 * What this site needs before an AI app can connect, with a button for what can be fixed here.
	 *
	 * @return bool Whether the needed parts are there.
	 */
	private function render_checklist(): bool {
		$adapter  = WPBakery_Uncode_MCP_Setup::has_adapter();
		$builder  = defined( 'WPB_VC_VERSION' );
		$problem  = WPBakery_Uncode_MCP_Setup::take_problem();
		$line     = static function ( bool $ok, string $done, string $todo ): void {
			echo '<li>' . ( $ok ? '&#10003; ' . esc_html( $done ) : '<strong>' . esc_html( $todo ) . '</strong>' );
		};
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Setup', 'wpbakery-uncode-mcp' ); ?></h2>
			<ul>
				<?php $line( $builder, __( 'WPBakery is active.', 'wpbakery-uncode-mcp' ), __( 'WPBakery is missing. Install and activate the copy that came with your theme.', 'wpbakery-uncode-mcp' ) ); ?></li>
				<?php $line( $adapter, __( 'MCP Adapter is active.', 'wpbakery-uncode-mcp' ), __( 'MCP Adapter is missing. It is a free WordPress plugin that lets AI apps talk to this site.', 'wpbakery-uncode-mcp' ) ); ?>
				<?php if ( ! $adapter && WPBakery_Uncode_MCP_Setup::may_add_adapter() ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:10px 0">
						<input type="hidden" name="action" value="wumcp_adapter">
						<?php wp_nonce_field( 'wumcp_adapter' ); ?>
						<button class="button button-primary"><?php esc_html_e( 'Install MCP Adapter', 'wpbakery-uncode-mcp' ); ?></button>
					</form>
				<?php endif; ?>
				</li>
			</ul>
			<?php if ( '' !== $problem ) : ?>
				<div class="wpbakery-uncode-mcp-warning">
					<?php echo esc_html( $problem ); ?>
					<a href="<?php echo esc_url( admin_url( 'plugin-install.php?tab=search&type=term&s=mcp-adapter' ) ); ?>"><?php esc_html_e( 'Install it on the Plugins page instead', 'wpbakery-uncode-mcp' ); ?></a>
				</div>
			<?php endif; ?>
			<?php if ( $adapter && $builder ) : ?>
				<p><?php echo esc_html( WPBakery_Uncode_MCP_Sign_In::is_on() ? __( 'This site is ready. Browser sign-in is on.', 'wpbakery-uncode-mcp' ) : __( 'This site is ready. Next, turn on browser sign-in below. It is the easiest way to connect an AI app.', 'wpbakery-uncode-mcp' ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return $adapter && $builder;
	}

	/** Switch browser sign-in on or off. */
	public function handle_sign_in(): void {
		check_ajax_referer( 'wumcp_connections' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only an administrator can change this.', 'wpbakery-uncode-mcp' ) ) );
		}
		if ( '1' !== ( $_POST['on'] ?? '' ) ) {
			WPBakery_Uncode_MCP_Sign_In::turn_off();
			wp_send_json_success();
		}
		$done = WPBakery_Uncode_MCP_Sign_In::turn_on();
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
		}
		wp_send_json_success();
	}

	private function render_sign_in(): void {
		$on     = WPBakery_Uncode_MCP_Sign_In::is_on();
		$reason = WPBakery_Uncode_MCP_Sign_In::unavailable_reason();
		$count  = count( WPBakery_Uncode_MCP_Sign_In::all() );
		?>
		<div class="card" id="wumcp-sign-in" data-on="<?php echo $on ? '1' : '0'; ?>">
			<h2><?php esc_html_e( 'Browser sign-in', 'wpbakery-uncode-mcp' ); ?></h2>
			<p><?php esc_html_e( 'Lets people connect an AI app with only the address of this site. They log in to WordPress and click Allow, so there is no password to copy. Anyone who can edit pages may do this, and the app can do only what their account can do.', 'wpbakery-uncode-mcp' ); ?></p>
			<?php if ( '' !== $reason ) : ?>
				<div class="wpbakery-uncode-mcp-warning"><?php echo esc_html( $reason ); ?></div>
			<?php endif; ?>
			<?php if ( $on ) : ?>
				<p><strong><?php esc_html_e( 'Browser sign-in is on.', 'wpbakery-uncode-mcp' ); ?></strong></p>
				<h3>Claude Desktop / web</h3>
				<div class="wumcp-address" data-app="claude-desktop"></div>
				<h3>Claude Code</h3>
				<div class="wumcp-address" data-app="claude-code"></div>
				<p><a href="<?php echo esc_url( WPBakery_Uncode_MCP_Updates::REPO . '/blob/main/docs/user-guide.md' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Guide for the people who will use it', 'wpbakery-uncode-mcp' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'Tested with claude.ai in a browser and with Claude Code. A connector you add in Claude is also there in Claude Desktop and on your phone. For other apps, use the Connect button below.', 'wpbakery-uncode-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( $on || '' === $reason ) : ?>
				<p>
					<button type="button" class="button" id="wumcp-sign-in-switch" data-count="<?php echo esc_attr( (string) $count ); ?>"><?php echo esc_html( $on ? __( 'Turn off', 'wpbakery-uncode-mcp' ) : __( 'Turn on', 'wpbakery-uncode-mcp' ) ); ?></button>
				</p>
			<?php endif; ?>
			<div id="wumcp-sign-in-result" role="status"></div>
		</div>
		<?php
	}

	/**
	 * Lets people see and end their own browser sign-ins, whatever their role.
	 *
	 * @param WP_User $user Person whose profile this is.
	 */
	public function render_profile( $user ): void {
		$own = array_filter( WPBakery_Uncode_MCP_Sign_In::all(), static fn( $sign_in ) => $sign_in['user_id'] === (int) $user->ID );
		if ( ! $own ) {
			return;
		}
		?>
		<h2 id="wumcp-sign-ins"><?php esc_html_e( 'AI apps', 'wpbakery-uncode-mcp' ); ?></h2>
		<p><?php esc_html_e( 'These apps can edit this site as you, because you clicked Allow.', 'wpbakery-uncode-mcp' ); ?></p>
		<table class="widefat striped" style="max-width:700px">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Name', 'wpbakery-uncode-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Created', 'wpbakery-uncode-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last used', 'wpbakery-uncode-mcp' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wpbakery-uncode-mcp' ); ?></span></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $own as $sign_in ) : ?>
					<tr>
						<td><?php echo esc_html( $sign_in['name'] ); ?></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ), $sign_in['created'] ) ); ?></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ), $sign_in['last_used'] ) ); ?></td>
						<td><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wumcp_end_sign_in&uuid=' . $sign_in['uuid'] ), 'wumcp_end_' . $sign_in['uuid'] ) ); ?>"><?php esc_html_e( 'Disconnect', 'wpbakery-uncode-mcp' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	public function handle_end_own(): void {
		$uuid = sanitize_text_field( wp_unslash( $_GET['uuid'] ?? '' ) );
		check_admin_referer( 'wumcp_end_' . $uuid );
		WPBakery_Uncode_MCP_Sign_In::end( get_current_user_id(), $uuid );
		wp_safe_redirect( admin_url( 'profile.php#wumcp-sign-ins' ) );
		exit;
	}

	private function render_connect_panel( string $endpoint, bool $has_server_auth ): void {
		$reason = WPBakery_Uncode_MCP_Connections::unavailable_reason();
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Connect an AI app', 'wpbakery-uncode-mcp' ); ?></h2>
			<?php if ( '' !== $reason ) : ?>
				<div class="wpbakery-uncode-mcp-warning"><?php echo esc_html( $reason ); ?></div>
			<?php else : ?>
				<p>
					<?php
					printf(
						/* translators: %s: user name */
						esc_html__( 'The app will work as you (%s), using only the tools switched on in the Tools tab.', 'wpbakery-uncode-mcp' ),
						esc_html( wp_get_current_user()->user_login )
					);
					?>
				</p>
				<fieldset class="wpbakery-uncode-mcp-apps">
					<legend class="screen-reader-text"><?php esc_html_e( 'App', 'wpbakery-uncode-mcp' ); ?></legend>
					<?php foreach ( $this->apps() as $app => $label ) : ?>
						<label><input type="radio" name="wumcp-app" value="<?php echo esc_attr( $app ); ?>" data-label="<?php echo esc_attr( $label ); ?>" <?php checked( 'claude-code', $app ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<p>
					<label for="wumcp-name"><?php esc_html_e( 'Name in the list below', 'wpbakery-uncode-mcp' ); ?></label>
					<input id="wumcp-name" type="text" class="regular-text" value="Claude Code" maxlength="80" />
				</p>
				<p id="wumcp-app-note" class="wpbakery-uncode-mcp-warning" hidden></p>
				<p><button type="button" class="button button-primary" id="wumcp-connect"><?php esc_html_e( 'Connect', 'wpbakery-uncode-mcp' ); ?></button></p>
				<div id="wumcp-result" role="status"></div>
			<?php endif; ?>

			<p><label><input type="checkbox" id="wumcp-use-server-auth" <?php checked( $has_server_auth ); ?> /> <?php esc_html_e( 'This site asks for a second password before it loads (a staging password)', 'wpbakery-uncode-mcp' ); ?></label></p>
			<div id="wumcp-server-auth" class="wpbakery-uncode-mcp-kv" <?php echo $has_server_auth ? '' : 'hidden'; ?>>
				<label for="wumcp-server-user"><?php esc_html_e( 'Staging username', 'wpbakery-uncode-mcp' ); ?></label>
				<input id="wumcp-server-user" type="text" autocomplete="off" />
				<label for="wumcp-server-pass"><?php esc_html_e( 'Staging password', 'wpbakery-uncode-mcp' ); ?></label>
				<input id="wumcp-server-pass" type="password" autocomplete="off" spellcheck="false" />
			</div>
		</div>
		<?php
	}

	private function render_changes(): void {
		$per_page = 50;
		$pages    = max( 1, (int) ceil( WPBakery_Uncode_MCP_Change_Log::count() / $per_page ) );
		$paged    = min( $pages, max( 1, absint( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$entries  = WPBakery_Uncode_MCP_Change_Log::entries(
			array(
				'limit'  => $per_page,
				'offset' => ( $paged - 1 ) * $per_page,
			)
		);
		$results  = array(
			'draft'     => __( 'Draft', 'wpbakery-uncode-mcp' ),
			'waiting'   => __( 'Waiting to be published', 'wpbakery-uncode-mcp' ),
			'published' => __( 'Published', 'wpbakery-uncode-mcp' ),
			'discarded' => __( 'Discarded', 'wpbakery-uncode-mcp' ),
			'undone'    => __( 'Undone', 'wpbakery-uncode-mcp' ),
			'live'      => __( 'Live', 'wpbakery-uncode-mcp' ),
			'restored'  => __( 'Restored', 'wpbakery-uncode-mcp' ),
			'added'     => __( 'Added', 'wpbakery-uncode-mcp' ),
		);
		?>
		<div class="card">
			<h2><?php esc_html_e( 'What AI apps changed on this site', 'wpbakery-uncode-mcp' ); ?></h2>
			<?php if ( ! $entries ) : ?>
				<p><?php esc_html_e( 'Nothing yet. Changes made by a connected AI app will appear here.', 'wpbakery-uncode-mcp' ); ?></p>
			<?php else : ?>
				<div class="wpbakery-uncode-mcp-scroll"><table class="widefat striped wpbakery-uncode-mcp-changes">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'When', 'wpbakery-uncode-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Connection', 'wpbakery-uncode-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What', 'wpbakery-uncode-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'wpbakery-uncode-mcp' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['time'] ) ) ); ?></td>
								<td><?php echo esc_html( '' === $entry['connection'] ? $entry['user'] : $entry['connection'] . ' (' . $entry['user'] . ')' ); ?></td>
								<td>
									<?php if ( '' !== $entry['url'] ) : ?>
										<a href="<?php echo esc_url( $entry['url'] ); ?>"><?php echo esc_html( $entry['summary'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $entry['summary'] ); ?>
									<?php endif; ?>
									<?php $this->render_change_details( $entry['details'] ); ?>
								</td>
								<td><?php echo esc_html( $results[ $entry['result'] ] ?? $entry['result'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%', admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=changes' ) ),
									'format'  => '',
									'current' => $paged,
									'total'   => $pages,
								)
							)
						);
						?>
					</div></div>
				<?php endif; ?>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'The last 500 changes are kept. Edits people make in wp-admin are not listed.', 'wpbakery-uncode-mcp' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Old and new values, when the one-line summary could not show them all.
	 */
	private function render_change_details( array $details ): void {
		$long = array_filter(
			$details['changes'],
			static fn( array $change ): bool => empty( $change['hidden'] ) && max( $change['old']['length'], $change['new']['length'] ) > 40
		);
		if ( ! $long && ( $details['total'] <= 3 && ! $details['created'] || ! $details['changes'] ) ) {
			return;
		}
		$show = static function ( array $value ): string {
			$cut = $value['length'] > mb_strlen( $value['text'] );
			/* translators: %s: number of characters */
			return $value['text'] . ( $cut ? '… ' . sprintf( __( '(%s characters in all)', 'wpbakery-uncode-mcp' ), number_format_i18n( $value['length'] ) ) : '' );
		};
		?>
		<details>
			<summary><?php esc_html_e( 'Old and new values', 'wpbakery-uncode-mcp' ); ?></summary>
			<?php foreach ( $details['changes'] as $change ) : ?>
				<p>
					<strong><?php echo esc_html( $change['label'] ); ?></strong><br />
					<?php if ( ! empty( $change['hidden'] ) ) : ?>
						<?php esc_html_e( 'Value hidden', 'wpbakery-uncode-mcp' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Old:', 'wpbakery-uncode-mcp' ); ?> <code><?php echo esc_html( $show( $change['old'] ) ); ?></code><br />
						<?php esc_html_e( 'New:', 'wpbakery-uncode-mcp' ); ?> <code><?php echo esc_html( $show( $change['new'] ) ); ?></code>
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<?php if ( $details['total'] > count( $details['changes'] ) ) : ?>
				<p>
					<?php
					/* translators: %d: number of settings */
					echo esc_html( sprintf( __( 'And %d more settings.', 'wpbakery-uncode-mcp' ), $details['total'] - count( $details['changes'] ) ) );
					?>
				</p>
			<?php endif; ?>
		</details>
		<?php
	}

	private function render_connections(): void {
		$connections = WPBakery_Uncode_MCP_Connections::all();
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Connections', 'wpbakery-uncode-mcp' ); ?></h2>
			<div class="wpbakery-uncode-mcp-scroll"><table class="widefat striped" id="wumcp-connections" <?php echo $connections ? '' : 'hidden'; ?>>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Name', 'wpbakery-uncode-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Works as', 'wpbakery-uncode-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Connected with', 'wpbakery-uncode-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Created', 'wpbakery-uncode-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last used', 'wpbakery-uncode-mcp' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wpbakery-uncode-mcp' ); ?></span></th>
				</tr></thead>
				<tbody>
					<?php
					foreach ( $connections as $connection ) {
						echo $this->connection_row( $connection ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in connection_row().
					}
					?>
				</tbody>
			</table></div>
			<p id="wumcp-no-connections" <?php echo $connections ? 'hidden' : ''; ?>><?php esc_html_e( 'No AI app is connected yet.', 'wpbakery-uncode-mcp' ); ?></p>
			<p class="description"><?php esc_html_e( 'Turning this plugin off removes every connection. Passwords you made by hand are not listed and are not removed.', 'wpbakery-uncode-mcp' ); ?></p>
		</div>
		<?php
	}

	/**
	 * @return string[] Plain text, not escaped. assets/connect.js adds a new row from the same cells.
	 */
	private function connection_cells( array $connection ): array {
		$date = static fn( int $time ): string => $time ? wp_date( get_option( 'date_format' ), $time ) : __( 'Never', 'wpbakery-uncode-mcp' );
		$how  = 'sign_in' === $connection['kind'] ? __( 'Browser sign-in', 'wpbakery-uncode-mcp' ) : __( 'Connect button', 'wpbakery-uncode-mcp' );
		return array( $connection['name'], $connection['user'], $how, $date( $connection['created'] ), $date( $connection['last_used'] ) );
	}

	private function connection_row( array $connection ): string {
		return sprintf(
			'<tr>%s<td><button type="button" class="button wumcp-disconnect" data-user="%d" data-uuid="%s">%s</button></td></tr>',
			implode( '', array_map( static fn( string $cell ): string => '<td>' . esc_html( $cell ) . '</td>', $this->connection_cells( $connection ) ) ),
			$connection['user_id'],
			esc_attr( $connection['uuid'] ),
			esc_html__( 'Disconnect', 'wpbakery-uncode-mcp' )
		);
	}

	private function render_manual_setup( string $endpoint ): void {
		?>
		<details class="card">
			<summary><strong><?php esc_html_e( 'Set up by hand', 'wpbakery-uncode-mcp' ); ?></strong></summary>
			<p><?php esc_html_e( 'Address:', 'wpbakery-uncode-mcp' ); ?> <code id="wpbakery-mcp-endpoint"><?php echo esc_html( $endpoint ); ?></code></p>
			<p>
				<?php
				printf(
					/* translators: %s: application passwords link */
					esc_html__( 'Use this with a password you create yourself in %s. Unlike a connection made above, that password works on all of WordPress, not only this plugin.', 'wpbakery-uncode-mcp' ),
					'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Users > Profile > Application Passwords', 'wpbakery-uncode-mcp' ) . '</a>'
				);
				?>
			</p>
			<div class="wpbakery-uncode-mcp-kv">
				<label for="wpbakery-mcp-username"><?php esc_html_e( 'WP Username', 'wpbakery-uncode-mcp' ); ?></label>
				<input id="wpbakery-mcp-username" type="text" value="<?php echo esc_attr( wp_get_current_user()->user_login ); ?>" />
				<label for="wpbakery-mcp-password"><?php esc_html_e( 'WP Application Password', 'wpbakery-uncode-mcp' ); ?></label>
				<input id="wpbakery-mcp-password" type="password" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" autocomplete="off" spellcheck="false" />
			</div>
			<p><button type="button" class="button" id="wpbakery-mcp-generate"><?php esc_html_e( 'Generate', 'wpbakery-uncode-mcp' ); ?></button></p>
			<div class="wpbakery-uncode-mcp-warning">
				<strong><?php esc_html_e( 'Treat the generated config like a secret.', 'wpbakery-uncode-mcp' ); ?></strong>
				<?php esc_html_e( 'Anyone who has it can act as your WordPress user. Do not share screenshots of it or paste it into a chat.', 'wpbakery-uncode-mcp' ); ?>
			</div>
			<div id="wpbakery-mcp-config-grid" role="status"></div>
		</details>
		<?php
	}

	/**
	 * @return string[]
	 */
	private function get_all_tool_slugs(): array {
		$all = array();
		foreach ( $this->get_tool_groups() as $tools ) {
			$all = array_merge( $all, $tools );
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * @return array<string, string[]>
	 */
	private function get_tool_groups(): array {
		return array(
			'Pages & Shortcodes' => array(
				'wpbakery-uncode-mcp/get-content-tree',
				'wpbakery-uncode-mcp/apply-content-ops',
				'wpbakery-uncode-mcp/create-page',
				'wpbakery-uncode-mcp/get-page',
				'wpbakery-uncode-mcp/publish-page',
				'wpbakery-uncode-mcp/discard-page-changes',
				'wpbakery-uncode-mcp/undo-last-publish',
				'wpbakery-uncode-mcp/update-page-content',
				'wpbakery-uncode-mcp/build-shortcode',
				'wpbakery-uncode-mcp/insert-shortcode',
				'wpbakery-uncode-mcp/remove-shortcode',
				'wpbakery-uncode-mcp/list-shortcodes',
				'wpbakery-uncode-mcp/compose-hero-section',
			),
			'Building Pages' => array(
				'wpbakery-uncode-mcp/find-pages',
				'wpbakery-uncode-mcp/copy-page',
				'wpbakery-uncode-mcp/find-sections',
				'wpbakery-uncode-mcp/insert-section',
				'wpbakery-uncode-mcp/find-media',
				'wpbakery-uncode-mcp/add-media',
				'wpbakery-uncode-mcp/set-featured-image',
			),
			'Menus & Page Layout' => array(
				'wpbakery-uncode-mcp/get-menus',
				'wpbakery-uncode-mcp/update-menu',
				'wpbakery-uncode-mcp/set-menu-location',
				'wpbakery-uncode-mcp/undo-menu-change',
				'wpbakery-uncode-mcp/set-page-layout',
			),
			'WPBakery API & Debug' => array(
				'wpbakery-uncode-mcp/get-wpbakery-inner-api-status',
				'wpbakery-uncode-mcp/list-wpbakery-elements',
				'wpbakery-uncode-mcp/get-wpbakery-element-definition',
				'wpbakery-uncode-mcp/update-wpbakery-element-param',
				'wpbakery-uncode-mcp/set-wpbakery-element-visibility',
				'wpbakery-uncode-mcp/set-wpbakery-output-debug',
			),
			'Uncode Theme Options' => array(
				'wpbakery-uncode-mcp/list-theme-settings',
				'wpbakery-uncode-mcp/update-theme-settings',
				'wpbakery-uncode-mcp/get-theme-options',
				'wpbakery-uncode-mcp/update-theme-options',
				'wpbakery-uncode-mcp/update-theme-css-js',
				'wpbakery-uncode-mcp/discover-theme-option-keys',
				'wpbakery-uncode-mcp/get-theme-option-path',
				'wpbakery-uncode-mcp/update-theme-option-path',
				'wpbakery-uncode-mcp/upsert-theme-css-block',
				'wpbakery-uncode-mcp/validate-theme-mapping',
				'wpbakery-uncode-mcp/apply-brand-setup',
				'wpbakery-uncode-mcp/apply-style-presets',
				'wpbakery-uncode-mcp/preview-preset-impact',
				'wpbakery-uncode-mcp/run-theme-ops-batch',
				'wpbakery-uncode-mcp/export-theme-options-diff',
			),
			'Navigation/Header/Footer/Typography/Logo' => array(
				'wpbakery-uncode-mcp/update-navigation-style',
				'wpbakery-uncode-mcp/update-menu-layout',
				'wpbakery-uncode-mcp/update-megamenu-visuals',
				'wpbakery-uncode-mcp/update-menu-cta-settings',
				'wpbakery-uncode-mcp/update-header-layout',
				'wpbakery-uncode-mcp/update-footer-layout',
				'wpbakery-uncode-mcp/update-global-typography',
				'wpbakery-uncode-mcp/update-logo-settings',
				'wpbakery-uncode-mcp/update-logo-links',
				'wpbakery-uncode-mcp/sync-logo-variants',
			),
			'Snapshots & Recovery' => array(
				'wpbakery-uncode-mcp/list-changes',
				'wpbakery-uncode-mcp/create-theme-options-snapshot',
				'wpbakery-uncode-mcp/list-theme-options-snapshots',
				'wpbakery-uncode-mcp/restore-theme-options-snapshot',
				'wpbakery-uncode-mcp/restore-last-snapshot',
			),
			'Meta' => array(
				'wpbakery-uncode-mcp/get-uncode-meta',
				'wpbakery-uncode-mcp/update-uncode-meta',
			),
		);
	}
}
