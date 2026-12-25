<?php
require __DIR__ . '/bootstrap.php';

$data  = new WPBakery_Uncode_MCP_Data();
$text  = static function ( string $t, string $css = '' ): string { return '[vc_row][vc_column width="1/1"][vc_column_text' . ( $css ? ' css="' . $css . '"' : '' ) . ']' . $t . '[/vc_column_text][/vc_column][/vc_row]'; };
$edit  = static function ( int $id, string $t ) use ( $data ) { return $data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => $t ) ) ); };
$body  = static function ( int $id ): string { clean_post_cache( $id ); return (string) get_post( $id )->post_content; };
$has   = static function ( string $h, string $n ): bool { return str_contains( $h, $n ); };

$r = $data->create_page( array( 'title' => 'Wants publish', 'status' => 'publish' ) );
$GLOBALS['mcp_test_posts'][] = $r['post_id'];
mcp_check( 'new pages are drafts', 'draft' === get_post_status( $r['post_id'] ), $r );

$draft = mcp_page( $text( 'Draft' ) );
$r     = $edit( $draft, 'Draft two' );
mcp_check( 'a draft is edited directly', $has( $body( $draft ), 'Draft two' ) && false === $r['waiting'], $r );

// Edits to a live page wait.
$live = mcp_page( $text( 'One', '.vc_custom_1{padding-top: 11px !important;}' ), 'publish', array( 'post_name' => 'mcp-live', 'post_date' => '2026-01-02 03:04:05' ) );
update_post_meta( $live, '_uncode_specific_menu_opaque', 'off' );
$before = $body( $live );
$r      = $edit( $live, 'Two' );
mcp_check( 'edit is reported as waiting with a preview', ! is_wp_error( $r ) && true === $r['waiting'] && $live === $r['live_post_id'] && $has( $r['preview_url'], 'preview=true' ), $r );
mcp_check( 'live content is unchanged', $before === $body( $live ) );
$copy = (int) get_post_meta( $live, '_wumcp_waiting_copy', true );
$GLOBALS['mcp_test_posts'][] = $copy;
mcp_check( 'the copy is a draft', 'draft' === get_post_status( $copy ) && $has( $body( $copy ), 'Two' ) );
$data->apply_content_ops( $live, array( array( 'op' => 'set_attrs', 'path' => '0/0/0', 'attrs' => array( 'css' => '.vc_custom_2{padding-top: 22px !important;}' ) ) ) );
mcp_check( 'a second edit uses the same copy', $copy === (int) get_post_meta( $live, '_wumcp_waiting_copy', true ) && $has( $body( $copy ), '22px' ) && $has( $body( $copy ), 'Two' ) );
$data->update_uncode_meta( $live, array( '_uncode_specific_menu_opaque' => 'on' ) );
mcp_check( 'page settings wait too', 'off' === get_post_meta( $live, '_uncode_specific_menu_opaque', true ) && 'on' === get_post_meta( $copy, '_uncode_specific_menu_opaque', true ) );
$tree = $data->get_content_tree( $live, '', 5, true );
$page = $data->get_page_payload( $live );
$meta = $data->get_uncode_meta( $live, array( '_uncode_specific_menu_opaque' ) );
mcp_check( 'reading shows the waiting version', $has( wp_json_encode( $tree ), 'Two' ) && $has( $page['content_raw'], 'Two' ) && 'on' === $meta['meta']['_uncode_specific_menu_opaque'] && $live === $page['post_id'], $page );
mcp_check( 'the Pages list labels the copy', $has( implode( ' ', apply_filters( 'display_post_states', array(), get_post( $copy ) ) ), 'waiting' ) );

// Publish.
$purged = array();
add_action( 'litespeed_purge_post', static function ( $id ) use ( &$purged ) { $purged[] = $id; } );
defined( 'LSCWP_V' ) || define( 'LSCWP_V', 'test' );
$old = get_post( $live );
$r   = $data->publish_page( $live );
$new = get_post( $live );
mcp_check( 'publish applies content and settings', ! is_wp_error( $r ) && $has( $body( $live ), 'Two' ) && 'on' === get_post_meta( $live, '_uncode_specific_menu_opaque', true ), $r );
mcp_check( 'publish applies css', $has( (string) wpbakery()->get_shortcodes_css( $live, 'custom' ), '22px' ) );
mcp_check( 'publish keeps address, title, author and date', array( $old->post_name, $old->post_title, $old->post_author, $old->post_date, 'publish' ) === array( $new->post_name, $new->post_title, $new->post_author, $new->post_date, $new->post_status ) );
mcp_check( 'publish removes the copy', null === get_post( $copy ) && '' === get_post_meta( $live, '_wumcp_waiting_copy', true ) );
mcp_check( 'publish clears the page cache', array( $live ) === $purged && 'cleared' === $r['cache'], $purged );
mcp_check( 'nothing left to publish', mcp_is_error( $data->publish_page( $live ), 'nothing_to_publish' ) );

// Undo.
$r = $data->undo_last_publish( $live );
mcp_check( 'undo restores content, settings and css', ! is_wp_error( $r ) && $before === $body( $live ) && 'off' === get_post_meta( $live, '_uncode_specific_menu_opaque', true ) && $has( (string) wpbakery()->get_shortcodes_css( $live, 'custom' ), '11px' ), $r );
mcp_check( 'undo clears the page cache', array( $live, $live ) === $purged );
mcp_check( 'nothing left to undo', mcp_is_error( $data->undo_last_publish( $live ), 'nothing_to_undo' ) );

