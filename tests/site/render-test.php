<?php
require __DIR__ . '/bootstrap.php';

$data = new WPBakery_Uncode_MCP_Data();
$id   = mcp_page( '[vc_row][vc_column width="1/1"][vc_custom_heading]Rendered title[/vc_custom_heading][vc_column_text]Rendered text[/vc_column_text][/vc_column][/vc_row]' );

$GLOBALS['post'] = null;
$page = $data->get_page_payload( $id, true );
$html = (string) ( $page['content_rendered'] ?? '' );
mcp_check( 'the finished page has no raw codes', ! str_contains( $html, '[vc_' ) && ! str_contains( $html, '[/vc_' ), $html );
mcp_check( 'the finished page has the content', str_contains( $html, 'Rendered title' ) && str_contains( $html, 'Rendered text' ) && str_contains( $html, '<h' ), $html );
mcp_check( 'the raw content is still raw', str_contains( $page['content_raw'], '[vc_row]' ) );
mcp_check( 'the current post is left as it was', null === $GLOBALS['post'] );

mcp_finish( 'render-test' );
