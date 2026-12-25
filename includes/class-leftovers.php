<?php
/**
 * Sample text, sample images and dead links that should not go live unnoticed.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Leftovers {
	/** Uncode's stock phrases. Shorter ones, such as "Contact", are left alone because real pages use them. */
	const STOCK = '/^\W*(headline|tagline|heading)\W*$|\b(short|medium|long)( length)?( display)? headline\b|\b(click the button|text on the button|change the colou?r to match|lorem ipsum|feature (one|two|three|four|five))\b|@(yourwebsite|website|email)\.com\b/iu';

	/** Elements that show nothing without this setting. */
	const NEEDS_IMAGE = array(
		'vc_single_image'     => 'media',
		'vc_gallery'          => 'medias',
		'uncode_twentytwenty' => 'media_before',
	);

	/**
	 * @param int $featured Featured image, or 0.
	 * @return array<int, array{kind: string, what: string, element: string, times: int}>
	 */
	public static function find( string $content, int $featured = 0 ): array {
		$nodes = ( new WPBakery_Uncode_MCP_Content_Tree() )->parse( $content )['nodes'];
		$found = array();
		$add   = static function ( string $kind, string $what, string $element ) use ( &$found ): void {
			$key = "$kind $what";
			$found[ $key ]           = $found[ $key ] ?? array( 'kind' => $kind, 'what' => $what, 'element' => $element, 'times' => 0 );
			$found[ $key ]['times'] += 1;
		};

		$placeholders = WPBakery_Uncode_MCP_Sections::imported()['image'];
		$image        = static function ( int $id, string $element ) use ( $add, $placeholders ): void {
			if ( in_array( $id, $placeholders, true ) ) {
				$add( 'sample_image', (string) $id, $element );
			} elseif ( 'attachment' !== get_post_type( $id ) ) {
				$add( 'missing_image', (string) $id, $element );
			}
		};
		if ( $featured ) {
			$image( $featured, 'featured image' );
		}

		self::walk(
			$nodes,
			static function ( array $node ) use ( $add, $image ): void {
				foreach ( WPBakery_Uncode_MCP_Sections::POINTERS['image'] as $name ) {
					$value = (string) ( $node['attrs'][ $name ] ?? '' );
					if ( preg_match( '/^\d+(,\d+)*$/', $value ) ) {
						foreach ( array_unique( array_filter( array_map( 'intval', explode( ',', $value ) ) ) ) as $id ) {
							$image( $id, $node['tag'] );
						}
					}
				}
				$needs = self::NEEDS_IMAGE[ $node['tag'] ] ?? '';
				// Older pages use "image", and a dynamic element takes the image from the page it is on.
				if ( $needs && ! array_filter( array_intersect_key( $node['attrs'], array( $needs => 1, 'image' => 1, 'images' => 1, 'dynamic' => 1 ) ) ) ) {
					$add( 'empty_image', $node['tag'], $node['tag'] );
				}
				foreach ( $node['attrs'] as $name => $value ) {
					if ( ( str_contains( (string) $name, 'link' ) || 'button' === $name ) && preg_match( '/^url:(%23|#)(\||$)/', (string) $value ) ) {
						$add( 'dead_link', '#', $node['tag'] );
					}
				}
			},
			static function ( string $text ) use ( $add ): void {
				for ( $n = preg_match_all( '/\bhref\s*=\s*(["\'])#\1/i', $text ); $n > 0; $n-- ) {
					$add( 'dead_link', '#', 'text' );
				}
			}
		);

		$samples = null;
		foreach ( self::lines( $nodes ) as $line ) {
			if ( ! preg_match( self::STOCK, $line ) ) {
				if ( count( preg_split( '/\s+/u', $line ) ) < 4 ) {
					continue;
				}
				$samples = $samples ?? WPBakery_Uncode_MCP_Sections::sample_lines();
				if ( ! isset( $samples[ mb_strtolower( $line ) ] ) ) {
					continue;
				}
			}
			$add( 'sample_text', mb_substr( $line, 0, 120 ), 'text' );
		}
		return array_values( $found );
	}

	/**
	 * What is in one list and not in the other, so a page's old links are not raised again.
	 */
	public static function new_ones( array $now, array $before ): array {
		$old = array();
		foreach ( $before as $one ) {
			$old[ $one['kind'] . ' ' . $one['what'] ] = $one['times'];
		}
		return array_values( array_filter( $now, static fn( $one ) => $one['times'] > ( $old[ $one['kind'] . ' ' . $one['what'] ] ?? 0 ) ) );
	}

	/**
	 * Text as a visitor reads it, line by line.
	 *
	 * @return string[]
	 */
	public static function lines( array $nodes ): array {
		$raw = array();
		self::walk(
			$nodes,
			static function ( array $node ) use ( &$raw ): void {
				foreach ( $node['attrs'] as $name => $value ) {
					// Titles and captions kept in settings. Anything with these signs is code, a link or a list.
					if ( preg_match( '/title|text|caption|label|heading/', (string) $name ) && preg_match( '/\p{L} /u', (string) $value ) && ! preg_match( '/[|{}=<>]|:\/\//', (string) $value ) ) {
						$raw[] = (string) $value;
					} elseif ( in_array( $name, array( 'body', 'price', 'values', 'words', 'excerpt', 'address', 'button' ), true ) ) {
						// Price lists, counters and the like pack several texts into one setting.
						$value = rawurldecode( (string) $value );
						$list  = json_decode( $value, true );
						if ( is_array( $list ) ) {
							array_walk_recursive(
								$list,
								static function ( $text ) use ( &$raw ): void {
									$raw[] = (string) $text;
								}
							);
						} else {
							$raw[] = str_replace( '|', "\n", (string) preg_replace( '/(^|\|)(title:|(url|target|rel):[^|]*)/', '|', $value ) );
						}
					}
				}
			},
			static function ( string $text ) use ( &$raw ): void {
				$raw[] = $text;
			}
		);
		$lines = array();
		foreach ( $raw as $text ) {
			$text = (string) preg_replace( '#<\s*(br|/p|/h\d|/li|/div|/td|/blockquote)\b[^>]*>#i', "\n", $text );
			foreach ( explode( "\n", html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES ) ) as $line ) {
				$line = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $line ) );
				if ( '' !== $line ) {
					$lines[] = $line;
				}
			}
		}
		return $lines;
	}

	private static function walk( array $nodes, callable $element, callable $text ): void {
		foreach ( $nodes as $node ) {
			if ( WPBakery_Uncode_MCP_Content_Tree::TEXT_TAG === $node['tag'] ) {
				$text( (string) ( $node['text'] ?? '' ) );
				continue;
			}
			$element( $node );
			if ( ! in_array( $node['tag'], array( 'vc_raw_html', 'vc_raw_js' ), true ) ) {
				self::walk( $node['children'] ?? array(), $element, $text );
			}
		}
	}
}
