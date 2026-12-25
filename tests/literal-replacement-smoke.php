<?php
/**
 * Inserted text must be kept exactly as given: "$50" and "\2014" are not
 * regex backreferences. Uses explicit checks so it also runs when
 * zend.assertions is off. CSS blocks, pages and page settings are checked on a
 * real site in tests/site/save-test.php and tests/site/theme-settings-test.php.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

function sanitize_key( $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

require_once __DIR__ . '/../includes/class-shortcode-service.php';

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

if ( $failed ) {
	exit( 1 );
}
echo "literal-replacement-smoke: ok\n";
