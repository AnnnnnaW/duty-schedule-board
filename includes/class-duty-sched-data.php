<?php
/**
 * Reading and writing schedule slots.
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
	 * Today's date in the site timezone.
	 *
	 * @return string Y-m-d
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * One month of slots.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return array 'Y-m-d' => array( period => slot )
	 */
	public static function get_month( $year, $month ) {
		global $wpdb;

		$first = self::month_start( $year, $month );
		$table = Duty_Sched_Install::table_name();

		// The table name comes from our own constant; only values are bound.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT slot_date, period, staff_ids, is_closed, note FROM {$table} WHERE slot_date BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$first->format( 'Y-m-d' ),
				$first->format( 'Y-m-t' )
			),
			ARRAY_A
		);

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ $row['slot_date'] ][ $row['period'] ] = self::row_to_slot( $row );
		}

		return $map;
	}

	/**
	 * One day of slots.
	 *
	 * @param string $date Y-m-d.
	 * @return array period => slot
	 */
	public static function get_day( $date ) {
		global $wpdb;

		$table = Duty_Sched_Install::table_name();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT period, staff_ids, is_closed, note FROM {$table} WHERE slot_date = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$date
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['period'] ] = self::row_to_slot( $row );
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
			'staff_ids' => self::normalize_ids( isset( $row['staff_ids'] ) ? $row['staff_ids'] : '' ),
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
	 * Save one slot. Empty slots are deleted rather than stored.
	 *
	 * @param string $date      Y-m-d.
	 * @param string $period    am|pm|all.
	 * @param mixed  $staff_ids Array of IDs (single ID or comma string also accepted).
	 * @param int    $is_closed 1 when closed.
	 * @param string $note      Free note.
	 * @return bool
	 */
	public static function save_slot( $date, $period, $staff_ids, $is_closed, $note = '' ) {
		global $wpdb;

		if ( ! in_array( $period, self::ALL_PERIODS, true ) ) {
			return false;
		}
		if ( ! self::is_valid_date( $date ) ) {
			return false;
		}

		$table     = Duty_Sched_Install::table_name();
		$is_closed = $is_closed ? 1 : 0;
		$staff_ids = $is_closed ? array() : self::normalize_ids( $staff_ids );
		$note      = mb_substr( (string) $note, 0, 100 );

		if ( empty( $staff_ids ) && 0 === $is_closed && '' === $note ) {
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'slot_date' => $date,
					'period'    => $period,
				),
				array( '%s', '%s' )
			);
			return true;
		}

		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE slot_date = %s AND period = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$date,
				$period
			)
		);

		$data = array(
			'slot_date'  => $date,
			'period'     => $period,
			'staff_ids'  => implode( ',', $staff_ids ),
			'is_closed'  => $is_closed,
			'note'       => $note,
			'updated_at' => current_time( 'mysql' ),
		);
		$format = array( '%s', '%s', '%s', '%d', '%s', '%s' );

		if ( $existing_id ) {
			$result = $wpdb->update( $table, $data, array( 'id' => (int) $existing_id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$result = $wpdb->insert( $table, $data, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return false !== $result;
	}

	/**
	 * Delete every slot in a month.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 */
	public static function clear_month( $year, $month ) {
		global $wpdb;

		$table = Duty_Sched_Install::table_name();
		$first = self::month_start( $year, $month );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE slot_date BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$first->format( 'Y-m-d' ),
				$first->format( 'Y-m-t' )
			)
		);
	}

	/**
	 * Copy the previous month onto this one, matching weekday and week number.
	 * For example the 2nd Tuesday of last month becomes the 2nd Tuesday of this one.
	 *
	 * @param int $year  Target year.
	 * @param int $month Target month.
	 * @return int Number of slots written.
	 */
	public static function copy_from_previous_month( $year, $month ) {
		$year  = (int) $year;
		$month = (int) $month;

		$prev   = self::month_start( $year, $month )->modify( '-1 month' );
		$source = self::get_month( (int) $prev->format( 'Y' ), (int) $prev->format( 'n' ) );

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
				if ( self::save_slot( $date, $period, $slot['staff_ids'], $slot['is_closed'], $slot['note'] ) ) {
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
