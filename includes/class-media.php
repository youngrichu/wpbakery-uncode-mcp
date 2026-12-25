<?php
/**
 * Finds images in the media library and adds new ones.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Media {
	const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	/**
	 * @param array $args search, limit and offset, all optional.
	 */
	public static function find( array $args ): array {
		global $wpdb;
		$limit = WPBakery_Uncode_MCP_Finder::limit( $args );
		$sql   = "SELECT p.ID FROM $wpdb->posts p
			LEFT JOIN $wpdb->postmeta f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file'
			LEFT JOIN $wpdb->postmeta a ON a.post_id = p.ID AND a.meta_key = '_wp_attachment_image_alt'
			WHERE p.post_type = 'attachment' AND p.post_status IN ('inherit','private') AND p.post_mime_type LIKE 'image/%'"
			. ( current_user_can( 'edit_others_posts' ) ? '' : $wpdb->prepare( ' AND p.post_author = %d', get_current_user_id() ) )
			. WPBakery_Uncode_MCP_Finder::words_sql( (string) ( $args['search'] ?? '' ), array( 'p.post_title', 'f.meta_value', 'a.meta_value' ) )
			. ' GROUP BY p.ID ORDER BY p.ID DESC';
		$ids   = $wpdb->get_col( $sql . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit + 1, max( 0, (int) ( $args['offset'] ?? 0 ) ) ) ); // phpcs:ignore WordPress.DB
		return array(
			'images' => array_map( array( self::class, 'describe' ), array_map( 'intval', array_slice( $ids, 0, $limit ) ) ),
			'more'   => count( $ids ) > $limit,
		);
	}

	public static function describe( int $id ): array {
		$details = wp_get_attachment_metadata( $id );
		return array(
			'media_id' => $id,
			'title'    => (string) get_post_field( 'post_title', $id, 'raw' ),
			'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'file'     => wp_basename( (string) get_attached_file( $id ) ),
			'width'    => (int) ( $details['width'] ?? 0 ),
			'height'   => (int) ( $details['height'] ?? 0 ),
			'url'      => (string) wp_get_attachment_url( $id ),
			'preview'  => (string) ( wp_get_attachment_image_url( $id, 'medium' ) ?: wp_get_attachment_url( $id ) ),
			'sample'   => in_array( $id, WPBakery_Uncode_MCP_Sections::imported()['image'], true ),
		);
	}

	/**
	 * @param array $args url, or name and data (base64). Also title and alt.
	 * @return array|WP_Error
	 */
	public static function add( array $args ) {
		$url  = trim( (string) ( $args['url'] ?? '' ) );
		$data = (string) ( $args['data'] ?? '' );
		if ( ( '' === $url ) === ( '' === $data ) ) {
			return new WP_Error( 'one_source', __( 'Give one source for the image: a web address or a file.', 'wpbakery-uncode-mcp' ) );
		}
		if ( '' !== $url ) {
			$known = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_source_url', 'meta_value' => $url, 'numberposts' => 1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( $known ) {
				return array( 'success' => true, 'already_there' => true ) + self::describe( (int) $known[0] );
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$temp = wp_tempnam( 'wumcp' );
		try {
			$ready = '' !== $url ? self::download( $url, $temp ) : self::unpack( $data, $temp );
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			return self::store( $temp, '' !== $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : (string) ( $args['name'] ?? '' ), $url, $args );
		} finally {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
		}
	}

	private static function too_large(): WP_Error {
		/* translators: %s: size, such as 2 MB */
		return new WP_Error( 'too_large', sprintf( __( 'The image is larger than this site accepts (%s). Make it smaller and try again.', 'wpbakery-uncode-mcp' ), size_format( wp_max_upload_size() ) ) );
	}

	/** @return true|WP_Error */
	private static function unpack( string $data, string $temp ) {
		if ( strlen( $data ) * 3 / 4 > wp_max_upload_size() + 3 ) {
			return self::too_large();
		}
		$bytes = base64_decode( $data, true );
		if ( false === $bytes || '' === $bytes || false === file_put_contents( $temp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error( 'unreadable_file', __( 'The file could not be read.', 'wpbakery-uncode-mcp' ) );
		}
		return true;
	}

	/** @return true|WP_Error */
	private static function download( string $url, string $temp ) {
		$limit = wp_max_upload_size();
		// The safe version refuses addresses inside a private network, also after a redirect.
		$reply = wp_safe_remote_get( $url, array( 'timeout' => 30, 'stream' => true, 'filename' => $temp, 'limit_response_size' => $limit + 1 ) );
		if ( is_wp_error( $reply ) ) {
			/* translators: %s: reason */
			return new WP_Error( 'download_failed', sprintf( __( 'The image could not be downloaded: %s', 'wpbakery-uncode-mcp' ), $reply->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $reply );
		if ( 200 !== $code ) {
			/* translators: %d: status code */
			return new WP_Error( 'download_failed', sprintf( __( 'The image could not be downloaded: the address answered with status %d.', 'wpbakery-uncode-mcp' ), $code ) );
		}
		clearstatcache( true, $temp );
		return filesize( $temp ) > $limit ? self::too_large() : true;
	}

	/** @return array|WP_Error */
	private static function store( string $temp, string $name, string $url, array $args ) {
		$type   = wp_get_image_mime( $temp );
		$ending = self::TYPES[ $type ] ?? '';
		$svg    = null;
		if ( '' === $ending ) {
			$svg = WPBakery_Uncode_MCP_Svg::clean( (string) file_get_contents( $temp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_wp_error( $svg ) ) {
				return $svg;
			}
			if ( ! $svg ) {
				return new WP_Error( 'not_an_image', __( 'That is not a JPG, PNG, GIF, WebP, AVIF or SVG image.', 'wpbakery-uncode-mcp' ) );
			}
			file_put_contents( $temp, $svg['svg'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			clearstatcache( true, $temp );
			$ending = 'svg';
		}
		if ( filesize( $temp ) > wp_max_upload_size() ) {
			return self::too_large();
		}
		// The ending follows the contents, whatever the file was called.
		$stem = sanitize_file_name( pathinfo( wp_basename( rawurldecode( $name ) ), PATHINFO_FILENAME ) );
		$file = array(
			'name'     => ( '' === $stem ? 'image' : $stem ) . '.' . $ending,
			'tmp_name' => $temp,
		);
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$id    = media_handle_sideload( $file, 0, null, '' === $title ? array() : array( 'post_title' => wp_slash( $title ) ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( $svg && $svg['width'] ) {
			$details = wp_get_attachment_metadata( $id );
			wp_update_attachment_metadata( $id, array( 'width' => $svg['width'], 'height' => $svg['height'] ) + ( is_array( $details ) ? $details : array() ) );
		}
		$alt = sanitize_text_field( (string) ( $args['alt'] ?? '' ) );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
		if ( '' !== $url ) {
			update_post_meta( $id, '_source_url', wp_slash( $url ) );
		}
		WPBakery_Uncode_MCP_Change_Log::note_image( $id );
		return array( 'success' => true, 'already_there' => false ) + self::describe( $id );
	}
}
