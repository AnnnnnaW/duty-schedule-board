<?php
/**
 * Template loading. Themes can override any template by copying it to
 * wp-content/themes/<theme>/duty-schedule-board/<name>.php
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Template {

	/** Folder a theme uses to override templates. */
	const THEME_DIR = 'duty-schedule-board';

	/**
	 * Absolute path of a template file.
	 *
	 * @param string $name Template name without extension.
	 * @return string Empty string when nothing matches.
	 */
	public static function locate( $name ) {
		$name = sanitize_file_name( $name );
		$file = $name . '.php';

		$found = locate_template(
			array(
				trailingslashit( self::THEME_DIR ) . $file,
			)
		);

		if ( ! $found ) {
			$plugin_file = DUTYSCHED_PLUGIN_DIR . 'templates/' . $file;
			$found       = file_exists( $plugin_file ) ? $plugin_file : '';
		}

		/**
		 * Filter the resolved template path.
		 *
		 * @param string $found Absolute path or empty string.
		 * @param string $name  Template name.
		 */
		return apply_filters( 'dutysched_locate_template', $found, $name );
	}

	/**
	 * Render a template and return its output.
	 *
	 * @param string $name Template name without extension.
	 * @param array  $args Variables made available to the template.
	 * @return string
	 */
	public static function render( $name, $args = array() ) {
		$file = self::locate( $name );

		if ( ! $file ) {
			return '';
		}

		// Templates read $args; extract() is avoided on purpose.
		ob_start();
		include $file;
		return (string) ob_get_clean();
	}

	/**
	 * One person as HTML: the name, linked to the profile page when there is
	 * one, carrying the category colour (shown by the CSS as a bubble or a
	 * band) when there is one. Safe to echo.
	 *
	 * @param array  $person Element of a slot's 'people' (name, url, color, group).
	 * @param string $class  CSS class of the wrapper.
	 * @return string
	 */
	public static function person_html( $person, $class ) {
		$style = '';
		$extra = '';
		if ( ! empty( $person['color'] ) ) {
			$style = ' style="--dsb-person-color:' . esc_attr( $person['color'] ) . ';--dsb-person-tint:' . esc_attr( self::tint( $person['color'] ) ) . '"';
			$extra = ' has-color';
		}

		$name = esc_html( $person['name'] );
		if ( ! empty( $person['url'] ) ) {
			$name = '<a class="dsb-person__link" href="' . esc_url( $person['url'] ) . '">' . $name . '</a>';
		}

		$group = ! empty( $person['group'] ) ? ' title="' . esc_attr( $person['group'] ) . '"' : '';
		$hours = ! empty( $person['hours'] ) ? ' <span class="dsb-person__hours">' . esc_html( $person['hours'] ) . '</span>' : '';

		return '<span class="' . esc_attr( $class . $extra ) . '"' . $style . $group . '>' . $name . $hours . '</span>';
	}

	/**
	 * Several people as HTML, optionally with a separator between them.
	 * Safe to echo.
	 *
	 * @param array[] $people       A slot's 'people'.
	 * @param string  $person_class CSS class of each name.
	 * @param string  $separator    Text between names ('' for none).
	 * @param string  $sep_class    CSS class of the separator.
	 * @return string
	 */
	public static function people_html( $people, $person_class, $separator = '', $sep_class = '' ) {
		$parts = array();
		foreach ( $people as $person ) {
			$parts[] = self::person_html( $person, $person_class );
		}
		$glue = '' === $separator ? '' : '<span class="' . esc_attr( $sep_class ) . '">' . esc_html( $separator ) . '</span>';
		return implode( $glue, $parts );
	}

	/**
	 * Whether a colour is dark enough to need light text on it.
	 *
	 * @param string $hex #rrggbb.
	 * @return bool
	 */
	public static function is_dark( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return false;
		}
		list( $r, $g, $b ) = array_map( 'hexdec', str_split( $hex, 2 ) );
		// Perceived brightness (ITU-R BT.601), 0..255.
		return ( $r * 299 + $g * 587 + $b * 114 ) / 1000 < 140;
	}

	/**
	 * A pale version of a colour, for a bubble behind dark text.
	 *
	 * Mixed with white in PHP (not CSS color-mix) so older browsers get it too.
	 *
	 * @param string $hex    #rrggbb or #rgb.
	 * @param float  $amount Share of the colour that stays (0–1).
	 * @return string #rrggbb, or '' for an invalid colour.
	 */
	public static function tint( $hex, $amount = 0.3 ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return '';
		}
		$amount = max( 0, min( 1, (float) $amount ) );
		$out    = '#';
		foreach ( str_split( $hex, 2 ) as $part ) {
			$out .= sprintf( '%02x', (int) round( hexdec( $part ) * $amount + 255 * ( 1 - $amount ) ) );
		}
		return $out;
	}
}
