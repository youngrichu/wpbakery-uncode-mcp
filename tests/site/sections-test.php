<?php
require __DIR__ . '/bootstrap.php';

$data  = new WPBakery_Uncode_MCP_Data();
$saved = get_option( 'wpb_js_templates' );
update_option(
	'wpb_js_templates',
	array(
		'mine_1' => array( 'name' => 'Our pricing &amp; more', 'template' => '[vc_row][vc_column][vc_single_image media="987654" el_id="pic"][/vc_column][/vc_row]' ),
		'raw_2'  => array( 'name' => 'Raw', 'template' => '[vc_row][vc_column][vc_raw_html]eA==[/vc_raw_html][/vc_column][/vc_row]' ),
	)
);
$page = static fn( string $status = 'draft' ): int => mcp_page( '[vc_row][vc_column][vc_column_text]First[/vc_column_text][/vc_column][/vc_row]', $status );

$r = $data->find_sections( array( 'search' => 'pricing' ) );
mcp_check( 'saved templates come first', 'saved:mine_1' === ( $r['sections'][0]['section_id'] ?? '' ) && 'Our pricing & more' === $r['sections'][0]['name'], $r );
mcp_check( 'the list holds no content', ! isset( $r['sections'][0]['content'] ) );
$id = $page();
$r  = $data->insert_section( array( 'post_id' => $id, 'section_id' => 'saved:mine_1' ) );
mcp_check( 'goes to the end', ! is_wp_error( $r ) && 1 === preg_match( '/First.*987654/s', get_post( $id )->post_content ), $r );
mcp_check( 'a saved template keeps its own image', array() === $r['missing'] );
mcp_check( 'answers with the new part only', array( '1' ) === array_column( $r['tree'], 'path' ), $r['tree'] );
$r = $data->insert_section( array( 'post_id' => $id, 'section_id' => 'saved:mine_1', 'index' => 0 ) );
mcp_check( 'fits twice in one page', ! is_wp_error( $r ) && 2 === substr_count( get_post( $id )->post_content, 'media="987654"' ) && 1 === substr_count( get_post( $id )->post_content, 'el_id="pic"' ), $r );
mcp_check( 'goes to the top', array( '0' ) === array_column( $r['tree'], 'path' ) );
$live = $page( 'publish' );
$data->insert_section( array( 'post_id' => $live, 'section_id' => 'saved:mine_1' ) );
mcp_check( 'a live page waits', ! str_contains( get_post( $live )->post_content, '987654' ) && $data->describe_page( $live )['waiting'] );
$data->discard_page_changes( $live );
mcp_check( 'unknown section', mcp_is_error( $data->insert_section( array( 'post_id' => $id, 'section_id' => 'saved:nope' ) ), 'unknown_section' ) );
mcp_check( 'inside an element needs an index', mcp_is_error( $data->insert_section( array( 'post_id' => $id, 'section_id' => 'saved:mine_1', 'parent_path' => '0' ) ), 'missing_index' ) );

