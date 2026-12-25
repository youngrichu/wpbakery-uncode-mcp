<?php
require __DIR__ . '/bootstrap.php';

$menus  = 'WPBakery_Uncode_MCP_Menus';
$places = get_nav_menu_locations();
$kept   = get_option( $menus::HISTORY );
$tag    = 'Zm' . wp_rand( 1000, 9999 );
$home   = mcp_page( 'x', 'publish', array( 'post_title' => "Home $tag" ) );
$shop   = mcp_page( 'x', 'publish', array( 'post_title' => "Shop & \"more\" $tag" ) );
$draft  = mcp_page( 'x', 'draft', array( 'post_title' => "Later $tag" ) );
$made   = array();
$save   = static function ( array $args, string $how = 'update' ) use ( $menus ) {
	$asked = $menus::$how( $args );
	return is_wp_error( $asked ) || ! isset( $asked['confirm'] ) ? $asked : $menus::$how( $args + array( 'confirm' => $asked['confirm'] ) );
};
$lines  = static function ( array $items, string $in = '' ) use ( &$lines, $tag ): array {
	$out = array();
	foreach ( $items as $item ) {
		$out[] = $in . trim( str_replace( $tag, '', $item['title'] ) );
		$out   = array_merge( $out, $lines( $item['items'] ?? array(), "$in-" ) );
	}
	return $out;
};
$items  = static fn( int $id ): array => array_column( $menus::all()['menus'], 'items', 'menu_id' )[ $id ];
// Everything WordPress keeps about each item, straight from the database.
$raw    = static function ( int $id ): array {
	$out = array();
	foreach ( get_objects_in_term( $id, 'nav_menu' ) as $item ) {
		clean_post_cache( $item );
		$post         = get_post( $item, ARRAY_A );
		$out[ $item ] = array( $post['post_title'], $post['post_status'], $post['post_excerpt'], $post['menu_order'], $post['post_modified'], get_post_meta( $item ) );
	}
	return $out;
};

// Making one.
$args = array(
	'new_menu' => "Main $tag",
	'changes'  => array(
		array( 'action' => 'add', 'page_id' => $home ),
		array( 'action' => 'add', 'title' => 'About \\ us', 'url' => '#about', 'key' => 'about' ),
		array( 'action' => 'add', 'page_id' => $shop, 'parent_key' => 'about' ),
		array( 'action' => 'add', 'title' => 'Call', 'url' => 'tel:+97100', 'parent_key' => 'about' ),
		array( 'action' => 'add', 'title' => 'Contact', 'url' => 'https://a.test/c?x=1&y=2' ),
	),
);
$asked = $menus::update( $args );
mcp_check( 'first shows it and saves nothing', false === $asked['saved'] && array() === $asked['before'] && 3 === count( $asked['after'] ) && is_wp_error( $menus::find( "Main $tag" ) ), $asked );
$done   = $menus::update( $args + array( 'confirm' => $asked['confirm'] ) );
$id     = $done['menu_id'] ?? 0;
$made[] = $id;
mcp_check( 'then saves', true === ( $done['saved'] ?? false ) && array( 'Home', 'About \\ us', '-Shop & "more"', '-Call', 'Contact' ) === $lines( $items( $id ) ), is_wp_error( $done ) ? $done->get_error_message() : $lines( $items( $id ) ) );
$theirs = wp_get_nav_menu_items( $id );
mcp_check( 'WordPress sees the same menu', 5 === count( $theirs ) && 'https://a.test/c?x=1&y=2' === html_entity_decode( $theirs[4]->url ) && (int) $theirs[2]->menu_item_parent === $theirs[1]->ID && get_permalink( $shop ) === $theirs[2]->url, wp_list_pluck( $theirs, 'url' ) );
mcp_check( 'a name is used once', mcp_is_error( $save( $args ), 'menu_exists' ) );
$html = wp_nav_menu( array( 'menu' => $id, 'echo' => false ) );
mcp_check( 'it shows', str_contains( $html, 'tel:+97100' ) && str_contains( $html, get_permalink( $home ) ) );

// Uncode's and other plugins' settings on items that are not named.
$by = array();
foreach ( $theirs as $item ) {
	$by[ $item->menu_order ] = $item->ID;
}
list( $i_home, $i_about, $i_shop, $i_call, $i_contact ) = array_values( $by );
update_post_meta( $i_about, '_menu_item_icon', 'fa fa-star' );
update_post_meta( $i_about, '_menu_item_megamenu', (string) $home );
update_post_meta( $i_contact, '_menu_item_button', 'btn-accent' );
update_post_meta( $i_contact, '_other_plugin', wp_slash( array( 'a' => 'C:\\x', 'b' => array( 1, true ) ) ) );
add_post_meta( $i_contact, '_two_rows', 'one' );
add_post_meta( $i_contact, '_two_rows', 'two' );
$start = $raw( $id );
mcp_check( 'says which items have Uncode settings', array( 'icon', 'megamenu' ) === $items( $id )[1]['uncode_settings'] );

