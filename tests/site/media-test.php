<?php
require __DIR__ . '/bootstrap.php';

$data = new WPBakery_Uncode_MCP_Data();
$add  = static function ( array $args ) {
	$r = WPBakery_Uncode_MCP_Media::add( $args );
	if ( ! is_wp_error( $r ) ) {
		$GLOBALS['mcp_test_posts'][] = $r['media_id'];
	}
	return $r;
};
$make = static function ( string $type ): string {
	$image = imagecreatetruecolor( 40, 30 );
	ob_start();
	( "image$type" )( $image );
	return (string) ob_get_clean();
};
$temps = static fn(): int => count( glob( get_temp_dir() . 'wumcp*' ) ?: array() );
$start = $temps();
$tag   = 'zq' . wp_rand( 1000, 9999 );

foreach ( array( 'jpeg' => 'jpg', 'png' => 'png', 'gif' => 'gif', 'webp' => 'webp', 'avif' => 'avif' ) as $type => $ending ) {
	if ( ! function_exists( "image$type" ) ) {
		echo "media-test: no $type here\n";
		continue;
	}
	$r = $add( array( 'name' => "../../$tag-$type.txt", 'data' => base64_encode( $make( $type ) ), 'alt' => 'A "shape"' ) );
	mcp_check( "adds $type, named by its contents", ! is_wp_error( $r ) && str_ends_with( $r['file'], ".$ending" ) && ! str_contains( $r['file'], '/' ) && 'A "shape"' === $r['alt'], $r );
}
$png = $r = $add( array( 'name' => "$tag-logo.png", 'data' => base64_encode( $make( 'png' ) ), 'title' => "Blue $tag" ) );
$ids = static fn( string $search ): array => array_column( WPBakery_Uncode_MCP_Media::find( array( 'search' => $search ) )['images'], 'media_id' );
mcp_check( 'found by title, file and alt text', array( $png['media_id'] ) === $ids( "blue $tag" ) && array( $png['media_id'] ) === $ids( "$tag-logo" ) && 1 < count( $ids( "shape $tag" ) ) );
mcp_check( 'sizes are known', 40 === $r['width'] && 30 === $r['height'] );

foreach ( array( 'text' => 'hello', 'PHP' => '<?php echo 1;', 'HTML' => '<html><svg></svg></html>', 'bitmap start' => "\x89PNG" ) as $what => $bytes ) {
	mcp_check( "refuses $what called .png", mcp_is_error( $add( array( 'name' => 'x.png', 'data' => base64_encode( $bytes ) ) ), 'not_an_image' ) );
}
mcp_check( 'refuses damaged data', mcp_is_error( $add( array( 'name' => 'x.png', 'data' => '***' ) ), 'unreadable_file' ) );
mcp_check( 'needs one source', mcp_is_error( $add( array() ), 'one_source' ) && mcp_is_error( $add( array( 'url' => 'https://a.test/a.png', 'data' => 'eA==' ) ), 'one_source' ) );
$small = static fn(): int => 50;
add_filter( 'upload_size_limit', $small );
mcp_check( 'refuses what the site finds too large', mcp_is_error( $add( array( 'name' => 'x.png', 'data' => base64_encode( $make( 'png' ) . str_repeat( 'x', 99 ) ) ) ), 'too_large' ) );
remove_filter( 'upload_size_limit', $small );

// SVG.
$svg = static fn( string $inside, string $on = 'viewBox="0 0 120 60"' ): string => '<?xml version="1.0"?><!-- made --><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" ' . $on . '>' . $inside . '</svg>';
$r   = $add( array( 'name' => "$tag.svg", 'data' => base64_encode( $svg( '<style>.a{fill:#f00}</style><defs><linearGradient id="g"><stop offset="0"/></linearGradient></defs><path class="a" stroke-width="2" fill="url(#g)" d="M0 0h9v9z"/><use xlink:href="#g"/>' ) ) ) );
mcp_check( 'adds a logo', ! is_wp_error( $r ) && str_ends_with( $r['file'], '.svg' ) && 'image/svg+xml' === get_post_mime_type( $r['media_id'] ), $r );
$text = is_wp_error( $r ) ? '' : (string) file_get_contents( get_attached_file( $r['media_id'] ) );
mcp_check( 'the drawing is kept', str_contains( $text, '.a{fill:#f00}' ) && str_contains( $text, 'fill="url(#g)"' ) && str_contains( $text, 'd="M0 0h9v9z"' ) && str_contains( $text, 'href="#g"' ) && str_contains( $text, 'linearGradient' ), $text );
mcp_check( 'its size is known, also to Uncode', 120 === $r['width'] && 60 === $r['height'] && 1 === preg_match( '/^<svg[^>]*? width="120" height="60"/', $text ), $r );
mcp_check( 'an SVG is found too', array( $r['media_id'] ) === $ids( "$tag.svg" ), $ids( "$tag.svg" ) );
$logo = $r['media_id'];

