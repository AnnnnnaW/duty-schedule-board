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
}
