<?php
require __DIR__ . '/bootstrap.php';

$data = new WPBakery_Uncode_MCP_Data();
$ids  = static fn( array $r ): array => array_column( $r['pages'], 'post_id' );
$tag  = 'Zq' . wp_rand( 1000, 9999 );
$text = '[vc_row][vc_column width="1/1"][vc_column_text]Original \\ text[/vc_column_text][/vc_column][/vc_row]';

$live  = mcp_page( $text, 'publish', array( 'post_title' => "About $tag us", 'post_name' => strtolower( "who-$tag" ), 'post_excerpt' => 'Short' ) );
$draft = mcp_page( $text, 'draft', array( 'post_title' => "Services $tag" ) );
$post  = mcp_page( $text, 'publish', array( 'post_title' => "News $tag", 'post_type' => 'post' ) );

mcp_check( 'finds all three', 3 === count( $ids( $data->find_pages( array( 'search' => $tag ) ) ) ) );
mcp_check( 'finds by words in any order', array( $live ) === $ids( $data->find_pages( array( 'search' => "us $tag about" ) ) ) );
mcp_check( 'finds by part of the address', array( $live ) === $ids( $data->find_pages( array( 'search' => strtolower( "who-$tag" ) ) ) ) );
mcp_check( 'finds by full address', array( $live ) === $ids( $data->find_pages( array( 'search' => home_url( strtolower( "/who-$tag/" ) ) ) ) ) );
mcp_check( 'type', array( $post ) === $ids( $data->find_pages( array( 'search' => $tag, 'type' => 'post' ) ) ) );
mcp_check( 'status', array( $draft ) === $ids( $data->find_pages( array( 'search' => $tag, 'status' => 'draft' ) ) ) );
mcp_check( 'unknown type finds nothing', array() === $ids( $data->find_pages( array( 'type' => 'attachment' ) ) ) );
mcp_check( 'signs are looked for as they are', array() === $ids( $data->find_pages( array( 'search' => $tag . '%' ) ) ) );
$r = $data->find_pages( array( 'search' => $tag, 'limit' => 2 ) );
mcp_check( 'more to see', 2 === count( $r['pages'] ) && true === $r['more'] );
$r = $data->find_pages( array( 'search' => $tag, 'limit' => 2, 'offset' => 2 ) );
mcp_check( 'the rest', 1 === count( $r['pages'] ) && false === $r['more'] );

// Copy.
$image = wp_insert_attachment( array( 'post_title' => 'pic', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), 'pic.png' );
$GLOBALS['mcp_test_posts'][] = $image;
update_post_meta( $live, '_thumbnail_id', $image );
update_post_meta( $live, '_uncode_test_note', wp_slash( 'G:\\x' ) );
update_post_meta( $live, '_yoast_wpseo_title', 'SEO' );
$term = wp_insert_term( "Cat $tag", 'page_category' );
if ( ! is_wp_error( $term ) ) {
	wp_set_object_terms( $live, array( $term['term_id'] ), 'page_category' );
}
$data->apply_content_ops( $live, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Waiting text' ) ) );
$r = $data->find_pages( array( 'search' => $tag, 'type' => 'page' ) );
mcp_check( 'a waiting copy is not a page of its own', 2 === count( $r['pages'] ), $r );
mcp_check( 'its page says it is waiting', true === array_column( $r['pages'], 'waiting', 'post_id' )[ $live ] );

$r    = $data->copy_page( array( 'post_id' => $live, 'title' => "New $tag" ) );
$copy = $r['post_id'];
$GLOBALS['mcp_test_posts'][] = $copy;
mcp_check( 'copy is a draft with its own title', 'draft' === get_post_status( $copy ) && "New $tag" === get_the_title( $copy ) );
mcp_check( 'same content, without waiting changes', get_post( $live )->post_content === get_post( $copy )->post_content && true === $r['left_out_waiting'] );
mcp_check( 'settings, image and excerpt come along', 'G:\\x' === get_post_meta( $copy, '_uncode_test_note', true ) && $image === (int) get_post_meta( $copy, '_thumbnail_id', true ) && 'Short' === get_post( $copy )->post_excerpt );
mcp_check( 'categories come along', is_wp_error( $term ) || array( $term['term_id'] ) === wp_get_object_terms( $copy, 'page_category', array( 'fields' => 'ids' ) ) );
mcp_check( 'nothing of ours or SEO comes along', ! preg_grep( '/^_wumcp|yoast/', array_keys( get_post_meta( $copy ) ) ) );
$before = get_post( $live )->post_content;
$data->apply_content_ops( $copy, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Mine' ) ) );
mcp_check( 'editing the copy leaves the original alone', get_post( $live )->post_content === $before && str_contains( get_post( $copy )->post_content, 'Mine' ) );
$waiting = ( new WPBakery_Uncode_MCP_Page_Store() )->waiting_copy( $live );
$r       = $data->copy_page( array( 'post_id' => $waiting ) );
$GLOBALS['mcp_test_posts'][] = $r['post_id'];
mcp_check( 'copying a waiting copy copies its page', "About $tag us (copy)" === $r['title'] );
mcp_check( 'images cannot be copied as pages', mcp_is_error( $data->copy_page( array( 'post_id' => $image ) ), 'invalid_post' ) );

// Other types.
foreach ( array( 'portfolio', 'uncodeblock' ) as $type ) {
	if ( ! post_type_exists( $type ) ) {
		continue;
	}
	$r = $data->create_page( array( 'title' => "$type $tag", 'post_type' => $type, 'content' => $text ) );
	$GLOBALS['mcp_test_posts'][] = $r['post_id'];
	mcp_check( "creates $type", $type === get_post_type( $r['post_id'] ) && '' !== $r['preview_url'], $r );
	mcp_check( "finds $type", in_array( $r['post_id'], $ids( $data->find_pages( array( 'search' => $tag, 'type' => $type ) ) ), true ) );
}
if ( 'uncodeblock' === $type ) {
	$block = $r['post_id'];
	mcp_page( "[uncode_block id=\"$block\"]", 'publish' );
	mcp_check( 'a block says where it is used', array( 'theme_settings' => array(), 'pages' => 1 ) === $data->describe_page( $block )['used_by'], $data->describe_page( $block ) );
}
mcp_check( 'unknown type is refused', mcp_is_error( $data->create_page( array( 'title' => 'x', 'post_type' => 'attachment' ) ), 'unknown_type' ) );

// Someone who may only write their own posts.
$user = wp_insert_user( array( 'user_login' => "mcp-$tag", 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$own  = mcp_page( $text, 'draft', array( 'post_title' => "Own $tag", 'post_type' => 'post', 'post_author' => $user ) );
wp_set_current_user( $user );
mcp_check( 'an author finds only their own', array( $own ) === $ids( $data->find_pages( array( 'search' => $tag ) ) ), $ids( $data->find_pages( array( 'search' => $tag ) ) ) );
mcp_check( 'an author cannot copy a page', mcp_is_error( $data->copy_page( array( 'post_id' => $live ) ), 'cannot_create' ) );
wp_set_current_user( 1 );
$data->discard_page_changes( $live );
if ( ! is_wp_error( $term ) ) {
	wp_delete_term( $term['term_id'], 'page_category' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
mcp_finish( 'find-copy-test' );
