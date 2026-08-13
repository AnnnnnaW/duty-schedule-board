<?php
/**
 * Admin screens: the monthly editor, settings and help.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin {

	const MENU_SLUG     = 'dutysched-calendar';
	const SETTINGS_SLUG = 'dutysched-settings';
	const HELP_SLUG     = 'dutysched-help';

	/**
	 * Capability required to manage the schedule.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability required to edit the duty schedule.
		 *
		 * @param string $capability Capability name.
		 */
		return apply_filters( 'dutysched_capability', 'edit_others_posts' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DUTYSCHED_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * "Settings" link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Calendar', 'duty-schedule-board' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Admin menu.
	 */
	public static function register_menu() {
		$cap = self::capability();

		$hook = add_menu_page(
			__( 'Duty Schedule', 'duty-schedule-board' ),
			__( 'Duty Schedule', 'duty-schedule-board' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_calendar_page' ),
			'dashicons-calendar-alt',
			26
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Calendar', 'duty-schedule-board' ),
			__( 'Calendar', 'duty-schedule-board' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_calendar_page' )
		);

		$staff_label = Duty_Sched_Settings::get( 'staff_label' );

		add_submenu_page(
			self::MENU_SLUG,
			$staff_label,
			$staff_label,
			$cap,
			'edit.php?post_type=' . Duty_Sched_Staff::POST_TYPE
		);

		if ( Duty_Sched_Settings::get( 'enable_group' ) ) {
			$group_label = Duty_Sched_Settings::get( 'group_label' );
			add_submenu_page(
				self::MENU_SLUG,
				$group_label,
				$group_label,
				$cap,
				'edit-tags.php?taxonomy=' . Duty_Sched_Staff::TAXONOMY . '&post_type=' . Duty_Sched_Staff::POST_TYPE
			);
		}

		$settings_hook = add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'duty-schedule-board' ),
			__( 'Settings', 'duty-schedule-board' ),
			$cap,
			self::SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'How to use', 'duty-schedule-board' ),
			__( 'How to use', 'duty-schedule-board' ),
			$cap,
			self::HELP_SLUG,
			array( __CLASS__, 'render_help_page' )
		);

		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'handle_calendar_post' ) );
		}
		if ( $settings_hook ) {
			add_action( 'load-' . $settings_hook, array( __CLASS__, 'handle_settings_post' ) );
		}
	}

	/**
	 * Admin assets, only on our calendar screen.
	 *
	 * @param string $hook_suffix Current screen hook.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'dutysched-admin', DUTYSCHED_PLUGIN_URL . 'assets/css/admin.css', array(), DUTYSCHED_VERSION );
		wp_enqueue_script( 'dutysched-admin', DUTYSCHED_PLUGIN_URL . 'assets/js/admin.js', array(), DUTYSCHED_VERSION, true );

		wp_localize_script(
			'dutysched-admin',
			'dutyschedAdmin',
			array(
				/* translators: %s: staff name. */
				'removeLabel'  => __( 'Remove %s', 'duty-schedule-board' ),
				'confirmCopy'  => __( 'Copy last month onto this month? Days are matched by weekday and week number.', 'duty-schedule-board' ),
				'confirmClear' => __( 'Delete every entry in this month?', 'duty-schedule-board' ),
			)
		);
	}

	/**
	 * Year and month currently being edited.
	 *
	 * @return array array( year, month )
	 */
	private static function current_ym() {
		$ym = isset( $_GET['ym'] ) ? sanitize_text_field( wp_unslash( $_GET['ym'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( preg_match( '/^(\d{4})-(\d{2})$/', $ym, $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
			if ( $year >= 2000 && $year <= 2100 && $month >= 1 && $month <= 12 ) {
				return array( $year, $month );
			}
		}

		$today = Duty_Sched_Data::today();

		return array( (int) substr( $today, 0, 4 ), (int) substr( $today, 5, 2 ) );
	}

	/**
	 * Save / copy / clear, then redirect.
	 */
	public static function handle_calendar_post() {
		if ( ! isset( $_POST['dutysched_action'] ) ) {
			return;
		}
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to edit the duty schedule.', 'duty-schedule-board' ) );
		}

		check_admin_referer( 'dutysched_save_calendar' );

		$ym = isset( $_POST['dutysched_ym'] ) ? sanitize_text_field( wp_unslash( $_POST['dutysched_ym'] ) ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $ym, $m ) ) {
			wp_die( esc_html__( 'Invalid month.', 'duty-schedule-board' ) );
		}

		$year   = (int) $m[1];
		$month  = (int) $m[2];
		$action = sanitize_text_field( wp_unslash( $_POST['dutysched_action'] ) );
		$msg    = 'saved';

		if ( 'copy_prev' === $action ) {
			Duty_Sched_Data::copy_from_previous_month( $year, $month );
			$msg = 'copied';
		} elseif ( 'clear' === $action ) {
			Duty_Sched_Data::clear_month( $year, $month );
			$msg = 'cleared';
		} else {
			self::save_month( $year, $month );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::MENU_SLUG,
					'ym'            => sprintf( '%04d-%02d', $year, $month ),
					'dutysched_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Persist a submitted month.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 */
	private static function save_month( $year, $month ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle_calendar_post().
		$raw = isset( $_POST['slot'] ) ? wp_unslash( $_POST['slot'] ) : array();
		if ( ! is_array( $raw ) ) {
			return;
		}

		$prefix  = sprintf( '%04d-%02d-', $year, $month );
		$periods = Duty_Sched_Data::periods();

		foreach ( $raw as $date => $submitted ) {
			$date = sanitize_text_field( $date );

			if ( 0 !== strpos( $date, $prefix ) || ! Duty_Sched_Data::is_valid_date( $date ) ) {
				continue;
			}
			if ( ! is_array( $submitted ) ) {
				continue;
			}

			foreach ( $periods as $period ) {
				$slot      = isset( $submitted[ $period ] ) && is_array( $submitted[ $period ] ) ? $submitted[ $period ] : array();
				$staff_ids = isset( $slot['staff'] ) && is_array( $slot['staff'] ) ? array_map( 'absint', $slot['staff'] ) : array();
				$is_closed = ! empty( $slot['closed'] ) ? 1 : 0;
				$note      = isset( $slot['note'] ) ? sanitize_text_field( $slot['note'] ) : '';

				// Drop IDs that no longer point at a published staff member.
				$staff_ids = array_values(
					array_filter(
						$staff_ids,
						function ( $id ) {
							return '' !== Duty_Sched_Staff::get_display_name( $id, false );
						}
					)
				);

				Duty_Sched_Data::save_slot( $date, $period, $is_closed ? array() : $staff_ids, $is_closed, $note );
			}
		}
	}

	/**
	 * The monthly editor.
	 */
	public static function render_calendar_page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		list( $year, $month ) = self::current_ym();

		$ym       = sprintf( '%04d-%02d', $year, $month );
		$first    = Duty_Sched_Data::month_start( $year, $month );
		$days     = (int) $first->format( 't' );
		$staff    = Duty_Sched_Staff::get_all();
		$schedule = Duty_Sched_Data::get_month( $year, $month );
		$today    = Duty_Sched_Data::today();
		$periods  = Duty_Sched_Data::periods();

		// The wording chosen in the settings, so the editor matches the site.
		$closed_label = Duty_Sched_Settings::get( 'closed_text' );

		$prev_ym = $first->modify( '-1 month' )->format( 'Y-m' );
		$next_ym = $first->modify( '+1 month' )->format( 'Y-m' );

		$start_of_week = (int) get_option( 'start_of_week', 0 );
		$week_order    = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$week_order[] = ( $start_of_week + $i ) % 7;
		}

		$weekdays  = array();
		$reference = new DateTimeImmutable( '2024-01-07 12:00:00', new DateTimeZone( 'UTC' ) ); // A Sunday.
		foreach ( $week_order as $dow ) {
			$weekdays[ $dow ] = wp_date( 'D', $reference->modify( '+' . $dow . ' day' )->getTimestamp(), new DateTimeZone( 'UTC' ) );
		}

		$msg = isset( $_GET['dutysched_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['dutysched_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap dsb-wrap">
			<h1><?php esc_html_e( 'Duty Schedule', 'duty-schedule-board' ); ?></h1>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Schedule saved.', 'duty-schedule-board' ); ?></p></div>
			<?php elseif ( 'copied' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Last month was copied. Check the result, then press Save.', 'duty-schedule-board' ); ?></p></div>
			<?php elseif ( 'cleared' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Every entry in this month was deleted.', 'duty-schedule-board' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $staff ) ) : ?>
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
				<a class="button" href="<?php echo esc_url( self::month_url( $prev_ym ) ); ?>">&laquo; <?php echo esc_html( $prev_ym ); ?></a>
				<span class="dsb-monthnav__current"><?php echo esc_html( $ym ); ?></span>
				<a class="button" href="<?php echo esc_url( self::month_url( $next_ym ) ); ?>"><?php echo esc_html( $next_ym ); ?> &raquo;</a>

				<form method="get" class="dsb-jump">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>">
					<input type="month" name="ym" value="<?php echo esc_attr( $ym ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Go', 'duty-schedule-board' ); ?></button>
				</form>
			</div>

			<form method="post" id="dsb-calendar-form">
				<?php wp_nonce_field( 'dutysched_save_calendar' ); ?>
				<input type="hidden" name="dutysched_ym" value="<?php echo esc_attr( $ym ); ?>">

				<div class="dsb-bulk">
					<div class="dsb-bulk__row">
						<strong><?php esc_html_e( 'Fill a weekday:', 'duty-schedule-board' ); ?></strong>
						<select id="dsb-bulk-dow">
							<?php foreach ( $week_order as $dow ) : ?>
								<option value="<?php echo esc_attr( $dow ); ?>"><?php echo esc_html( $weekdays[ $dow ] ); ?></option>
							<?php endforeach; ?>
						</select>
						<select id="dsb-bulk-mode">
							<option value="replace"><?php esc_html_e( 'Replace with the selection', 'duty-schedule-board' ); ?></option>
							<option value="append"><?php esc_html_e( 'Add the selection', 'duty-schedule-board' ); ?></option>
							<option value="clear"><?php esc_html_e( 'Remove everyone', 'duty-schedule-board' ); ?></option>
						</select>
						<label><input type="checkbox" id="dsb-bulk-closed">
							<?php
							printf(
								/* translators: %s: the word used for a closed slot, e.g. "Closed". */
								esc_html__( 'Mark as %s', 'duty-schedule-board' ),
								esc_html( $closed_label )
							);
							?>
						</label>
						<button type="button" class="button" id="dsb-bulk-apply"><?php esc_html_e( 'Apply to this weekday', 'duty-schedule-board' ); ?></button>
					</div>
					<div class="dsb-bulk__row">
						<?php foreach ( $periods as $period ) : ?>
							<label class="dsb-bulk__pick"><?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?>
								<select id="dsb-bulk-<?php echo esc_attr( $period ); ?>" data-period="<?php echo esc_attr( $period ); ?>"
									class="dsb-bulk__select" multiple size="<?php echo esc_attr( min( 5, max( 2, count( $staff ) ) ) ); ?>">
									<?php echo self::staff_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</select>
							</label>
						<?php endforeach; ?>
						<span class="description">
							<?php esc_html_e( 'Hold Ctrl (Cmd on Mac) to pick several.', 'duty-schedule-board' ); ?><br>
							<?php esc_html_e( 'This only changes the screen — press Save when you are done.', 'duty-schedule-board' ); ?>
						</span>
					</div>
				</div>

				<table class="dsb-calendar-edit">
					<thead>
						<tr>
							<?php foreach ( $week_order as $dow ) : ?>
								<th class="<?php echo esc_attr( self::dow_class( $dow ) ); ?>"><?php echo esc_html( $weekdays[ $dow ] ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<tr>
						<?php
						$offset = ( (int) $first->format( 'w' ) - $start_of_week + 7 ) % 7;
						for ( $i = 0; $i < $offset; $i++ ) {
							echo '<td class="dsb-empty"></td>';
						}

						$col = $offset;

						for ( $day = 1; $day <= $days; $day++ ) {
							$date = sprintf( '%s-%02d', $ym, $day );
							$dow  = (int) Duty_Sched_Data::date_obj( $date )->format( 'w' );

							$classes = array( 'dsb-cell', self::dow_class( $dow ) );
							if ( $date === $today ) {
								$classes[] = 'dsb-today-cell';
							}
							?>
							<td class="<?php echo esc_attr( trim( implode( ' ', $classes ) ) ); ?>" data-dow="<?php echo esc_attr( $dow ); ?>">
								<div class="dsb-cell__head">
									<span class="dsb-cell__day"><?php echo esc_html( $day ); ?></span>
									<?php if ( $date === $today ) : ?>
										<span class="dsb-cell__badge"><?php esc_html_e( 'Today', 'duty-schedule-board' ); ?></span>
									<?php endif; ?>
								</div>
								<?php
								foreach ( $periods as $period ) {
									$slot       = isset( $schedule[ $date ][ $period ] ) ? $schedule[ $date ][ $period ] : Duty_Sched_Data::empty_slot();
									$base_name  = 'slot[' . $date . '][' . $period . ']';
									$field_name = $base_name . '[staff][]';
									?>
									<div class="dsb-slot dsb-slot--<?php echo esc_attr( $period ); ?>" data-period="<?php echo esc_attr( $period ); ?>">
										<div class="dsb-slot__head">
											<span class="dsb-slot__label"><?php echo esc_html( Duty_Sched_Data::period_label( $period ) ); ?></span>
											<label class="dsb-slot__closed">
												<input type="checkbox" name="<?php echo esc_attr( $base_name . '[closed]' ); ?>" value="1" <?php checked( 1, (int) $slot['is_closed'] ); ?>>
												<?php echo esc_html( $closed_label ); ?>
											</label>
										</div>

										<div class="dsb-slot__staff" data-field-name="<?php echo esc_attr( $field_name ); ?>">
											<?php
											foreach ( $slot['staff_ids'] as $staff_id ) {
												$name = Duty_Sched_Staff::get_display_name( $staff_id );
												if ( '' === $name ) {
													continue; // Deleted or unpublished: drops off on the next save.
												}
												echo self::render_chip( $staff_id, $name, $field_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											}
											?>
										</div>

										<select class="dsb-slot__add" aria-label="<?php esc_attr_e( 'Add to this slot', 'duty-schedule-board' ); ?>">
											<option value="">+ <?php esc_html_e( 'Add', 'duty-schedule-board' ); ?></option>
											<?php echo self::staff_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</select>

										<input type="text" class="dsb-slot__note" name="<?php echo esc_attr( $base_name . '[note]' ); ?>"
											value="<?php echo esc_attr( $slot['note'] ); ?>"
											placeholder="<?php esc_attr_e( 'Note (optional)', 'duty-schedule-board' ); ?>" maxlength="100">
									</div>
									<?php
								}
								?>
							</td>
							<?php
							$col++;
							if ( 0 === $col % 7 && $day < $days ) {
								echo '</tr><tr>';
							}
						}

						while ( 0 !== $col % 7 ) {
							echo '<td class="dsb-empty"></td>';
							$col++;
						}
						?>
						</tr>
					</tbody>
				</table>

				<p class="dsb-actions">
					<button type="submit" name="dutysched_action" value="save" class="button button-primary button-hero">
						<?php esc_html_e( 'Save this month', 'duty-schedule-board' ); ?>
					</button>
					<button type="submit" name="dutysched_action" value="copy_prev" class="button" id="dsb-copy-prev">
						<?php esc_html_e( 'Copy last month', 'duty-schedule-board' ); ?>
					</button>
					<button type="submit" name="dutysched_action" value="clear" class="button dsb-danger" id="dsb-clear">
						<?php esc_html_e( 'Clear this month', 'duty-schedule-board' ); ?>
					</button>
				</p>
			</form>

			<div class="dsb-hint">
				<p>
					<?php
					printf(
						/* translators: 1: [duty_today] shortcode, 2: [duty_calendar] shortcode. */
						esc_html__( 'Paste %1$s into a page to show today, or %2$s to show the whole month.', 'duty-schedule-board' ),
						'<code>[duty_today]</code>',
						'<code>[duty_calendar]</code>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * URL of the editor for a given month.
	 *
	 * @param string $ym Y-m.
	 * @return string
	 */
	private static function month_url( $ym ) {
		return add_query_arg(
			array(
				'page' => self::MENU_SLUG,
				'ym'   => $ym,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * One selected-staff chip.
	 *
	 * @param int    $staff_id   Post ID.
	 * @param string $name       Display name.
	 * @param string $field_name Hidden input name.
	 * @return string
	 */
	private static function render_chip( $staff_id, $name, $field_name ) {
		return sprintf(
			'<span class="dsb-chip" data-id="%1$d"><span class="dsb-chip__name">%2$s</span>' .
			'<button type="button" class="dsb-chip__remove" aria-label="%3$s">&times;</button>' .
			'<input type="hidden" name="%4$s" value="%1$d"></span>',
			(int) $staff_id,
			esc_html( $name ),
			/* translators: %s: staff name. */
			esc_attr( sprintf( __( 'Remove %s', 'duty-schedule-board' ), $name ) ),
			esc_attr( $field_name )
		);
	}

	/**
	 * <option> list of published staff.
	 *
	 * @return string
	 */
	private static function staff_options() {
		$html = '';

		foreach ( Duty_Sched_Staff::get_all() as $staff ) {
			$html .= sprintf(
				'<option value="%d">%s</option>',
				(int) $staff->ID,
				esc_html( Duty_Sched_Staff::get_display_name( $staff->ID ) )
			);
		}

		return $html;
	}

	/**
	 * Weekend colouring class.
	 *
	 * @param int $dow 0 = Sunday.
	 * @return string
	 */
	private static function dow_class( $dow ) {
		if ( 0 === (int) $dow ) {
			return 'dsb-sun';
		}
		if ( 6 === (int) $dow ) {
			return 'dsb-sat';
		}
		return '';
	}

	/**
	 * Save the settings form.
	 */
	public static function handle_settings_post() {
		if ( ! isset( $_POST['dutysched_settings_submit'] ) && ! isset( $_POST['dutysched_check_update'] ) ) {
			return;
		}
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'duty-schedule-board' ) );
		}

		check_admin_referer( 'dutysched_save_settings' );

		// "Check now" on the updates panel.
		if ( isset( $_POST['dutysched_check_update'] ) ) {
			if ( class_exists( 'Duty_Sched_Updater' ) ) {
				Duty_Sched_Updater::flush();
				Duty_Sched_Updater::get_release( true );
				delete_site_transient( 'update_plugins' );
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'page'          => self::SETTINGS_SLUG,
						'dutysched_msg' => 'checked',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$raw = isset( $_POST['dutysched'] ) ? wp_unslash( $_POST['dutysched'] ) : array();
		Duty_Sched_Settings::update( is_array( $raw ) ? $raw : array() );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::SETTINGS_SLUG,
					'dutysched_msg' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$settings = Duty_Sched_Settings::all();
		$defaults = Duty_Sched_Settings::defaults();
		$msg      = isset( $_GET['dutysched_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['dutysched_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$text_fields = array(
			'staff_label' => array(
				'label' => __( 'Word for a person', 'duty-schedule-board' ),
				'help'  => __( 'Shown as the menu name and column heading. For example Staff, Doctor, Teacher or Duty officer.', 'duty-schedule-board' ),
			),
			'group_label' => array(
				'label' => __( 'Word for a category', 'duty-schedule-board' ),
				'help'  => __( 'For example Department, Team or Subject.', 'duty-schedule-board' ),
			),
			'label_am'    => array(
				'label' => __( 'Name of the first slot', 'duty-schedule-board' ),
				'help'  => __( 'Used when the day is split in two. For example AM, Morning or Early shift.', 'duty-schedule-board' ),
			),
			'label_pm'    => array(
				'label' => __( 'Name of the second slot', 'duty-schedule-board' ),
				'help'  => __( 'For example PM, Afternoon or Late shift.', 'duty-schedule-board' ),
			),
			'label_all'   => array(
				'label' => __( 'Name of the all-day slot', 'duty-schedule-board' ),
				'help'  => __( 'Used when the day is not split.', 'duty-schedule-board' ),
			),
			'front_title' => array(
				'label' => __( 'Default heading', 'duty-schedule-board' ),
				'help'  => __( 'Heading of [duty_today]. The shortcode attribute title="" overrides it.', 'duty-schedule-board' ),
			),
			'closed_text' => array(
				'label' => __( 'Text for a closed slot', 'duty-schedule-board' ),
				'help'  => __( 'For example Closed, Day off or No clinic.', 'duty-schedule-board' ),
			),
			'empty_text'  => array(
				'label' => __( 'Text when nobody is set', 'duty-schedule-board' ),
				'help'  => '',
			),
			'separator'   => array(
				'label' => __( 'Separator between names', 'duty-schedule-board' ),
				'help'  => '',
			),
			'date_format' => array(
				'label' => __( 'Date format', 'duty-schedule-board' ),
				'help'  => __( 'PHP date format, for example "F j (D)".', 'duty-schedule-board' ),
			),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Duty Schedule settings', 'duty-schedule-board' ); ?></h1>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'duty-schedule-board' ); ?></p></div>
			<?php elseif ( 'checked' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Checked for updates.', 'duty-schedule-board' ); ?></p></div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'dutysched_save_settings' ); ?>

				<h2><?php esc_html_e( 'How each day is divided', 'duty-schedule-board' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Slots per day', 'duty-schedule-board' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="radio" name="dutysched[slot_mode]" value="<?php echo esc_attr( Duty_Sched_Settings::MODE_AM_PM ); ?>"
										<?php checked( Duty_Sched_Settings::MODE_AM_PM, $settings['slot_mode'] ); ?>>
									<?php esc_html_e( 'Two slots (AM / PM)', 'duty-schedule-board' ); ?>
								</label><br>
								<label>
									<input type="radio" name="dutysched[slot_mode]" value="<?php echo esc_attr( Duty_Sched_Settings::MODE_ALLDAY ); ?>"
										<?php checked( Duty_Sched_Settings::MODE_ALLDAY, $settings['slot_mode'] ); ?>>
									<?php esc_html_e( 'One slot per day', 'duty-schedule-board' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Switching modes never deletes anything: entries made in the other mode stay in the database and come back if you switch again.', 'duty-schedule-board' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Categories', 'duty-schedule-board' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dutysched[enable_group]" value="1" <?php checked( 1, (int) $settings['enable_group'] ); ?>>
								<?php esc_html_e( 'Group people into categories', 'duty-schedule-board' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Wording', 'duty-schedule-board' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Leave a field empty to use the default for the site language.', 'duty-schedule-board' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<?php foreach ( $text_fields as $key => $field ) : ?>
						<tr>
							<th scope="row">
								<label for="dutysched-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
							</th>
							<td>
								<input type="text" class="regular-text" id="dutysched-<?php echo esc_attr( $key ); ?>"
									name="dutysched[<?php echo esc_attr( $key ); ?>]"
									value="<?php echo esc_attr( Duty_Sched_Settings::raw( $key ) ); ?>"
									placeholder="<?php echo esc_attr( $defaults[ $key ] ); ?>">
								<?php if ( '' !== $field['help'] ) : ?>
									<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Styling', 'duty-schedule-board' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Bundled CSS', 'duty-schedule-board' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dutysched[load_css]" value="1" <?php checked( 1, (int) $settings['load_css'] ); ?>>
								<?php esc_html_e( 'Load the plugin stylesheet on the front end', 'duty-schedule-board' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Turn this off if your theme styles everything itself.', 'duty-schedule-board' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" name="dutysched_settings_submit" value="1" class="button button-primary">
						<?php esc_html_e( 'Save settings', 'duty-schedule-board' ); ?>
					</button>
				</p>

				<?php self::render_update_panel(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Update source panel on the settings screen.
	 */
	private static function render_update_panel() {
		if ( ! class_exists( 'Duty_Sched_Updater' ) ) {
			return;
		}

		$repo = Duty_Sched_Updater::repo();
		?>
		<h2><?php esc_html_e( 'Updates', 'duty-schedule-board' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Installed version', 'duty-schedule-board' ); ?></th>
				<td><code><?php echo esc_html( DUTYSCHED_VERSION ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Update source', 'duty-schedule-board' ); ?></th>
				<td>
					<?php if ( '' === $repo ) : ?>
						<p><?php esc_html_e( 'Not configured — this plugin will not offer updates.', 'duty-schedule-board' ); ?></p>
						<p class="description">
							<?php esc_html_e( 'To receive updates from a GitHub repository, add this to wp-config.php:', 'duty-schedule-board' ); ?>
						</p>
						<pre style="background:#fff;border:1px solid #ccd0d4;padding:10px;max-width:620px;overflow:auto;">define( 'DUTYSCHED_UPDATE_REPO', 'your-name/duty-schedule-board' );</pre>
					<?php else : ?>
						<?php
						$release = Duty_Sched_Updater::get_release();
						$latest  = ( $release && ! empty( $release['version'] ) ) ? $release['version'] : '';
						?>
						<p>
							<code><?php echo esc_html( $repo ); ?></code>
							&nbsp;
							<a href="<?php echo esc_url( 'https://github.com/' . $repo . '/releases' ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Releases', 'duty-schedule-board' ); ?>
							</a>
						</p>
						<p>
							<?php if ( '' === $latest ) : ?>
								<?php esc_html_e( 'Latest release: could not be read (the repository may be private, or GitHub rate-limited the request).', 'duty-schedule-board' ); ?>
							<?php elseif ( version_compare( $latest, DUTYSCHED_VERSION, '>' ) ) : ?>
								<strong>
									<?php
									printf(
										/* translators: %s: version number. */
										esc_html__( 'Version %s is available.', 'duty-schedule-board' ),
										esc_html( $latest )
									);
									?>
								</strong>
								<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Go to Plugins to update', 'duty-schedule-board' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'This is the latest release.', 'duty-schedule-board' ); ?>
							<?php endif; ?>
						</p>
						<p>
							<button type="submit" name="dutysched_check_update" value="1" class="button">
								<?php esc_html_e( 'Check now', 'duty-schedule-board' ); ?>
							</button>
							<span class="description"><?php esc_html_e( 'Otherwise the result is cached for six hours.', 'duty-schedule-board' ); ?></span>
						</p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Help screen.
	 */
	public static function render_help_page() {
		$staff_label = Duty_Sched_Settings::get( 'staff_label' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'How to use Duty Schedule Board', 'duty-schedule-board' ); ?></h1>

			<h2><?php esc_html_e( '1. Add people', 'duty-schedule-board' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: staff label, e.g. "Staff". */
					esc_html__( 'Add everyone who can be on duty under "Duty Schedule > %s". The optional role is shown in front of the name, and "Order" in the Page Attributes box controls the order of the dropdowns.', 'duty-schedule-board' ),
					esc_html( $staff_label )
				);
				?>
			</p>

			<h2><?php esc_html_e( '2. Fill in the calendar', 'duty-schedule-board' ); ?></h2>
			<ul style="list-style:disc;margin-left:20px;">
				<li><?php esc_html_e( 'Pick a month, then use "+ Add" in each cell. Several people can be on the same slot; the order follows the order you added them.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Tick "Closed" for days off. Anyone assigned to a closed slot is removed when you save.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( '"Fill a weekday" applies a selection to every matching weekday at once.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( '"Copy last month" repeats the previous month, matching weekday and week number — the fastest way to prepare a new month.', 'duty-schedule-board' ); ?></li>
			</ul>

			<h2><?php esc_html_e( '3. Show it on the site', 'duty-schedule-board' ); ?></h2>
			<table class="widefat striped" style="max-width:900px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Shortcode', 'duty-schedule-board' ); ?></th>
						<th><?php esc_html_e( 'What it shows', 'duty-schedule-board' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr><td><code>[duty_today]</code></td><td><?php esc_html_e( 'Today, one row per slot.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_today template="inline"]</code></td><td><?php esc_html_e( 'Today on a single line — good for a header bar.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_today template="single"]</code></td><td><?php esc_html_e( 'Today without the AM/PM split: everyone listed once.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_calendar]</code></td><td><?php esc_html_e( 'The current month as a calendar, with month navigation.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_calendar month="2026-09" nav="no"]</code></td><td><?php esc_html_e( 'One fixed month, without navigation.', 'duty-schedule-board' ); ?></td></tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Attributes of [duty_today]', 'duty-schedule-board' ); ?></h3>
			<table class="widefat striped" style="max-width:900px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Attribute', 'duty-schedule-board' ); ?></th>
						<th><?php esc_html_e( 'Default', 'duty-schedule-board' ); ?></th>
						<th><?php esc_html_e( 'Description', 'duty-schedule-board' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr><td><code>template</code></td><td>default</td><td>default / inline / single</td></tr>
					<tr><td><code>title</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'front_title' ) ); ?></td><td><?php esc_html_e( 'Empty hides the heading.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>show_date</code></td><td>yes</td><td><?php esc_html_e( 'no hides the date.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>date_format</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'date_format' ) ); ?></td><td><?php esc_html_e( 'PHP date format.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>date</code></td><td><?php esc_html_e( '(today)', 'duty-schedule-board' ); ?></td><td><?php esc_html_e( 'Show a specific day, e.g. 2026-09-01.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>with_role</code></td><td>yes</td><td><?php esc_html_e( 'no drops the role prefix.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>separator</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'separator' ) ); ?></td><td><?php esc_html_e( 'Between names.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>empty_text</code> / <code>closed_text</code></td><td>—</td><td><?php esc_html_e( 'Override the wording for this shortcode only.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>class</code></td><td>—</td><td><?php esc_html_e( 'Extra CSS class on the wrapper.', 'duty-schedule-board' ); ?></td></tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'In a theme template', 'duty-schedule-board' ); ?></h3>
			<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;max-width:900px;overflow:auto;">&lt;?php echo do_shortcode( '[duty_today]' ); ?&gt;</pre>

			<h2><?php esc_html_e( '4. Change the design', 'duty-schedule-board' ); ?></h2>
			<p><?php esc_html_e( 'Copy any file from the plugin\'s templates folder into your theme under duty-schedule-board/ and edit it there — updates will not overwrite it.', 'duty-schedule-board' ); ?></p>
			<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;max-width:900px;overflow:auto;">wp-content/themes/&lt;theme&gt;/duty-schedule-board/today-default.php
wp-content/themes/&lt;theme&gt;/duty-schedule-board/today-inline.php
wp-content/themes/&lt;theme&gt;/duty-schedule-board/today-single.php
wp-content/themes/&lt;theme&gt;/duty-schedule-board/calendar-month.php</pre>
			<p><?php esc_html_e( 'The bundled stylesheet can be switched off on the settings screen, or with this filter:', 'duty-schedule-board' ); ?></p>
			<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;max-width:900px;overflow:auto;">add_filter( 'dutysched_enqueue_front_style', '__return_false' );</pre>
		</div>
		<?php
	}
}
