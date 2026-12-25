<?php
/**
 * Uncode's own list of theme settings: names, sections, types and choices.
 *
 * @package WPBakery_Uncode_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPBakery_Uncode_MCP_Theme_Settings {
	/** Names used by older setups, tried after Uncode's own. */
	const LEGACY_OPTION_NAMES = array( 'uncode_theme_options', 'ot_options', 'uncode_options' );

	/** Entries in Uncode's list that are headings, not settings. */
	const HEADING_TYPES = array( 'textblock', 'textblock-titled', 'tab' );

	/** Menu layouts. Uncode keeps these out of the stored list. */
	const MENU_LAYOUTS = array( 'hmenu-right', 'hmenu-justify', 'hmenu-left', 'hmenu-center', 'hmenu-center-split', 'hmenu-center-double', 'vmenu', 'vmenu-offcanvas', 'menu-overlay', 'menu-overlay-center' );

	/** Site-wide switches Uncode warns about; shown to the AI, never written. */
	const CORE_SWITCHES = array(
		'New Lightbox'        => 'uncode_core_settings_opt_lightbox_enhance',
		'Default Header'      => 'uncode_core_settings_opt_disable_basic_header',
		'Simple Single Block' => 'uncode_core_settings_opt_simplify_single_block_tab',
		'New Top-Bar'         => 'uncode_core_settings_opt_enhanced_top_bar',
	);

	/**
	 * @return string[]
	 */
	public static function option_names(): array {
		$names = self::LEGACY_OPTION_NAMES;
		if ( function_exists( 'ot_options_id' ) ) {
			array_unshift( $names, (string) ot_options_id() );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * @return array<string, array> Setting id => Uncode's definition.
	 */
	public function schema(): array {
		$stored = $this->stored_list();
		$out    = array();
		foreach ( $stored['settings'] as $setting ) {
			if ( ! empty( $setting['id'] ) && ! in_array( $setting['type'] ?? '', self::HEADING_TYPES, true ) ) {
				$out[ $setting['id'] ] = $setting;
			}
		}
		return $out;
	}

	/**
	 * @param string $section Section id or title. Empty for all.
	 * @param string $search Text to find in the id, label or description.
	 * @param int    $limit Most settings to return.
	 * @param array  $values Current option values.
	 * @return array|WP_Error
	 */
	public function list_settings( string $section, string $search, int $limit, array $values ) {
		$schema = $this->schema();
		if ( empty( $schema ) ) {
			return new WP_Error( 'missing_settings_list', __( 'Uncode has not stored its settings list yet. Open Theme Options in wp-admin once, then try again.', 'wpbakery-uncode-mcp' ) );
		}

		$sections = array();
		foreach ( $this->stored_list()['sections'] as $row ) {
			$sections[ $row['id'] ] = trim( wp_strip_all_tags( (string) $row['title'] ) );
		}

		$matches = array();
		if ( '' !== $section ) {
			foreach ( $sections as $id => $title ) {
				if ( 0 === strcasecmp( $id, $section ) || 0 === strcasecmp( $title, $section ) ) {
					$matches[] = $id;
				}
			}
			if ( empty( $matches ) ) {
				return new WP_Error( 'unknown_section', __( 'Unknown section. Call without a section to see the list.', 'wpbakery-uncode-mcp' ) );
			}
		}

		$found = array();
		if ( '' !== $section || '' !== $search ) {
			foreach ( $schema as $id => $setting ) {
				$setting_section = (string) ( $setting['section'] ?? '' );
				if ( $matches && ! in_array( $setting_section, $matches, true ) ) {
					continue;
				}
				$text = $id . ' ' . ( $setting['label'] ?? '' ) . ' ' . ( $setting['desc'] ?? '' );
				if ( '' !== $search && false === stripos( $text, $search ) ) {
					continue;
				}
				$row = array(
					'id'          => $id,
					'section'     => $sections[ $setting_section ] ?? $setting_section,
					'label'       => trim( wp_strip_all_tags( (string) ( $setting['label'] ?? '' ) ) ),
					'description' => trim( wp_strip_all_tags( (string) ( $setting['desc'] ?? '' ) ) ),
					'type'        => (string) ( $setting['type'] ?? '' ),
					'value'       => WPBakery_Uncode_MCP_Data::summarize_theme_value( $values[ $id ] ?? null, false ),
				);
				$choices = $this->choices( $setting, $values );
				if ( null !== $choices ) {
					$row['choices'] = $choices;
				}
				if ( ! empty( $setting['min_max_step'] ) ) {
					$row['min_max_step'] = $setting['min_max_step'];
				}
				$found[] = $row;
			}
		}

		$switches = array();
		foreach ( self::CORE_SWITCHES as $label => $option ) {
			$switches[ $label ] = 'on' === get_option( $option ) ? 'on' : 'off';
		}

		if ( '' !== $section || '' !== $search ) {
			return array(
				'settings' => array_slice( $found, 0, max( 1, $limit ) ),
				'total'    => count( $found ),
			);
		}

		return array(
			'sections'                => array_map(
				static function ( $id, $title ) {
					return array(
						'id'    => $id,
						'title' => $title,
					);
				},
				array_keys( $sections ),
				$sections
			),
			'settings'                => array(),
			'total'                   => count( $schema ),
			'core_settings_read_only' => $switches,
		);
	}

	/**
	 * Check one value against its definition.
	 *
	 * @param array $setting Uncode's definition.
	 * @param mixed $value New value.
	 * @param array $values Option values the change applies to; holds the palette.
	 * @return mixed|WP_Error Value to store.
	 */
	public function validate( array $setting, $value, array $values ) {
		$id   = (string) $setting['id'];
		$type = (string) ( $setting['type'] ?? '' );

		if ( in_array( $type, array( 'list-item', 'background', 'measurement' ), true ) ) {
			if ( '' === $value ) {
				return $value;
			}
			return is_array( $value ) ? $this->clean_array( $value ) : $this->invalid( $id, __( 'expects a list, not a single value', 'wpbakery-uncode-mcp' ) );
		}
		if ( ! is_scalar( $value ) && null !== $value ) {
			return $this->invalid( $id, __( 'expects a single value', 'wpbakery-uncode-mcp' ) );
		}
		if ( is_bool( $value ) && 'on-off' === $type ) {
			$value = $value ? 'on' : 'off';
		}
		$value = (string) $value;

		$choices = $this->choices( $setting, $values );
		if ( null !== $choices ) {
			$allowed = array_map( 'strval', array_column( $choices, 'value' ) );
			return in_array( $value, $allowed, true ) ? $value : $this->invalid( $id, sprintf( /* translators: %s: allowed values */ __( 'must be one of: %s', 'wpbakery-uncode-mcp' ), implode( ', ', $allowed ) ) );
		}

		switch ( $type ) {
			case 'numeric-slider':
				$range = array_map( 'floatval', explode( ',', (string) ( $setting['min_max_step'] ?? '' ) ) );
				if ( '' === $value ) {
					return $value;
				}
				if ( ! is_numeric( $value ) || ( count( $range ) >= 2 && ( $value < $range[0] || $value > $range[1] ) ) ) {
					return $this->invalid( $id, sprintf( /* translators: %s: minimum, maximum and step */ __( 'must be a number within %s (minimum, maximum, step)', 'wpbakery-uncode-mcp' ), $setting['min_max_step'] ?? '' ) );
				}
				return $value;
			case 'upload':
				return '' === $value || 'attachment' === get_post_type( absint( $value ) ) ? $value : $this->invalid( $id, __( 'must be the ID of a file in the Media library', 'wpbakery-uncode-mcp' ) );
			case 'css':
				return false === stripos( $value, '</style' ) && false === stripos( $value, '<script' ) ? $value : $this->invalid( $id, __( 'must not contain HTML tags', 'wpbakery-uncode-mcp' ) );
			case 'js':
				return current_user_can( 'unfiltered_html' ) ? $value : new WP_Error( 'forbidden_js', __( 'Saving custom JS requires the unfiltered_html capability.', 'wpbakery-uncode-mcp' ) );
			case 'textarea':
			case 'textarea-simple':
				return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Top-level names being added that Uncode does not know.
	 *
	 * @return string[]
	 */
	public function unknown_keys( array $old, array $new ): array {
		return array_values( array_diff( array_map( 'strval', array_keys( $new ) ), array_map( 'strval', array_keys( $old ) ), array_keys( $this->schema() ) ) );
	}

	/**
	 * Bring Uncode's generated CSS and any page cache in line with saved options.
	 *
	 * @return array{css: string, cache: string}
	 */
	public function after_write(): array {
		return array(
			'css'   => $this->rebuild_css(),
			'cache' => WPBakery_Uncode_MCP_Page_Store::clear_cache( 0 ),
		);
	}

	private function rebuild_css(): string {
		if ( ! function_exists( 'uncode_create_dynamic_css' ) ) {
			return 'not_available';
		}
		if ( function_exists( 'uncode_append_custom_styles_to_head' ) && uncode_append_custom_styles_to_head() ) {
			return 'generated_on_page_load';
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( function_exists( 'uncode_define_global_colors' ) ) {
			uncode_define_global_colors();
		}
		// Uncode prints a login form when it cannot write files directly.
		ob_start();
		try {
			$result = uncode_create_dynamic_css();
		} finally {
			ob_end_clean();
		}
		return null === $result ? 'rebuilt' : 'not_rebuilt_save_theme_options_in_wp_admin';
	}

	/**
	 * @return array|null Choices, or null when any value of the type is allowed.
	 */
	private function choices( array $setting, array $values ): ?array {
		$type = (string) ( $setting['type'] ?? '' );
		if ( 'on-off' === $type ) {
			return array( array( 'value' => 'on' ), array( 'value' => 'off' ) );
		}
		if ( '_uncode_headers' === $setting['id'] ) {
			return array_map(
				static function ( $layout ) {
					return array( 'value' => $layout );
				},
				self::MENU_LAYOUTS
			);
		}
		if ( 'uncode_color' === $type ) {
			$out = array( array( 'value' => '' ), array( 'value' => 'accent' ) );
			foreach ( (array) ( $values['_uncode_custom_colors_list'] ?? array() ) as $color ) {
				if ( ! empty( $color['_uncode_custom_color_unique_id'] ) ) {
					$out[] = array(
						'value' => $color['_uncode_custom_color_unique_id'],
						'label' => (string) ( $color['title'] ?? '' ),
					);
				}
			}
			return $out;
		}
		if ( ! empty( $setting['choices'] ) && is_array( $setting['choices'] ) ) {
			return array_map(
				static function ( $choice ) {
					return array(
						'value' => $choice['value'] ?? '',
						'label' => wp_strip_all_tags( (string) ( $choice['label'] ?? '' ) ),
					);
				},
				array_values( $setting['choices'] )
			);
		}
		return null;
	}

	private function stored_list(): array {
		$id     = function_exists( 'ot_settings_id' ) ? (string) ot_settings_id() : 'uncode_settings';
		$stored = get_option( $id, array() );
		return array(
			'sections' => is_array( $stored['sections'] ?? null ) ? $stored['sections'] : array(),
			'settings' => is_array( $stored['settings'] ?? null ) ? $stored['settings'] : array(),
		);
	}

	private function clean_array( array $value ): array {
		return array_map(
			function ( $item ) {
				if ( is_array( $item ) ) {
					return $this->clean_array( $item );
				}
				return is_string( $item ) ? sanitize_text_field( $item ) : $item;
			},
			$value
		);
	}

	private function invalid( string $id, string $reason ): WP_Error {
		return new WP_Error( 'invalid_theme_value', $id . ' ' . $reason . '.' );
	}
}
