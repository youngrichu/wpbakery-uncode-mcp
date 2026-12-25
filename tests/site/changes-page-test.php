<?php
require __DIR__ . '/bootstrap.php';
require_once WPBAKERY_UNCODE_MCP_DIR . 'includes/admin/class-admin.php';

$L = 'WPBakery_Uncode_MCP_Change_Log';
global $wpdb;
$table = $L::table();
$first = (int) $wpdb->get_var( "SELECT MAX(id) FROM $table" );
$list  = static function ( array $input = array() ) { return wp_get_ability( 'wpbakery-uncode-mcp/list-changes' )->execute( $input ); };
$add   = static function ( int $post_id, string $value ) use ( $L ) {
	$L::run( 'test-tool', static function () use ( $L, $post_id, $value ) {
		$L::note_settings( $post_id ? 'page' : 'theme', array( 'css' => array( 'label' => 'CSS', 'old' => '', 'new' => $value ) ), 'live', $post_id );
		return array();
	}, array() );
};

mcp_check( 'list-changes is on by default', ! in_array( 'wpbakery-uncode-mcp/list-changes', wpbakery_uncode_mcp_default_disabled_tools(), true ) && null !== wp_get_ability( 'wpbakery-uncode-mcp/list-changes' ) );

$gone = mcp_page( '', 'publish', array( 'post_title' => 'Gone <b>page</b>' ) );
$here = mcp_page( '', 'publish', array( 'post_title' => 'Still here' ) );
$add( $gone, 'one' );
$add( $here, 'two' );
$add( 0, '<script>alert(1)</script>' );
wp_delete_post( $gone, true );

$all = $list( array( 'after_id' => $first ) );
mcp_check( 'newest first, with the site and version', is_array( $all ) && 3 === count( $all['changes'] ) && 'theme' === $all['changes'][0]['target'] && false === $all['more'] && WPBAKERY_UNCODE_MCP_VERSION === $all['plugin_version'] && '' !== $all['site'], $all );
mcp_check( 'a deleted page keeps its title and has no link', 'Gone <b>page</b>' === $all['changes'][2]['title'] && '' === $all['changes'][2]['url'] && '' !== $all['changes'][1]['url'], $all['changes'][2] );
$some = $list( array( 'after_id' => $first, 'limit' => 2 ) );
mcp_check( 'limit and more', 2 === count( $some['changes'] ) && true === $some['more'], $some );
mcp_check( 'one page only', 1 === count( $list( array( 'post_id' => $here ) )['changes'] ) );
mcp_check( 'after_id', 1 === count( $list( array( 'after_id' => $all['changes'][1]['id'] ) )['changes'] ) );

$editor = username_exists( 'mcp-test-editor' ) ?: wp_create_user( 'mcp-test-editor', wp_generate_password() );
( new WP_User( $editor ) )->set_role( 'editor' );
wp_set_current_user( $editor );
mcp_check( 'an editor cannot read it', is_wp_error( $list() ) );
wp_set_current_user( 1 );
wp_delete_user( $editor );

$admin  = new WPBakery_Uncode_MCP_Admin();
$render = static function ( int $paged = 1 ) use ( $admin ): string {
	$_GET = array( 'tab' => 'changes', 'paged' => (string) $paged );
	ob_start();
	$admin->render_page();
	return (string) ob_get_clean();
};
$page = $render();
mcp_check( 'the tab shows entries as text', str_contains( $page, 'Gone &lt;b&gt;page' ) && str_contains( $page, '&lt;script&gt;alert(1)' ) && ! str_contains( $page, '<script>alert' ) );
mcp_check( 'the tab links to a page that exists', str_contains( $page, 'href="' . esc_url( get_permalink( $here ) ) . '"' ) && ! str_contains( $page, 'page_id=' . $gone . '"' ) );

for ( $i = 0; $i < 60; $i++ ) {
	$add( 0, "bulk-$i-end" );
}
mcp_check( 'fifty on a page', str_contains( $render(), 'bulk-59-end' ) && ! str_contains( $render(), 'bulk-9-end' ) && str_contains( $render( 2 ), 'bulk-9-end' ) );
mcp_check( 'the tool caps at 100', count( $list( array( 'limit' => 5000 ) )['changes'] ?? array() ) <= 100 );

$wpdb->query( "DELETE FROM $table WHERE id > $first" );
mcp_finish( 'changes-page-test' );
