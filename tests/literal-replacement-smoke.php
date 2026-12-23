<?php
/**
 * Inserted text must be kept exactly as given: "$50" and "\2014" are not
 * regex backreferences. Uses explicit checks so it also runs when
 * zend.assertions is off.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['test_options'] = array();

function sanitize_key( $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function __( $text ): string {
	return $text;
}
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}
function get_option( $name, $default = false ) {
	return $GLOBALS['test_options'][ $name ] ?? $default;
}
function update_option( $name, $value ): bool {
	$GLOBALS['test_options'][ $name ] = $value;
	return true;
}

// Post storage that unslashes on save, as WordPress does.
$GLOBALS['test_posts'] = array( 7 => (object) array( 'post_content' => '' ) );
$GLOBALS['test_meta']  = array();
function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}
function wp_kses_post( $content ): string {
	return (string) $content;
}
function sanitize_text_field( $text ): string {
	return trim( (string) $text );
}
function current_user_can(): bool {
	return true;
}
function get_post( $id ) {
	return $GLOBALS['test_posts'][ $id ] ?? null;
}
function wp_update_post( array $post ): int {
	$GLOBALS['test_posts'][ $post['ID'] ]->post_content = wp_unslash( $post['post_content'] );
	return $post['ID'];
}
function update_post_meta( $id, $key, $value ): bool {
	$GLOBALS['test_meta'][ $id ][ $key ] = wp_unslash( $value );
	return true;
}
class WP_Error {
	public function __construct( public string $code = '', public string $message = '' ) {}
}

require_once __DIR__ . '/../includes/class-shortcode-service.php';
require_once __DIR__ . '/../includes/class-data.php';

$failed = 0;
function check_same( string $label, $expected, $actual ): void {
	global $failed;
	if ( $expected === $actual ) {
		echo "PASS {$label}\n";
		return;
	}
	++$failed;
	echo "FAIL {$label}\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n";
}

$service = new WPBakery_Uncode_MCP_Shortcode_Service();
$text    = '[vc_column_text]Only $50 today, path C:\1[/vc_column_text]';
$page    = '[vc_row]A[/vc_row][vc_row]B[/vc_row]';

check_same( 'before_anchor keeps text', $text . "\n" . $page, $service->insert_shortcode( $page, $text, 'before_anchor', '[vc_row]' ) );
check_same( 'after_anchor keeps text', "[vc_row]\n" . $text . 'A[/vc_row][vc_row]B[/vc_row]', $service->insert_shortcode( $page, $text, 'after_anchor', '[vc_row]' ) );
check_same( 'missing anchor falls back to prepend', $text . "\n" . $page, $service->insert_shortcode( $page, $text, 'before_anchor', '[nope]' ) );
check_same( 'missing anchor falls back to append', $page . "\n" . $text, $service->insert_shortcode( $page, $text, 'after_anchor', '[nope]' ) );

$data = ( new ReflectionClass( 'WPBakery_Uncode_MCP_Data' ) )->newInstanceWithoutConstructor();

// Different CSS per step, so the second save has to replace the first block.
$css_steps = array(
	'first save' => '.price::before { content: "\2014 $10"; }',
	'update'     => '.price::after { content: "\2022 $20"; }',
);
$GLOBALS['test_options']['uncode_theme_options'] = array( 'uncode_custom_css' => 'a{}' );
foreach ( $css_steps as $step => $css ) {
	$result = $data->upsert_theme_css_block( 'prices', $css, 'uncode_theme_options' );
	check_same( "css block {$step} succeeds", true, is_array( $result ) && $result['success'] );
	$saved = $GLOBALS['test_options']['uncode_theme_options']['uncode_custom_css'];
	check_same( "css block {$step} keeps text", "a{}\n\n/* MCP-BLOCK:prices:START */\n{$css}\n/* MCP-BLOCK:prices:END */", $saved );
}

$data->update_page_content( 7, $text, 'replace' );
check_same( 'page save keeps backslashes', $text, $GLOBALS['test_posts'][7]->post_content );
$data->update_page_content( 7, 'more', 'append' );
check_same( 'append keeps existing backslashes', $text . "\nmore", $GLOBALS['test_posts'][7]->post_content );

$data->update_uncode_meta( 7, array( '_uncode_note' => 'C:\1 $50' ) );
check_same( 'meta save keeps backslashes', 'C:\1 $50', $GLOBALS['test_meta'][7]['_uncode_note'] ?? null );

if ( $failed ) {
	exit( 1 );
}
echo "literal-replacement-smoke: ok\n";
