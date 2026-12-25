<?php
require __DIR__ . '/bootstrap.php';

$data  = new WPBakery_Uncode_MCP_Data();
$tag   = 'Zl' . wp_rand( 1000, 9999 );
$row   = static fn( string $text ) => '[vc_row][vc_column width="1/1"][vc_column_text]' . $text . '[/vc_column_text][/vc_column][/vc_row]';
$block = static fn( string $name, string $status = 'publish' ) => mcp_page( $row( "text of $name" ), $status, array( 'post_type' => 'uncodeblock', 'post_title' => $name ) );
$head  = $block( "Head $tag" );
$foot  = $block( "Foot $tag" );
$block( "Draft $tag", 'draft' );
$menu  = wp_create_nav_menu( "Menu $tag" );
wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => "Only $tag", 'menu-item-url' => 'https://a.test/', 'menu-item-status' => 'publish' ) );
$live  = mcp_page( $row( 'Body' ), 'publish' );
$set   = static fn( array $args, int $id = 0 ) => $data->set_page_layout( $args + array( 'post_id' => $id ? $id : $live ) );
$meta  = static fn( int $id, string $key ) => get_post_meta( $id, "_uncode_$key", true );

$r = $set( array() );
mcp_check( 'shows what a page has', array( 'header' => 'default', 'menu' => 'default', 'footer' => 'default' ) === $r['layout'] && false === $r['changed'], $r );
$set( array( 'header' => 'default', 'menu' => 'default', 'footer' => 'default' ) );
mcp_check( 'setting the default again makes no waiting copy', $live === ( new WPBakery_Uncode_MCP_Page_Store() )->read_target( $live ) );

$r    = WPBakery_Uncode_MCP_Change_Log::run( 'set-page-layout', $set, array( array( 'header' => "Head $tag", 'menu' => "menu $tag", 'footer' => (string) $foot ) ) );
$copy = ( new WPBakery_Uncode_MCP_Page_Store() )->read_target( $live );
mcp_check( 'by name and by id', ! is_wp_error( $r ) && array( 'header' => "Head $tag ($head)", 'menu' => "Menu $tag ($menu)", 'footer' => "Foot $tag ($foot)" ) === $r['layout'], $r );
mcp_check( 'saved as Uncode does', array( 'header_uncodeblock', (string) $head, (string) $menu, (string) $foot ) === array( $meta( $copy, 'header_type' ), $meta( $copy, 'blocks_list' ), $meta( $copy, 'specific_menu' ), $meta( $copy, 'specific_footer_block' ) ) );
mcp_check( 'the live page waits', $copy !== $live && '' === $meta( $live, 'header_type' ) && '' === $meta( $live, 'specific_menu' ) );
$last = WPBakery_Uncode_MCP_Change_Log::entries( array( 'limit' => 1 ) )[0];
mcp_check( 'the log names them', str_contains( $last['summary'], "Header default → Head $tag" ) && str_contains( $last['summary'], "Footer default → Foot $tag" ) && 'waiting' === $last['result'], $last );

foreach ( array(
	'unknown_block'       => array( 'footer' => "Nothing $tag" ),
	'block_not_published' => array( 'footer' => "Draft $tag" ),
	'unknown_menu'        => array( 'menu' => "Nothing $tag" ),
) as $code => $args ) {
	mcp_check( "refused: $code", mcp_is_error( $set( $args ), $code ) );
}
mcp_check( 'a page is not a header', mcp_is_error( $set( array( 'header' => (string) $live ) ), 'unknown_block' ) );
mcp_check( 'one mistake saves nothing', mcp_is_error( $set( array( 'header' => 'none', 'footer' => 'nope' ) ), 'unknown_block' ) && 'header_uncodeblock' === $meta( $copy, 'header_type' ) );
mcp_check( 'not for a Content Block', mcp_is_error( $set( array( 'menu' => 'none' ), $head ), 'invalid_post' ) );

$r = $data->publish_page( $live, true );
$r = ! empty( $r['needs_confirmation'] ) ? $data->publish_page( $live, true ) : $r;
mcp_check( 'published', (string) $head === $meta( $live, 'blocks_list' ) && (string) $menu === $meta( $live, 'specific_menu' ), $r );

$set( array( 'header' => 'none', 'menu' => 'none', 'footer' => 'none' ) );
$copy = ( new WPBakery_Uncode_MCP_Page_Store() )->read_target( $live );
mcp_check( 'none', array( 'none', 'on', 'none' ) === array( $meta( $copy, 'header_type' ), $meta( $copy, 'specific_menu_remove' ), $meta( $copy, 'specific_footer_block' ) ) );
$r = $set( array( 'header' => 'default', 'menu' => 'default', 'footer' => 'Default' ) );
mcp_check( 'and back to the default', array( 'header' => 'default', 'menu' => 'default', 'footer' => 'default' ) === $r['layout'], $r );
$data->discard_page_changes( $live );
$data->undo_last_publish( $live );
mcp_check( 'undo removes it from the page', '' === $meta( $live, 'header_type' ) && '' === $meta( $live, 'specific_menu' ) && '' === $meta( $live, 'specific_footer_block' ) );

$block( "Foot $tag" );
mcp_check( 'two with one name need an id', mcp_is_error( $set( array( 'footer' => "Foot $tag" ) ), 'ambiguous_block' ) );

// Who may do what.
$user = wp_insert_user( array( 'user_login' => strtolower( $tag ), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $user );
$may = static fn( string $tool, array $input ) => true === wp_get_ability( "wpbakery-uncode-mcp/$tool" )->check_permissions( $input );
mcp_check( 'an editor may set a page', $may( 'set-page-layout', array( 'post_id' => $live ) ) );
mcp_check( 'but not menus', ! $may( 'get-menus', array() ) && ! $may( 'update-menu', array( 'menu' => 'x' ) ) && ! $may( 'set-menu-location', array( 'location' => 'primary', 'menu' => '' ) ) && ! $may( 'undo-menu-change', array( 'menu' => 'x' ) ) );
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
mcp_check( 'the tools work as abilities', is_array( wp_get_ability( 'wpbakery-uncode-mcp/get-menus' )->execute( array() ) ) && mcp_is_error( wp_get_ability( 'wpbakery-uncode-mcp/update-menu' )->execute( array( 'menu' => "Menu $tag", 'changes' => array( array( 'action' => 'remove', 'item_id' => 1 ) ) ) ), 'unknown_item' ) );

wp_delete_nav_menu( $menu );
mcp_finish( 'layout-test' );
