<?php
require __DIR__ . '/bootstrap.php';

$L = 'WPBakery_Uncode_MCP_Change_Log';
global $wpdb;
$L::install();
$first = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . $L::table() );
$run   = static function ( string $slug, array $input ) { return wp_get_ability( 'wpbakery-uncode-mcp/' . $slug )->execute( $input ); };
$count = static function () use ( $L, $first ): int { return count( $L::entries( array( 'after_id' => $first, 'limit' => 100 ) ) ); };
$last  = static function () use ( $L ): array { return $L::entries( array( 'limit' => 1 ) )[0] ?? array(); };
$has   = static function ( string $h, string $n ): bool { return str_contains( $h, $n ); };

// A connection signs in, the way WordPress announces it.
$made = WPBakery_Uncode_MCP_Connections::create( 'Log test app' );
do_action( 'application_password_did_authenticate', wp_get_current_user(), WP_Application_Passwords::get_user_application_password( 1, $made['uuid'] ) );

// Pages.
$page = $run( 'create-page', array( 'title' => 'Log "test"', 'content' => '[vc_row][vc_column width="1/1"][vc_column_text]One[/vc_column_text][/vc_column][/vc_row]', 'uncode_meta' => array( '_uncode_specific_menu_opaque' => 'off' ) ) );
$id   = $page['post_id'];
$GLOBALS['mcp_test_posts'][] = $id;
$e = $last();
mcp_check( 'creating a page makes one entry', 1 === $count() && 'draft' === $e['result'] && $id === $e['post_id'] && 'Log "test"' === $e['title'] && 'create-page' === $e['tool'] && $has( $e['summary'], 'created' ), $e );
mcp_check( 'the entry names the connection and user', 'Log test app' === $e['connection'] && 'admin' === $e['user'], $e );
mcp_check( 'the time is UTC', abs( strtotime( $e['time'] ) - time() ) < 60 && str_ends_with( $e['time'], 'Z' ), $e['time'] );
$edit = static function ( string $text, array $more = array() ) use ( $run, $id ) { return $run( 'apply-content-ops', array( 'post_id' => $id, 'ops' => array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => $text ) ) ) + $more ); };
$edit( 'Two' );
mcp_check( 'editing a draft', 2 === $count() && 'draft' === $last()['result'] && $has( $last()['summary'], '1 edit' ), $last() );
$edit( 'Two' );
$edit( 'Three', array( 'dry_run' => true ) );
$run( 'get-page', array( 'post_id' => $id ) );
$run( 'get-content-tree', array( 'post_id' => $id ) );
mcp_check( 'no entry for no change, a dry run or reading', 2 === $count() );
$run( 'publish-page', array( 'post_id' => $id ) );
mcp_check( 'publishing', 3 === $count() && 'published' === $last()['result'], $last() );
$edit( 'Four' );
mcp_check( 'editing a live page waits', 4 === $count() && 'waiting' === $last()['result'] && $id === $last()['post_id'], $last() );
$run( 'update-uncode-meta', array( 'post_id' => $id, 'meta' => array( '_uncode_specific_menu_opaque' => 'on' ) ) );
mcp_check( 'a page setting keeps old and new', 5 === $count() && 'off' === $last()['details']['changes'][0]['old']['text'] && 'on' === $last()['details']['changes'][0]['new']['text'], $last() );
$run( 'update-uncode-meta', array( 'post_id' => $id, 'meta' => array( '_uncode_specific_menu_opaque' => 'on' ) ) );
mcp_check( 'the same page setting again makes none', 5 === $count() );
$run( 'discard-page-changes', array( 'post_id' => $id ) );
mcp_check( 'discarding', 6 === $count() && 'discarded' === $last()['result'], $last() );
$run( 'undo-last-publish', array( 'post_id' => $id ) );
mcp_check( 'undoing', 7 === $count() && 'undone' === $last()['result'], $last() );

// Theme settings.
$original = get_option( 'uncode' );
$before   = $original;
unset( $before['_uncode_menu_font_size'] );
update_option( 'uncode', $before );
$default = (string) ( ( new WPBakery_Uncode_MCP_Theme_Settings() )->schema()['_uncode_menu_font_size']['std'] ?? '' );
$run( 'update-theme-settings', array( 'changes' => array( '_uncode_menu_font_size' => '14' ) ) );
$e = $last();
mcp_check( 'a theme setting is live, from its default', 8 === $count() && 'live' === $e['result'] && 'theme' === $e['target'] && $default === $e['details']['changes'][0]['old']['text'] && '14' === $e['details']['changes'][0]['new']['text'], $e );
mcp_check( 'its summary reads well', $has( $e['summary'], $default . ' → 14' ), $e['summary'] );
$run( 'update-theme-settings', array( 'changes' => array( '_uncode_menu_sticky' => 'maybe' ) ) );
$run( 'update-theme-settings', array( 'changes' => array( '_uncode_menu_font_size' => '14' ) ) );
mcp_check( 'a refused or repeated setting makes none', 8 === $count() );
$css = '.a{color:red}' . str_repeat( ' ', 10 ) . str_repeat( '.b{margin:0}', 60 );
$run( 'update-theme-css-js', array( 'css' => $css ) );
$new = $last()['details']['changes'][0]['new'];
mcp_check( 'long values are cut', 9 === $count() && 200 === mb_strlen( $new['text'] ) && $new['length'] > 700, $new );
$run( 'restore-last-snapshot', array() );
mcp_check( 'restoring', 10 === $count() && 'restored' === $last()['result'], $last() );
update_option( 'uncode', $original );

