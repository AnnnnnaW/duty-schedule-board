<?php
/**
 * Admin screen: the month view.
 *
 * The month is shown read-only; clicking a day opens a dialog that edits and
 * saves that one day. Most days come from the repeating entries, so this
 * screen is mainly for exceptions.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Calendar {

	/**
	 * Months the editor can show: from $back months ago to $ahead months on.
	 * Last month is kept for "Copy last month"; a year ahead leaves room for
	 * New Year closures or conferences decided early.
	 *
	 * @return array array( back, ahead )
	 */
	private static function month_range() {
		/**
		 * Filter how far back and ahead the admin month view can go.
		 *
		 * @param int[] $range array( months back, months ahead ).
		 */
		$range = apply_filters( 'dutysched_admin_month_range', array( 1, 12 ) );

		return array( max( 0, (int) $range[0] ), max( 0, (int) $range[1] ) );
	}

	/**
	 * Year and month being shown.
	 *
	 * @return array array( year, month )
	 */
	private static function current_ym() {
		$ym = isset( $_GET['ym'] ) ? sanitize_text_field( wp_unslash( $_GET['ym'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		list( $back, $ahead ) = self::month_range();

		$min = Duty_Sched_Data::month_from_now( -$back )->format( 'Y-m' );
		$max = Duty_Sched_Data::month_from_now( $ahead )->format( 'Y-m' );

		if ( ! Duty_Sched_Data::is_valid_month( $ym ) ) {
			$ym = Duty_Sched_Data::this_month();
		}
		$ym = max( $min, min( $max, $ym ) );

		return array( (int) substr( $ym, 0, 4 ), (int) substr( $ym, 5, 2 ) );
	}

	/**
	 * Save one day / copy last month / clear, then redirect.
	 */
	public static function handle_post() {
		// The print view is a page of its own, without the admin around it.
		if ( isset( $_GET['dutysched_print'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
			Duty_Sched_Admin::require_capability();
			self::render_print();
			exit;
		}

		if ( ! isset( $_POST['dutysched_action'] ) ) {
			return;
		}

		Duty_Sched_Admin::require_capability();
		check_admin_referer( 'dutysched_save_calendar' );

		$ym = isset( $_POST['dutysched_ym'] ) ? sanitize_text_field( wp_unslash( $_POST['dutysched_ym'] ) ) : '';
		if ( ! Duty_Sched_Data::is_valid_month( $ym ) ) {
			wp_die( esc_html__( 'Invalid month.', 'duty-schedule-board' ) );
		}

		$year   = (int) substr( $ym, 0, 4 );
		$month  = (int) substr( $ym, 5, 2 );
		$cal_id = Duty_Sched_Admin::posted_calendar_id();
		$action = sanitize_key( wp_unslash( $_POST['dutysched_action'] ) );
		$args   = array(
			'cal' => $cal_id,
			'ym'  => $ym,
		);

		if ( 'publish' === $action || 'unpublish' === $action ) {
			Duty_Sched_Calendars::set_published( $cal_id, $args['ym'], 'publish' === $action );
			$args['dutysched_msg'] = 'publish' === $action ? 'published' : 'unpublished';
		} elseif ( 'copy_prev' === $action ) {
			Duty_Sched_Data::copy_from_previous_month( $year, $month, $cal_id );
			$args['dutysched_msg'] = 'copied';
		} elseif ( 'save_note' === $action ) {
			$note = isset( $_POST['dutysched_note'] ) && is_string( $_POST['dutysched_note'] ) ? wp_unslash( $_POST['dutysched_note'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by set_note().
			Duty_Sched_Days::set_note( $cal_id, $args['ym'], $note );
			$args['dutysched_msg'] = 'note_saved';
		} elseif ( 'clear' === $action ) {
			$args['dutysched_msg'] = Duty_Sched_Rules::has_rules( $cal_id ) ? 'reset' : 'cleared';
			Duty_Sched_Data::clear_month( $year, $month, $cal_id );
		} else {
			$date = self::save_day( $year, $month, $cal_id );
			if ( $date ) {
				$args['dutysched_msg'] = 'day_saved';
				$args['day']           = $date;
			}
		}

		Duty_Sched_Admin::redirect( Duty_Sched_Admin::MENU_SLUG, $args );
	}

	/**
	 * Persist the day submitted from the dialog.
	 *
	 * @param int $year   Year.
	 * @param int $month  Month.
	 * @param int $cal_id Calendar ID.
	 * @return string Saved date, or '' when nothing valid was posted.
	 */
	private static function save_day( $year, $month, $cal_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		$date = isset( $_POST['dutysched_date'] ) ? sanitize_text_field( wp_unslash( $_POST['dutysched_date'] ) ) : '';
		$raw  = isset( $_POST['slot'] ) && is_array( $_POST['slot'] ) ? wp_unslash( $_POST['slot'] ) : array();
		// phpcs:enable

		if ( 0 !== strpos( $date, sprintf( '%04d-%02d-', $year, $month ) ) || ! Duty_Sched_Data::is_valid_date( $date ) ) {
			return '';
		}

		foreach ( Duty_Sched_Data::periods() as $period ) {
			$slot = isset( $raw[ $period ] ) && is_array( $raw[ $period ] ) ? $raw[ $period ] : array();

			if ( ! empty( $slot['revert'] ) ) {
				Duty_Sched_Data::revert_slot( $date, $period, $cal_id );
				continue;
			}

			$is_closed = ! empty( $slot['closed'] ) ? 1 : 0;
			$staff_ids = isset( $slot['staff'] ) && is_array( $slot['staff'] ) ? array_map( 'absint', $slot['staff'] ) : array();
			$staff_ids = $is_closed ? array() : Duty_Sched_Staff::filter_existing( $staff_ids );
			$note      = isset( $slot['note'] ) ? sanitize_text_field( $slot['note'] ) : '';

			Duty_Sched_Data::save_slot( $date, $period, $staff_ids, $is_closed, $note, $cal_id );
		}

		// The cell's colour: its weekday's (nothing stored), none, or its own.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		$mode  = isset( $_POST['day_color_mode'] ) ? sanitize_key( wp_unslash( $_POST['day_color_mode'] ) ) : 'week';
		$color = isset( $_POST['day_color'] ) ? sanitize_text_field( wp_unslash( $_POST['day_color'] ) ) : '';
		// phpcs:enable
		if ( 'none' === $mode ) {
			Duty_Sched_Days::set_color( $cal_id, $date, Duty_Sched_Days::NO_COLOR );
		} elseif ( 'own' === $mode && sanitize_hex_color( $color ) ) {
			Duty_Sched_Days::set_color( $cal_id, $date, $color );
		} else {
			Duty_Sched_Days::set_color( $cal_id, $date, '' );
		}

		return $date;
	}

	/**
	 * The month view.
	 */
	public static function render() {
		if ( ! current_user_can( Duty_Sched_Admin::capability() ) ) {
			return;
		}

		list( $year, $month ) = self::current_ym();

		$cal_id    = Duty_Sched_Admin::current_calendar_id();
		$calendar  = Duty_Sched_Calendars::get( $cal_id );
		$has_rules = Duty_Sched_Rules::has_rules( $cal_id );
		$ym        = sprintf( '%04d-%02d', $year, $month );
		$first     = Duty_Sched_Data::month_start( $year, $month );
		$days      = (int) $first->format( 't' );
		$staff     = Duty_Sched_Staff::get_for_calendar( $cal_id );
		$detail    = Duty_Sched_Data::get_range_detail( $cal_id, $first->format( 'Y-m-d' ), $first->format( 'Y-m-t' ) );
		$today     = Duty_Sched_Data::today();
		$periods   = Duty_Sched_Data::periods();
		$weekdays  = Duty_Sched_Data::weekday_names();
		$msg       = Duty_Sched_Admin::message();
		$saved_day = isset( $_GET['day'] ) ? sanitize_text_field( wp_unslash( $_GET['day'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$start_of_week = (int) get_option( 'start_of_week', 0 );
		$prev_ym       = $first->modify( '-1 month' )->format( 'Y-m' );
		$next_ym       = $first->modify( '+1 month' )->format( 'Y-m' );

		list( $back, $ahead ) = self::month_range();
		$min_ym               = Duty_Sched_Data::month_from_now( -$back )->format( 'Y-m' );
		$max_ym               = Duty_Sched_Data::month_from_now( $ahead )->format( 'Y-m' );
		$rules_url     = Duty_Sched_Admin::url( Duty_Sched_Admin::RULES_SLUG, array( 'cal' => $cal_id ) );
		$day_format    = __( 'F j (D)', 'duty-schedule-board' );

		// Data the dialog reads when a day is opened.
		$week     = Duty_Sched_Calendars::week( $cal_id );
		$day_data = array();
		for ( $day = 1; $day <= $days; $day++ ) {
			$date  = sprintf( '%s-%02d', $ym, $day );
			$slots = array();
			foreach ( $periods as $period ) {
				$info             = isset( $detail[ $date ][ $period ] ) ? $detail[ $date ][ $period ] : null;
				$slot             = $info ? $info['slot'] : Duty_Sched_Data::empty_slot();
				$slots[ $period ] = array(
					'staff'    => array_values( Duty_Sched_Staff::filter_existing( $slot['staff_ids'] ) ),
					'closed'   => (int) $slot['is_closed'],
					'note'     => (string) $slot['note'],
					'source'   => $info ? $info['source'] : '',
					'override' => $info && 'entry' === $info['source'] && null !== $info['base'],
					'base'     => ( $info && null !== $info['base'] ) ? Duty_Sched_Admin::slot_summary( $info['base'] ) : '',
				);
			}
			$day_data[ $date ] = array(
				'label'     => Duty_Sched_Data::format_date( $date, $day_format ),
				'slots'     => $slots,
				'color'      => Duty_Sched_Days::color( $cal_id, $date ),
				'own_color'  => Duty_Sched_Days::own_color( $cal_id, $date ),
				'week_color' => $week[ (int) Duty_Sched_Data::date_obj( $date )->format( 'w' ) ]['color'],
			);
		}

		// Names for every published person: a day may hold someone not offered on this calendar.
		$names = array();
		$colors = array();
		foreach ( Duty_Sched_Staff::get_all() as $post ) {
			$names[ (int) $post->ID ] = Duty_Sched_Staff::get_display_name( $post->ID );
			$group                    = Duty_Sched_Staff::color_group( $post->ID );
			$colors[ (int) $post->ID ] = $group ? $group['color'] : '';
		}
		?>
		<div class="wrap dsb-wrap dsb-month">
			<?php Duty_Sched_Admin::render_title( __( 'Duty Schedule', 'duty-schedule-board' ), $calendar ); ?>
			<?php Duty_Sched_Admin::render_calendar_tabs( Duty_Sched_Admin::MENU_SLUG, $cal_id, array( 'ym' => $ym ) ); ?>

			<?php
			if ( 'day_saved' === $msg && Duty_Sched_Data::is_valid_date( $saved_day ) ) {
				/* translators: %s: date. */
				Duty_Sched_Admin::notice( sprintf( __( '%s was saved.', 'duty-schedule-board' ), Duty_Sched_Data::format_date( $saved_day, $day_format ) ) );
			} elseif ( 'copied' === $msg ) {
				Duty_Sched_Admin::notice( __( 'Last month was copied onto this month.', 'duty-schedule-board' ) );
			} elseif ( 'cleared' === $msg ) {
				Duty_Sched_Admin::notice( __( 'Every entry in this month was deleted.', 'duty-schedule-board' ) );
			} elseif ( 'reset' === $msg ) {
				Duty_Sched_Admin::notice( __( 'The one-day changes in this month were undone. The month now follows the repeating entries.', 'duty-schedule-board' ) );
			} elseif ( 'published' === $msg ) {
				Duty_Sched_Admin::notice( __( 'This month is now shown on the site.', 'duty-schedule-board' ) );
			} elseif ( 'unpublished' === $msg ) {
				Duty_Sched_Admin::notice( __( 'This month is hidden from the site again.', 'duty-schedule-board' ) );
			} elseif ( 'note_saved' === $msg ) {
				Duty_Sched_Admin::notice( __( 'The note for this month was saved.', 'duty-schedule-board' ) );
			}

			// Viewing this month while next month is still hidden: a gentle reminder.
			$this_ym = Duty_Sched_Data::this_month();
			$next_m  = Duty_Sched_Data::month_from_now( 1 )->format( 'Y-m' );
			if ( $ym === $this_ym && Duty_Sched_Settings::requires_publish() && Duty_Sched_Calendars::is_published( $cal_id, $this_ym ) && ! Duty_Sched_Calendars::is_published( $cal_id, $next_m ) ) {
				$next_link = '<a href="' . esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::MENU_SLUG, array( 'cal' => $cal_id, 'ym' => $next_m ) ) ) . '">' . esc_html( Duty_Sched_Data::month_label( $next_m ) ) . '</a>';
				echo '<div class="notice notice-info dsb-publish-reminder"><p>';
				printf(
					/* translators: %s: link to next month. */
					esc_html__( '%s is not on the site yet. Open it, check it, then publish it.', 'duty-schedule-board' ),
					$next_link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url / esc_html.
				);
				echo '</p></div>';
			}
			?>

			<?php if ( empty( Duty_Sched_Staff::get_all() ) ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						printf(
							/* translators: 1: opening link tag, 2: closing link tag. */
							esc_html__( 'Nobody has been added yet. %1$sAdd your first entry%2$s to start filling in the calendar.', 'duty-schedule-board' ),
							'<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . Duty_Sched_Staff::POST_TYPE ) ) . '">',
							'</a>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="dsb-monthnav">
				<?php if ( $prev_ym >= $min_ym ) : ?>
					<a class="button" href="<?php echo esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::MENU_SLUG, array( 'cal' => $cal_id, 'ym' => $prev_ym ) ) ); ?>">&laquo; <?php echo esc_html( $prev_ym ); ?></a>
				<?php else : ?>
					<span class="button disabled" aria-disabled="true">&laquo; <?php echo esc_html( $prev_ym ); ?></span>
				<?php endif; ?>
				<span class="dsb-monthnav__current"><?php echo esc_html( Duty_Sched_Data::month_label( $ym ) ); ?></span>
				<?php if ( $next_ym <= $max_ym ) : ?>
					<a class="button" href="<?php echo esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::MENU_SLUG, array( 'cal' => $cal_id, 'ym' => $next_ym ) ) ); ?>"><?php echo esc_html( $next_ym ); ?> &raquo;</a>
				<?php else : ?>
					<span class="button disabled" aria-disabled="true"><?php echo esc_html( $next_ym ); ?> &raquo;</span>
				<?php endif; ?>

				<form method="get" class="dsb-jump">
					<input type="hidden" name="page" value="<?php echo esc_attr( Duty_Sched_Admin::MENU_SLUG ); ?>">
					<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
					<input type="month" name="ym" value="<?php echo esc_attr( $ym ); ?>" min="<?php echo esc_attr( $min_ym ); ?>" max="<?php echo esc_attr( $max_ym ); ?>" aria-label="<?php esc_attr_e( 'Month', 'duty-schedule-board' ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Go', 'duty-schedule-board' ); ?></button>
				</form>

				<a class="button dsb-print-link" target="_blank" rel="noopener"
					href="<?php echo esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::MENU_SLUG, array( 'cal' => $cal_id, 'ym' => $ym, 'dutysched_print' => 1 ) ) ); ?>">
					<span class="dashicons dashicons-printer" aria-hidden="true"></span>
					<?php esc_html_e( 'Print', 'duty-schedule-board' ); ?>
				</a>
			</div>

			<?php self::render_publish_bar( $cal_id, $ym ); ?>

			<?php if ( $has_rules ) : ?>
				<p class="dsb-legend">
					<span class="dsb-legend__item dsb-legend__item--rule"><?php esc_html_e( 'From a repeating entry', 'duty-schedule-board' ); ?></span>
					<span class="dsb-legend__item dsb-legend__item--override"><?php esc_html_e( 'Changed for that day only', 'duty-schedule-board' ); ?></span>
					<span class="dsb-legend__hint"><?php esc_html_e( 'Click a day to change it.', 'duty-schedule-board' ); ?></span>
					<a href="<?php echo esc_url( $rules_url ); ?>"><?php esc_html_e( 'Edit repeating entries', 'duty-schedule-board' ); ?></a>
				</p>
			<?php else : ?>
				<div class="dsb-hint dsb-hint--rules">
					<p>
						<?php
						printf(
							/* translators: 1: opening link tag, 2: closing link tag. */
							esc_html__( 'Same people every week? %1$sSet up a repeating entry%2$s once and every future month is filled in automatically — no copying month by month.', 'duty-schedule-board' ),
							'<a href="' . esc_url( $rules_url ) . '">',
							'</a>'
						);
						?>
						<?php esc_html_e( 'Click a day to change it.', 'duty-schedule-board' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<table class="dsb-month-grid">
				<thead>
					<tr>
						<?php foreach ( $weekdays as $dow => $label ) : ?>
							<th scope="col" class="<?php echo esc_attr( Duty_Sched_Admin::dow_class( $dow ) ); ?>"><?php echo esc_html( $label ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<tr>
					<?php
					$offset = ( (int) $first->format( 'w' ) - $start_of_week + 7 ) % 7;
					for ( $i = 0; $i < $offset; $i++ ) {
						echo '<td class="dsb-month-grid__blank"></td>';
					}

					$col = $offset;

					for ( $day = 1; $day <= $days; $day++ ) {
						$date = sprintf( '%s-%02d', $ym, $day );
						$dow  = (int) Duty_Sched_Data::date_obj( $date )->format( 'w' );

						$classes = array( 'dsb-month-grid__day', Duty_Sched_Admin::dow_class( $dow ) );
						if ( $date === $today ) {
							$classes[] = 'is-today';
						}
						if ( $date < $today ) {
							$classes[] = 'is-past';
						}
						if ( $date === $saved_day ) {
							$classes[] = 'is-just-saved';
						}

						$day_slots  = $day_data[ $date ]['slots'];
						$closed_day = count( array_filter( wp_list_pluck( $day_slots, 'closed' ) ) ) === count( $day_slots );
						if ( $closed_day ) {
							$classes[] = 'is-closed-day';
						}
						$cell_style = '';
						if ( '' !== $day_data[ $date ]['color'] ) {
							$classes[]  = 'has-cell-color';
							$classes[]  = Duty_Sched_Template::is_dark( $day_data[ $date ]['color'] ) ? 'is-dark-cell' : '';
							$cell_style = ' style="--dsb-cell-color:' . esc_attr( $day_data[ $date ]['color'] ) . '"';
						}
						?>
						<td class="<?php echo esc_attr( trim( implode( ' ', array_filter( $classes ) ) ) ); ?>"<?php echo $cell_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
							<button type="button" class="dsb-day" data-date="<?php echo esc_attr( $date ); ?>"
								aria-label="<?php echo esc_attr( sprintf( /* translators: %s: date. */ __( 'Edit %s', 'duty-schedule-board' ), $day_data[ $date ]['label'] ) ); ?>">
								<span class="dsb-day__head">
									<span class="dsb-day__num"><?php echo esc_html( $day ); ?></span>
									<span class="dsb-day__dow"><?php echo esc_html( $weekdays[ $dow ] ); ?></span>
									<?php if ( $date === $today ) : ?>
										<span class="dsb-day__badge"><?php esc_html_e( 'Today', 'duty-schedule-board' ); ?></span>
									<?php endif; ?>
								</span>
								<?php if ( $closed_day ) : ?>
									<?php
									// One "closed" for the whole day; the colour line still tells rule from one-day change.
									$sources = wp_list_pluck( $day_slots, 'override' );
									$origin  = in_array( true, $sources, true ) ? ' is-override' : ( 'rule' === reset( $day_slots )['source'] ? ' is-rule' : '' );
									$notes   = array_unique( array_filter( wp_list_pluck( $day_slots, 'note' ) ) );
									?>
									<span class="dsb-day__slot dsb-day__slot--closed-day<?php echo esc_attr( $origin ); ?>">
										<span class="dsb-day__closed"><?php echo esc_html( Duty_Sched_Settings::get( 'closed_text' ) ); ?></span>
										<?php if ( $notes ) : ?>
											<span class="dsb-day__note"><?php echo esc_html( implode( ' / ', $notes ) ); ?></span>
										<?php endif; ?>
									</span>
								<?php endif; ?>
								<?php foreach ( ( $closed_day ? array() : $periods ) as $period ) : ?>
									<?php
									$s     = $day_data[ $date ]['slots'][ $period ];
									$state = 'is-empty';
									if ( $s['closed'] ) {
										$state = 'is-closed';
									} elseif ( $s['staff'] ) {
										$state = 'has-staff';
									}
									if ( $s['override'] ) {
										$state .= ' is-override';
									} elseif ( 'rule' === $s['source'] ) {
										$state .= ' is-rule';
									}
									$people = array();
									if ( ! $s['closed'] ) {
										foreach ( $s['staff'] as $sid ) {
											if ( isset( $names[ $sid ] ) ) {
												$people[] = array(
													'name'  => Duty_Sched_Staff::get_display_name( $sid, false ),
													'color' => $colors[ $sid ],
												);
											}
										}
									}
									?>
									<span class="dsb-day__slot <?php echo esc_attr( $state ); ?>">
										<?php if ( count( $periods ) > 1 ) : ?>
											<span class="dsb-day__period"><?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?></span>
										<?php endif; ?>
										<span class="dsb-day__names">
											<?php
											if ( $s['closed'] ) {
												echo esc_html( Duty_Sched_Settings::get( 'closed_text' ) );
											} elseif ( empty( $people ) ) {
												echo '—';
											} else {
												foreach ( $people as $person ) {
													echo Duty_Sched_Template::person_html( $person, 'dsb-day__person' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
												}
											}
											?>
										</span>
										<?php if ( '' !== $s['note'] ) : ?>
											<span class="dsb-day__note"><?php echo esc_html( $s['note'] ); ?></span>
										<?php endif; ?>
									</span>
								<?php endforeach; ?>
							</button>
						</td>
						<?php
						$col++;
						if ( 0 === $col % 7 && $day < $days ) {
							echo '</tr><tr>';
						}
					}

					while ( 0 !== $col % 7 ) {
						echo '<td class="dsb-month-grid__blank"></td>';
						$col++;
					}
					?>
					</tr>
				</tbody>
			</table>

			<form method="post" class="dsb-month-tools">
				<?php wp_nonce_field( 'dutysched_save_calendar' ); ?>
				<input type="hidden" name="dutysched_ym" value="<?php echo esc_attr( $ym ); ?>">
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
				<button type="submit" name="dutysched_action" value="copy_prev" class="button" id="dsb-copy-prev">
					<?php esc_html_e( 'Copy last month', 'duty-schedule-board' ); ?>
				</button>
				<button type="submit" name="dutysched_action" value="clear" class="button dsb-danger" id="dsb-clear"
					data-mode="<?php echo $has_rules ? 'reset' : 'clear'; ?>">
					<?php
					if ( $has_rules ) {
						esc_html_e( 'Undo this month\'s one-day changes', 'duty-schedule-board' );
					} else {
						esc_html_e( 'Clear this month', 'duty-schedule-board' );
					}
					?>
				</button>
			</form>

			<form method="post" class="dsb-month-note">
				<?php wp_nonce_field( 'dutysched_save_calendar' ); ?>
				<input type="hidden" name="dutysched_ym" value="<?php echo esc_attr( $ym ); ?>">
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
				<label for="dsb-month-note" class="dsb-month-note__label">
					<?php
					/* translators: %s: month, e.g. "December 2026". */
					echo esc_html( sprintf( __( 'Note under %s', 'duty-schedule-board' ), Duty_Sched_Data::month_label( $ym ) ) );
					?>
				</label>
				<textarea id="dsb-month-note" name="dutysched_note" rows="3" class="large-text" maxlength="<?php echo esc_attr( Duty_Sched_Days::NOTE_MAX ); ?>"
					placeholder="<?php esc_attr_e( 'e.g. We are closed from 27 December to 3 January.', 'duty-schedule-board' ); ?>"><?php echo esc_textarea( Duty_Sched_Days::note( $cal_id, $ym ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Shown under this month\'s calendar on the site (and when printed). Only this month: next month starts empty.', 'duty-schedule-board' ); ?></p>
				<button type="submit" name="dutysched_action" value="save_note" class="button"><?php esc_html_e( 'Save note', 'duty-schedule-board' ); ?></button>
			</form>

			<div class="dsb-hint">
				<p>
					<?php
					$cal_attr = ( (int) $cal_id === Duty_Sched_Calendars::default_id() ) ? '' : ' calendar="' . $calendar['slug'] . '"';
					printf(
						/* translators: 1: [duty_today] shortcode, 2: [duty_calendar] shortcode. */
						esc_html__( 'Paste %1$s into a page to show today, or %2$s to show the whole month.', 'duty-schedule-board' ),
						'<code>' . esc_html( '[duty_today' . $cal_attr . ']' ) . '</code>',
						'<code>' . esc_html( '[duty_calendar' . $cal_attr . ']' ) . '</code>'
					);
					?>
				</p>
			</div>

			<?php self::render_dialog( $ym, $cal_id, $periods, $staff ); ?>

			<script type="application/json" id="dsb-month-data"><?php echo wp_json_encode( array( 'days' => $day_data, 'names' => $names, 'colors' => $colors ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		</div>
		<?php
	}

	/**
	 * Whether this month shows on the site, with a button to change it.
	 * For the current month and later ones, and only when publishing is on.
	 *
	 * @param int    $cal_id Calendar ID.
	 * @param string $ym     Y-m being shown.
	 */
	private static function render_publish_bar( $cal_id, $ym ) {
		$this_ym = Duty_Sched_Data::this_month();
		if ( ! Duty_Sched_Settings::requires_publish() || $ym < $this_ym ) {
			return;
		}

		$published  = Duty_Sched_Calendars::is_published( $cal_id, $ym );
		$is_current = ( $ym === $this_ym );
		$label      = Duty_Sched_Data::month_label( $ym );
		$classes    = 'dsb-publish ' . ( $published ? 'is-published' : 'is-hidden' ) . ( $is_current && ! $published ? ' is-urgent' : '' );
		?>
		<form method="post" class="<?php echo esc_attr( $classes ); ?>">
			<?php wp_nonce_field( 'dutysched_save_calendar' ); ?>
			<input type="hidden" name="dutysched_ym" value="<?php echo esc_attr( $ym ); ?>">
			<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">

			<span class="dsb-publish__state">
				<?php
				if ( $published ) {
					/* translators: %s: month, e.g. "November 2026". */
					echo esc_html( sprintf( __( '%s is shown on the site.', 'duty-schedule-board' ), $label ) );
				} elseif ( $is_current ) {
					/* translators: %s: month, e.g. "November 2026". */
					echo esc_html( sprintf( __( '%s is not published: the site shows "being prepared" instead of the schedule.', 'duty-schedule-board' ), $label ) );
				} else {
					/* translators: %s: month, e.g. "November 2026". */
					echo esc_html( sprintf( __( '%s is not on the site yet (visitors see this month only).', 'duty-schedule-board' ), $label ) );
				}
				?>
			</span>

			<?php if ( $published ) : ?>
				<button type="submit" name="dutysched_action" value="unpublish" class="button"
					data-dsb-confirm="<?php esc_attr_e( 'Hide this month from the site again?', 'duty-schedule-board' ); ?>">
					<?php esc_html_e( 'Hide from the site', 'duty-schedule-board' ); ?>
				</button>
			<?php else : ?>
				<button type="submit" name="dutysched_action" value="publish" class="button button-primary"
					data-dsb-confirm="<?php esc_attr_e( 'Show this month on the site? Check that every day is right first.', 'duty-schedule-board' ); ?>">
					<?php esc_html_e( 'Publish this month on the site', 'duty-schedule-board' ); ?>
				</button>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * The "edit one day" dialog. Filled in by admin.js from #dsb-month-data.
	 *
	 * @param string    $ym      Y-m.
	 * @param int       $cal_id  Calendar ID.
	 * @param string[]  $periods Periods.
	 * @param WP_Post[] $staff   People offered on this calendar.
	 */
	private static function render_dialog( $ym, $cal_id, $periods, $staff ) {
		$closed_label = Duty_Sched_Settings::get( 'closed_text' );
		?>
		<dialog class="dsb-dialog" id="dsb-day-dialog" aria-labelledby="dsb-dialog-title"
			data-base-template="<?php /* translators: %s: what the repeating entries put on this slot. */ echo esc_attr( __( 'Repeating: %s', 'duty-schedule-board' ) ); ?>">
			<form method="post" class="dsb-dialog__form">
				<?php wp_nonce_field( 'dutysched_save_calendar' ); ?>
				<input type="hidden" name="dutysched_ym" value="<?php echo esc_attr( $ym ); ?>">
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
				<input type="hidden" name="dutysched_date" value="">

				<div class="dsb-dialog__head">
					<h2 id="dsb-dialog-title" class="dsb-dialog__title"></h2>
					<button type="button" class="dsb-dialog__close" data-dsb-close aria-label="<?php esc_attr_e( 'Close', 'duty-schedule-board' ); ?>">&times;</button>
				</div>

				<?php foreach ( $periods as $period ) : ?>
					<?php $base = 'slot[' . $period . ']'; ?>
					<fieldset class="dsb-edit-slot" data-period="<?php echo esc_attr( $period ); ?>">
						<?php if ( count( $periods ) > 1 ) : ?>
							<legend class="dsb-edit-slot__label"><?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?></legend>
						<?php endif; ?>

						<div class="dsb-edit-slot__staff" data-field-name="<?php echo esc_attr( $base . '[staff][]' ); ?>"></div>

						<div class="dsb-edit-slot__row">
							<select class="dsb-edit-slot__add" aria-label="<?php esc_attr_e( 'Add to this slot', 'duty-schedule-board' ); ?>">
								<option value="">+ <?php esc_html_e( 'Add', 'duty-schedule-board' ); ?></option>
								<?php foreach ( $staff as $person ) : ?>
									<option value="<?php echo esc_attr( $person->ID ); ?>"><?php echo esc_html( Duty_Sched_Staff::get_display_name( $person->ID ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<label class="dsb-edit-slot__closed">
								<input type="checkbox" name="<?php echo esc_attr( $base . '[closed]' ); ?>" value="1">
								<?php echo esc_html( $closed_label ); ?>
							</label>
						</div>

						<input type="text" class="dsb-edit-slot__note widefat" name="<?php echo esc_attr( $base . '[note]' ); ?>"
							placeholder="<?php esc_attr_e( 'Note (optional)', 'duty-schedule-board' ); ?>" maxlength="100">

						<div class="dsb-edit-slot__base" hidden>
							<span class="dsb-edit-slot__base-text"></span>
							<label class="dsb-edit-slot__revert">
								<input type="checkbox" name="<?php echo esc_attr( $base . '[revert]' ); ?>" value="1">
								<?php esc_html_e( 'Go back to repeating', 'duty-schedule-board' ); ?>
							</label>
						</div>
					</fieldset>
				<?php endforeach; ?>

				<fieldset class="dsb-edit-color">
					<legend class="dsb-edit-slot__label"><?php esc_html_e( 'Cell colour', 'duty-schedule-board' ); ?></legend>
					<select name="day_color_mode" class="dsb-edit-color__mode" aria-label="<?php esc_attr_e( 'Cell colour', 'duty-schedule-board' ); ?>">
						<option value="week"><?php esc_html_e( 'As the weekday', 'duty-schedule-board' ); ?></option>
						<option value="none"><?php esc_html_e( 'No colour', 'duty-schedule-board' ); ?></option>
						<option value="own"><?php esc_html_e( 'This colour:', 'duty-schedule-board' ); ?></option>
					</select>
					<input type="color" name="day_color" class="dsb-edit-color__value" value="#f6d5d5" aria-label="<?php esc_attr_e( 'Colour of this day', 'duty-schedule-board' ); ?>">
					<span class="dsb-edit-color__week" aria-hidden="true"></span>
				</fieldset>

				<p class="dsb-dialog__help description"><?php esc_html_e( 'Changes here apply to this day only. To change every week, edit the repeating entries (people) or the Weekdays screen (hours, colours).', 'duty-schedule-board' ); ?></p>

				<div class="dsb-dialog__actions">
					<button type="button" class="button" data-dsb-close><?php esc_html_e( 'Cancel', 'duty-schedule-board' ); ?></button>
					<button type="submit" name="dutysched_action" value="save_day" class="button button-primary"><?php esc_html_e( 'Save this day', 'duty-schedule-board' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	/**
	 * A page with just the month as the site shows it, sized for A4 landscape.
	 */
	private static function render_print() {
		list( $year, $month ) = self::current_ym();

		$cal_id   = Duty_Sched_Admin::current_calendar_id();
		$calendar = Duty_Sched_Calendars::get( $cal_id );
		$ym       = sprintf( '%04d-%02d', $year, $month );

		// The calendar as on the site, without the parts for visitors or the today mark.
		$html = Duty_Sched_Shortcodes::render_calendar_for_print(
			array(
				'calendar'      => (string) $cal_id,
				'month'         => $ym,
				'font_switcher' => 'no',
				'font_size'     => 'm',
				'class'         => 'dsb-print',
			)
		);
		$title = $calendar['name'] . ' ' . Duty_Sched_Data::month_label( $ym );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<title><?php echo esc_html( $title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( DUTYSCHED_PLUGIN_URL . 'assets/css/front.css?ver=' . DUTYSCHED_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( DUTYSCHED_PLUGIN_URL . 'assets/css/print.css?ver=' . DUTYSCHED_VERSION ); ?>">
</head>
<body class="dsb-print-page">
	<div class="dsb-print-toolbar">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'duty-schedule-board' ); ?></button>
		<span><?php esc_html_e( 'A4 landscape. In the print dialog, turn on "Background graphics" if the colours are missing. Choose "Save as PDF" to get a PDF.', 'duty-schedule-board' ); ?></span>
	</div>
	<div class="dsb-print-sheet">
		<h1 class="dsb-print-title"><?php echo esc_html( $title ); ?></h1>
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by our templates, escaped there. ?>
	</div>
	<div class="dsb-print-probe" aria-hidden="true"></div>
	<script>
	/* Keep the month on one sheet: when it is taller than the page, shrink it to fit. */
	( function () {
		var sheet = document.querySelector( '.dsb-print-sheet' );
		var probe = document.querySelector( '.dsb-print-probe' );
		function fit() {
			sheet.style.zoom = '';
			var room = probe.offsetHeight;
			var need = sheet.offsetHeight;
			if ( need > room ) {
				sheet.style.zoom = ( Math.floor( room / need * 1000 ) / 1000 ).toString();
			}
		}
		fit();
		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( fit );
		}
		window.addEventListener( 'beforeprint', fit );
	}() );
	</script>
</body>
</html>
		<?php
	}
}
