<?php
/**
 * Abilities for building pages: find and copy pages, ready-made sections, and images.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Building_Abilities {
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
			array( 'find-pages', 'copy-page', 'find-sections', 'insert-section', 'find-media', 'add-media', 'set-featured-image' )
		);
	}

	/** @param array|null $input Request input. */
	public function can_edit( $input = null ): bool {
		$post_id = absint( $input['post_id'] ?? 0 );
		return $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
	}

	public function can_upload(): bool {
		return current_user_can( 'upload_files' );
	}

	public function register(): void {
		$text   = static fn( string $about ): array => array( 'type' => 'string', 'description' => $about );
		$number = static fn( string $about ): array => array( 'type' => 'integer', 'description' => $about );
		$list   = array(
			'limit'  => $number( __( 'At most 100. Default 20.', 'wpbakery-uncode-mcp' ) ),
			'offset' => $number( __( 'How many to skip, to see more.', 'wpbakery-uncode-mcp' ) ),
		);
		$page   = $number( __( 'The page, from find-pages.', 'wpbakery-uncode-mcp' ) );

		$this->add(
			'find-pages',
			__( 'Find Pages', 'wpbakery-uncode-mcp' ),
			__( 'Use to find a page, post, portfolio item or Content Block by name or address, or to list them. Newest change first.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->find_pages( $input ),
			array(
				'search' => $text( __( 'Words from the title, or the address.', 'wpbakery-uncode-mcp' ) ),
				'type'   => array( 'type' => 'string', 'enum' => WPBakery_Uncode_MCP_Finder::TYPES ),
				'status' => array( 'type' => 'string', 'enum' => WPBakery_Uncode_MCP_Finder::STATUSES ),
			) + $list
		);
		$this->add(
			'copy-page',
			__( 'Copy Page', 'wpbakery-uncode-mcp' ),
			__( 'Use to start a new page from an existing one. Makes a separate draft with the same content, settings, featured image and categories.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->copy_page( $input ),
			array(
				'post_id' => $page,
				'title'   => $text( __( 'Title of the new page.', 'wpbakery-uncode-mcp' ) ),
			),
			array( 'post_id' )
		);
		$this->add(
			'find-sections',
			__( 'Find Sections', 'wpbakery-uncode-mcp' ),
			__( 'Use to find a ready-made section: templates saved on this site, and Uncode Wireframes such as headers, pricing tables or footers. Without search or group it lists the groups.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->find_sections( $input ),
			array(
				'search' => $text( __( 'Words from the name or group.', 'wpbakery-uncode-mcp' ) ),
				'group'  => $text( __( 'Exact group name.', 'wpbakery-uncode-mcp' ) ),
				'source' => array( 'type' => 'string', 'enum' => array( 'saved', 'wireframe' ) ),
			) + $list
		);
		$this->add(
			'insert-section',
			__( 'Insert Section', 'wpbakery-uncode-mcp' ),
			__( 'Use to put a ready-made section into a page. It comes with sample text and images, which must then be replaced with apply-content-ops.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->insert_section( $input ),
			array(
				'post_id'      => $page,
				'section_id'   => $text( __( 'From find-sections.', 'wpbakery-uncode-mcp' ) ),
				'index'        => $number( __( 'Position among the rows, 0 for the top. Left out: the end of the page.', 'wpbakery-uncode-mcp' ) ),
				'parent_path'  => $text( __( 'Only to put it inside another element.', 'wpbakery-uncode-mcp' ) ),
				'parent_el_id' => $text( __( 'Same, by the element id.', 'wpbakery-uncode-mcp' ) ),
			),
			array( 'post_id', 'section_id' )
		);
		$this->add(
			'find-media',
			__( 'Find Images', 'wpbakery-uncode-mcp' ),
			__( 'Use to find images in the media library by title, file name or alt text. Newest first. Images marked sample are Uncode placeholders.', 'wpbakery-uncode-mcp' ),
			static fn( $input ) => WPBakery_Uncode_MCP_Media::find( $input ),
			array( 'search' => $text( __( 'Words to look for.', 'wpbakery-uncode-mcp' ) ) ) + $list,
			array(),
			'can_upload'
		);
		$this->add(
			'add-media',
			__( 'Add Image', 'wpbakery-uncode-mcp' ),
			__( 'Use to add a JPG, PNG, GIF, WebP, AVIF or SVG image to the media library. It gets a public address at once, even if no page uses it, so only add an image the user named or gave. Code inside an SVG is removed.', 'wpbakery-uncode-mcp' ),
			static fn( $input ) => WPBakery_Uncode_MCP_Media::add( $input ),
			array(
				'url'   => $text( __( 'Web address of the image.', 'wpbakery-uncode-mcp' ) ),
				'name'  => $text( __( 'File name, together with data.', 'wpbakery-uncode-mcp' ) ),
				'data'  => $text( __( 'The file as base64, instead of url.', 'wpbakery-uncode-mcp' ) ),
				'title' => $text( __( 'Title in the media library.', 'wpbakery-uncode-mcp' ) ),
				'alt'   => $text( __( 'What the image shows, for people who cannot see it.', 'wpbakery-uncode-mcp' ) ),
			),
			array(),
			'can_upload'
		);
		$this->add(
			'set-featured-image',
			__( 'Set Featured Image', 'wpbakery-uncode-mcp' ),
			__( 'Use to set the featured image of a page, or to clear it with media_id 0.', 'wpbakery-uncode-mcp' ),
			fn( $input ) => $this->data->set_featured_image( absint( $input['post_id'] ), absint( $input['media_id'] ) ),
			array(
				'post_id'  => $page,
				'media_id' => $number( __( 'From find-media or add-media.', 'wpbakery-uncode-mcp' ) ),
			),
			array( 'post_id', 'media_id' )
		);
	}

	private function add( string $slug, string $label, string $description, callable $run, array $fields, array $required = array(), string $permission = 'can_edit' ): void {
		$reads = str_starts_with( $slug, 'find-' );
		wpbakery_uncode_mcp_register_ability(
			'wpbakery-uncode-mcp/' . $slug,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'wpbakery-uncode-mcp',
				'execute_callback'    => static fn( $input = null ) => $run( (array) $input ),
				'permission_callback' => array( $this, $permission ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => $fields,
				) + ( $required ? array( 'required' => $required ) : array( 'default' => array() ) ),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => $reads, 'destructive' => false, 'idempotent' => $reads || 'set-featured-image' === $slug ),
					'show_in_rest' => true,
				),
			)
		);
	}
}