// Secrets, a failure after a change, and a missing table.
$L::run( 'x', static function () use ( $L ) {
	$L::note_settings( 'theme', array( '_uncode_maps_api_key' => array( 'label' => 'Key', 'old' => 'old-secret', 'new' => 'new-secret' ), 'list' => array( 'label' => 'List', 'old' => array(), 'new' => array( array( 'token' => 'nested-secret', 'name' => 'ok' ) ) ) ), 'live' );
	return new WP_Error( 'later', 'Failed later.' );
}, array() );
$raw = (string) wp_json_encode( $last() );
mcp_check( 'a change before a failure is kept', 11 === $count() );
mcp_check( 'secrets are hidden', ! $has( $raw, 'secret' ) && $has( $raw, 'ok' ) && true === $last()['details']['changes'][0]['hidden'], $raw );

WPBakery_Uncode_MCP_Connections::disconnect( 1, $made['uuid'] );
mcp_check( 'the connection name survives a disconnect', 'Log test app' === $last()['connection'] );

$table = $L::table();
$prefix       = $wpdb->prefix;
$wpdb->prefix = 'gone_';
$r = $edit( 'No table' );
mcp_check( 'without a table the edit still works and says so', ! is_wp_error( $r ) && true === $r['success'] && false === ( $r['change_logged'] ?? null ) && $has( get_post( $id )->post_content, 'No table' ), $r );
$wpdb->prefix = $prefix;
mcp_check( 'the table is checked again on the next load', false === get_option( $L::VERSION_OPTION ) );
$L::install();
mcp_check( 'and keeps its entries', $L::VERSION === get_option( $L::VERSION_OPTION ) && $L::count() > 0 );
$L::run( 'x', static function () use ( $L ) {
	$L::note_settings( 'theme', array( 'maps' => array( 'label' => 'API Key', 'old' => '', 'new' => 'abc' ) ), 'live' );
	return array();
}, array() );
mcp_check( 'a secret-looking label hides the value too', true === $last()['details']['changes'][0]['hidden'] );

for ( $i = 0; $i < 505; $i++ ) {
	$L::run( 'x', static function () use ( $L, $i ) {
		$L::note_settings( 'theme', array( 'n' => array( 'label' => 'n', 'old' => 0, 'new' => $i ) ), 'live' );
		return array();
	}, array() );
}
mcp_check( 'keeps the newest 500', 500 === $L::count() && '504' === $last()['details']['changes'][0]['new']['text'], $L::count() );

$wpdb->query( "DELETE FROM $table WHERE id > $first" );
// Building pages.
$copied = $run( 'copy-page', array( 'post_id' => $id, 'title' => 'Second' ) );
$GLOBALS['mcp_test_posts'][] = $copied['post_id'];
mcp_check( 'a copy says what it came from', 'Page "Second": copied from "Log "test""' === $last()['summary'] && 'draft' === $last()['result'], $last() );
$templates = get_option( 'wpb_js_templates' );
update_option( 'wpb_js_templates', array( 'a_1' => array( 'name' => 'Prices', 'template' => '[vc_row][vc_column]x[/vc_column][/vc_row]' ) ) );
$run( 'insert-section', array( 'post_id' => $copied['post_id'], 'section_id' => 'saved:a_1' ) );
mcp_check( 'a section by name', 'Page "Second": section "Prices" added' === $last()['summary'], $last() );
false === $templates ? delete_option( 'wpb_js_templates' ) : update_option( 'wpb_js_templates', $templates );
$image = $run( 'add-media', array( 'name' => 'log-shape.gif', 'data' => 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ) );
mcp_check( 'an image by file name', ! is_wp_error( $image ) && 1 === preg_match( '/^Image "log-shape[\w-]*\.gif"$/', $last()['summary'] ) && 'added' === $last()['result'] && $image['url'] === $last()['url'], $last() );
$run( 'set-featured-image', array( 'post_id' => $copied['post_id'], 'media_id' => $image['media_id'] ) );
mcp_check( 'the featured image', $has( $last()['summary'], 'Featured image (empty) → log-shape' ), $last() );
$before = $count();
foreach ( array( 'find-pages', 'find-sections', 'find-media' ) as $tool ) {
	mcp_check( "$tool runs without input", ! is_wp_error( $run( $tool, array() ) ) );
}
mcp_check( 'looking is not a change', $before === $count() );
wp_delete_attachment( $image['media_id'], true );
mcp_check( 'a deleted image has no link', '' === WPBakery_Uncode_MCP_Change_Log::entries( array( 'post_id' => $image['media_id'] ) )[0]['url'] );

mcp_finish( 'change-log-test' );