// Conflicts.
$edit( $live, 'AI version' );
$GLOBALS['mcp_test_posts'][] = (int) get_post_meta( $live, '_wumcp_waiting_copy', true );
wp_update_post( wp_slash( array( 'ID' => $live, 'post_content' => $text( 'Human version' ) ) ) );
$r = $data->publish_page( $live );
mcp_check( 'publish refuses after a live change', mcp_is_error( $r, 'page_changed' ) && $has( $body( $live ), 'Human version' ), $r );
$r = $data->discard_page_changes( $live );
mcp_check( 'discard leaves live alone', ! is_wp_error( $r ) && $has( $body( $live ), 'Human version' ) && ! metadata_exists( 'post', $live, '_wumcp_waiting_copy' ), $r );
mcp_check( 'nothing left to discard', mcp_is_error( $data->discard_page_changes( $live ), 'nothing_waiting' ) );
$edit( $live, 'Published by AI' );
$data->publish_page( $live );
wp_update_post( wp_slash( array( 'ID' => $live, 'post_content' => $text( 'Later human edit' ) ) ) );
mcp_check( 'undo refuses after a later change', mcp_is_error( $data->undo_last_publish( $live ), 'page_changed' ) && $has( $body( $live ), 'Later human edit' ) );

// A copy someone trashed or published on its own is no longer waiting.
$edit( $live, 'Trashed idea' );
$gone = (int) get_post_meta( $live, '_wumcp_waiting_copy', true );
$GLOBALS['mcp_test_posts'][] = $gone;
wp_trash_post( $gone );
$r    = $edit( $live, 'Fresh idea' );
$next = (int) get_post_meta( $live, '_wumcp_waiting_copy', true );
$GLOBALS['mcp_test_posts'][] = $next;
mcp_check( 'a trashed copy is replaced', $next !== $gone && $has( $body( $next ), 'Fresh idea' ), $r );
wp_publish_post( $next );
$r = $edit( $next, 'Separate page' );
$GLOBALS['mcp_test_posts'][] = (int) get_post_meta( $next, '_wumcp_waiting_copy', true );
mcp_check( 'a copy published by hand is its own page', ! is_wp_error( $r ) && $next === $r['live_post_id'], $r );

// Failed or empty requests leave nothing waiting.
$clean  = mcp_page( $text( 'Clean' ), 'publish' );
$mangle = static function ( $c ) { return str_replace( 'Precious', '', $c ); };
add_filter( 'content_save_pre', $mangle );
$r = $edit( $clean, 'Precious' );
$u = $data->update_page_content( $clean, $text( 'Precious' ) );
remove_filter( 'content_save_pre', $mangle );
mcp_check( 'a failed first edit leaves no copy', mcp_is_error( $r, 'save_mismatch' ) && mcp_is_error( $u, 'save_mismatch' ) && ! metadata_exists( 'post', $clean, '_wumcp_waiting_copy' ), $r );
$r = $data->update_uncode_meta( $clean, array( 'siteurl' => 'x' ) );
mcp_check( 'no valid page setting leaves no copy', mcp_is_error( $r, 'no_uncode_keys' ) && ! metadata_exists( 'post', $clean, '_wumcp_waiting_copy' ), $r );

// First publish of a draft, and undoing it.
$first = mcp_page( $text( 'First' ) );
$r     = $data->publish_page( $first );
mcp_check( 'publishes a draft', ! is_wp_error( $r ) && 'publish' === get_post_status( $first ), $r );
$r = $data->undo_last_publish( $first );
mcp_check( 'undoing a first publish returns it to draft', ! is_wp_error( $r ) && 'draft' === get_post_status( $first ), $r );

// History limit.
$many = mcp_page( $text( 'v0' ), 'publish' );
for ( $i = 1; $i <= 12; $i++ ) {
	$edit( $many, "v$i" );
	$data->publish_page( $many );
}
mcp_check( 'keeps ten versions', 10 === count( get_post_meta( $many, '_wumcp_versions', true ) ) );
for ( $i = 0; $i < 10; $i++ ) {
	$data->undo_last_publish( $many );
}
mcp_check( 'ten undos go back ten versions', $has( $body( $many ), ']v2[' ), $body( $many ) );

// Private pages are live too.
$private = mcp_page( $text( 'Secret' ), 'private' );
$edit( $private, 'Secret two' );
mcp_check( 'private pages wait and stay private', $has( $body( $private ), 'Secret[' ) && ! is_wp_error( $data->publish_page( $private ) ) && 'private' === get_post_status( $private ) && $has( $body( $private ), 'Secret two' ) );

// Permissions.
$uid = wp_insert_user( array( 'user_login' => 'mcp_contrib', 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );
$own = mcp_page( $text( 'Mine' ), 'draft', array( 'post_type' => 'post', 'post_author' => $uid ) );
wp_set_current_user( $uid );
mcp_check( 'a contributor cannot publish', mcp_is_error( $data->publish_page( $own ), 'cannot_publish' ) && 'draft' === get_post_status( $own ) );
mcp_check( 'a contributor cannot undo or discard elsewhere', mcp_is_error( $data->undo_last_publish( $many ), 'cannot_publish' ) && mcp_is_error( $data->discard_page_changes( $many ), 'cannot_edit' ) );
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );

foreach ( array( 'publish-page', 'discard-page-changes', 'undo-last-publish' ) as $tool ) {
	mcp_check( "$tool is registered", wp_has_ability( "wpbakery-uncode-mcp/$tool" ) );
}
mcp_finish( 'publish-test' );
