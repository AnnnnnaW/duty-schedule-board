<?php
/**
 * Calendars: one site can keep several independent schedules
 * (for example one per branch or per counter).
 *
 * Calendars are few, so they live in a single option instead of a table:
 *   dutysched_calendars        array( id => array( id, name, slug, published, week ) )
 *   dutysched_default_calendar int
 *
 * "week" holds what repeats every week on that calendar: the consultation
 * hours of each slot and the colour of the day's cell, per weekday
 * (0 = Sunday … 6 = Saturday).
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Calendars {

	const OPTION         = 'dutysched_calendars';
	const OPTION_DEFAULT = 'dutysched_default_calendar';

	/** Slug given to the calendar created on upgrade. */
	const FIRST_SLUG = 'main';

	/** Runtime cache. */
	private static $cache = null;

	/**
	 * Every calendar, in creation order.
	 *
	 * @return array id => array( id, name, slug )
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$raw = get_option( self::OPTION, array() );
		$out = array();

		if ( is_array( $raw ) ) {
			foreach ( $raw as $cal ) {
				if ( ! is_array( $cal ) || empty( $cal['id'] ) ) {
					continue;
				}
				$id         = (int) $cal['id'];
				$out[ $id ] = array(
					'id'        => $id,
					'name'      => isset( $cal['name'] ) ? (string) $cal['name'] : '',
					'slug'      => isset( $cal['slug'] ) ? (string) $cal['slug'] : (string) $id,
					'published' => isset( $cal['published'] ) && is_array( $cal['published'] ) ? array_values( array_filter( $cal['published'], 'is_string' ) ) : array(),
					'week'      => self::clean_week( isset( $cal['week'] ) ? $cal['week'] : array() ),
				);
			}
		}

		ksort( $out );
		self::$cache = $out;

		return $out;
	}

	/**
	 * Forget the runtime cache.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Number of calendars.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::all() );
	}

	/**
	 * One calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		$id  = (int) $id;
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * ID of the default calendar (the one used when nothing is specified).
	 *
	 * @return int 0 only when no calendar exists at all.
	 */
	public static function default_id() {
		$all = self::all();
		if ( empty( $all ) ) {
			return 0;
		}

		$id = (int) get_option( self::OPTION_DEFAULT, 0 );
		if ( isset( $all[ $id ] ) ) {
			return $id;
		}

		$first = reset( $all );
		return (int) $first['id'];
	}

	/**
	 * ID to write to: the default for 0, the calendar itself when it exists,
	 * 0 for a calendar that does not (or no longer) exist. Writers must use
	 * this so a stale form never lands in another calendar.
	 *
	 * @param int $id Calendar ID or 0.
	 * @return int
	 */
	public static function writable_id( $id ) {
		$id = (int) $id;
		if ( 0 === $id ) {
			return self::default_id();
		}
		return self::get( $id ) ? $id : 0;
	}

	/**
	 * Resolve a calendar ID for reading, falling back to the default for 0 / unknown.
	 *
	 * @param int $id Calendar ID or 0.
	 * @return int
	 */
	public static function resolve_id( $id ) {
		$id = (int) $id;
		return ( $id > 0 && self::get( $id ) ) ? $id : self::default_id();
	}

	/**
	 * Find a calendar by slug or numeric ID (shortcode attribute).
	 *
	 * @param string $ref Slug or ID. Empty means the default calendar.
	 * @return array|null
	 */
	public static function find( $ref ) {
		$ref = trim( (string) $ref );

		if ( '' === $ref ) {
			return self::get( self::default_id() );
		}

		foreach ( self::all() as $cal ) {
			if ( $cal['slug'] === $ref ) {
				return $cal;
			}
		}

		if ( ctype_digit( $ref ) ) {
			return self::get( (int) $ref );
		}

		return null;
	}

	/**
	 * Add a calendar.
	 *
	 * @param string $name Display name.
	 * @param string $slug Slug for shortcodes (generated when empty).
	 * @return int|WP_Error New ID.
	 */
	public static function create( $name, $slug = '' ) {
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'dutysched_calendar_name', __( 'Enter a name for the calendar.', 'duty-schedule-board' ) );
		}

		$all = self::all();
		$id  = empty( $all ) ? 1 : max( array_keys( $all ) ) + 1;

		$slug = self::unique_slug( '' !== trim( (string) $slug ) ? $slug : $name, $id );

		$all[ $id ] = array(
			'id'   => $id,
			'name'      => $name,
			'slug'      => $slug,
			'published' => array(),
		);

		self::store( $all );

		if ( 1 === count( $all ) ) {
			update_option( self::OPTION_DEFAULT, $id );
		}

		return $id;
	}

	/**
	 * Rename a calendar or change its slug.
	 *
	 * @param int    $id   Calendar ID.
	 * @param string $name New name.
	 * @param string $slug New slug.
	 * @return true|WP_Error
	 */
	public static function update( $id, $name, $slug ) {
		$all = self::all();
		$id  = (int) $id;

		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'dutysched_calendar_missing', __( 'That calendar no longer exists.', 'duty-schedule-board' ) );
		}

		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'dutysched_calendar_name', __( 'Enter a name for the calendar.', 'duty-schedule-board' ) );
		}

		$all[ $id ]['name'] = $name;
		$all[ $id ]['slug'] = self::unique_slug( '' !== trim( (string) $slug ) ? $slug : $name, $id );

		self::store( $all );

		return true;
	}

	/**
	 * Whether a month of a calendar may be shown on the site.
	 * With publishing on, the current month and later ones need to be
	 * published; past months always may (they are history). With publishing
	 * off, everything may.
	 *
	 * @param int    $id Calendar ID.
	 * @param string $ym Y-m.
	 * @return bool
	 */
	public static function is_month_visible( $id, $ym ) {
		if ( ! Duty_Sched_Settings::requires_publish() ) {
			return true;
		}
		if ( $ym < Duty_Sched_Data::this_month() ) {
			return true;
		}
		return self::is_published( $id, $ym );
	}

	/**
	 * Calendars whose current month is not published (shown as "being
	 * prepared" on the site). Empty when publishing is off.
	 *
	 * @return array[] Calendars.
	 */
	public static function pending_this_month() {
		if ( ! Duty_Sched_Settings::requires_publish() ) {
			return array();
		}
		$now = Duty_Sched_Data::this_month();
		$out = array();
		foreach ( self::all() as $cal ) {
			if ( ! in_array( $now, $cal['published'], true ) ) {
				$out[] = $cal;
			}
		}
		return $out;
	}

	/**
	 * Whether a month was published.
	 *
	 * @param int    $id Calendar ID.
	 * @param string $ym Y-m.
	 * @return bool
	 */
	public static function is_published( $id, $ym ) {
		$cal = self::get( $id );
		return $cal && in_array( (string) $ym, $cal['published'], true );
	}

	/**
	 * Publish or unpublish a month. Months before the current one are
	 * dropped from the list as they no longer matter.
	 *
	 * @param int    $id        Calendar ID.
	 * @param string $ym        Y-m.
	 * @param bool   $published Publish (true) or hide (false).
	 * @return bool
	 */
	public static function set_published( $id, $ym, $published ) {
		$all = self::all();
		$id  = (int) $id;

		if ( ! isset( $all[ $id ] ) || ! Duty_Sched_Data::is_valid_month( (string) $ym ) ) {
			return false;
		}

		$now  = Duty_Sched_Data::this_month();
		$list = array();
		foreach ( $all[ $id ]['published'] as $m ) {
			if ( $m >= $now && $m !== $ym ) {
				$list[] = $m;
			}
		}
		if ( $published ) {
			$list[] = (string) $ym;
		}
		sort( $list );

		$all[ $id ]['published'] = $list;
		self::store( $all );

		return true;
	}

	/**
	 * Weekly settings of a calendar: hours per slot and cell colour, per weekday.
	 *
	 * @param int $id Calendar ID.
	 * @return array 0..6 => array( 'am' => '', 'pm' => '', 'all' => '', 'color' => '' )
	 */
	public static function week( $id ) {
		$cal = self::get( $id );
		return $cal ? $cal['week'] : self::clean_week( array() );
	}

	/**
	 * Save the weekly settings of a calendar.
	 *
	 * @param int   $id   Calendar ID.
	 * @param array $week Raw values, as week() returns them.
	 * @return bool
	 */
	public static function set_week( $id, $week ) {
		$all = self::all();
		$id  = (int) $id;
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		$all[ $id ]['week'] = self::clean_week( $week );
		self::store( $all );
		return true;
	}

	/**
	 * Weekdays closed every week (Weekdays screen).
	 *
	 * @param int $id Calendar ID.
	 * @return int[] 0 = Sunday.
	 */
	public static function closed_weekdays( $id ) {
		$out = array();
		foreach ( self::week( $id ) as $dow => $day ) {
			if ( '1' === $day['closed'] ) {
				$out[] = (int) $dow;
			}
		}
		return $out;
	}

	/**
	 * Hours of one slot on a weekday ('' when not set).
	 *
	 * @param int    $id     Calendar ID.
	 * @param int    $dow    0 = Sunday.
	 * @param string $period am|pm|all.
	 * @return string
	 */
	public static function hours( $id, $dow, $period ) {
		$week = self::week( $id );
		return isset( $week[ (int) $dow ][ $period ] ) ? $week[ (int) $dow ][ $period ] : '';
	}

	/**
	 * Tidy weekly settings: every weekday present, short plain text for the
	 * hours, a #rrggbb colour or '', closed '1' or ''.
	 *
	 * @param mixed $week Raw value.
	 * @return array
	 */
	public static function clean_week( $week ) {
		$week = is_array( $week ) ? $week : array();
		$out  = array();
		for ( $dow = 0; $dow <= 6; $dow++ ) {
			$day = isset( $week[ $dow ] ) && is_array( $week[ $dow ] ) ? $week[ $dow ] : array();
			foreach ( Duty_Sched_Data::ALL_PERIODS as $period ) {
				$out[ $dow ][ $period ] = Duty_Sched_Data::short_text( isset( $day[ $period ] ) ? $day[ $period ] : '', 40 );
			}
			$color                 = isset( $day['color'] ) && is_string( $day['color'] ) ? sanitize_hex_color( $day['color'] ) : '';
			$out[ $dow ]['color'] = $color ? $color : '';
			$out[ $dow ]['closed'] = isset( $day['closed'] ) && '1' === (string) ( is_scalar( $day['closed'] ) ? $day['closed'] : '' ) ? '1' : '';
		}
		return $out;
	}

	/**
	 * Make a calendar the default.
	 *
	 * @param int $id Calendar ID.
	 * @return bool
	 */
	public static function set_default( $id ) {
		if ( ! self::get( $id ) ) {
			return false;
		}
		update_option( self::OPTION_DEFAULT, (int) $id );
		return true;
	}

	/**
	 * Delete a calendar together with its entries and repeating rules.
	 * The last remaining calendar cannot be deleted.
	 *
	 * @param int $id Calendar ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;

		$all = self::all();
		$id  = (int) $id;

		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'dutysched_calendar_missing', __( 'That calendar no longer exists.', 'duty-schedule-board' ) );
		}
		if ( count( $all ) <= 1 ) {
			return new WP_Error( 'dutysched_calendar_last', __( 'The last calendar cannot be deleted.', 'duty-schedule-board' ) );
		}
		// Shortcodes without calendar="" show the default one; deleting it
		// would silently switch them to another branch.
		if ( self::default_id() === $id ) {
			return new WP_Error( 'dutysched_calendar_default', __( 'The default calendar cannot be deleted. Make another calendar the default first.', 'duty-schedule-board' ) );
		}

		unset( $all[ $id ] );
		self::store( $all );

		$wpdb->delete( Duty_Sched_Install::table_name(), array( 'calendar_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Duty_Sched_Install::rules_table_name(), array( 'calendar_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Duty_Sched_Rules::flush();
		Duty_Sched_Days::forget_calendar( $id );
		Duty_Sched_Staff::forget_calendar( $id );

		return true;
	}

	/**
	 * Create the first calendar if none exists. Runs during upgrades, before
	 * init, so the name comes from the site title rather than a translation.
	 *
	 * @return int Default calendar ID.
	 */
	public static function ensure_default() {
		self::flush();

		if ( self::count() > 0 ) {
			return self::default_id();
		}

		// blogname is stored with HTML entities ("A &amp; B").
		$name = trim( wp_specialchars_decode( wp_strip_all_tags( (string) get_option( 'blogname', '' ) ), ENT_QUOTES ) );
		if ( '' === $name ) {
			$name = 'Calendar';
		}

		$all = array(
			1 => array(
				'id'   => 1,
				'name' => self::clean_name( $name ),
				'slug' => self::FIRST_SLUG,
			),
		);

		self::store( $all );
		update_option( self::OPTION_DEFAULT, 1 );

		return 1;
	}

	/**
	 * Persist the list.
	 *
	 * @param array $all Calendars.
	 */
	private static function store( $all ) {
		ksort( $all );
		update_option( self::OPTION, $all );
		self::flush();
	}

	/**
	 * Tidy a calendar name.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	private static function clean_name( $name ) {
		$name = trim( sanitize_text_field( (string) $name ) );
		return Duty_Sched_Data::clip( $name, 60 );
	}

	/**
	 * A slug that is unique among calendars. Names written in non-Latin
	 * scripts become URL-encoded, so those fall back to "calendar-{id}".
	 *
	 * @param string $source  Requested slug or name.
	 * @param int    $self_id Calendar the slug is for (ignored when comparing).
	 * @return string
	 */
	private static function unique_slug( $source, $self_id ) {
		$slug = sanitize_title( (string) $source );

		if ( '' === $slug || false !== strpos( $slug, '%' ) || ctype_digit( $slug ) ) {
			$slug = 'calendar-' . (int) $self_id;
		}

		$slug  = substr( $slug, 0, 40 );
		$taken = array();
		foreach ( self::all() as $cal ) {
			if ( (int) $cal['id'] !== (int) $self_id ) {
				$taken[] = $cal['slug'];
			}
		}

		$candidate = $slug;
		$n         = 2;
		while ( in_array( $candidate, $taken, true ) ) {
			$candidate = $slug . '-' . $n;
			$n++;
		}

		return $candidate;
	}
}
