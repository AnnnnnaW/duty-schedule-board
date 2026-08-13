<?php
/**
 * Front-end shortcodes.
 *
 * [duty_today]    Today's (or a given day's) duty roster.
 * [duty_calendar] A whole month as a calendar table.
 * [today_doctors] Deprecated alias of [duty_today] kept for Clinic Schedule 1.x.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Shortcodes {

	/** Query argument used by the calendar month navigation. */
	const NAV_ARG = 'dutysched_month';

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
	 * Format a date in the site timezone without drifting a day.
	 *
	 * @param string $date   Y-m-d.
	 * @param string $format PHP date format.
	 * @return string
	 */
	private static function format_date( $date, $format ) {
		$noon = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		return wp_date( $format, $noon->getTimestamp() );
	}

	/**
	 * Build the view data for one slot.
	 *
	 * @param array $slot      Slot data.
	 * @param array $atts      Shortcode attributes.
	 * @param bool  $with_role Include the role prefix.
	 * @return array
	 */
	private static function slot_view( $slot, $atts, $with_role ) {
		$is_closed = ! empty( $slot['is_closed'] );
		$names     = $is_closed ? array() : Duty_Sched_Staff::get_display_names( $slot['staff_ids'], $with_role );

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
			'is_closed' => $is_closed,
			'note'      => (string) $slot['note'],
			'state'     => $state,
			'text'      => $text,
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
			),
			$atts,
			$tag
		);

		if ( '' !== $atts['with_title'] ) {
			$atts['with_role'] = $atts['with_title'];
		}

		$date      = Duty_Sched_Data::is_valid_date( $atts['date'] ) ? $atts['date'] : Duty_Sched_Data::today();
		$with_role = 'no' !== strtolower( (string) $atts['with_role'] );
		$day       = Duty_Sched_Data::get_day( $date );

		$rows      = array();
		$all_names = array();
		$closed    = 0;

		foreach ( Duty_Sched_Data::periods() as $period ) {
			$view = self::slot_view( Duty_Sched_Data::slot_or_empty( $day, $period ), $atts, $with_role );

			$view['period'] = $period;
			$view['label']  = Duty_Sched_Data::period_label( $period );
			$rows[]         = $view;

			foreach ( $view['names'] as $name ) {
				if ( ! in_array( $name, $all_names, true ) ) {
					$all_names[] = $name;
				}
			}

			if ( $view['is_closed'] ) {
				$closed++;
			}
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
			'date_label'  => self::format_date( $date, $atts['date_format'] ),
			'title'       => (string) $atts['title'],
			'show_date'   => 'no' !== strtolower( (string) $atts['show_date'] ),
			'rows'        => $rows,
			'all_names'   => $all_names,
			'all_closed'  => count( $rows ) > 0 && count( $rows ) === $closed,
			'extra_class' => sanitize_html_class( $atts['class'] ),
			'is_allday'   => Duty_Sched_Settings::is_allday(),
		);

		self::maybe_enqueue_style();

		/**
		 * Filter the data passed to the "today" templates.
		 *
		 * @param array $args View data.
		 */
		$args = apply_filters( 'dutysched_today_args', $args );

		return Duty_Sched_Template::render( $template, $args );
	}

	/**
	 * [duty_calendar]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render_calendar( $atts ) {
		$atts = shortcode_atts(
			array(
				'month'       => '',
				'nav'         => 'yes',
				'show_note'   => 'yes',
				'empty_text'  => '',
				'closed_text' => Duty_Sched_Settings::get( 'closed_text' ),
				'separator'   => Duty_Sched_Settings::get( 'separator' ),
				'with_role'   => 'yes',
				'caption'     => '',
				'class'       => '',
			),
			$atts,
			'duty_calendar'
		);

		$with_role = 'no' !== strtolower( (string) $atts['with_role'] );
		$nav       = 'no' !== strtolower( (string) $atts['nav'] );

		// A fixed month attribute wins; otherwise follow the navigation parameter.
		$ym = '';
		if ( preg_match( '/^\d{4}-\d{2}$/', (string) $atts['month'] ) ) {
			$ym  = $atts['month'];
			$nav = false;
		} elseif ( $nav && isset( $_GET[ self::NAV_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$candidate = sanitize_text_field( wp_unslash( $_GET[ self::NAV_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( preg_match( '/^\d{4}-\d{2}$/', $candidate ) ) {
				$ym = $candidate;
			}
		}

		if ( '' === $ym ) {
			$ym = substr( Duty_Sched_Data::today(), 0, 7 );
		}

		list( $year, $month ) = array_map( 'intval', explode( '-', $ym ) );
		if ( $year < 2000 || $year > 2100 || $month < 1 || $month > 12 ) {
			$ym                   = substr( Duty_Sched_Data::today(), 0, 7 );
			list( $year, $month ) = array_map( 'intval', explode( '-', $ym ) );
		}

		$first    = Duty_Sched_Data::month_start( $year, $month );
		$days     = (int) $first->format( 't' );
		$schedule = Duty_Sched_Data::get_month( $year, $month );
		$today    = Duty_Sched_Data::today();
		$periods  = Duty_Sched_Data::periods();

		$start_of_week = (int) get_option( 'start_of_week', 0 );
		$week_order    = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$week_order[] = ( $start_of_week + $i ) % 7;
		}

		// Weekday headings, localised.
		$weekdays  = array();
		$reference = new DateTimeImmutable( '2024-01-07 12:00:00', new DateTimeZone( 'UTC' ) ); // A Sunday.
		foreach ( $week_order as $dow ) {
			$weekdays[ $dow ] = wp_date( 'D', $reference->modify( '+' . $dow . ' day' )->getTimestamp(), new DateTimeZone( 'UTC' ) );
		}

		// Build the grid.
		$cells  = array();
		$offset = ( (int) $first->format( 'w' ) - $start_of_week + 7 ) % 7;

		for ( $i = 0; $i < $offset; $i++ ) {
			$cells[] = null;
		}

		for ( $day = 1; $day <= $days; $day++ ) {
			$date  = sprintf( '%04d-%02d-%02d', $year, $month, $day );
			$slots = array();

			foreach ( $periods as $period ) {
				$slot            = isset( $schedule[ $date ][ $period ] ) ? $schedule[ $date ][ $period ] : Duty_Sched_Data::empty_slot();
				$view            = self::slot_view( $slot, $atts, $with_role );
				$view['period']  = $period;
				$view['label']   = Duty_Sched_Data::period_label( $period );
				$slots[]         = $view;
			}

			$cells[] = array(
				'date'     => $date,
				'day'      => $day,
				'dow'      => (int) Duty_Sched_Data::date_obj( $date )->format( 'w' ),
				'is_today' => $date === $today,
				'slots'    => $slots,
			);
		}

		while ( 0 !== count( $cells ) % 7 ) {
			$cells[] = null;
		}

		$weeks = array_chunk( $cells, 7 );

		$args = array(
			'atts'        => $atts,
			'year'        => $year,
			'month'       => $month,
			'ym'          => sprintf( '%04d-%02d', $year, $month ),
			'month_label' => self::format_date( sprintf( '%04d-%02d-01', $year, $month ), __( 'F Y', 'duty-schedule-board' ) ),
			'weeks'       => $weeks,
			'week_order'  => $week_order,
			'weekdays'    => $weekdays,
			'periods'     => $periods,
			'show_note'   => 'no' !== strtolower( (string) $atts['show_note'] ),
			'caption'     => (string) $atts['caption'],
			'extra_class' => sanitize_html_class( $atts['class'] ),
			'nav'         => $nav,
			'prev_url'    => $nav ? self::nav_url( $first->modify( '-1 month' )->format( 'Y-m' ) ) : '',
			'next_url'    => $nav ? self::nav_url( $first->modify( '+1 month' )->format( 'Y-m' ) ) : '',
			'prev_label'  => self::format_date( $first->modify( '-1 month' )->format( 'Y-m-d' ), __( 'F Y', 'duty-schedule-board' ) ),
			'next_label'  => self::format_date( $first->modify( '+1 month' )->format( 'Y-m-d' ), __( 'F Y', 'duty-schedule-board' ) ),
			'is_allday'   => Duty_Sched_Settings::is_allday(),
		);

		self::maybe_enqueue_style();

		/**
		 * Filter the data passed to the calendar template.
		 *
		 * @param array $args View data.
		 */
		$args = apply_filters( 'dutysched_calendar_args', $args );

		return Duty_Sched_Template::render( 'calendar-month', $args );
	}

	/**
	 * URL for the month navigation links.
	 *
	 * @param string $ym Y-m.
	 * @return string
	 */
	private static function nav_url( $ym ) {
		$base = get_permalink();

		if ( ! $base ) {
			$base = home_url( add_query_arg( array() ) );
		}

		// Escaped in the template, not here, to avoid double-encoding the query string.
		return add_query_arg( self::NAV_ARG, $ym, $base ) . '#dutysched-calendar';
	}
}
