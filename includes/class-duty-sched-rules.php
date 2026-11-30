<?php
/**
 * Repeating rules ("every Tuesday AM: Sato, until March 2027").
 *
 * Only the rule is stored. Dates are worked out each time a calendar is shown,
 * so a rule without an end date keeps filling future months with no work.
 *
 * Kinds of repetition:
 *   weekly  + interval_weeks 1..4  Every week / every 2nd, 3rd or 4th week,
 *                                  counted from the week of start_date
 *                                  (weeks begin on the site's "Week starts on").
 *   monthly + month_weeks          The 1st..5th and/or last given weekday of
 *                                  each month ("1,3" or "L").
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Rules {

	const FREQ_WEEKLY  = 'weekly';
	const FREQ_MONTHLY = 'monthly';

	/** Allowed values of month_weeks. */
	const MONTH_WEEKS = array( '1', '2', '3', '4', '5', 'L' );

	/** Rules per calendar, cached for the request. */
	private static $cache = array();

	/**
	 * Forget the cache.
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Rules of one calendar, ordered.
	 *
	 * @param int $calendar_id Calendar ID (0 = default).
	 * @return array[]
	 */
	public static function get_for_calendar( $calendar_id = 0 ) {
		global $wpdb;

		$calendar_id = Duty_Sched_Calendars::resolve_id( $calendar_id );

		if ( isset( self::$cache[ $calendar_id ] ) ) {
			return self::$cache[ $calendar_id ];
		}

		$table = Duty_Sched_Install::rules_table_name();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE calendar_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$calendar_id
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::row_to_rule( $row );
		}

		self::$cache[ $calendar_id ] = $out;

		return $out;
	}

	/**
	 * One rule.
	 *
	 * @param int $id Rule ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$table = Duty_Sched_Install::rules_table_name();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return $row ? self::row_to_rule( $row ) : null;
	}

	/**
	 * Slots a rule fills in the current slot mode. A rule saved in AM/PM mode
	 * still shows after switching to one slot a day (and the other way
	 * round), so changing the mode never hides the repeating entries.
	 *
	 * @param string[] $periods Periods stored on the rule.
	 * @return string[]
	 */
	public static function effective_periods( $periods ) {
		$periods = (array) $periods;
		if ( empty( $periods ) ) {
			return array();
		}

		if ( Duty_Sched_Settings::is_allday() ) {
			return array( 'all' );
		}

		$out = array();
		foreach ( array( 'am', 'pm' ) as $p ) {
			if ( in_array( $p, $periods, true ) || in_array( 'all', $periods, true ) ) {
				$out[] = $p;
			}
		}

		return $out;
	}

	/**
	 * Whether a calendar has anything that repeats: a rule, or a weekday
	 * closed on the Weekdays screen.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return bool
	 */
	public static function has_rules( $calendar_id = 0 ) {
		return count( self::get_for_calendar( $calendar_id ) ) > 0 || ! empty( Duty_Sched_Calendars::closed_weekdays( $calendar_id ) );
	}

	/**
	 * Validate and normalise submitted rule data.
	 *
	 * @param array $data Raw values: weekdays[], periods[], repeat (weekly-1..4|monthly),
	 *                    month_weeks[], staff_ids[], is_closed, note, start_date, end_date.
	 * @return array|WP_Error Clean rule (without id / calendar_id).
	 */
	public static function sanitize( $data ) {
		$errors = new WP_Error();

		$weekdays = array();
		foreach ( (array) ( isset( $data['weekdays'] ) ? $data['weekdays'] : array() ) as $d ) {
			// Only real numbers: (int) 'x' would quietly become Sunday.
			if ( ! is_int( $d ) && ! ( is_string( $d ) && ctype_digit( $d ) ) ) {
				continue;
			}
			$d = (int) $d;
			if ( $d >= 0 && $d <= 6 && ! in_array( $d, $weekdays, true ) ) {
				$weekdays[] = $d;
			}
		}
		sort( $weekdays );
		if ( empty( $weekdays ) ) {
			$errors->add( 'weekdays', __( 'Choose at least one day of the week.', 'duty-schedule-board' ) );
		}

		$periods = array();
		foreach ( (array) ( isset( $data['periods'] ) ? $data['periods'] : array() ) as $p ) {
			$p = (string) $p;
			if ( in_array( $p, Duty_Sched_Data::ALL_PERIODS, true ) && ! in_array( $p, $periods, true ) ) {
				$periods[] = $p;
			}
		}
		$periods = array_values( array_intersect( Duty_Sched_Data::ALL_PERIODS, $periods ) );
		if ( empty( $periods ) ) {
			$errors->add( 'periods', __( 'Choose at least one slot.', 'duty-schedule-board' ) );
		}

		$repeat = isset( $data['repeat'] ) ? (string) $data['repeat'] : 'weekly-1';
		if ( self::FREQ_MONTHLY === $repeat ) {
			$freq     = self::FREQ_MONTHLY;
			$interval = 1;
		} else {
			$freq     = self::FREQ_WEEKLY;
			$interval = (int) str_replace( 'weekly-', '', $repeat );
			$interval = ( $interval >= 1 && $interval <= 4 ) ? $interval : 1;
		}

		$month_weeks = array();
		if ( self::FREQ_MONTHLY === $freq ) {
			foreach ( (array) ( isset( $data['month_weeks'] ) ? $data['month_weeks'] : array() ) as $w ) {
				$w = strtoupper( (string) $w );
				if ( in_array( $w, self::MONTH_WEEKS, true ) && ! in_array( $w, $month_weeks, true ) ) {
					$month_weeks[] = $w;
				}
			}
			$month_weeks = array_values( array_intersect( self::MONTH_WEEKS, $month_weeks ) );
			if ( empty( $month_weeks ) ) {
				$errors->add( 'month_weeks', __( 'Choose which weeks of the month.', 'duty-schedule-board' ) );
			}
		}

		$is_closed = ! empty( $data['is_closed'] ) ? 1 : 0;
		$staff_ids = $is_closed ? array() : Duty_Sched_Staff::filter_existing(
			Duty_Sched_Data::normalize_ids( isset( $data['staff_ids'] ) ? $data['staff_ids'] : array() )
		);
		$note      = Duty_Sched_Data::clip_note( isset( $data['note'] ) ? sanitize_text_field( (string) $data['note'] ) : '' );

		if ( empty( $staff_ids ) && ! $is_closed && '' === $note ) {
			$errors->add( 'content', __( 'Choose who is on duty, tick "closed", or write a note.', 'duty-schedule-board' ) );
		}

		$start = isset( $data['start_date'] ) ? trim( (string) $data['start_date'] ) : '';
		$end   = isset( $data['end_date'] ) ? trim( (string) $data['end_date'] ) : '';

		if ( ! Duty_Sched_Data::is_valid_date( $start ) ) {
			$errors->add( 'start_date', __( 'Enter a valid start date.', 'duty-schedule-board' ) );
		}
		if ( '' !== $end && ! Duty_Sched_Data::is_valid_date( $end ) ) {
			$errors->add( 'end_date', __( 'Enter a valid end date, or leave it empty to repeat with no end.', 'duty-schedule-board' ) );
		} elseif ( '' !== $end && Duty_Sched_Data::is_valid_date( $start ) && $end < $start ) {
			$errors->add( 'end_date', __( 'The end date is before the start date.', 'duty-schedule-board' ) );
		}

		if ( $errors->has_errors() ) {
			return $errors;
		}

		return array(
			'weekdays'       => $weekdays,
			'periods'        => $periods,
			'freq'           => $freq,
			'interval_weeks' => $interval,
			'month_weeks'    => $month_weeks,
			'staff_ids'      => $staff_ids,
			'is_closed'      => $is_closed,
			'note'           => $note,
			'start_date'     => $start,
			'end_date'       => '' === $end ? null : $end,
		);
	}

	/**
	 * Insert or update a rule, changing its whole period.
	 *
	 * @param int   $calendar_id Calendar ID.
	 * @param array $data        Raw data (see sanitize()).
	 * @param int   $id          Rule ID to update, 0 to insert.
	 * @return int|WP_Error Rule ID.
	 */
	public static function save( $calendar_id, $data, $id = 0 ) {
		$calendar_id = (int) $calendar_id;
		if ( ! Duty_Sched_Calendars::get( $calendar_id ) ) {
			return new WP_Error( 'calendar', __( 'That calendar no longer exists.', 'duty-schedule-board' ) );
		}

		$rule = self::sanitize( $data );
		if ( is_wp_error( $rule ) ) {
			return $rule;
		}

		$id = (int) $id;
		if ( $id > 0 ) {
			$existing = self::get( $id );
			if ( ! $existing || (int) $existing['calendar_id'] !== $calendar_id ) {
				return new WP_Error( 'rule', __( 'That repeating entry no longer exists.', 'duty-schedule-board' ) );
			}
			// Keep the week count of a split rule unless its start moves.
			$rule['anchor_date'] = ( $existing['start_date'] === $rule['start_date'] ) ? $existing['anchor_date'] : null;
		}

		$result = self::write( $calendar_id, $rule, $id );

		if ( ! is_wp_error( $result ) ) {
			Duty_Sched_Data::prune_overrides( $calendar_id );
		}

		return $result;
	}

	/**
	 * Change a rule from a date on, leaving the days before as they were.
	 *
	 * The rule is ended the day before $from and a new rule with the
	 * submitted content starts on $from. Every-N-weeks rules keep counting
	 * from the original week, so the on/off weeks do not shift.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param array  $data        Raw data (see sanitize()); start_date is replaced by $from.
	 * @param int    $id          Rule to change.
	 * @param string $from        Y-m-d, first day the change applies to.
	 * @return int|WP_Error ID of the rule that holds the new content.
	 */
	public static function save_from( $calendar_id, $data, $id, $from ) {
		$calendar_id = (int) $calendar_id;
		$existing    = self::get( $id );

		if ( ! $existing || (int) $existing['calendar_id'] !== $calendar_id ) {
			return new WP_Error( 'rule', __( 'That repeating entry no longer exists.', 'duty-schedule-board' ) );
		}
		if ( ! Duty_Sched_Data::is_valid_date( $from ) ) {
			return new WP_Error( 'from', __( 'Enter the date the change starts from.', 'duty-schedule-board' ) );
		}

		// Nothing before $from to keep: an ordinary edit.
		if ( $from <= $existing['start_date'] ) {
			$data['start_date'] = $existing['start_date'];
			return self::save( $calendar_id, $data, $id );
		}

		$data['start_date'] = $from;
		$rule               = self::sanitize( $data );
		if ( is_wp_error( $rule ) ) {
			return $rule;
		}
		$rule['anchor_date'] = empty( $existing['anchor_date'] ) ? $existing['start_date'] : $existing['anchor_date'];

		$new_id = self::write( $calendar_id, $rule, 0 );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		// The old rule stops the day before (unless it had already ended).
		if ( null === $existing['end_date'] || $existing['end_date'] >= $from ) {
			self::set_end_date( $id, Duty_Sched_Data::date_obj( $from )->modify( '-1 day' )->format( 'Y-m-d' ) );
		}

		Duty_Sched_Data::prune_overrides( $calendar_id, $from );

		return $new_id;
	}

	/**
	 * Stop a rule from a date on (the days before stay as they were).
	 * A rule that would end before it starts is deleted.
	 *
	 * @param int    $id   Rule ID.
	 * @param string $from Y-m-d, first day without the rule.
	 * @return true|WP_Error
	 */
	public static function end_from( $id, $from ) {
		$existing = self::get( $id );
		if ( ! $existing ) {
			return new WP_Error( 'rule', __( 'That repeating entry no longer exists.', 'duty-schedule-board' ) );
		}
		if ( ! Duty_Sched_Data::is_valid_date( $from ) ) {
			return new WP_Error( 'from', __( 'Enter the date the change starts from.', 'duty-schedule-board' ) );
		}

		if ( $from <= $existing['start_date'] ) {
			self::delete( $id );
		} elseif ( null === $existing['end_date'] || $existing['end_date'] >= $from ) {
			self::set_end_date( $id, Duty_Sched_Data::date_obj( $from )->modify( '-1 day' )->format( 'Y-m-d' ) );
			Duty_Sched_Data::prune_overrides( $existing['calendar_id'], $from );
		}

		return true;
	}

	/**
	 * Write a sanitised rule.
	 *
	 * @param int   $calendar_id Calendar ID.
	 * @param array $rule        Result of sanitize() (+ optional anchor_date).
	 * @param int   $id          Rule ID to update, 0 to insert.
	 * @return int|WP_Error Rule ID.
	 */
	private static function write( $calendar_id, $rule, $id ) {
		global $wpdb;

		$table = Duty_Sched_Install::rules_table_name();
		$row   = array(
			'calendar_id'    => (int) $calendar_id,
			'weekdays'       => implode( ',', $rule['weekdays'] ),
			'periods'        => implode( ',', $rule['periods'] ),
			'freq'           => $rule['freq'],
			'interval_weeks' => $rule['interval_weeks'],
			'month_weeks'    => implode( ',', $rule['month_weeks'] ),
			'staff_ids'      => implode( ',', $rule['staff_ids'] ),
			'is_closed'      => $rule['is_closed'],
			'note'           => $rule['note'],
			'start_date'     => $rule['start_date'],
			'updated_at'     => current_time( 'mysql' ),
		);
		$format = array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s' );

		if ( $id > 0 ) {
			$result = $wpdb->update( $table, $row, array( 'id' => (int) $id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$result = $wpdb->insert( $table, $row, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id     = (int) $wpdb->insert_id;
		}

		if ( false === $result ) {
			self::flush();
			return new WP_Error( 'db', __( 'The repeating entry could not be saved.', 'duty-schedule-board' ) );
		}

		// Nullable dates: wpdb would write NULL as '' with a %s format.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET end_date = NULLIF(%s, ''), anchor_date = NULLIF(%s, '') WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(string) $rule['end_date'],
				isset( $rule['anchor_date'] ) ? (string) $rule['anchor_date'] : '',
				$id
			)
		);

		self::flush();

		return $id;
	}

	/**
	 * Change only the end date of a rule.
	 *
	 * @param int    $id  Rule ID.
	 * @param string $end Y-m-d.
	 */
	private static function set_end_date( $id, $end ) {
		global $wpdb;

		$wpdb->update( Duty_Sched_Install::rules_table_name(), array( 'end_date' => $end ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush();
	}

	/**
	 * Delete a rule.
	 *
	 * @param int $id Rule ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		$rule   = self::get( $id );
		$result = $wpdb->delete( Duty_Sched_Install::rules_table_name(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush();

		if ( $rule ) {
			Duty_Sched_Data::prune_overrides( $rule['calendar_id'] );
		}

		return (bool) $result;
	}

	/**
	 * Convert a DB row.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	private static function row_to_rule( $row ) {
		$list = function ( $value ) {
			$value = (string) $value;
			return '' === $value ? array() : explode( ',', $value );
		};

		return array(
			'id'             => (int) $row['id'],
			'calendar_id'    => (int) $row['calendar_id'],
			'weekdays'       => array_map( 'intval', $list( $row['weekdays'] ) ),
			'periods'        => $list( $row['periods'] ),
			'freq'           => self::FREQ_MONTHLY === $row['freq'] ? self::FREQ_MONTHLY : self::FREQ_WEEKLY,
			'interval_weeks' => max( 1, (int) $row['interval_weeks'] ),
			'month_weeks'    => $list( $row['month_weeks'] ),
			'staff_ids'      => Duty_Sched_Data::normalize_ids( $row['staff_ids'] ),
			'is_closed'      => (int) $row['is_closed'],
			'note'           => (string) $row['note'],
			'start_date'     => (string) $row['start_date'],
			'end_date'       => ( empty( $row['end_date'] ) || '0000-00-00' === $row['end_date'] ) ? null : (string) $row['end_date'],
			'anchor_date'    => ( empty( $row['anchor_date'] ) || '0000-00-00' === $row['anchor_date'] ) ? null : (string) $row['anchor_date'],
		);
	}

	/**
	 * Whether a rule falls on a date (periods are not considered).
	 *
	 * @param array  $rule Rule.
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function occurs_on( $rule, $date ) {
		if ( $date < $rule['start_date'] ) {
			return false;
		}
		if ( null !== $rule['end_date'] && $date > $rule['end_date'] ) {
			return false;
		}

		$obj = Duty_Sched_Data::date_obj( $date );
		$dow = (int) $obj->format( 'w' );

		if ( ! in_array( $dow, $rule['weekdays'], true ) ) {
			return false;
		}

		if ( self::FREQ_MONTHLY === $rule['freq'] ) {
			$day  = (int) $obj->format( 'j' );
			$nth  = (string) (int) ceil( $day / 7 );
			$last = ( $day + 7 > (int) $obj->format( 't' ) );

			return in_array( $nth, $rule['month_weeks'], true ) || ( $last && in_array( 'L', $rule['month_weeks'], true ) );
		}

		$interval = (int) $rule['interval_weeks'];
		if ( $interval <= 1 ) {
			return true;
		}

		$anchor = empty( $rule['anchor_date'] ) ? $rule['start_date'] : $rule['anchor_date'];
		$weeks  = (int) floor( self::days_between( self::week_start( $anchor ), self::week_start( $date ) ) / 7 );

		return 0 === $weeks % $interval;
	}

	/**
	 * First day of the week containing a date, following "Week starts on".
	 *
	 * @param string $date Y-m-d.
	 * @return string Y-m-d
	 */
	private static function week_start( $date ) {
		$sow  = (int) get_option( 'start_of_week', 0 );
		$obj  = Duty_Sched_Data::date_obj( $date );
		$back = ( (int) $obj->format( 'w' ) - $sow + 7 ) % 7;

		return $obj->modify( '-' . $back . ' day' )->format( 'Y-m-d' );
	}

	/**
	 * Whole days from one date to another.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int
	 */
	private static function days_between( $from, $to ) {
		return (int) round( ( Duty_Sched_Data::date_obj( $to )->getTimestamp() - Duty_Sched_Data::date_obj( $from )->getTimestamp() ) / DAY_IN_SECONDS );
	}

	/**
	 * Slots produced by the rules of a calendar between two dates.
	 *
	 * When several rules hit the same slot, the people are combined (in staff
	 * order), "closed" wins over people, and notes are joined.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $from        Y-m-d (inclusive).
	 * @param string $to          Y-m-d (inclusive).
	 * @return array 'Y-m-d' => array( period => slot + 'rule_ids' )
	 */
	public static function expand( $calendar_id, $from, $to ) {
		$rules  = self::get_for_calendar( $calendar_id );
		$closed = Duty_Sched_Calendars::closed_weekdays( $calendar_id );
		$out    = array();
		$notes  = array();

		if ( ( empty( $rules ) && empty( $closed ) ) || $to < $from ) {
			return $out;
		}

		$cursor = Duty_Sched_Data::date_obj( $from );
		$end    = Duty_Sched_Data::date_obj( $to );

		while ( $cursor <= $end ) {
			$date = $cursor->format( 'Y-m-d' );

			foreach ( $rules as $rule ) {
				if ( ! self::occurs_on( $rule, $date ) ) {
					continue;
				}

				foreach ( self::effective_periods( $rule['periods'] ) as $period ) {
					if ( ! isset( $out[ $date ][ $period ] ) ) {
						$out[ $date ][ $period ]             = Duty_Sched_Data::empty_slot();
						$out[ $date ][ $period ]['rule_ids'] = array();
						$notes[ $date ][ $period ]           = array();
					}

					$slot =& $out[ $date ][ $period ];

					$slot['rule_ids'][] = $rule['id'];

					if ( $rule['is_closed'] ) {
						$slot['is_closed'] = 1;
					}

					foreach ( $rule['staff_ids'] as $sid ) {
						if ( ! in_array( $sid, $slot['staff_ids'], true ) ) {
							$slot['staff_ids'][] = $sid;
						}
					}

					if ( '' !== $rule['note'] && ! in_array( $rule['note'], $notes[ $date ][ $period ], true ) ) {
						$notes[ $date ][ $period ][] = $rule['note'];
						$slot['note']                = implode( ' / ', $notes[ $date ][ $period ] );
					}

					unset( $slot );
				}
			}

			// Weekdays closed on the Weekdays screen: every slot of the day.
			if ( in_array( (int) $cursor->format( 'w' ), $closed, true ) ) {
				foreach ( Duty_Sched_Data::periods() as $period ) {
					if ( ! isset( $out[ $date ][ $period ] ) ) {
						$out[ $date ][ $period ]             = Duty_Sched_Data::empty_slot();
						$out[ $date ][ $period ]['rule_ids'] = array();
					}
					$out[ $date ][ $period ]['is_closed'] = 1;
				}
			}

			$cursor = $cursor->modify( '+1 day' );
		}

		// Closed wins: nobody is on a closed slot. Otherwise list people in the
		// staff order (Order field), whichever rule brought them in.
		foreach ( $out as $date => $periods ) {
			foreach ( $periods as $period => $slot ) {
				$out[ $date ][ $period ]['staff_ids'] = $slot['is_closed'] ? array() : Duty_Sched_Staff::sort_ids( $slot['staff_ids'] );
			}
		}

		return $out;
	}

	/**
	 * How many days from $from on where this rule applies have been changed
	 * by hand (those days do not follow edits to the rule).
	 *
	 * @param array  $rule Rule.
	 * @param string $from Y-m-d.
	 * @return int Number of distinct days.
	 */
	public static function count_overrides( $rule, $from ) {
		global $wpdb;

		static $rows = array();

		$cal = (int) $rule['calendar_id'];
		if ( ! isset( $rows[ $cal ][ $from ] ) ) {
			$table                = Duty_Sched_Install::table_name();
			$rows[ $cal ][ $from ] = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT slot_date, period FROM {$table} WHERE calendar_id = %d AND slot_date >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$cal,
					$from
				),
				ARRAY_A
			);
		}

		$periods = self::effective_periods( $rule['periods'] );
		$days    = array();
		foreach ( (array) $rows[ $cal ][ $from ] as $row ) {
			if ( in_array( $row['period'], $periods, true ) && self::occurs_on( $rule, $row['slot_date'] ) ) {
				$days[ $row['slot_date'] ] = true;
			}
		}

		return count( $days );
	}

	/**
	 * The next few dates a rule falls on, from a given day.
	 *
	 * @param array  $rule  Rule.
	 * @param string $from  Y-m-d.
	 * @param int    $limit How many dates.
	 * @return string[] Y-m-d dates.
	 */
	public static function next_dates( $rule, $from, $limit = 3 ) {
		$out    = array();
		$cursor = Duty_Sched_Data::date_obj( max( $from, $rule['start_date'] ) );

		// Two years is more than enough for any rule to come round again.
		for ( $i = 0; $i < 732 && count( $out ) < $limit; $i++ ) {
			$date = $cursor->format( 'Y-m-d' );
			if ( null !== $rule['end_date'] && $date > $rule['end_date'] ) {
				break;
			}
			if ( self::occurs_on( $rule, $date ) ) {
				$out[] = $date;
			}
			$cursor = $cursor->modify( '+1 day' );
		}

		return $out;
	}
}
