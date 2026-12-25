<?php
require __DIR__ . '/bootstrap.php';

$data     = new WPBakery_Uncode_MCP_Data();
$original = get_option( 'uncode' );
$snaps    = get_option( 'wpbakery_uncode_mcp_theme_option_snapshots', null );
delete_option( 'wpbakery_uncode_mcp_theme_option_snapshots' );
$css_file = static function (): string { clearstatcache(); return (string) file_get_contents( get_template_directory() . '/library/css/style-custom.css' ); };
$value    = static function ( string $id ) { return get_option( 'uncode' )[ $id ] ?? null; };

mcp_check( 'finds the option', 'uncode' === $data->resolve_uncode_option_name(), $data->resolve_uncode_option_name() );
mcp_check( 'accepts uncode by name', 'uncode' === $data->resolve_uncode_option_name( 'uncode' ) );
mcp_check( 'refuses other options', mcp_is_error( $data->resolve_uncode_option_name( 'siteurl' ), 'invalid_option_name' ) );
mcp_check( 'refuses the settings list itself', mcp_is_error( $data->resolve_uncode_option_name( 'uncode_settings' ), 'invalid_option_name' ) );

$list = $data->list_theme_settings( '', '', 50 );
mcp_check( 'no filter returns sections only', in_array( 'Navbar', array_column( $list['sections'], 'title' ), true ) && array() === $list['settings'], $list );
$list = $data->list_theme_settings( 'Navbar', 'sticky', 50 );
$ids  = array_column( $list['settings'], 'id' );
mcp_check( 'finds the sticky menu setting', in_array( '_uncode_menu_sticky', $ids, true ), $ids );
$list = $data->list_theme_settings( 'Nonsense', '', 50 );
mcp_check( 'unknown section is an error', mcp_is_error( $list, 'unknown_section' ) );
$list = $data->list_theme_settings( 'Navbar', '', 5 );
mcp_check( 'limit reports the total', 5 === count( $list['settings'] ) && $list['total'] > 5, $list['total'] ?? null );

$r = $data->update_theme_settings( array( '_uncode_menu_sticky' => 'on' ) );
mcp_check( 'saves a valid value', ! is_wp_error( $r ) && 'on' === $value( '_uncode_menu_sticky' ), $r );
$r = $data->update_theme_settings( array( '_uncode_menu_sticky' => 'maybe' ) );
mcp_check( 'refuses a value outside the choices', mcp_is_error( $r, 'invalid_theme_value' ) && 'on' === $value( '_uncode_menu_sticky' ), $r );
$r = $data->update_theme_settings( array( '_uncode_menu_sticky' => 'off', '_uncode_accent_color' => 'color-nope' ) );
mcp_check( 'one bad value saves nothing', mcp_is_error( $r, 'invalid_theme_value' ) && 'on' === $value( '_uncode_menu_sticky' ), $r );
$r = $data->update_theme_settings( array( 'menu_type' => 'minimal' ) );
mcp_check( 'refuses an invented name', mcp_is_error( $r, 'unknown_theme_setting' ) && null === $value( 'menu_type' ), $r );
$r = $data->update_theme_settings( array( '_uncode_vmenu_width' => '5000' ) );
mcp_check( 'refuses a number out of range', mcp_is_error( $r, 'invalid_theme_value' ), $r );
$r = $data->update_theme_settings( array( '_uncode_logo' => 99999999 ) );
mcp_check( 'refuses a missing image', mcp_is_error( $r, 'invalid_theme_value' ), $r );
$r = $data->update_theme_settings( array( '_uncode_headers' => 'sideways' ) );
mcp_check( 'refuses an unknown menu layout', mcp_is_error( $r, 'invalid_theme_value' ), $r );
$r = $data->update_theme_settings( array( '_uncode_headers' => 'hmenu-center' ) );
mcp_check( 'accepts a real menu layout', ! is_wp_error( $r ) && 'hmenu-center' === $value( '_uncode_headers' ), $r );

$r = $data->update_theme_settings( array( '_uncode_heading_h1' => '47' ) );
mcp_check( 'reports the css rebuild', 'rebuilt' === ( $r['css'] ?? '' ), $r );
mcp_check( 'site css shows the change', str_contains( $css_file(), '47px' ) );
$r = $data->restore_latest_theme_options_snapshot();
mcp_check( 'restore brings the old value back', ! is_wp_error( $r ) && '47' !== $value( '_uncode_heading_h1' ), $r );
mcp_check( 'site css follows the restore', ! str_contains( $css_file(), 'font-size: 47px' ) );

$before = get_option( 'uncode' );
foreach ( array( array( 'update_uncode_menu_layout', array( 'wide', '' ) ), array( 'update_uncode_navigation_style', array( 'minimal' ) ) ) as [ $method, $args ] ) {
	$r = $data->$method( ...$args );
	mcp_check( "$method adds no junk", mcp_is_error( $r, 'unknown_theme_setting' ) && get_option( 'uncode' ) === $before, $r );
}
$r = $data->update_theme_option_path( '_uncode_menu_sticky', 'maybe' );
mcp_check( 'the path tool checks values too', mcp_is_error( $r, 'invalid_theme_value' ), $r );

$data->update_theme_option_path( '_uncode_custom_css', ".x {\n\tcolor: red;\n}" );
mcp_check( 'the path tool keeps css line breaks', ".x {\n\tcolor: red;\n}" === $value( '_uncode_custom_css' ), $value( '_uncode_custom_css' ) );
$r = $data->update_theme_css_js( ".a > .b::before {\n\tcontent: \"\\201C\";\n}" );
mcp_check( 'css goes to the real setting intact', ".a > .b::before {\n\tcontent: \"\\201C\";\n}" === $value( '_uncode_custom_css' ), $value( '_uncode_custom_css' ) );
$data->upsert_theme_css_block( 'hero', '.hero{color:red}' );
$data->upsert_theme_css_block( 'hero', '.hero::after{content:"\\00a0$1"}' );
mcp_check( 'a css block is replaced, not repeated', 1 === substr_count( $value( '_uncode_custom_css' ), 'MCP-BLOCK:hero:START' ) && str_contains( $value( '_uncode_custom_css' ), '\\00a0$1' ), $value( '_uncode_custom_css' ) );

$manual = $data->create_theme_options_snapshot( 'keep me' );
for ( $i = 0; $i < 12; $i++ ) {
	$data->update_theme_settings( array( '_uncode_menu_sticky' => $i % 2 ? 'on' : 'off' ) );
}
$all = get_option( 'wpbakery_uncode_mcp_theme_option_snapshots' );
mcp_check( 'automatic snapshots do not push out manual ones', isset( $all[ $manual['snapshot_id'] ] ) && 11 === count( $all ), count( $all ) );
mcp_check( 'tool is registered', wp_has_ability( 'wpbakery-uncode-mcp/update-theme-settings' ) && wp_has_ability( 'wpbakery-uncode-mcp/list-theme-settings' ) );
mcp_check( 'guess-based tool is off by default', ! wp_has_ability( 'wpbakery-uncode-mcp/update-menu-layout' ) );

update_option( 'uncode', $original );
uncode_create_dynamic_css();
null === $snaps ? delete_option( 'wpbakery_uncode_mcp_theme_option_snapshots' ) : update_option( 'wpbakery_uncode_mcp_theme_option_snapshots', $snaps, false );
mcp_finish( 'theme-settings-test' );