$user = wp_insert_user( array( 'user_login' => 'mcp-sec-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
wp_set_current_user( $user );
$own = mcp_page( '', 'draft', array( 'post_author' => $user, 'post_type' => 'post' ) );
mcp_check( 'raw code still needs the right to add it', mcp_is_error( $data->insert_section( array( 'post_id' => $own, 'section_id' => 'saved:raw_2' ) ), 'forbidden_raw_element' ) );
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );

if ( ! class_exists( 'Uncode_Wireframes' ) ) {
	mcp_check( 'says why there are no Wireframes', isset( $data->find_sections( array() )['note'] ) );
	echo "sections-test: Wireframes are not active here, so the rest is skipped\n";
} else {
	$groups = array_column( $data->find_sections( array() )['groups'], 'count', 'name' );
	mcp_check( 'groups with counts', 900 <= array_sum( $groups ) && 11 === ( $groups['Pricing Tables'] ?? 0 ), $groups );
	$r = $data->find_sections( array( 'group' => 'pricing tables', 'limit' => 5 ) );
	mcp_check( 'one group', 5 === count( $r['sections'] ) && 11 === $r['total'] && $r['more'], $r['total'] );
	mcp_check( 'the name used twice has two ids', 2 === count( preg_grep( '#^wireframe:shop/Shop-Carousel-Fullwidth(-2)?$#', array_column( $data->find_sections( array( 'search' => 'shop carousel fullwidth', 'limit' => 100 ) )['sections'], 'section_id' ) ) ) );

	$tree     = new WPBakery_Uncode_MCP_Content_Tree();
	$sections = new WPBakery_Uncode_MCP_Sections( $tree );
	$store    = new WPBakery_Uncode_MCP_Page_Store();
	$allowed  = WPBakery_Uncode_MCP_Sections::imported();
	$all      = array();
	for ( $from = 0; ; $from += 100 ) {
		$r   = $data->find_sections( array( 'source' => 'wireframe', 'limit' => 100, 'offset' => $from ) );
		$all = array_merge( $all, $r['sections'] );
		if ( ! $r['more'] ) {
			break;
		}
	}
	$bad   = $borrowed = array();
	$blank = $page();
	$count = 0;
	wp_suspend_cache_addition( true );
	foreach ( $all as $one ) {
		$got = $sections->get( $one['section_id'] );
		if ( ! empty( $one['needs_plugin'] ) ) {
			if ( ! mcp_is_error( $got, 'missing_plugin' ) ) {
				$bad[] = $one['section_id'];
			}
			continue;
		}
		$result = is_wp_error( $got ) ? $got : $store->save_content( $blank, $got['content'] );
		if ( is_wp_error( $result ) ) {
			$bad[] = $one['section_id'] . ' ' . $result->get_error_code();
			continue;
		}
		++$count;
		preg_match_all( '/\s(media|medias|image|back_image|icon_image|media_lightbox|media_before|media_after|custom_avatar|nav_menu|order_ids)="(\d[\d,]*)"/', $got['content'], $found, PREG_SET_ORDER );
		foreach ( $found as $pointer ) {
			if ( array_diff( array_map( 'intval', explode( ',', $pointer[2] ) ), $allowed['image'], $allowed['menu'] ) ) {
				$borrowed[] = $one['section_id'] . $pointer[0];
			}
		}
		if ( str_contains( $got['content'], 'by_id:' ) ) {
			$borrowed[] = $one['section_id'] . ' by_id';
		}
	}
	wp_suspend_cache_addition( false );
	mcp_check( "every Wireframe that can go in saves ($count)", ! $bad && 800 < $count, $bad );
	mcp_check( 'none keeps a number from another site', ! $borrowed, array_slice( $borrowed, 0, 8 ) );

	$tabs = $data->find_sections( array( 'group' => 'tabs accordions', 'limit' => 1 ) )['sections'][0]['section_id'];
	$id   = $page();
	$one  = $data->insert_section( array( 'post_id' => $id, 'section_id' => $tabs ) );
	$two  = $data->insert_section( array( 'post_id' => $id, 'section_id' => $tabs ) );
	preg_match_all( '/(?:uncode_shortcode_id|tab_id|el_id)="([^"]+)"/', get_post( $id )->post_content, $ids );
	mcp_check( 'the same Wireframe twice shares no ids', ! is_wp_error( $two ) && $ids[1] && count( $ids[1] ) === count( array_unique( $ids[1] ) ), $two );
	$id = $page();
	$r  = $data->insert_section( array( 'post_id' => $id, 'section_id' => 'wireframe:contents/Content-Features' ) );
	foreach ( is_wp_error( $r ) ? array() : $r['missing'] as $one ) {
		$nodes = $tree->assign_paths( $tree->parse( get_post( $id )->post_content )['nodes'] );
		mcp_check( 'a missing image points at its element', $one['element'] === ( $tree->node_at( $nodes, $one['path'] )['tag'] ?? '' ), $one );
		break;
	}
}
false === $saved ? delete_option( 'wpb_js_templates' ) : update_option( 'wpb_js_templates', $saved );
mcp_finish( 'sections-test' );
