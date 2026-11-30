<?php
/**
 * Admin screen: repeating entries.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Rules {

	/** Validation errors of the form after a failed save. */
	private static $rule_errors = null;

	/** Submitted values, to fill the form again after an error. */
	private static $rule_input = null;

	/**
	 * Labels for the weeks of a month.
	 *
	 * @return array
	 */
	private static function month_week_labels() {
		return array(
			'1' => __( '1st', 'duty-schedule-board' ),
			'2' => __( '2nd', 'duty-schedule-board' ),
			'3' => __( '3rd', 'duty-schedule-board' ),
			'4' => __( '4th', 'duty-schedule-board' ),
			'5' => __( '5th', 'duty-schedule-board' ),
			'L' => __( 'Last', 'duty-schedule-board' ),
		);
	}

	/**
	 * Choices of the "Repeat" select.
	 *
	 * @return array
	 */
	private static function repeat_choices() {
		return array(
			'weekly-1' => __( 'Every week', 'duty-schedule-board' ),
			'weekly-2' => __( 'Every other week', 'duty-schedule-board' ),
			'weekly-3' => __( 'Every 3 weeks', 'duty-schedule-board' ),
			'weekly-4' => __( 'Every 4 weeks', 'duty-schedule-board' ),
			'monthly'  => __( 'Monthly, on chosen weeks (e.g. 1st and 3rd)', 'duty-schedule-board' ),
		);
	}

	/**
	 * How a rule repeats, in words.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	private static function describe_repeat( $rule ) {
		if ( Duty_Sched_Rules::FREQ_MONTHLY === $rule['freq'] ) {
			$labels = self::month_week_labels();
			$weeks  = array();
			foreach ( $rule['month_weeks'] as $w ) {
				if ( isset( $labels[ $w ] ) ) {
					$weeks[] = $labels[ $w ];
				}
			}
			/* translators: %s: list of weeks, e.g. "1st, 3rd". */
			return sprintf( __( 'Monthly: %s', 'duty-schedule-board' ), implode( _x( ', ', 'list of weeks', 'duty-schedule-board' ), $weeks ) );
		}

		$choices = self::repeat_choices();
		$key     = 'weekly-' . (int) $rule['interval_weeks'];

		return isset( $choices[ $key ] ) ? $choices[ $key ] : $choices['weekly-1'];
	}

	/**
	 * Form values for a rule (or the defaults for a new one).
	 *
	 * @param array|null $rule Rule.
	 * @return array
	 */
	private static function rule_form_values( $rule ) {
		if ( ! $rule ) {
			return array(
				'weekdays'    => array(),
				'periods'     => Duty_Sched_Data::periods(),
				'repeat'      => 'weekly-1',
				'month_weeks' => array(),
				'staff_ids'   => array(),
				'is_closed'   => 0,
				'note'        => '',
				'start_date'  => Duty_Sched_Data::today(),
				'end_date'    => '',
			);
		}

		return array(
			'weekdays'    => $rule['weekdays'],
			'periods'     => Duty_Sched_Rules::effective_periods( $rule['periods'] ),
			'repeat'      => Duty_Sched_Rules::FREQ_MONTHLY === $rule['freq'] ? 'monthly' : 'weekly-' . (int) $rule['interval_weeks'],
			'month_weeks' => $rule['month_weeks'],
			'staff_ids'   => $rule['staff_ids'],
			'is_closed'   => $rule['is_closed'],
			'note'        => $rule['note'],
			'start_date'  => $rule['start_date'],
			'end_date'    => (string) $rule['end_date'],
		);
	}

	/**
	 * Read the repeating-entry form from $_POST.
	 *
	 * @return array
	 */
	private static function rule_input_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		$raw = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array();

		$list = function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? array_map( 'sanitize_text_field', $raw[ $key ] ) : array();
		};

		return array(
			'weekdays'    => array_values( array_filter( $list( 'weekdays' ), 'ctype_digit' ) ),
			'periods'     => $list( 'periods' ),
			'repeat'      => isset( $raw['repeat'] ) ? sanitize_text_field( $raw['repeat'] ) : 'weekly-1',
			'month_weeks' => $list( 'month_weeks' ),
			'staff_ids'   => array_map( 'absint', $list( 'staff_ids' ) ),
			'is_closed'   => empty( $raw['is_closed'] ) ? 0 : 1,
			'note'        => isset( $raw['note'] ) ? sanitize_text_field( $raw['note'] ) : '',
			'start_date'  => isset( $raw['start_date'] ) ? sanitize_text_field( $raw['start_date'] ) : '',
			'end_date'    => isset( $raw['end_date'] ) ? sanitize_text_field( $raw['end_date'] ) : '',
		);
	}

	/**
	 * Add, change, stop or delete a repeating entry.
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['dutysched_rule_action'] ) ) {
			return;
		}

		Duty_Sched_Admin::require_capability();
		check_admin_referer( 'dutysched_rules' );

		$cal_id  = Duty_Sched_Admin::posted_calendar_id();
		$action  = sanitize_key( wp_unslash( $_POST['dutysched_rule_action'] ) );
		$rule_id = isset( $_POST['rule_id'] ) ? absint( wp_unslash( $_POST['rule_id'] ) ) : 0;
		$scope   = isset( $_POST['rule_scope'] ) ? sanitize_key( wp_unslash( $_POST['rule_scope'] ) ) : 'all';
		$from    = isset( $_POST['rule_from'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_from'] ) ) : '';
		$args    = array( 'cal' => $cal_id );

		// An existing rule must belong to this calendar; anything else is stale.
		$rule = $rule_id ? Duty_Sched_Rules::get( $rule_id ) : null;
		if ( $rule_id && ( ! $rule || (int) $rule['calendar_id'] !== $cal_id ) ) {
			$args['dutysched_msg'] = 'rule_missing';
			Duty_Sched_Admin::redirect( Duty_Sched_Admin::RULES_SLUG, $args );
		}

		switch ( $action ) {
			case 'delete':
				if ( $rule ) {
					Duty_Sched_Rules::delete( $rule_id );
					$args['dutysched_msg'] = 'rule_deleted';
				}
				break;

			case 'end':
				if ( ! $rule ) {
					break;
				}
				$result = Duty_Sched_Rules::end_from( $rule_id, $from );
				if ( is_wp_error( $result ) ) {
					self::$rule_errors = $result;
					self::$rule_input  = self::rule_input_from_post();
					return;
				}
				$args['dutysched_msg'] = 'rule_ended';
				$args['from']          = $from;
				break;

			case 'save':
				$input = self::rule_input_from_post();

				if ( $rule && 'from' === $scope ) {
					$result = Duty_Sched_Rules::save_from( $cal_id, $input, $rule_id, $from );
					$msg    = ( Duty_Sched_Data::is_valid_date( $from ) && $from > $rule['start_date'] ) ? 'rule_split' : 'rule_updated';
				} else {
					$result = Duty_Sched_Rules::save( $cal_id, $input, $rule_id );
					$msg    = $rule ? 'rule_updated' : 'rule_added';
				}

				if ( is_wp_error( $result ) ) {
					// Show the form again with the errors and what was typed.
					self::$rule_errors = $result;
					self::$rule_input  = $input;
					return;
				}

				$args['dutysched_msg'] = $msg;
				$args['from']          = $from;
				break;
		}

		Duty_Sched_Admin::redirect( Duty_Sched_Admin::RULES_SLUG, $args );
	}

	/**
	 * The repeating-entries screen.
	 */
	public static function render() {
		if ( ! current_user_can( Duty_Sched_Admin::capability() ) ) {
			return;
		}

		$cal_id   = Duty_Sched_Admin::current_calendar_id();
		$calendar = Duty_Sched_Calendars::get( $cal_id );
		$rules    = Duty_Sched_Rules::get_for_calendar( $cal_id );
		$today    = Duty_Sched_Data::today();
		$weekdays = Duty_Sched_Data::weekday_names();
		$msg      = Duty_Sched_Admin::message();

		// Rule being edited: after a failed save, or ?edit=ID.
		$edit_id   = 0;
		$edit_rule = null;
		$scope     = 'from';
		$from      = $today;
		if ( null !== self::$rule_input ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- re-displaying a form that failed validation.
			$edit_id   = isset( $_POST['rule_id'] ) ? absint( wp_unslash( $_POST['rule_id'] ) ) : 0;
			$edit_rule = $edit_id ? Duty_Sched_Rules::get( $edit_id ) : null;
			$values    = self::$rule_input;
			$scope     = isset( $_POST['rule_scope'] ) ? sanitize_key( wp_unslash( $_POST['rule_scope'] ) ) : $scope;
			$from      = isset( $_POST['rule_from'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_from'] ) ) : $from;
			// phpcs:enable
		} else {
			$edit_id   = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$edit_rule = $edit_id ? Duty_Sched_Rules::get( $edit_id ) : null;
			if ( ! $edit_rule || (int) $edit_rule['calendar_id'] !== $cal_id ) {
				$edit_rule = null;
				$edit_id   = 0;
			}
			$values = self::rule_form_values( $edit_rule );
		}

		// Only a rule that already covers past days needs "from when?".
		$has_past = $edit_rule && $edit_rule['start_date'] < $today;
		if ( $has_past && $from <= $edit_rule['start_date'] ) {
			$from = $today;
		}

		$page_url = Duty_Sched_Admin::url( Duty_Sched_Admin::RULES_SLUG, array( 'cal' => $cal_id ) );

		// People offered: those on this calendar, plus anyone already in the rule.
		$staff   = Duty_Sched_Staff::get_for_calendar( $cal_id );
		$offered = wp_list_pluck( $staff, 'ID' );
		foreach ( Duty_Sched_Staff::get_all() as $post ) {
			if ( in_array( (int) $post->ID, array_map( 'intval', $values['staff_ids'] ), true ) && ! in_array( $post->ID, $offered, true ) ) {
				$staff[] = $post;
			}
		}
		?>
		<div class="wrap dsb-wrap dsb-rules">
			<?php Duty_Sched_Admin::render_title( __( 'Repeating entries', 'duty-schedule-board' ), $calendar ); ?>

			<?php Duty_Sched_Admin::render_calendar_tabs( Duty_Sched_Admin::RULES_SLUG, $cal_id ); ?>

			<?php
			$simple = array(
				'rule_added'   => array( __( 'Repeating entry added. It now appears on every matching day of the calendar.', 'duty-schedule-board' ), 'success' ),
				'rule_updated' => array( __( 'Repeating entry updated.', 'duty-schedule-board' ), 'success' ),
				'rule_deleted' => array( __( 'Repeating entry deleted.', 'duty-schedule-board' ), 'success' ),
				'rule_missing' => array( __( 'That repeating entry no longer exists.', 'duty-schedule-board' ), 'error' ),
			);
			if ( isset( $simple[ $msg ] ) ) {
				Duty_Sched_Admin::notice( $simple[ $msg ][0], $simple[ $msg ][1] );
			}

			$msg_from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( Duty_Sched_Data::is_valid_date( $msg_from ) ) {
				$from_label = Duty_Sched_Data::format_date( $msg_from, __( 'M j, Y', 'duty-schedule-board' ) );
				if ( 'rule_split' === $msg ) {
					/* translators: %s: date. */
					Duty_Sched_Admin::notice( sprintf( __( 'Saved from %s on. Days before that are unchanged (the old entry now ends the day before).', 'duty-schedule-board' ), $from_label ) );
				} elseif ( 'rule_ended' === $msg ) {
					/* translators: %s: date. */
					Duty_Sched_Admin::notice( sprintf( __( 'The entry stops from %s on. Days before that are unchanged.', 'duty-schedule-board' ), $from_label ) );
				}
			}
			?>

			<p class="dsb-lead">
				<?php esc_html_e( 'Set the usual pattern once — "every Monday morning: Sato", "2nd and 4th Saturday: closed" — and it fills every month up to the end date (or forever when there is no end date). For a single day that is different, change that day on the calendar screen: one-day changes always win.', 'duty-schedule-board' ); ?>
			</p>

			<?php if ( empty( $rules ) ) : ?>
				<p class="dsb-empty-rules"><?php esc_html_e( 'No repeating entries yet. Add the first one below.', 'duty-schedule-board' ); ?></p>
			<?php else : ?>
				<table class="widefat striped dsb-rule-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Days', 'duty-schedule-board' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Repeat', 'duty-schedule-board' ); ?></th>
							<th scope="col"><?php esc_html_e( 'On duty', 'duty-schedule-board' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Period', 'duty-schedule-board' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Next', 'duty-schedule-board' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'duty-schedule-board' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rules as $rule ) : ?>
							<?php
							$days = array();
							foreach ( array_keys( $weekdays ) as $dow ) {
								if ( in_array( $dow, $rule['weekdays'], true ) ) {
									$days[] = $weekdays[ $dow ];
								}
							}
							$period_labels = array();
							foreach ( Duty_Sched_Rules::effective_periods( $rule['periods'] ) as $period ) {
								$period_labels[] = Duty_Sched_Data::period_label( $period );
							}
							$next      = Duty_Sched_Rules::next_dates( $rule, $today, 3 );
							$is_over   = null !== $rule['end_date'] && $rule['end_date'] < $today;
							$overrides = $is_over ? 0 : Duty_Sched_Rules::count_overrides( $rule, $today );
							?>
							<tr class="<?php echo $edit_id === $rule['id'] ? 'is-editing' : ''; ?><?php echo $is_over ? ' is-over' : ''; ?>">
								<td>
									<strong><?php echo esc_html( implode( _x( ', ', 'list of weekdays', 'duty-schedule-board' ), $days ) ); ?></strong>
									<?php if ( ! Duty_Sched_Settings::is_allday() ) : ?>
										<br><span class="dsb-muted"><?php echo esc_html( implode( ' / ', $period_labels ) ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( self::describe_repeat( $rule ) ); ?></td>
								<td>
									<?php echo esc_html( Duty_Sched_Admin::slot_summary( $rule ) ); ?>
								</td>
								<td>
									<?php
									echo esc_html( Duty_Sched_Data::format_date( $rule['start_date'], __( 'M j, Y', 'duty-schedule-board' ) ) );
									echo ' – ';
									if ( null === $rule['end_date'] ) {
										esc_html_e( 'no end', 'duty-schedule-board' );
									} else {
										echo esc_html( Duty_Sched_Data::format_date( $rule['end_date'], __( 'M j, Y', 'duty-schedule-board' ) ) );
									}
									?>
								</td>
								<td class="dsb-muted">
									<?php
									if ( $is_over ) {
										esc_html_e( 'Ended', 'duty-schedule-board' );
									} elseif ( empty( $next ) ) {
										echo '—';
									} else {
										$labels = array();
										foreach ( $next as $date ) {
											$labels[] = Duty_Sched_Data::format_date( $date, __( 'n/j (D)', 'duty-schedule-board' ) );
										}
										echo esc_html( implode( ', ', $labels ) ) . ( count( $next ) >= 3 ? ' …' : '' );
									}
									?>
									<?php if ( $overrides ) : ?>
										<br><span class="dsb-override-count">
											<?php
											printf(
												/* translators: %d: number of days. */
												esc_html( _n( '%d upcoming day changed by hand (not affected by edits here)', '%d upcoming days changed by hand (not affected by edits here)', $overrides, 'duty-schedule-board' ) ),
												(int) $overrides
											);
											?>
										</span>
									<?php endif; ?>
								</td>
								<td class="dsb-rule-actions">
									<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'edit', $rule['id'], $page_url ) . '#dsb-rule-form' ); ?>"><?php esc_html_e( 'Edit', 'duty-schedule-board' ); ?></a>
									<form method="post">
										<?php wp_nonce_field( 'dutysched_rules' ); ?>
										<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
										<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
										<button type="submit" name="dutysched_rule_action" value="delete" class="button button-small dsb-danger"
											data-dsb-confirm="<?php esc_attr_e( 'Delete this repeating entry completely? Past months lose it too. To stop it from a date on and keep the past, use Edit > "Stop from this date" instead.', 'duty-schedule-board' ); ?>">
											<?php esc_html_e( 'Delete', 'duty-schedule-board' ); ?>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<?php esc_html_e( 'When several entries fall on the same slot, everyone is listed together, "closed" wins, and notes are joined.', 'duty-schedule-board' ); ?>
				</p>
			<?php endif; ?>

			<h2 id="dsb-rule-form">
				<?php echo $edit_id ? esc_html__( 'Edit repeating entry', 'duty-schedule-board' ) : esc_html__( 'Add a repeating entry', 'duty-schedule-board' ); ?>
			</h2>

			<?php if ( self::$rule_errors ) : ?>
				<div class="notice notice-error">
					<?php foreach ( self::$rule_errors->get_error_messages() as $error ) : ?>
						<p><?php echo esc_html( $error ); ?></p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<form method="post" class="dsb-rule-form">
				<?php wp_nonce_field( 'dutysched_rules' ); ?>
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">
				<input type="hidden" name="rule_id" value="<?php echo esc_attr( $edit_id ); ?>">

				<?php if ( $has_past ) : ?>
					<fieldset class="dsb-scope">
						<legend><?php esc_html_e( 'From when should the change apply?', 'duty-schedule-board' ); ?></legend>
						<label class="dsb-scope__option">
							<input type="radio" name="rule_scope" value="from" <?php checked( 'all' !== $scope ); ?>>
							<input type="date" name="rule_from" id="dsb-rule-from" value="<?php echo esc_attr( $from ); ?>"
								min="<?php echo esc_attr( Duty_Sched_Data::date_obj( $edit_rule['start_date'] )->modify( '+1 day' )->format( 'Y-m-d' ) ); ?>"
								aria-label="<?php esc_attr_e( 'Date the change starts from', 'duty-schedule-board' ); ?>">
							<?php esc_html_e( 'and after only (earlier days stay as they are)', 'duty-schedule-board' ); ?>
						</label>
						<label class="dsb-scope__option">
							<input type="radio" name="rule_scope" value="all" <?php checked( 'all', $scope ); ?>>
							<?php esc_html_e( 'The whole period, including past months', 'duty-schedule-board' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Use the first option when the schedule changes from some day on — for example a new doctor from next month. The calendar before that day keeps showing who was really on duty.', 'duty-schedule-board' ); ?></p>
					</fieldset>
				<?php endif; ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Day of the week', 'duty-schedule-board' ); ?></th>
						<td>
							<fieldset class="dsb-checks">
								<legend class="screen-reader-text"><?php esc_html_e( 'Day of the week', 'duty-schedule-board' ); ?></legend>
								<?php foreach ( $weekdays as $dow => $label ) : ?>
									<label class="<?php echo esc_attr( Duty_Sched_Admin::dow_class( $dow ) ); ?>">
										<input type="checkbox" name="rule[weekdays][]" value="<?php echo esc_attr( $dow ); ?>"
											<?php checked( in_array( (int) $dow, array_map( 'intval', $values['weekdays'] ), true ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<?php if ( ! Duty_Sched_Settings::is_allday() ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Slot', 'duty-schedule-board' ); ?></th>
							<td>
								<fieldset class="dsb-checks">
									<legend class="screen-reader-text"><?php esc_html_e( 'Slot', 'duty-schedule-board' ); ?></legend>
									<?php foreach ( Duty_Sched_Data::periods() as $period ) : ?>
										<label>
											<input type="checkbox" name="rule[periods][]" value="<?php echo esc_attr( $period ); ?>"
												<?php checked( in_array( $period, $values['periods'], true ) ); ?>>
											<?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>
					<?php else : ?>
						<input type="hidden" name="rule[periods][]" value="all">
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="dsb-rule-repeat"><?php esc_html_e( 'Repeat', 'duty-schedule-board' ); ?></label></th>
						<td>
							<select name="rule[repeat]" id="dsb-rule-repeat">
								<?php foreach ( self::repeat_choices() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $values['repeat'] ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<fieldset class="dsb-checks dsb-rule-monthweeks" id="dsb-rule-monthweeks">
								<legend><?php esc_html_e( 'Which weeks of the month', 'duty-schedule-board' ); ?></legend>
								<?php foreach ( self::month_week_labels() as $key => $label ) : ?>
									<label>
										<input type="checkbox" name="rule[month_weeks][]" value="<?php echo esc_attr( $key ); ?>"
											<?php checked( in_array( (string) $key, array_map( 'strval', $values['month_weeks'] ), true ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( '"1st" is days 1–7 of the month, "2nd" days 8–14, and so on. "Last" is the last one in the month.', 'duty-schedule-board' ); ?></p>
							</fieldset>
							<p class="description dsb-rule-weeklyhelp"><?php esc_html_e( 'Every other week (and every 3 or 4 weeks) is counted from the week of the start date.', 'duty-schedule-board' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( Duty_Sched_Settings::get( 'staff_label' ) ); ?></th>
						<td>
							<?php if ( empty( $staff ) ) : ?>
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
							<?php else : ?>
								<fieldset class="dsb-checks dsb-checks--staff">
									<legend class="screen-reader-text"><?php echo esc_html( Duty_Sched_Settings::get( 'staff_label' ) ); ?></legend>
									<?php foreach ( $staff as $person ) : ?>
										<label>
											<input type="checkbox" name="rule[staff_ids][]" value="<?php echo esc_attr( $person->ID ); ?>"
												<?php checked( in_array( (int) $person->ID, array_map( 'intval', $values['staff_ids'] ), true ) ); ?>>
											<?php echo esc_html( Duty_Sched_Staff::get_display_name( $person->ID ) ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							<?php endif; ?>
							<p>
								<label>
									<input type="checkbox" name="rule[is_closed]" value="1" id="dsb-rule-closed" <?php checked( 1, (int) $values['is_closed'] ); ?>>
									<?php
									printf(
										/* translators: %s: the word used for a closed slot, e.g. "Closed". */
										esc_html__( 'Mark as %s', 'duty-schedule-board' ),
										esc_html( Duty_Sched_Settings::get( 'closed_text' ) )
									);
									?>
								</label>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dsb-rule-note"><?php esc_html_e( 'Note', 'duty-schedule-board' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" name="rule[note]" id="dsb-rule-note" maxlength="100"
								value="<?php echo esc_attr( $values['note'] ); ?>" placeholder="<?php esc_attr_e( 'Note (optional)', 'duty-schedule-board' ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Period', 'duty-schedule-board' ); ?></th>
						<td>
							<span id="dsb-rule-start-wrap">
								<label>
									<?php esc_html_e( 'From', 'duty-schedule-board' ); ?>
									<input type="date" name="rule[start_date]" value="<?php echo esc_attr( $values['start_date'] ); ?>" required>
								</label>
							</span>
							<label class="dsb-rule-until">
								<?php esc_html_e( 'Until', 'duty-schedule-board' ); ?>
								<input type="date" name="rule[end_date]" id="dsb-rule-end" value="<?php echo esc_attr( $values['end_date'] ); ?>">
							</label>
							<button type="button" class="button-link" id="dsb-rule-noend"><?php esc_html_e( 'No end', 'duty-schedule-board' ); ?></button>
							<p class="description"><?php esc_html_e( 'Leave "Until" empty to keep repeating with no end — nothing needs to be done when a new month starts.', 'duty-schedule-board' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" name="dutysched_rule_action" value="save" class="button button-primary">
						<?php echo $edit_id ? esc_html__( 'Save changes', 'duty-schedule-board' ) : esc_html__( 'Add repeating entry', 'duty-schedule-board' ); ?>
					</button>
					<?php if ( $edit_id ) : ?>
						<a class="button" href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Cancel', 'duty-schedule-board' ); ?></a>
					<?php endif; ?>
					<?php if ( $has_past ) : ?>
						<button type="submit" name="dutysched_rule_action" value="end" class="button dsb-danger dsb-rule-end-btn"
							formnovalidate
							data-dsb-confirm="<?php esc_attr_e( 'Stop this repeating entry from the chosen date on? Earlier days stay as they are.', 'duty-schedule-board' ); ?>">
							<?php esc_html_e( 'Stop from this date', 'duty-schedule-board' ); ?>
						</button>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

}
