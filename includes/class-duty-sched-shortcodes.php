<?php
/**
 * Front-end shortcodes.
 *
 * [duty_today]    Today's (or a given day's) duty roster.
 * [duty_calendar] A whole month as a calendar table.
 * [today_doctors] Deprecated alias of [duty_today] kept for Clinic Schedule 1.x.
 *
 * Both take calendar="slug" (or the calendar ID) to pick a calendar; without
 * it the default calendar is shown.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Shortcodes {

	/**
	 * Whether the month marks today. Off only while the print page renders.
	 *
	 * @var bool
	 */
	private static $mark_today = true;


	/**
	 * Query argument used by the month navigation of the default calendar.
	 * Other calendars use NAV_ARG . '_' . slug, so each one moves on its own.
	 */
	const NAV_ARG = 'dutysched_month';

	/**
	 * Navigation query argument of a calendar.
	 *
	 * @param array $cal_view Result of calendar_view().
	 * @return string
	 */
	private static function nav_arg( $cal_view ) {
		return $cal_view['is_default'] ? self::NAV_ARG : self::NAV_ARG . '_' . sanitize_key( $cal_view['slug'] );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'duty_today', array( __CLASS__, 'render_today' ) );
		add_shortcode( 'duty_calendar', array( __CLASS__, 'render_calendar' ) );
		add_shortcode( 'today_doctors', array( __CLASS__, 'render_today' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_style' ) );
	}

	/**
	 * Register the front-end stylesheet (enqueued only when a shortcode runs).
	 */
	public static function register_style() {
		wp_register_style(
			'dutysched-front',
			DUTYSCHED_PLUGIN_URL . 'assets/css/front.css',
			array(),
			DUTYSCHED_VERSION
		);
		// The text-size switcher; registered here, enqueued only with the calendar.
		wp_register_script(
			'dutysched-front',
			DUTYSCHED_PLUGIN_URL . 'assets/js/front.js',
			array(),
			DUTYSCHED_VERSION,
			true
		);
	}

	/**
	 * Enqueue the stylesheet unless it is switched off.
	 */
	private static function maybe_enqueue_style() {
		/**
		 * Filter whether the bundled front-end CSS is loaded.
		 *
		 * @param bool $load Load the stylesheet.
		 */
		if ( apply_filters( 'dutysched_enqueue_front_style', (bool) Duty_Sched_Settings::get( 'load_css' ) ) ) {
			wp_enqueue_style( 'dutysched-front' );
		}
	}

	/**
	 * Resolve the calendar attribute.
	 *
	 * @param string $ref Slug, ID or empty.
	 * @return array|string Calendar array, or the HTML to output instead.
	 */
	private static function resolve_calendar( $ref ) {
		$cal = Duty_Sched_Calendars::find( $ref );

		if ( $cal ) {
			return $cal;
		}

		// Visitors see nothing; editors get told what is wrong.
		if ( current_user_can( Duty_Sched_Admin::capability() ) ) {
			return '<p class="dsb-error">' . esc_html(
				sprintf(
					/* translators: %s: value of the calendar attribute. */
					__( 'Duty Schedule Board: no calendar called "%s". Check the slug under Duty Schedule > Calendars. (Only editors see this message.)', 'duty-schedule-board' ),
					(string) $ref
				)
			) . '</p>';
		}

		return '';
	}

	/**
	 * Space separated CSS classes from a shortcode attribute, each sanitised.
	 *
	 * @param string $value Attribute value.
	 * @return string
	 */
	private static function css_classes( $value ) {
		$out = array();
		foreach ( preg_split( '/\s+/', (string) $value ) as $class ) {
			$class = sanitize_html_class( $class );
			if ( '' !== $class ) {
				$out[] = $class;
			}
		}
		return implode( ' ', array_unique( $out ) );
	}

	/**
	 * Whether a yes/no attribute is on. Anything but "no" counts as yes.
	 *
	 * @param string $value Attribute value.
	 * @return bool
	 */
	private static function is_yes( $value ) {
		return 'no' !== strtolower( trim( (string) $value ) );
	}

	/**
	 * A yes/no attribute that falls back to an on/off setting when left empty.
	 *
	 * @param string $value   Attribute value ('' = use the setting).
	 * @param string $setting Settings key.
	 * @return bool
	 */
	private static function flag( $value, $setting ) {
		return '' === trim( (string) $value ) ? (bool) Duty_Sched_Settings::get( $setting ) : self::is_yes( $value );
	}

	/**
	 * Keep only the slots with something in them (people, closed or a note).
	 * When every slot is empty they are all kept, so the day still shows "—".
	 *
	 * @param array[] $views Slot views.
	 * @return array[]
	 */
	private static function only_filled( $views ) {
		$filled = array_filter(
			$views,
			function ( $view ) {
				return ! empty( $view['people'] ) || $view['is_closed'] || '' !== $view['note'];
			}
		);
		return empty( $filled ) ? $views : array_values( $filled );
	}

	/**
	 * Whether every slot of a day is closed.
	 *
	 * @param array[] $views Slot views.
	 * @return bool
	 */
	private static function all_closed( $views ) {
		return ! empty( $views ) && count( wp_list_filter( $views, array( 'is_closed' => true ) ) ) === count( $views );
	}

	/**
	 * Calendar data passed to templates.
	 *
	 * @param array $cal Calendar.
	 * @return array
	 */
	private static function calendar_view( $cal ) {
		$is_default = ( (int) $cal['id'] === Duty_Sched_Calendars::default_id() );

		return array(
			'id'         => (int) $cal['id'],
			'name'       => $cal['name'],
			'slug'       => $cal['slug'],
			'is_default' => $is_default,
			'class'      => 'dsb-cal-' . sanitize_html_class( $cal['slug'] ),
			'anchor'     => $is_default ? 'dutysched-calendar' : 'dutysched-calendar-' . sanitize_html_class( $cal['slug'] ),
		);
	}

	/**
	 * Build the view data for one slot.
	 *
	 * @param array  $slot      Slot data.
	 * @param array  $atts      Shortcode attributes.
	 * @param bool   $with_role Include the role prefix.
	 * @param int    $cal_id    Calendar shown, for people's own hours.
	 * @param int    $dow       Weekday of the day (0 = Sunday), for people's own hours.
	 * @param string $period    am|pm|all.
	 * @return array
	 */
	private static function slot_view( $slot, $atts, $with_role, $cal_id, $dow, $period ) {
		$is_closed = ! empty( $slot['is_closed'] );
		$people    = $is_closed ? array() : self::people( $slot['staff_ids'], $with_role, $cal_id, $dow, $period );
		$names     = wp_list_pluck( $people, 'name' );

		if ( $is_closed ) {
			$state = 'is-closed';
			$text  = $atts['closed_text'];
		} elseif ( ! empty( $names ) ) {
			$state = count( $names ) > 1 ? 'has-staff has-multiple' : 'has-staff';
			$text  = implode( $atts['separator'], $names );
		} else {
			$state = 'is-empty';
			$text  = $atts['empty_text'];
		}

		return array(
			'names'     => $names,
			'people'    => $people,
			'is_closed' => $is_closed,
			'note'      => (string) $slot['note'],
			'state'     => $state,
			'text'      => $text,
		);
	}

	/**
	 * Views for every slot of one day, in the order of the slot mode, each
	 * with the calendar's hours for that weekday and slot.
	 *
	 * @param array  $day       period => slot (missing periods count as empty).
	 * @param string $date      Y-m-d.
	 * @param int    $cal_id    Calendar ID.
	 * @param array  $atts      Shortcode attributes.
	 * @param bool   $with_role Include the role prefix.
	 * @return array[]
	 */
	private static function day_views( $day, $date, $cal_id, $atts, $with_role ) {
		$dow   = (int) Duty_Sched_Data::date_obj( $date )->format( 'w' );
		$views = array();
		foreach ( Duty_Sched_Data::periods() as $period ) {
			$view           = self::slot_view( Duty_Sched_Data::slot_or_empty( $day, $period ), $atts, $with_role, $cal_id, $dow, $period );
			$view['period'] = $period;
			$view['label']  = Duty_Sched_Data::period_label( $period );
			$view['hours']  = $view['is_closed'] ? '' : Duty_Sched_Calendars::hours( $cal_id, $dow, $period );
			$views[]        = $view;
		}
		return $views;
	}

	/**
	 * The calendar's hours under each weekday name, for the slots in use.
	 *
	 * @param int $cal_id Calendar ID.
	 * @return array dow => array( period => text ), only weekdays with hours.
	 */
	private static function week_hours( $cal_id ) {
		$out = array();
		foreach ( Duty_Sched_Calendars::week( $cal_id ) as $dow => $day ) {
			if ( '1' === $day['closed'] ) {
				continue; // No hours under a weekday that is always closed.
			}
			foreach ( Duty_Sched_Data::periods() as $period ) {
				if ( '' !== $day[ $period ] ) {
					$out[ $dow ][ $period ] = $day[ $period ];
				}
			}
		}
		return $out;
	}

	/**
	 * Display data for a list of people: name, profile link, category colour,
	 * own hours. Deleted or unpublished people are skipped.
	 *
	 * @param int[]  $staff_ids Post IDs.
	 * @param bool   $with_role Include the role prefix.
	 * @param int    $cal_id    Calendar shown (own hours differ per calendar).
	 * @param int    $dow       Weekday (0 = Sunday).
	 * @param string $period    am|pm|all.
	 * @return array[]
	 */
	private static function people( $staff_ids, $with_role, $cal_id, $dow, $period ) {
		$out = array();
		foreach ( (array) $staff_ids as $id ) {
			$name = Duty_Sched_Staff::get_display_name( $id, $with_role );
			if ( '' === $name ) {
				continue;
			}
			$group = Duty_Sched_Staff::color_group( $id );
			$out[] = array(
				'id'    => (int) $id,
				'name'  => $name,
				'url'   => Duty_Sched_Staff::profile_url( $id ),
				'color' => $group ? $group['color'] : '',
				'group' => $group ? $group['name'] : '',
				'hours' => Duty_Sched_Staff::hours( $id, $cal_id, $dow, $period ),
			);
		}
		return $out;
	}

	/**
	 * Legend of the category colours used by the people shown.
	 *
	 * @param array[] $people Flat list of people (from slot views).
	 * @return array[] array( name, color ), in staff order, each category once.
	 */
	private static function legend( $people ) {
		$out = array();
		foreach ( $people as $person ) {
			if ( '' === $person['color'] || isset( $out[ $person['group'] ] ) ) {
				continue;
			}
			$out[ $person['group'] ] = array(
				'name'  => $person['group'],
				'color' => $person['color'],
				'tint'  => Duty_Sched_Template::tint( $person['color'] ),
			);
		}
		return array_values( $out );
	}

	/**
	 * CSS class for how names show their category colour.
	 *
	 * @param array $atts Shortcode attributes (name_style).
	 * @return string dsb-names-pill | dsb-names-band
	 */
	private static function name_style_class( $atts ) {
		$style = strtolower( (string) $atts['name_style'] );
		if ( ! in_array( $style, array( 'pill', 'band' ), true ) ) {
			$style = Duty_Sched_Settings::get( 'name_style' );
		}
		return 'dsb-names-' . $style;
	}

	/**
	 * Classes for the outer element: name style, the class attribute, the calendar.
	 *
	 * @param array $atts     Shortcode attributes.
	 * @param array $cal_view Result of calendar_view().
	 * @return string
	 */
	private static function wrapper_class( $atts, $cal_view ) {
		return trim( self::name_style_class( $atts ) . ' ' . self::css_classes( $atts['class'] ) . ' ' . $cal_view['class'] );
	}

	/**
	 * Font-size choices for the on-page switcher, and the default.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array array( 'enabled' => bool, 'default' => 's|m|l' )
	 */
	private static function font_size_args( $atts ) {
		$size = strtolower( (string) $atts['font_size'] );
		return array(
			'enabled' => self::flag( $atts['font_switcher'], 'font_switcher' ),
			'default' => in_array( $size, array( 's', 'm', 'l' ), true ) ? $size : Duty_Sched_Settings::get( 'font_size' ),
		);
	}

	/**
	 * [duty_today]
	 *
	 * @param array  $atts Attributes.
	 * @param string $content Unused.
	 * @param string $tag  Shortcode tag.
	 * @return string
	 */
	public static function render_today( $atts, $content = '', $tag = 'duty_today' ) {
		$atts = shortcode_atts(
			array(
				'date'        => '',
				'title'       => Duty_Sched_Settings::get( 'front_title' ),
				'show_date'   => 'yes',
				'date_format' => Duty_Sched_Settings::get( 'date_format' ),
				'template'    => 'default',
				'empty_text'  => Duty_Sched_Settings::get( 'empty_text' ),
				'closed_text' => Duty_Sched_Settings::get( 'closed_text' ),
				'separator'   => Duty_Sched_Settings::get( 'separator' ),
				'with_role'   => 'yes',
				'with_title'  => '', // Clinic Schedule 1.x alias of with_role.
				'class'       => '',
				'calendar'    => '',
				'pending_text' => Duty_Sched_Settings::get( 'pending_text' ),
				'hide_empty'  => '',
				'name_style'  => '',
			),
			$atts,
			$tag
		);

		$cal = self::resolve_calendar( $atts['calendar'] );
		if ( ! is_array( $cal ) ) {
			return $cal;
		}
		$cal_view = self::calendar_view( $cal );

		if ( '' !== $atts['with_title'] ) {
			$atts['with_role'] = $atts['with_title'];
		}

		$date      = Duty_Sched_Data::is_valid_date( $atts['date'] ) ? $atts['date'] : Duty_Sched_Data::today();
		$with_role = self::is_yes( $atts['with_role'] );
		$rows      = self::day_views( Duty_Sched_Data::get_day( $date, $cal['id'] ), $date, $cal['id'], $atts, $with_role );

		// Everyone on duty that day, once each (for the "single" template).
		$all_people = array();
		foreach ( $rows as $row ) {
			foreach ( $row['people'] as $person ) {
				$all_people[ $person['id'] ] = $person;
			}
		}
		$all_people = array_values( $all_people );

		// Decided before empty slots are hidden: a closed morning and an empty
		// afternoon is not a closed day.
		$all_closed = self::all_closed( $rows );
		if ( self::flag( $atts['hide_empty'], 'hide_empty' ) ) {
			$rows = self::only_filled( $rows );
		}

		$templates = array(
			'default' => 'today-default',
			'inline'  => 'today-inline',
			'single'  => 'today-single',
		);
		$template  = isset( $templates[ $atts['template'] ] ) ? $templates[ $atts['template'] ] : 'today-default';

		$args = array(
			'atts'        => $atts,
			'date'        => $date,
			'date_label'  => Duty_Sched_Data::format_date( $date, $atts['date_format'] ),
			'title'       => (string) $atts['title'],
			'show_date'   => self::is_yes( $atts['show_date'] ),
			'rows'        => $rows,
			'all_names'   => wp_list_pluck( $all_people, 'name' ),
			'all_people'  => $all_people,
			'all_closed'  => $all_closed,
			'extra_class' => self::wrapper_class( $atts, $cal_view ),
			'is_allday'   => Duty_Sched_Settings::is_allday(),
			'calendar'    => $cal_view,
		);

		self::maybe_enqueue_style();

		/**
		 * Filter the data passed to the "today" templates.
		 *
		 * @param array $args View data.
		 */
		$args = apply_filters( 'dutysched_today_args', $args );

		// A month not published yet: say so instead of showing unconfirmed names.
		if ( ! Duty_Sched_Calendars::is_month_visible( $cal['id'], substr( $date, 0, 7 ) ) ) {
			$args['pending_text'] = (string) $atts['pending_text'];
			return Duty_Sched_Template::render( 'today-pending', $args );
		}

		return Duty_Sched_Template::render( $template, $args );
	}

	/**
	 * [duty_calendar]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	/**
	 * The month for the print page: as on the site, but today is not marked,
	 * because a printed sheet is read on other days too.
	 *
	 * @param array $atts Same as [duty_calendar].
	 * @return string
	 */
	public static function render_calendar_for_print( $atts ) {
		self::$mark_today = false;
		try {
			return self::render_calendar( $atts );
		} finally {
			self::$mark_today = true;
		}
	}

	public static function render_calendar( $atts ) {
		$atts = shortcode_atts(
			array(
				'month'       => '',
				'nav'         => 'yes',
				'months_ahead' => 1,
				'show_note'   => 'yes',
				'empty_text'  => Duty_Sched_Settings::get( 'empty_text' ),
				'closed_text' => Duty_Sched_Settings::get( 'closed_text' ),
				'separator'   => Duty_Sched_Settings::get( 'separator' ),
				'with_role'   => 'yes',
				'caption'     => '',
				'class'       => '',
				'calendar'    => '',
				'pending_text' => Duty_Sched_Settings::get( 'pending_text' ),
				'hide_empty'  => '',
				'legend'      => 'yes',
				'legend_position' => '',
				'name_style'  => '',
				'font_switcher' => '',
				'font_size'   => '',
			),
			$atts,
			'duty_calendar'
		);

		$cal = self::resolve_calendar( $atts['calendar'] );
		if ( ! is_array( $cal ) ) {
			return $cal;
		}
		$cal_view = self::calendar_view( $cal );

		$with_role = self::is_yes( $atts['with_role'] );
		$nav       = self::is_yes( $atts['nav'] );

		// Visitors can move from this month up to months_ahead months on
		// (default: this month and next), stopping at the first month that
		// has not been published yet.
		$min_ym = Duty_Sched_Data::this_month();
		$max_ym = $min_ym;
		$ahead  = max( 0, min( 24, (int) $atts['months_ahead'] ) );
		for ( $i = 1; $i <= $ahead; $i++ ) {
			$candidate = Duty_Sched_Data::month_from_now( $i )->format( 'Y-m' );
			if ( ! Duty_Sched_Calendars::is_month_visible( $cal['id'], $candidate ) ) {
				break;
			}
			$max_ym = $candidate;
		}

		// A fixed month="" is the site owner's choice: shown as is, no navigation.
		// Otherwise the month comes from the navigation link, kept within range.
		$ym    = $min_ym;
		$fixed = Duty_Sched_Data::is_valid_month( (string) $atts['month'] );
		if ( $fixed ) {
			$ym  = $atts['month'];
			$nav = false;
		} elseif ( $nav && isset( $_GET[ self::nav_arg( $cal_view ) ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$requested = sanitize_text_field( wp_unslash( $_GET[ self::nav_arg( $cal_view ) ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( Duty_Sched_Data::is_valid_month( $requested ) ) {
				$ym = max( $min_ym, min( $max_ym, $requested ) );
			}
		}

		$year     = (int) substr( $ym, 0, 4 );
		$month    = (int) substr( $ym, 5, 2 );
		$first    = Duty_Sched_Data::month_start( $year, $month );
		$schedule = Duty_Sched_Data::get_month( $year, $month, $cal['id'] );
		$today    = Duty_Sched_Data::today();
		$weekdays = Duty_Sched_Data::weekday_names();

		$hide_empty = self::flag( $atts['hide_empty'], 'hide_empty' );
		$all_people = array();

		// Blank cells before the 1st, so it falls under its weekday.
		$offset = ( (int) $first->format( 'w' ) - (int) get_option( 'start_of_week', 0 ) + 7 ) % 7;
		$cells  = array_fill( 0, $offset, null );

		for ( $day = 1; $day <= (int) $first->format( 't' ); $day++ ) {
			$date  = sprintf( '%s-%02d', $ym, $day );
			$slots = self::day_views( isset( $schedule[ $date ] ) ? $schedule[ $date ] : array(), $date, $cal['id'], $atts, $with_role );
			foreach ( $slots as $view ) {
				$all_people = array_merge( $all_people, $view['people'] );
			}

			$cells[] = array(
				'date'     => $date,
				'day'      => $day,
				'dow'      => (int) Duty_Sched_Data::date_obj( $date )->format( 'w' ),
				'is_today' => self::$mark_today && $date === $today,
				// Decided before empty slots are hidden.
				'closed'   => self::all_closed( $slots ),
				'color'    => Duty_Sched_Days::color( $cal['id'], $date ),
				'slots'    => $hide_empty ? self::only_filled( $slots ) : $slots,
			);
		}

		// Blank cells after the last day, to finish the week.
		while ( 0 !== count( $cells ) % 7 ) {
			$cells[] = null;
		}

		$prev_ym = $first->modify( '-1 month' )->format( 'Y-m' );
		$next_ym = $first->modify( '+1 month' )->format( 'Y-m' );

		$args = array(
			'atts'        => $atts,
			'year'        => $year,
			'month'       => $month,
			'ym'          => $ym,
			'month_label' => Duty_Sched_Data::month_label( $ym ),
			'weeks'       => array_chunk( $cells, 7 ),
			'week_order'  => array_keys( $weekdays ),
			'weekdays'    => $weekdays,
			'week_hours'  => self::week_hours( $cal['id'] ),
			'note'        => Duty_Sched_Days::note( $cal['id'], $ym ),
			'periods'     => Duty_Sched_Data::periods(),
			'show_note'   => self::is_yes( $atts['show_note'] ),
			'legend'      => self::is_yes( $atts['legend'] ) ? self::legend( $all_people ) : array(),
			'legend_position' => in_array( $atts['legend_position'], array( 'above', 'below' ), true ) ? $atts['legend_position'] : Duty_Sched_Settings::get( 'legend_position' ),
			'font'        => self::font_size_args( $atts ),
			'caption'     => (string) $atts['caption'],
			'extra_class' => self::wrapper_class( $atts, $cal_view ),
			'nav'         => $nav,
			'prev_url'    => ( $nav && $ym > $min_ym ) ? self::nav_url( $prev_ym, $cal_view ) : '',
			'next_url'    => ( $nav && $ym < $max_ym ) ? self::nav_url( $next_ym, $cal_view ) : '',
			'prev_label'  => Duty_Sched_Data::month_label( $prev_ym ),
			'next_label'  => Duty_Sched_Data::month_label( $next_ym ),
			'is_allday'   => Duty_Sched_Settings::is_allday(),
			'calendar'    => $cal_view,
			'anchor'      => $cal_view['anchor'],
		);

		self::maybe_enqueue_style();

		/**
		 * Filter the data passed to the calendar template.
		 *
		 * @param array $args View data.
		 */
		$args = apply_filters( 'dutysched_calendar_args', $args );

		if ( $args['font']['enabled'] ) {
			wp_enqueue_script( 'dutysched-front' );
		}

		// This month not published yet (a fixed month="" is the owner's choice).
		if ( ! $fixed && ! Duty_Sched_Calendars::is_month_visible( $cal['id'], $args['ym'] ) ) {
			$args['pending_text'] = (string) $atts['pending_text'];
			return Duty_Sched_Template::render( 'calendar-pending', $args );
		}

		return Duty_Sched_Template::render( 'calendar-month', $args );
	}

	/**
	 * URL for the month navigation links.
	 *
	 * Other calendars' months in the current URL are kept, so two calendars
	 * on one page each stay where they were.
	 *
	 * @param string $ym       Y-m.
	 * @param array  $cal_view Result of calendar_view().
	 * @return string
	 */
	private static function nav_url( $ym, $cal_view ) {
		$base = get_permalink();

		if ( ! $base ) {
			$base = home_url( add_query_arg( array() ) );
		}

		// Escaped in the template, not here, to avoid double-encoding the query string.
		// Keep the months other calendars on this page are showing.
		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 0 === strpos( (string) $key, self::NAV_ARG ) && Duty_Sched_Data::is_valid_month( $value ) ) {
				$base = add_query_arg( sanitize_key( $key ), $value, $base );
			}
		}

		return add_query_arg( self::nav_arg( $cal_view ), $ym, $base ) . '#' . $cal_view['anchor'];
	}
}