$r   = $save( array( 'menu' => "main $tag", 'changes' => array( array( 'action' => 'edit', 'item_id' => $i_home, 'title' => 'Start "here"' ) ) ) );
$now = $raw( $id );
mcp_check( 'renamed', 'Start "here"' === $r['items'][0]['title'], $r );
unset( $now[ $i_home ] );
mcp_check( 'the others are exactly the same', $now === array_diff_key( $start, array( $i_home => 1 ) ) );

$asked = $menus::update( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => $i_call ) ) ) );
wp_update_post( array( 'ID' => $i_shop, 'post_title' => 'By hand' ) );
$r = $menus::update( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => $i_call ) ), 'confirm' => $asked['confirm'] ) );
mcp_check( 'refused when someone changed it meanwhile', mcp_is_error( $r, 'confirm_mismatch' ) && 5 === count( $items( $id )[1]['items'] ) + 3, $r );
mcp_check( 'and undo stops too', mcp_is_error( $menus::undo( array( 'menu' => (string) $id ) ), 'changed_since' ) );
wp_update_post( array( 'ID' => $i_shop, 'post_title' => '' ) );
$r = $menus::update( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => $i_shop ) ), 'confirm' => $asked['confirm'] ) );
mcp_check( 'a code is for one request only', mcp_is_error( $r, 'confirm_mismatch' ) );

// Moving.
$start = $raw( $id );
$r     = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'move', 'item_id' => $i_about, 'position' => 0 ) ) ) );
mcp_check( 'moved with the items under it', array( 'About \\ us', '-Shop & "more"', '-Call', 'Start "here"', 'Contact' ) === $lines( $r['items'] ), $r );
$r = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'move', 'item_id' => $i_contact, 'parent_id' => $i_about, 'position' => 1 ) ) ) );
mcp_check( 'moved under another', array( 'About \\ us', '-Shop & "more"', '-Contact', '-Call', 'Start "here"' ) === $lines( $r['items'] ), $r );
$r = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'move', 'item_id' => $i_contact, 'parent_id' => 0 ) ) ) );
mcp_check( 'and back to the top level, last', array( 'About \\ us', '-Shop & "more"', '-Call', 'Start "here"', 'Contact' ) === $lines( $r['items'] ), $r );
$move = static fn( int $item, int $under ) => $menus::update( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'move', 'item_id' => $item, 'parent_id' => $under ) ) ) );
mcp_check( 'never under itself', mcp_is_error( $move( $i_about, $i_about ), 'under_itself' ) && mcp_is_error( $move( $i_about, $i_call ), 'under_itself' ) );
mcp_check( 'nor under something else’s item', mcp_is_error( $move( $i_about, $home ), 'unknown_parent' ) );
$settings = static fn( array $all ) => array_map( static fn( $item ) => array_diff_key( $item[5], array( '_menu_item_menu_item_parent' => 1 ) ), $all );
$then     = $settings( $start );
$now      = $settings( $raw( $id ) );
ksort( $then );
ksort( $now );
mcp_check( 'moving keeps every setting', $then === $now );

// Removing, and undoing it.
$before = $raw( $id );
$r      = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => $i_about ) ) ) );
mcp_check( 'items under a removed one take its place', array( 'Shop & "more"', 'Call', 'Start "here"', 'Contact' ) === $lines( $r['items'] ), $r );
mcp_check( 'the page is still there', 'publish' === get_post_status( $shop ) );
$r     = $menus::undo( array( 'menu' => (string) $id ) );
$plain = static function ( array $all ): array {
	foreach ( $all as &$item ) {
		unset( $item[4] ); // Time of the last save.
		ksort( $item[5] );
	}
	ksort( $all );
	return $all;
};
mcp_check( 'undo brings it back with its id and settings', ! is_wp_error( $r ) && $plain( $before ) === $plain( $raw( $id ) ), $r );
$r = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => $i_about, 'with_items' => true ) ) ) );
mcp_check( 'or removed with them', array( 'Start "here"', 'Contact' ) === $lines( $r['items'] ), $r );
$log = WPBakery_Uncode_MCP_Change_Log::run( 'undo-menu-change', static fn() => $menus::undo( array( 'menu' => (string) $id ) ), array() );
mcp_check( 'undone again', 5 === count( $raw( $id ) ) && $plain( $before ) === $plain( $raw( $id ) ), $log );
$entry = WPBakery_Uncode_MCP_Change_Log::entries( array( 'limit' => 1 ) )[0];
mcp_check( 'the log says so', "Menu \"Main $tag\": last change undone" === $entry['summary'] && 'restored' === $entry['result'] && '' === $entry['url'], $entry );