$bad = '<script>alert(1)</script><SCRIPT>alert(1)</SCRIPT><path onclick="alert(1)" d="M1 1"/><a href="javascript:alert(1)"><rect width="1" height="1"/></a><foreignObject><body xmlns="http://www.w3.org/1999/xhtml" onload="alert(1)"/></foreignObject><use xlink:href="https://evil.test/a.svg#x"/><image href="https://evil.test/a.png"/><image href="data:image/svg+xml;base64,PHN2Zz4="/><animate attributeName="href" to="javascript:alert(1)"/><set attributeName="onmouseover" to="alert(1)"/><rect style="fill:url(https://evil.test/x)"/><rect style="background:\75 rl(https://evil.test/x)"/><h:script xmlns:h="http://www.w3.org/1999/xhtml">alert(1)</h:script><iframe src="https://evil.test"/>';
$r    = $add( array( 'name' => "$tag-bad.svg", 'data' => base64_encode( $svg( $bad, 'onload="alert(1)" width="10.4px" height="100%" viewBox="0 0 10 20"' ) ) ) );
$text = is_wp_error( $r ) ? 'alert' : (string) file_get_contents( get_attached_file( $r['media_id'] ) );
mcp_check( 'nothing in an SVG can run or load', ! preg_match( '/alert|script|evil|\son\w+=|foreignObject|iframe|animate|<set|base64|DOCTYPE/i', $text ), $text );
mcp_check( 'drawings around it stay', str_contains( $text, 'd="M1 1"' ) && str_contains( $text, '<rect width="1" height="1"' ), $text );
foreach ( array(
	'entities'         => '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>',
	'style that loads' => $svg( '<style>@import "https://evil.test/x.css";</style>' ),
	'broken XML'       => '<svg xmlns="http://www.w3.org/2000/svg"><g></svg>',
) as $what => $bytes ) {
	mcp_check( "refuses an SVG with $what", mcp_is_error( $add( array( 'name' => 'x.svg', 'data' => base64_encode( $bytes ) ) ), 'unsafe_svg' ) );
}

// From the web, with the answer made here.
$status = 200;
$body   = $make( 'png' );
$web    = static function ( $reply, $args ) use ( &$status, &$body ) {
	file_put_contents( $args['filename'], $body );
	return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => $status, 'message' => '' ), 'cookies' => array(), 'filename' => $args['filename'] );
};
add_filter( 'pre_http_request', $web, 99, 2 );
$url = "https://example.com/$tag/My%20Photo.jpeg?x=1";
$one = $add( array( 'url' => $url ) );
$two = $add( array( 'url' => $url ) );
mcp_check( 'adds from an address', ! is_wp_error( $one ) && str_ends_with( $one['file'], '.png' ) && str_starts_with( $one['file'], 'My-Photo' ), $one );
mcp_check( 'the same address is not added twice', true === $two['already_there'] && $one['media_id'] === $two['media_id'] );
$status = 404;
mcp_check( 'a missing image says so', mcp_is_error( $add( array( 'url' => 'https://example.com/none.png' ) ), 'download_failed' ) );
remove_filter( 'pre_http_request', $web, 99 );
foreach ( array( 'http://10.0.0.1/a.png', 'http://192.168.1.1/a.png', 'http://169.254.169.254/latest', 'file:///etc/passwd', 'ftp://example.com/a.png' ) as $url ) {
	mcp_check( "refuses $url", mcp_is_error( $add( array( 'url' => $url ) ), 'download_failed' ) );
}
mcp_check( 'no temporary files stay behind', $temps() === $start, $temps() - $start );

// Featured image.
$live = mcp_page( 'x', 'publish' );
$r    = $data->set_featured_image( $live, $png['media_id'] );
mcp_check( 'waits on a live page', ! is_wp_error( $r ) && $r['waiting'] && ! get_post_meta( $live, '_thumbnail_id', true ), $r );
$data->publish_page( $live );
mcp_check( 'then shows', $png['media_id'] === (int) get_post_meta( $live, '_thumbnail_id', true ) );
$data->undo_last_publish( $live );
mcp_check( 'and can be undone', ! get_post_meta( $live, '_thumbnail_id', true ) );
mcp_check( 'an SVG can be one too', ! is_wp_error( $data->set_featured_image( mcp_page( 'x' ), $logo ) ) );
mcp_check( 'a page is not an image', mcp_is_error( $data->set_featured_image( $live, $live ), 'not_an_image' ) );
foreach ( $GLOBALS['mcp_test_posts'] as $id ) {
	if ( 'attachment' === get_post_type( $id ) ) {
		wp_delete_attachment( $id, true );
	}
}
mcp_finish( 'media-test' );
