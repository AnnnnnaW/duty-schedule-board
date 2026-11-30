<?php
/**
 * What belongs to a whole day or month of a calendar rather than to a slot:
 * the colour of a day's cell, and the note shown under a month.
 *
 * Both are few, so each lives in one option, per calendar:
 *   dutysched_day_colors   array( calendar_id => array( 'Y-m-d' => '#rrggbb' | 'none' ) )
 *   dutysched_month_notes  array( calendar_id => array( 'Y-m' => text ) )
 *
 * A day's colour is its weekday colour (set once on the Weekdays screen)
 * unless that day was given its own: another colour, or "none".
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Days {

	const OPTION_COLORS = 'dutysched_day_colors';
	const OPTION_NOTES  = 'dutysched_month_notes';

	/** Stored for a day that has no colour even though its weekday has one. */
	const NO_COLOR = 'none';

	/** Longest month note, in characters. */
	const NOTE_MAX = 1000;

	/**
	 * The colour a day's cell is shown in.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Y-m-d.
	 * @return string #rrggbb or ''.
	 */
	public static function color( $calendar_id, $date ) {
		$own = self::own_color( $calendar_id, $date );
		if ( self::NO_COLOR === $own ) {
			return '';
		}
		if ( '' !== $own ) {
			return $own;
		}
		$week = Duty_Sched_Calendars::week( $calendar_id );
		return $week[ (int) Duty_Sched_Data::date_obj( $date )->format( 'w' ) ]['color'];
	}

	/**
	 * The colour given to this very day: '' (follows its weekday),
	 * 'none', or #rrggbb.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Y-m-d.
	 * @return string
	 */
	public static function own_color( $calendar_id, $date ) {
		$all = self::load( self::OPTION_COLORS );
		$id  = Duty_Sched_Calendars::resolve_id( $calendar_id );
		return isset( $all[ $id ][ $date ] ) ? (string) $all[ $id ][ $date ] : '';
	}

	/**
	 * Give a day its own colour.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Y-m-d.
	 * @param string $color       #rrggbb, 'none', or '' to follow the weekday again.
	 * @return bool
	 */
	public static function set_color( $calendar_id, $date, $color ) {
		$id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $id || ! Duty_Sched_Data::is_valid_date( $date ) ) {
			return false;
		}
		$color = self::NO_COLOR === $color ? $color : (string) sanitize_hex_color( is_string( $color ) ? $color : '' );

		$all = self::load( self::OPTION_COLORS );
		if ( '' === $color ) {
			unset( $all[ $id ][ $date ] );
		} else {
			$all[ $id ][ $date ] = $color;
			ksort( $all[ $id ] );
		}
		self::save( self::OPTION_COLORS, $all );
		return true;
	}

	/**
	 * Note shown under a month.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $ym          Y-m.
	 * @return string Plain text (line breaks kept).
	 */
	public static function note( $calendar_id, $ym ) {
		$all = self::load( self::OPTION_NOTES );
		$id  = Duty_Sched_Calendars::resolve_id( $calendar_id );
		return isset( $all[ $id ][ $ym ] ) ? (string) $all[ $id ][ $ym ] : '';
	}

	/**
	 * Save the note of a month ('' removes it).
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $ym          Y-m.
	 * @param string $text        Plain text; line breaks are kept.
	 * @return bool
	 */
	public static function set_note( $calendar_id, $ym, $text ) {
		$id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $id || ! Duty_Sched_Data::is_valid_month( $ym ) ) {
			return false;
		}
		$text = is_scalar( $text ) ? Duty_Sched_Data::clip( trim( sanitize_textarea_field( (string) $text ) ), self::NOTE_MAX ) : '';

		$all = self::load( self::OPTION_NOTES );
		if ( '' === $text ) {
			unset( $all[ $id ][ $ym ] );
		} else {
			$all[ $id ][ $ym ] = $text;
			ksort( $all[ $id ] );
		}
		self::save( self::OPTION_NOTES, $all );
		return true;
	}

	/**
	 * Drop everything of a deleted calendar.
	 *
	 * @param int $calendar_id Calendar ID.
	 */
	public static function forget_calendar( $calendar_id ) {
		foreach ( array( self::OPTION_COLORS, self::OPTION_NOTES ) as $option ) {
			$all = self::load( $option );
			unset( $all[ (int) $calendar_id ] );
			self::save( $option, $all );
		}
	}

	/**
	 * Read one of the options as an array.
	 *
	 * @param string $option Option name.
	 * @return array
	 */
	private static function load( $option ) {
		$value = get_option( $option, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Store one of the options (not autoloaded: only our pages need them).
	 *
	 * @param string $option Option name.
	 * @param array  $value  Value.
	 */
	private static function save( $option, $value ) {
		update_option( $option, array_filter( $value ), false );
	}
}