// What is refused.
$add = static fn( array $item ) => $menus::update( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'add' ) + $item ) ) );
mcp_check( 'no draft page', mcp_is_error( $add( array( 'page_id' => $draft ) ), 'page_not_published' ) );
mcp_check( 'nor by its address', mcp_is_error( $add( array( 'title' => 'x', 'url' => home_url( "/?page_id=$draft" ) ) ), 'page_not_published' ) );
mcp_check( 'no missing page', mcp_is_error( $add( array( 'page_id' => 99999999 ) ), 'unknown_page' ) );
mcp_check( 'no code as an address', mcp_is_error( $add( array( 'title' => 'x', 'url' => 'javascript:alert(1)' ) ), 'bad_url' ) && mcp_is_error( $add( array( 'title' => 'x' ) ), 'bad_url' ) );
mcp_check( 'no link without a title', mcp_is_error( $add( array( 'url' => '/x' ) ), 'no_title' ) );
mcp_check( 'no unknown item, action or menu', mcp_is_error( $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'remove', 'item_id' => 1 ) ) ) ), 'unknown_item' ) && mcp_is_error( $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'burn', 'item_id' => $i_home ) ) ) ), 'unknown_action' ) && mcp_is_error( $save( array( 'menu' => 'nope' ) ), 'unknown_menu' ) );
mcp_check( 'a page item keeps its address', mcp_is_error( $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'edit', 'item_id' => $i_home, 'url' => '/x' ) ) ) ), 'not_a_link' ) );
$r = $save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'edit', 'item_id' => $i_home, 'title' => 'Start "here"' ) ) ) );
mcp_check( 'nothing to do', true === ( $r['unchanged'] ?? false ), $r );
mcp_check( 'none of that wrote anything', $plain( $before ) === $plain( $raw( $id ) ) );

$save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'add', 'title' => 'Top', 'url' => '/top', 'position' => 0 ) ) ) );
$orders = array_map( static fn( $item ) => (int) $item[3], $raw( $id ) );
mcp_check( 'an item added at the top counts from 1', 'Top' === $items( $id )[0]['title'] && 1 === min( $orders ) && 6 === count( array_unique( $orders ) ), $orders );
$menus::undo( array( 'menu' => (string) $id ) );

// Ten steps back, and no more.
for ( $n = 1; $n <= 12; $n++ ) {
	$save( array( 'menu' => (string) $id, 'changes' => array( array( 'action' => 'edit', 'item_id' => $i_contact, 'title' => "C$n" ) ) ) );
}
for ( $n = 0; ! is_wp_error( $r = $menus::undo( array( 'menu' => (string) $id ) ) ) && $n < 20; $n++ );
mcp_check( 'ten can be undone', 10 === $n && mcp_is_error( $r, 'nothing_to_undo' ) && 'C2' === get_post( $i_contact )->post_title, array( $n, get_post( $i_contact )->post_title ) );

// Places.
$second = $save( array( 'new_menu' => "Other $tag" ) );
$made[] = $second['menu_id'] ?? 0;
mcp_check( 'an empty menu can be made', ! empty( $second['saved'] ), $second );
$asked = $menus::set_place( array( 'location' => 'Primary Menu', 'menu' => "Main $tag" ) );
mcp_check( 'a place is shown first', false === $asked['saved'] && ( $places['primary'] ?? 0 ) === ( get_nav_menu_locations()['primary'] ?? 0 ), $asked );
$first = $save( array( 'location' => 'primary', 'menu' => "Main $tag" ), 'set_place' );
mcp_check( 'then set', true === $first['saved'] && $id === get_nav_menu_locations()['primary'], $first );
mcp_check( 'and listed', in_array( 'Primary Menu', array_column( $menus::all()['menus'], 'shown_in', 'menu_id' )[ $id ], true ) );
$save( array( 'location' => 'primary', 'menu' => (string) $second['menu_id'] ), 'set_place' );
mcp_check( 'a new menu in use is not undone', mcp_is_error( $menus::undo( array( 'menu' => "Other $tag" ) ), 'menu_in_use' ) );
$menus::undo( array( 'location' => 'primary' ) );
mcp_check( 'the place goes back', $id === get_nav_menu_locations()['primary'] );
mcp_check( 'other places are left alone', array_diff_key( $places, array( 'primary' => 1 ) ) === array_diff_key( get_nav_menu_locations(), array( 'primary' => 1 ) ) );
$r = $save( array( 'location' => 'primary', 'menu' => '' ), 'set_place' );
mcp_check( 'a place can be empty', ! isset( get_nav_menu_locations()['primary'] ), $r );
mcp_check( 'no unknown place', mcp_is_error( $save( array( 'location' => 'roof', 'menu' => '' ), 'set_place' ), 'unknown_location' ) );
$r = $menus::undo( array( 'menu' => "Other $tag" ) );
mcp_check( 'undoing a new menu removes it', ! empty( $r['menu_deleted'] ) && is_wp_error( $menus::find( "Other $tag" ) ), $r );

$twin   = wp_insert_term( "Main $tag", 'nav_menu', array( 'slug' => "twin-$tag" ) );
$twin   = is_wp_error( $twin ) ? 0 : $twin['term_id'];
$made[] = $twin;
if ( $twin ) {
	mcp_check( 'two with one name need an id', mcp_is_error( $menus::find( "Main $tag" ), 'ambiguous_menu' ) );
}

foreach ( array_filter( $made ) as $menu ) {
	wp_delete_nav_menu( $menu );
}
set_theme_mod( 'nav_menu_locations', $places );
false === $kept ? delete_option( $menus::HISTORY ) : update_option( $menus::HISTORY, $kept, false );
mcp_finish( 'menus-test' );
