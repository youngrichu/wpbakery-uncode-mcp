<?php
require __DIR__ . '/bootstrap.php';

$data   = new WPBakery_Uncode_MCP_Data();
$row    = static fn( string $inner ): string => '[vc_row][vc_column]' . $inner . '[/vc_column][/vc_row]';
$kinds  = static fn( $r ): array => array_column( $r['leftovers'] ?? array(), 'times', 'kind' );
$image  = static function (): int {
	$id = wp_insert_attachment( array( 'post_title' => 'pic', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), 'pic.png' );
	$GLOBALS['mcp_test_posts'][] = $id;
	return $id;
};
$option = get_option( 'uncode_wireframes_placeholders' );
$sample = $image();
$real   = $image();
update_option( 'uncode_wireframes_placeholders', array( array( 'id' => $sample, 'thumb' => 'image1', 'type' => 'generic' ) ) );

$clean = mcp_page( $row( "[vc_column_text]<p>Contact</p><p>Our headline speaker is here today</p>[/vc_column_text][vc_single_image media=\"$real\"][vc_button link=\"url:%23contact|||\"]Book[/vc_button][vc_button link=\"|||\"]x[/vc_button]" ) );
$r     = $data->publish_page( $clean );
mcp_check( 'a finished page goes live at once', ! is_wp_error( $r ) && true === $r['success'] && 'publish' === get_post_status( $clean ), $r );

$id = mcp_page( $row( "[vc_custom_heading]Short headline[/vc_custom_heading][vc_column_text]<a href=\"#\">more</a>[/vc_column_text][vc_gallery medias=\"$sample,$real,99999999\"][vc_button link=\"url:%23|||\"]Click the button[/vc_button]" ) );
$r  = $data->publish_page( $id, true );
mcp_check( 'held, even when told to publish before asking', false === $r['success'] && 'draft' === get_post_status( $id ) );
$got = $kinds( $r );
ksort( $got );
mcp_check( 'lists each kind', array( 'dead_link' => 2, 'missing_image' => 1, 'sample_image' => 1, 'sample_text' => 1 ) === $got, $r['leftovers'] );
$data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Real words' ) ) );
$r = $data->publish_page( $id, true );
mcp_check( 'an edit in between asks again', false === $r['success'] );
mcp_check( 'asking twice does not count as a yes', false === $data->publish_page( $id )['success'] );
$r = $data->publish_page( $id, true );
mcp_check( 'a yes publishes', true === $r['success'] && 'publish' === get_post_status( $id ) );
mcp_check( 'and leaves nothing behind', '' === get_post_meta( $id, '_wumcp_leftovers_seen', true ) );

$data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Better words' ) ) );
mcp_check( 'what was live already is not raised again', true === $data->publish_page( $id )['success'] );
$data->apply_content_ops( $id, array( array( 'op' => 'set_content', 'path' => '0/0/0', 'content' => 'Medium length headline' ) ) );
$r = $data->publish_page( $id );
mcp_check( 'only what is new', array( 'sample_text' => 1 ) === $kinds( $r ), $r );
mcp_check( 'the live page is untouched', str_contains( get_post( $id )->post_content, 'Better words' ) );
$data->discard_page_changes( $id );

$one = mcp_page( 'Fine' );
update_post_meta( $one, '_thumbnail_id', $sample );
mcp_check( 'a sample featured image counts', array( 'sample_image' => 1 ) === $kinds( $data->publish_page( $one ) ) );

$one = mcp_page( $row( '[vc_gallery][vc_single_image dynamic="yes"][vc_single_image media="' . $real . '"][uncode_pricing title="Gold" price="$150|per month" body="5GB|Feature one' . "\n" . '15|Users" button="url:%23|title:Sign%20up||"][/uncode_pricing]' ) );
$got = $kinds( $data->publish_page( $one ) );
ksort( $got );
mcp_check( 'empty galleries and packed settings', array( 'dead_link' => 1, 'empty_image' => 1, 'sample_text' => 1 ) === $got, $got );

if ( class_exists( 'Uncode_Wireframes' ) ) {
	$lines = array_keys( WPBakery_Uncode_MCP_Sections::sample_lines() );
	$long  = array_values( array_filter( $lines, static fn( $line ) => 8 < count( explode( ' ', $line ) ) ) );
	mcp_check( 'knows the sample sentences', 20 < count( $long ), count( $long ) );
	$one = mcp_page( $row( '[vc_column_text]<p>' . esc_html( mb_strtoupper( mb_substr( $long[0], 0, 1 ) ) . mb_substr( $long[0], 1 ) ) . '</p>[/vc_column_text]' ) );
	mcp_check( 'a sample sentence is found', array( 'sample_text' => 1 ) === $kinds( $data->publish_page( $one ) ), $long[0] );
	$one = mcp_page( '' );
	$data->insert_section( array( 'post_id' => $one, 'section_id' => 'wireframe:contents/Content-Features' ) );
	$tables = $data->find_sections( array( 'group' => 'pricing tables', 'limit' => 100 ) )['sections'];
	$free   = array();
	foreach ( $tables as $table ) {
		$got = ( new WPBakery_Uncode_MCP_Sections( new WPBakery_Uncode_MCP_Content_Tree() ) )->get( $table['section_id'] );
		if ( ! WPBakery_Uncode_MCP_Leftovers::find( $got['content'] ) ) {
			$free[] = $table['section_id'];
		}
	}
	// This one only has words such as "Personal", which real pages use too.
	mcp_check( 'no untouched pricing table gets past', array( 'wireframe:pricing-tables/Pricing-Table-In-Tabs' ) === $free, $free );
	mcp_check( 'an untouched Wireframe is held', false === $data->publish_page( $one )['success'] );
}
false === $option ? delete_option( 'uncode_wireframes_placeholders' ) : update_option( 'uncode_wireframes_placeholders', $option );
mcp_finish( 'leftovers-test' );
