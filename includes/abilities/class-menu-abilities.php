<?php
/**
 * Abilities for menus, and for a page's own header, menu and footer.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Menu_Abilities {
	/**
	 * @var WPBakery_Uncode_MCP_Data
	 */
	private $data;

	public function __construct( WPBakery_Uncode_MCP_Data $data ) {
		$this->data = $data;
	}

	/**
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array_map(
			static fn( $slug ) => 'wpbakery-uncode-mcp/' . $slug,
			array( 'get-menus', 'update-menu', 'set-menu-location', 'undo-menu-change', 'set-page-layout' )
		);
	}

	public function can_change_menus(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	/** @param array|null $input Request input. */
	public function can_edit( $input = null ): bool {
		return current_user_can( 'edit_post', absint( $input['post_id'] ?? 0 ) );
	}

	public function register(): void {
		$text    = static fn( string $about ): array => array( 'type' => 'string', 'description' => $about );
		$number  = static fn( string $about ): array => array( 'type' => 'integer', 'description' => $about );
		$menu    = $text( __( 'Name or id, from get-menus.', 'wpbakery-uncode-mcp' ) );
		$confirm = $text( __( 'Code from the first call. Send it only after the user said yes.', 'wpbakery-uncode-mcp' ) );

		$this->add(
			'get-menus',
			__( 'Get Menus', 'wpbakery-uncode-mcp' ),
			__( 'Use to see the menus of the site, their items, and where each is shown.', 'wpbakery-uncode-mcp' ),
			static fn() => WPBakery_Uncode_MCP_Menus::all(),
			array()
		);
		$this->add(
			'update-menu',
			__( 'Update Menu', 'wpbakery-uncode-mcp' ),
			__( 'Use to add, edit, move or remove menu items, or to make a new menu. Menus have no draft: a change shows on the whole live site at once. The first call saves nothing and returns before and after. Show them to the user, get a yes, then call again with confirm. Items you do not name stay as they are.', 'wpbakery-uncode-mcp' ),
			static fn( $input ) => WPBakery_Uncode_MCP_Menus::update( $input ),
			array(
				'menu'     => $menu,
				'new_menu' => $text( __( 'Name of a menu to make, instead of menu.', 'wpbakery-uncode-mcp' ) ),
				'changes'  => array(
					'type'        => 'array',
					'description' => __( 'Done in order. add: page_id, or url with title. edit: item_id with title or url. move: item_id with parent_id or position. remove: item_id; the page itself stays.', 'wpbakery-uncode-mcp' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'action'     => array( 'type' => 'string', 'enum' => array( 'add', 'edit', 'move', 'remove' ) ),
							'item_id'    => $number( __( 'From get-menus.', 'wpbakery-uncode-mcp' ) ),
							'page_id'    => $number( __( 'A published page to link to.', 'wpbakery-uncode-mcp' ) ),
							'title'      => $text( __( 'Left out for a page: its own title.', 'wpbakery-uncode-mcp' ) ),
							'url'        => $text( __( 'Address of a link that is not a page here.', 'wpbakery-uncode-mcp' ) ),
							'parent_id'  => $number( __( 'Item to put it under, 0 for the top level.', 'wpbakery-uncode-mcp' ) ),
							'key'        => $text( __( 'Any name for an added item, to put others under it in the same call.', 'wpbakery-uncode-mcp' ) ),
							'parent_key' => $text( __( 'Key of an added item to put this one under.', 'wpbakery-uncode-mcp' ) ),
							'position'   => $number( __( 'Place among the items there, 0 for first. Left out: last.', 'wpbakery-uncode-mcp' ) ),
							'with_items' => array( 'type' => 'boolean', 'description' => __( 'For remove: also the items under it. Otherwise they move up.', 'wpbakery-uncode-mcp' ) ),
						),
						'required'   => array( 'action' ),
					),
				),
				'confirm'  => $confirm,
			)
		);
		$this->add(
			'set-menu-location',
			__( 'Set Menu Location', 'wpbakery-uncode-mcp' ),
			__( 'Use to choose which menu shows in a place of the theme, such as Primary Menu. This shows on the whole live site at once. The first call saves nothing and returns before and after. Show them to the user, get a yes, then call again with confirm.', 'wpbakery-uncode-mcp' ),
			static fn( $input ) => WPBakery_Uncode_MCP_Menus::set_place( $input ),
			array(
				'location' => $text( __( 'From get-menus.', 'wpbakery-uncode-mcp' ) ),
				'menu'     => $text( __( 'Name or id of the menu. Empty for no menu.', 'wpbakery-uncode-mcp' ) ),
				'confirm'  => $confirm,
			),
			array( 'location', 'menu' )
		);
		$this->add(
			'undo-menu-change',
			__( 'Undo Menu Change', 'wpbakery-uncode-mcp' ),
			__( 'Use when the user asks to undo the last AI change to a menu, or to which menu a place shows. Live at once. Give menu or location. Stops if someone changed it since.', 'wpbakery-uncode-mcp' ),
			static fn( $input ) => WPBakery_Uncode_MCP_Menus::undo( $input ),
			array(
				'menu'     => $menu,
				'location' => $text( __( 'From get-menus.', 'wpbakery-uncode-mcp' ) ),
			)
		);
		$this->add(
			'set-page-layout',
			__( 'Set Page Layout', 'wpbakery-uncode-mcp' ),
			__( 'Use to give one page its own header, menu or footer, or to see what it has. On a live page this waits until published. Each takes a name or id, "default" for what the site uses, or "none". Headers and footers are published Content Blocks. No menu also hides the logo bar.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->set_page_layout( $input ),
			array(
				'post_id' => $number( __( 'The page, from find-pages.', 'wpbakery-uncode-mcp' ) ),
				'header'  => $text( __( 'Content Block at the top of the page, under the menu.', 'wpbakery-uncode-mcp' ) ),
				'menu'    => $text( __( 'Menu in the main bar.', 'wpbakery-uncode-mcp' ) ),
				'footer'  => $text( __( 'Content Block at the bottom.', 'wpbakery-uncode-mcp' ) ),
			),
			array( 'post_id' ),
			'can_edit'
		);
	}

	private function add( string $slug, string $label, string $description, callable $run, array $fields, array $required = array(), string $permission = 'can_change_menus' ): void {
		$reads = 'get-menus' === $slug;
		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/' . $slug,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => static fn( $input = null ) => $run( (array) $input ),
				'permission_callback' => array( $this, $permission ),
				'input_schema'        => array( 'type' => 'object' ) + ( $fields ? array( 'properties' => $fields ) : array() ) + ( $required ? array( 'required' => $required ) : array( 'default' => array() ) ),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => $reads, 'destructive' => ! $reads && 'set-page-layout' !== $slug, 'idempotent' => $reads || 'set-page-layout' === $slug ),
					'show_in_rest' => true,
				),
			)
		);
	}
}
