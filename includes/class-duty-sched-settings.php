<?php
/**
 * Plugin settings (labels, slot mode, front-end defaults).
 *
 * Values are stored empty when they should follow the translated default, so
 * switching the site language keeps the wording correct.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Settings {

	const OPTION = 'dutysched_settings';

	/** Two slots per day: morning and afternoon. */
	const MODE_AM_PM = 'am_pm';

	/** A single slot per day. */
	const MODE_ALLDAY = 'allday';

	/** Runtime cache of the merged settings. */
	private static $cache = null;

	/**
	 * Keys whose default text is translatable.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'slot_mode'    => self::MODE_AM_PM,
			'staff_label'  => __( 'Staff', 'duty-schedule-board' ),
			'group_label'  => __( 'Category', 'duty-schedule-board' ),
			'label_am'     => __( 'AM', 'duty-schedule-board' ),
			'label_pm'     => __( 'PM', 'duty-schedule-board' ),
			'label_all'    => __( 'On duty', 'duty-schedule-board' ),
			'front_title'  => __( 'On duty today', 'duty-schedule-board' ),
			'closed_text'  => __( 'Closed', 'duty-schedule-board' ),
			'empty_text'   => '—',
			'separator'    => __( ', ', 'duty-schedule-board' ),
			'date_format'  => __( 'F j (D)', 'duty-schedule-board' ),
			'enable_group' => 1,
			'load_css'     => 1,
		);
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( $defaults as $key => $default ) {
			$value = isset( $saved[ $key ] ) ? $saved[ $key ] : '';

			if ( in_array( $key, array( 'enable_group', 'load_css' ), true ) ) {
				$out[ $key ] = isset( $saved[ $key ] ) ? (int) $saved[ $key ] : (int) $default;
				continue;
			}

			// An empty string means "follow the (translated) default".
			$out[ $key ] = ( '' === $value || null === $value ) ? $default : $value;
		}

		if ( ! in_array( $out['slot_mode'], array( self::MODE_AM_PM, self::MODE_ALLDAY ), true ) ) {
			$out['slot_mode'] = self::MODE_AM_PM;
		}

		/**
		 * Filter the resolved plugin settings.
		 *
		 * @param array $out Settings.
		 */
		self::$cache = apply_filters( 'dutysched_settings', $out );

		return self::$cache;
	}

	/**
	 * A single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = '' ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Persist settings (raw values; empty string keeps the default).
	 *
	 * @param array $values Raw values.
	 */
	public static function update( $values ) {
		$clean    = array();
		$defaults = self::defaults();

		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, array( 'enable_group', 'load_css' ), true ) ) {
				$clean[ $key ] = empty( $values[ $key ] ) ? 0 : 1;
				continue;
			}

			$raw = isset( $values[ $key ] ) ? sanitize_text_field( (string) $values[ $key ] ) : '';

			if ( 'slot_mode' === $key ) {
				$clean[ $key ] = in_array( $raw, array( self::MODE_AM_PM, self::MODE_ALLDAY ), true ) ? $raw : self::MODE_AM_PM;
				continue;
			}

			// Store empty when it matches the default, so translations keep working.
			$clean[ $key ] = ( $raw === $default ) ? '' : $raw;
		}

		update_option( self::OPTION, $clean );
		self::$cache = null;
	}

	/**
	 * Raw stored value for a key (empty string = using the default).
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function raw( $key ) {
		$saved = get_option( self::OPTION, array() );
		return isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';
	}

	/**
	 * Forget the runtime cache (used by tests and after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Whether the site uses a single slot per day.
	 *
	 * @return bool
	 */
	public static function is_allday() {
		return self::MODE_ALLDAY === self::get( 'slot_mode' );
	}
}
