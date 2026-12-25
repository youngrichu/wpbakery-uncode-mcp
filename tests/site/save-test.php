<?php
require __DIR__ . '/bootstrap.php';

$data = new WPBakery_Uncode_MCP_Data();
$css  = static function ( int $id ): string { return (string) wpbakery()->get_shortcodes_css( $id, 'custom' ); };
$row  = static function ( string $inner ): string { return '[vc_row][vc_column width="1/1"]' . $inner . '[/vc_column][/vc_row]'; };

// Backslashes.
$id = mcp_page( $row( '[vc_column_text]C:\\Users\\demo[/vc_column_text][vc_column_text]Other[/vc_column_text]' ) );
$r  = $data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/1', 'content' => 'Changed' ) ) );
mcp_check( 'edit saves', ! is_wp_error( $r ), $r );
$now = get_post( $id )->post_content;
mcp_check( 'backslashes in a sibling survive', str_contains( $now, 'C:\\Users\\demo' ) && str_contains( $now, 'Changed' ), $now );

$r = $data->update_page_content( $id, $row( '[vc_column_text]D:\\new[/vc_column_text]' ), 'append' );
mcp_check( 'append keeps backslashes', str_contains( get_post( $id )->post_content, 'D:\\new' ) && str_contains( get_post( $id )->post_content, 'C:\\Users' ) );

$r = $data->create_page( array( 'title' => 'Slash \\ title', 'content' => $row( '[vc_column_text]E:\\made[/vc_column_text]' ) ) );
$GLOBALS['mcp_test_posts'][] = $r['post_id'];
mcp_check( 'create keeps backslashes', str_contains( get_post( $r['post_id'] )->post_content, 'E:\\made' ), $r );
mcp_check( 'create keeps a backslash in the title', 'Slash \\ title' === get_post( $r['post_id'] )->post_title );

$data->update_uncode_meta( $id, array( '_uncode_test_note' => 'F:\\meta' ) );
mcp_check( 'page setting keeps backslashes', 'F:\\meta' === get_post_meta( $id, '_uncode_test_note', true ) );

// Page CSS.
$id = mcp_page( $row( '[vc_column_text css=".vc_custom_1111{padding-top: 11px !important;}"]Hello[/vc_column_text]' ) );
wpbakery()->buildShortcodesCss( $id, 'custom' );
mcp_check( 'starts with 11px', str_contains( $css( $id ), '11px' ) );
$data->apply_content_ops( $id, array( array( 'op' => 'set_attrs', 'path' => '0/0/0', 'attrs' => array( 'css' => '.vc_custom_2222{padding-top: 99px !important;}' ) ) ) );
mcp_check( 'css follows the edit', str_contains( $css( $id ), '99px' ) && ! str_contains( $css( $id ), '11px' ), $css( $id ) );
$data->apply_content_ops( $id, array( array( 'op' => 'set_attrs', 'path' => '0/0/0', 'attrs' => array( 'css' => null ) ) ) );
mcp_check( 'removed css is cleared', '' === $css( $id ), $css( $id ) );

$r = $data->create_page( array( 'title' => 'Css', 'content' => $row( '[vc_column_text css=".vc_custom_3{margin-top: 33px !important;}"]Hi[/vc_column_text]' ) ) );
$GLOBALS['mcp_test_posts'][] = $r['post_id'];
mcp_check( 'new page has css', str_contains( $css( $r['post_id'] ), '33px' ), $css( $r['post_id'] ) );

// A filter that changes content on the way in must not be reported as success.
$id     = mcp_page( $row( '[vc_column_text]Original[/vc_column_text]' ) );
$before = get_post( $id )->post_content;
$mangle = static function ( $c ) { return str_replace( 'Precious', '', $c ); };
add_filter( 'content_save_pre', $mangle );
$r = $data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Precious text' ) ) );
remove_filter( 'content_save_pre', $mangle );
mcp_check( 'altered save is an error', mcp_is_error( $r, 'save_mismatch' ), $r );
mcp_check( 'altered save is rolled back', $before === get_post( $id )->post_content, get_post( $id )->post_content );

// Uncode drops a colour setting that says nothing new.
if ( function_exists( 'uncode_get_clean_dynamic_css_shortcode_content' ) ) {
	$id = mcp_page( $row( 'x' ) );
	$r  = $data->apply_content_ops( $id, array( array( 'op' => 'set_attrs', 'path' => '0/0', 'attrs' => array( 'back_color_type' => 'uncode-palette' ) ) ) );
	mcp_check( 'a setting Uncode drops is not taken for damage', ! is_wp_error( $r ), $r );
	$before  = get_post( $id )->post_content;
	$meddler = static fn( $text ) => str_replace( 'NEW', 'OTHER', $text );
	add_filter( 'content_save_pre', $meddler );
	$r = $data->apply_content_ops( $id, array( array( 'op' => 'set_attrs', 'path' => '0/0', 'attrs' => array( 'el_class' => 'NEW', 'back_color_type' => 'uncode-palette' ) ) ) );
	remove_filter( 'content_save_pre', $meddler );
	mcp_check( 'any other change on save is still refused', mcp_is_error( $r, 'save_mismatch' ) && get_post( $id )->post_content === $before, $r );
}

mcp_finish( 'save-test' );
