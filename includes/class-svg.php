<?php
/**
 * Makes an SVG safe to show, even inside a page: drawings stay, anything that can run or load is dropped.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Svg {
	/** Animation, links, scripts and foreign HTML are left out on purpose. */
	const ELEMENTS = array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'style', 'image', 'switch',
		'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textPath',
		'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker', 'filter',
		'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting', 'feDisplacementMap',
		'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feMerge', 'feMergeNode',
		'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence',
	);
	const SVG   = 'http://www.w3.org/2000/svg';
	const XLINK = 'http://www.w3.org/1999/xlink';

	/**
	 * @return array{svg: string, width: int, height: int}|WP_Error|null Null when it is not an SVG at all.
	 */
	public static function clean( string $text ) {
		if ( ! preg_match( '/<svg[\s>]/i', substr( $text, 0, 20000 ) ) ) {
			return null;
		}
		$refused = new WP_Error( 'unsafe_svg', __( 'This SVG could not be read safely. Export it again as a plain SVG, for example with "Export as SVG" in your design app, and try again.', 'wpbakery-uncode-mcp' ) );
		if ( stripos( $text, '<!ENTITY' ) !== false || ! class_exists( 'DOMDocument' ) ) {
			return $refused;
		}
		$document = new DOMDocument();
		$quiet    = libxml_use_internal_errors( true );
		$loaded   = $document->loadXML( $text, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $quiet );
		$root = $loaded ? $document->documentElement : null;
		if ( ! $root || 'svg' !== $root->localName || ! in_array( (string) $root->namespaceURI, array( '', self::SVG ), true ) ) {
			return $loaded ? null : $refused;
		}

		// Built from nothing, so only what is copied on purpose gets in.
		$out  = new DOMDocument( '1.0', 'UTF-8' );
		$copy = $out->createElementNS( self::SVG, 'svg' );
		$out->appendChild( $copy );
		list( $width, $height ) = self::size( $root );
		if ( $width && $height ) {
			// First and in whole numbers: Uncode reads the first width and height it sees.
			$copy->setAttribute( 'width', (string) $width );
			$copy->setAttribute( 'height', (string) $height );
			if ( ! $root->hasAttribute( 'viewBox' ) ) {
				$copy->setAttribute( 'viewBox', "0 0 $width $height" );
			}
		}
		if ( ! self::copy_into( $root, $copy ) ) {
			return $refused;
		}
		return array(
			'svg'    => (string) $out->saveXML( $copy ),
			'width'  => $width,
			'height' => $height,
		);
	}

	/** @return int[] */
	private static function size( DOMElement $root ): array {
		$number = static fn( string $value ): float => preg_match( '/^\s*(\d*\.?\d+)\s*(px)?\s*$/', $value, $m ) ? (float) $m[1] : 0.0;
		$size   = array( $number( $root->getAttribute( 'width' ) ), $number( $root->getAttribute( 'height' ) ) );
		$box    = array_map( 'floatval', preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ) ) ?: array() );
		if ( ( ! $size[0] || ! $size[1] ) && 4 === count( $box ) ) {
			$size = array( $box[2], $box[3] );
		}
		return $size[0] > 0 && $size[1] > 0 ? array( max( 1, (int) round( $size[0] ) ), max( 1, (int) round( $size[1] ) ) ) : array( 0, 0 );
	}

	/** Whether CSS or a value can load something or run. A backslash can hide either. */
	private static function risky( string $css ): bool {
		$plain = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		return 1 === preg_match( '/\\\\|<|@import|expression\s*\(|javascript:|-moz-binding|behavior\s*:|(?:image-set|src)\s*\(|url\(\s*["\']?\s*(?!["\'#\s])/i', $plain );
	}

	/** @return bool False when dropping the unsafe part would change how it looks. */
	private static function copy_into( DOMElement $from, DOMElement $to ): bool {
		foreach ( $from->attributes as $attribute ) {
			$name  = $attribute->localName;
			$value = trim( $attribute->value );
			$space = (string) $attribute->namespaceURI;
			if ( 'href' === $name && in_array( $space, array( '', self::XLINK ), true ) ) {
				$inside  = str_starts_with( $value, '#' );
				$picture = 'image' === $from->localName && preg_match( '#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i', $value );
				if ( $inside || $picture ) {
					$to->setAttributeNS( self::XLINK, 'xlink:href', $value );
				}
			} elseif ( '' === $space && ! preg_match( '/^on/i', $name ) && ! $to->hasAttribute( $name ) && ! self::risky( $value ) ) {
				$to->setAttribute( $name, $value );
			}
		}
		foreach ( $from->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				if ( 'style' === $from->localName && self::risky( $child->data ) ) {
					return false;
				}
				$to->appendChild( $to->ownerDocument->createTextNode( $child->data ) );
			} elseif ( $child instanceof DOMElement && in_array( (string) $child->namespaceURI, array( '', self::SVG ), true ) ) {
				if ( 'a' === $child->localName ) {
					// The drawing inside a link stays; the link goes.
					$next = $to->ownerDocument->createElementNS( self::SVG, 'g' );
				} elseif ( in_array( $child->localName, self::ELEMENTS, true ) ) {
					$next = $to->ownerDocument->createElementNS( self::SVG, $child->localName );
				} else {
					continue;
				}
				$to->appendChild( $next );
				if ( ! self::copy_into( $child, $next ) ) {
					return false;
				}
			}
		}
		return true;
	}
}
