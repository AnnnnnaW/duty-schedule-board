<?php
/**
 * Reading and writing schedule slots.
 *
 * What a calendar shows on a day comes from two places:
 *
 *   1. Repeating rules (Duty_Sched_Rules) — worked out on the fly.
 *   2. Overrides — rows in {prefix}dutysched_slots. A row means "this day,
 *      this slot, show exactly this", and always wins over the rules. A row
 *      with nobody, not closed and no note is a valid override too: it
 *      blanks a slot the rules would fill (e.g. a substitute day off).
 *
 * A row is never removed because a rule changes: a day set by hand stays as
 * it was whatever happens to the rules, until someone edits or reverts that
 * day. (Saving a day from the dialog with exactly what the rules give drops
 * the row, so days nobody really changed keep following the rules.)
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Data {

	/** Every period the table may hold. */
	const ALL_PERIODS = array( 'am', 'pm', 'all' );

	/**
	 * Periods used by the current slot mode.
	 *
	 * @return string[]
	 */
	public static function periods() {
		return Duty_Sched_Settings::is_allday() ? array( 'all' ) : array( 'am', 'pm' );
	}

	/**
	 * Human label for a period.
	 *
	 * @param string $period am|pm|all.
	 * @return string
	 */
	public static function period_label( $period ) {
		switch ( $period ) {
			case 'am':
				return Duty_Sched_Settings::get( 'label_am' );
			case 'pm':
				return Duty_Sched_Settings::get( 'label_pm' );
			default:
				return Duty_Sched_Settings::get( 'label_all' );
		}
	}

	/**
	 * Timezone independent date object for calendar maths.
	 *
	 * @param string $date Y-m-d.
	 * @return DateTimeImmutable
	 */
	public static function date_obj( $date ) {
		return new DateTimeImmutable( $date . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * First day of a month.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return DateTimeImmutable
	 */
	public static function month_start( $year, $month ) {
		return self::date_obj( sprintf( '%04d-%02d-01', (int) $year, (int) $month ) );
	}

	/**
	 * First day of the month that is $offset months from this month.
	 *
	 * @param int $offset Months from the current month (negative = past).
	 * @return DateTimeImmutable
	 */
	public static function month_from_now( $offset ) {
		return self::date_obj( self::this_month() . '-01' )->modify( sprintf( '%+d month', (int) $offset ) );
	}

	/**
	 * The current month as Y-m (site timezone).
	 *
	 * @return string
	 */
	public static function this_month() {
		return substr( self::today(), 0, 7 );
	}

	/**
	 * Whether a string is a real Y-m month.
	 *
	 * @param string $ym Month string.
	 * @return bool
	 */
	public static function is_valid_month( $ym ) {
		return is_string( $ym ) && (bool) preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $ym );
	}

	/**
	 * "November 2026" (localised) for a Y-m month.
	 *
	 * @param string $ym Y-m.
	 * @return string
	 */
	public static function month_label( $ym ) {
		return self::format_date( $ym . '-01', __( 'F Y', 'duty-schedule-board' ) );
	}

	/**
	 * One-line text from a raw value, cut to a length. Anything that is not
	 * a plain value (an array sent by a tampered form, say) becomes ''.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Characters to keep.
	 * @return string
	 */
	public static function short_text( $value, $max ) {
		return is_scalar( $value ) ? self::clip( sanitize_text_field( (string) $value ), $max ) : '';
	}

	/**
	 * Cut text to a number of characters (multibyte safe).
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters to keep.
	 * @return string
	 */
	public static function clip( $text, $max ) {
		$text = (string) $text;
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Format a Y-m-d date in the site timezone without drifting a day
	 * (noon, so no timezone offset can push it to the next or previous day).
	 *
	 * @param string $date   Y-m-d.
	 * @param string $format PHP date format.
	 * @return string
	 */
	public static function format_date( $date, $format ) {
		$noon = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		return wp_date( $format, $noon->getTimestamp() );
	}

	/**
	 * Localised short weekday names keyed 0 (Sunday) .. 6, in the order of
	 * the site's "Week starts on" setting.
	 *
	 * @return array
	 */
	public static function weekday_names() {
		$start_of_week = (int) get_option( 'start_of_week', 0 );
		$reference     = new DateTimeImmutable( '2024-01-07 12:00:00', new DateTimeZone( 'UTC' ) ); // A Sunday.
		$out           = array();

		for ( $i = 0; $i < 7; $i++ ) {
			$dow         = ( $start_of_week + $i ) % 7;
			$out[ $dow ] = wp_date( 'D', $reference->modify( '+' . $dow . ' day' )->getTimestamp(), new DateTimeZone( 'UTC' ) );
		}

		return $out;
	}

	/**
	 * Today's date in the site timezone.
	 *
	 * @return string Y-m-d
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Every slot between two dates, with where each value comes from.
	 *
	 * Repeating rules fill the calendar; a row in the slot table is a change
	 * for that day only and wins over the rules (an empty row cancels them).
	 *
	 * @param int    $calendar_id Calendar ID (0 = default).
	 * @param string $from        Y-m-d (inclusive).
	 * @param string $to          Y-m-d (inclusive).
	 * @return array 'Y-m-d' => array( period => array(
	 *     'slot'   => slot that is shown,
	 *     'source' => 'rule' | 'entry',
	 *     'base'   => slot the rules give (null when no rule applies),
	 * ) )
	 */
	public static function get_range_detail( $calendar_id, $from, $to ) {
		global $wpdb;

		$calendar_id = Duty_Sched_Calendars::resolve_id( $calendar_id );
		$out         = array();

		foreach ( Duty_Sched_Rules::expand( $calendar_id, $from, $to ) as $date => $periods ) {
			foreach ( $periods as $period => $slot ) {
				unset( $slot['rule_ids'] );
				$out[ $date ][ $period ] = array(
					'slot'   => $slot,
					'source' => 'rule',
					'base'   => $slot,
				);
			}
		}

		$table = Duty_Sched_Install::table_name();

		// The table name comes from our own constant; only values are bound.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT slot_date, period, staff_ids, is_closed, note FROM {$table} WHERE calendar_id = %d AND slot_date BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$calendar_id,
				$from,
				$to
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			$date   = $row['slot_date'];
			$period = $row['period'];

			$out[ $date ][ $period ] = array(
				'slot'   => self::row_to_slot( $row ),
				'source' => 'entry',
				'base'   => isset( $out[ $date ][ $period ] ) ? $out[ $date ][ $period ]['base'] : null,
			);
		}

		return $out;
	}

	/**
	 * One month of slots as shown on the site.
	 *
	 * @param int $year        Year.
	 * @param int $month       Month.
	 * @param int $calendar_id Calendar ID (0 = default).
	 * @return array 'Y-m-d' => array( period => slot )
	 */
	public static function get_month( $year, $month, $calendar_id = 0 ) {
		$first = self::month_start( $year, $month );
		$map   = array();

		foreach ( self::get_range_detail( $calendar_id, $first->format( 'Y-m-d' ), $first->format( 'Y-m-t' ) ) as $date => $periods ) {
			foreach ( $periods as $period => $detail ) {
				$map[ $date ][ $period ] = $detail['slot'];
			}
		}

		return $map;
	}

	/**
	 * One day of slots as shown on the site.
	 *
	 * @param string $date        Y-m-d.
	 * @param int    $calendar_id Calendar ID (0 = default).
	 * @return array period => slot
	 */
	public static function get_day( $date, $calendar_id = 0 ) {
		$out = array();

		foreach ( self::get_range_detail( $calendar_id, $date, $date ) as $periods ) {
			foreach ( $periods as $period => $detail ) {
				$out[ $period ] = $detail['slot'];
			}
		}

		return $out;
	}

	/**
	 * An empty slot structure.
	 *
	 * @return array
	 */
	public static function empty_slot() {
		return array(
			'staff_ids' => array(),
			'is_closed' => 0,
			'note'      => '',
		);
	}

	/**
	 * Slot for one date and period, always returning a usable array.
	 *
	 * @param array  $day    Result of get_day().
	 * @param string $period Period key.
	 * @return array
	 */
	public static function slot_or_empty( $day, $period ) {
		return isset( $day[ $period ] ) ? $day[ $period ] : self::empty_slot();
	}

	/**
	 * Convert a DB row into a slot array.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	private static function row_to_slot( $row ) {
		return array(
			// Shown in the staff order, not in the order they were picked.
			'staff_ids' => Duty_Sched_Staff::sort_ids( self::normalize_ids( isset( $row['staff_ids'] ) ? $row['staff_ids'] : '' ) ),
			'is_closed' => (int) $row['is_closed'],
			'note'      => (string) $row['note'],
		);
	}

	/**
	 * Normalise IDs: ints, no zeros, no duplicates, order preserved.
	 *
	 * @param mixed $ids Array, comma separated string or single ID.
	 * @return int[]
	 */
	public static function normalize_ids( $ids ) {
		if ( is_string( $ids ) ) {
			$ids = '' === $ids ? array() : explode( ',', $ids );
		} elseif ( ! is_array( $ids ) ) {
			$ids = array( $ids );
		}

		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * Whether a slot holds nothing worth storing.
	 *
	 * @param array $slot Slot array.
	 * @return bool
	 */
	public static function is_empty_slot( $slot ) {
		return empty( $slot['staff_ids'] ) && empty( $slot['is_closed'] ) && '' === (string) $slot['note'];
	}

	/**
	 * Whether two slots hold the same thing. People who were deleted or
	 * unpublished are ignored, so they never make a day look "changed".
	 *
	 * @param array $a Slot.
	 * @param array $b Slot.
	 * @return bool
	 */
	public static function same_slot( $a, $b ) {
		$closed_a = ! empty( $a['is_closed'] );
		$closed_b = ! empty( $b['is_closed'] );

		// Order does not matter: people are always shown in the staff order.
		$staff_a = $closed_a ? array() : Duty_Sched_Staff::sort_ids( Duty_Sched_Staff::filter_existing( self::normalize_ids( $a['staff_ids'] ) ) );
		$staff_b = $closed_b ? array() : Duty_Sched_Staff::sort_ids( Duty_Sched_Staff::filter_existing( self::normalize_ids( $b['staff_ids'] ) ) );

		return $closed_a === $closed_b
			&& $staff_a === $staff_b
			&& self::clip_note( $a['note'] ) === self::clip_note( $b['note'] );
	}

	/** Longest note, in characters. */
	const NOTE_MAX = 100;

	/**
	 * A note cut to the allowed length.
	 *
	 * @param string $note Note.
	 * @return string
	 */
	public static function clip_note( $note ) {
		return self::clip( $note, self::NOTE_MAX );
	}

	/**
	 * Save what one slot should show on one day.
	 *
	 * - Same as the repeating rules: no row is kept, so later changes to the
	 *   rules still reach this day.
	 * - Different from the rules: stored as a change for this day only.
	 * - Emptied on a day the rules fill: an empty row is stored, which
	 *   cancels the rules for that slot.
	 *
	 * @param string $date        Y-m-d.
	 * @param string $period      am|pm|all.
	 * @param mixed  $staff_ids   Array of IDs (single ID or comma string also accepted).
	 * @param int    $is_closed   1 when closed.
	 * @param string $note        Free note.
	 * @param int    $calendar_id Calendar ID (0 = default).
	 * @return bool
	 */
	public static function save_slot( $date, $period, $staff_ids, $is_closed, $note = '', $calendar_id = 0 ) {
		global $wpdb;

		if ( ! in_array( $period, self::ALL_PERIODS, true ) ) {
			return false;
		}
		if ( ! self::is_valid_date( $date ) ) {
			return false;
		}

		$calendar_id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $calendar_id ) {
			return false;
		}

		$table = Duty_Sched_Install::table_name();
		$slot  = array(
			'is_closed' => $is_closed ? 1 : 0,
			'staff_ids' => $is_closed ? array() : self::normalize_ids( $staff_ids ),
			'note'      => self::clip_note( $note ),
		);

		$rules = Duty_Sched_Rules::expand( $calendar_id, $date, $date );
		$base  = isset( $rules[ $date ][ $period ] ) ? $rules[ $date ][ $period ] : null;

		$keep_row = ( null === $base ) ? ! self::is_empty_slot( $slot ) : ! self::same_slot( $slot, $base );

		if ( ! $keep_row ) {
			return self::revert_slot( $date, $period, $calendar_id );
		}

		$existing_id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE calendar_id = %d AND slot_date = %s AND period = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$calendar_id,
				$date,
				$period
			)
		);

		$data = array(
			'calendar_id' => $calendar_id,
			'slot_date'   => $date,
			'period'      => $period,
			'staff_ids'   => implode( ',', $slot['staff_ids'] ),
			'is_closed'   => $slot['is_closed'],
			'note'        => $slot['note'],
			'updated_at'  => current_time( 'mysql' ),
		);
		$format = array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' );

		if ( $existing_id ) {
			$result = $wpdb->update( $table, $data, array( 'id' => (int) $existing_id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$result = $wpdb->insert( $table, $data, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return false !== $result;
	}

	/**
	 * Delete blank overrides on slots no rule fills any more. They show
	 * exactly what an untouched day would, so nothing visible changes.
	 *
	 * Overrides with content are always kept, even when a rule now gives
	 * the same thing: a day set by hand must not start following a rule
	 * behind the user's back. Run after a rule is changed or deleted.
	 *
	 * @param int         $calendar_id Calendar ID.
	 * @param string|null $from        Only look at days from this Y-m-d on.
	 * @return int Rows deleted.
	 */
	public static function prune_overrides( $calendar_id, $from = null ) {
		global $wpdb;

		$calendar_id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $calendar_id ) {
			return 0;
		}
		$table = Duty_Sched_Install::table_name();

		$sql  = "SELECT id, slot_date, period, staff_ids, is_closed, note FROM {$table} WHERE calendar_id = %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$args = array( $calendar_id );
		if ( null !== $from ) {
			$sql   .= ' AND slot_date >= %s';
			$args[] = $from;
		}

		$rows    = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$deleted = 0;
		$bases   = array();

		foreach ( (array) $rows as $row ) {
			$date = $row['slot_date'];
			if ( ! isset( $bases[ $date ] ) ) {
				$bases[ $date ] = Duty_Sched_Rules::expand( $calendar_id, $date, $date );
			}

			$slot = self::row_to_slot( $row );
			$base = isset( $bases[ $date ][ $date ][ $row['period'] ] ) ? $bases[ $date ][ $date ][ $row['period'] ] : null;

			if ( null === $base && self::is_empty_slot( $slot ) ) {
				$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$deleted++;
			}
		}

		return $deleted;
	}

	/**
	 * Drop the change for one day, so the slot follows the rules again.
	 *
	 * @param string $date        Y-m-d.
	 * @param string $period      am|pm|all.
	 * @param int    $calendar_id Calendar ID (0 = default).
	 * @return bool
	 */
	public static function revert_slot( $date, $period, $calendar_id = 0 ) {
		global $wpdb;

		$calendar_id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $calendar_id ) {
			return false;
		}

		$result = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Duty_Sched_Install::table_name(),
			array(
				'calendar_id' => $calendar_id,
				'slot_date'   => $date,
				'period'      => $period,
			),
			array( '%d', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Delete every entry of a month. On a calendar with repeating rules this
	 * removes the one-day changes, so the month goes back to the rules.
	 *
	 * @param int $year        Year.
	 * @param int $month       Month.
	 * @param int $calendar_id Calendar ID (0 = default).
	 */
	public static function clear_month( $year, $month, $calendar_id = 0 ) {
		global $wpdb;

		$calendar_id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $calendar_id ) {
			return;
		}

		$table = Duty_Sched_Install::table_name();
		$first = self::month_start( $year, $month );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE calendar_id = %d AND slot_date BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$calendar_id,
				$first->format( 'Y-m-d' ),
				$first->format( 'Y-m-t' )
			)
		);
	}

	/**
	 * Copy the previous month onto this one, matching weekday and week number.
	 * For example the 2nd Tuesday of last month becomes the 2nd Tuesday of this one.
	 *
	 * @param int $year        Target year.
	 * @param int $month       Target month.
	 * @param int $calendar_id Calendar ID (0 = default).
	 * @return int Number of slots written.
	 */
	public static function copy_from_previous_month( $year, $month, $calendar_id = 0 ) {
		$year        = (int) $year;
		$month       = (int) $month;
		$calendar_id = Duty_Sched_Calendars::writable_id( $calendar_id );
		if ( ! $calendar_id ) {
			return 0;
		}

		$prev   = self::month_start( $year, $month )->modify( '-1 month' );
		$source = self::get_month( (int) $prev->format( 'Y' ), (int) $prev->format( 'n' ), $calendar_id );

		if ( empty( $source ) ) {
			return 0;
		}

		$by_pattern = array();
		foreach ( $source as $date => $slots ) {
			$obj = self::date_obj( $date );
			$key = (int) $obj->format( 'w' ) . '-' . (int) ceil( (int) $obj->format( 'j' ) / 7 );

			$by_pattern[ $key ] = $slots;
		}

		$days   = (int) self::month_start( $year, $month )->format( 't' );
		$copied = 0;

		for ( $day = 1; $day <= $days; $day++ ) {
			$date = sprintf( '%04d-%02d-%02d', $year, $month, $day );
			$key  = (int) self::date_obj( $date )->format( 'w' ) . '-' . (int) ceil( $day / 7 );

			if ( ! isset( $by_pattern[ $key ] ) ) {
				continue;
			}

			foreach ( self::ALL_PERIODS as $period ) {
				if ( ! isset( $by_pattern[ $key ][ $period ] ) ) {
					continue;
				}
				$slot = $by_pattern[ $key ][ $period ];
				if ( self::save_slot( $date, $period, $slot['staff_ids'], $slot['is_closed'], $slot['note'], $calendar_id ) ) {
					$copied++;
				}
			}
		}

		return $copied;
	}

	/**
	 * Whether a string is a real Y-m-d date.
	 *
	 * @param string $date Date string.
	 * @return bool
	 */
	public static function is_valid_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $m, $d, $y );
	}
}
