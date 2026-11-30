<?php
/**
 * Admin screen: what repeats every week on a calendar — closed weekdays,
 * the consultation hours of each slot and the colour of the cell.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Week {

	/**
	 * Pale colours offered first in the picker (cells must stay readable).
	 */
	const PALETTE = array( '#f6d5d5', '#fbe3c8', '#fdf3c4', '#d9efd6', '#d6e6f7', '#e4dcf3', '#eceef1' );

	/**
	 * Save the week, then redirect. Also loads the colour picker for this screen.
	 */
	public static function handle_post() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		if ( ! isset( $_POST['dutysched_week_save'] ) ) {
			return;
		}
		Duty_Sched_Admin::require_capability();
		check_admin_referer( 'dutysched_week' );

		$cal_id = Duty_Sched_Admin::posted_calendar_id();
		$posted = isset( $_POST['week'] ) && is_array( $_POST['week'] ) ? wp_unslash( $_POST['week'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_week().

		// Start from what is saved, so the slots of the other slot mode (not on
		// the form) keep their hours; then take what was posted as plain values.
		$week = Duty_Sched_Calendars::week( $cal_id );
		foreach ( $week as $dow => $day ) {
			$sent = isset( $posted[ $dow ] ) && is_array( $posted[ $dow ] ) ? $posted[ $dow ] : array();
			foreach ( array_keys( $day ) as $key ) {
				if ( isset( $sent[ $key ] ) && is_scalar( $sent[ $key ] ) ) {
					$week[ $dow ][ $key ] = $sent[ $key ];
				}
			}
		}
		// A checkbox sends nothing when unticked.
		foreach ( array_keys( $week ) as $dow ) {
			$week[ $dow ]['closed'] = isset( $posted[ $dow ]['closed'] ) && '1' === $posted[ $dow ]['closed'] ? '1' : '';
		}
		Duty_Sched_Calendars::set_week( $cal_id, $week );

		Duty_Sched_Admin::redirect(
			Duty_Sched_Admin::WEEK_SLUG,
			array(
				'cal'           => $cal_id,
				'dutysched_msg' => 'week_saved',
			)
		);
	}

	/**
	 * Colour picker with a palette of pale colours.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script(
			'wp-color-picker',
			'jQuery(function($){ $(".dsb-week-color").wpColorPicker({ palettes: ' . wp_json_encode( self::PALETTE ) . ' }); });'
		);
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( Duty_Sched_Admin::capability() ) ) {
			return;
		}

		$cal_id   = Duty_Sched_Admin::current_calendar_id();
		$calendar = Duty_Sched_Calendars::get( $cal_id );
		$week     = Duty_Sched_Calendars::week( $cal_id );
		$periods  = Duty_Sched_Data::periods();
		?>
		<div class="wrap dsb-wrap dsb-week">
			<?php Duty_Sched_Admin::render_title( __( 'Weekdays', 'duty-schedule-board' ), $calendar ); ?>

			<?php
			if ( 'week_saved' === Duty_Sched_Admin::message() ) {
				Duty_Sched_Admin::notice( __( 'Saved.', 'duty-schedule-board' ) );
			}
			Duty_Sched_Admin::render_calendar_tabs( Duty_Sched_Admin::WEEK_SLUG, $cal_id );
			?>

			<p class="dsb-lead">
				<?php esc_html_e( 'Set once what is the same every week. Closed weekdays show as closed on every week; hours are shown under the weekday names (on phones, next to each slot); the colour fills the day\'s cell. Leave a field empty to show nothing. A single day can get another colour from its dialog on the calendar screen.', 'duty-schedule-board' ); ?>
			</p>

			<form method="post">
				<?php wp_nonce_field( 'dutysched_week' ); ?>
				<input type="hidden" name="cal" value="<?php echo esc_attr( $cal_id ); ?>">

				<table class="widefat striped dsb-week-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Weekday', 'duty-schedule-board' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Closed every week', 'duty-schedule-board' ); ?></th>
							<?php foreach ( $periods as $period ) : ?>
								<th scope="col">
									<?php
									if ( 'all' === $period ) {
										esc_html_e( 'Hours', 'duty-schedule-board' );
									} else {
										/* translators: %s: slot label, e.g. "AM". */
										echo esc_html( sprintf( __( 'Hours: %s', 'duty-schedule-board' ), Duty_Sched_Data::period_label( $period ) ) );
									}
									?>
								</th>
							<?php endforeach; ?>
							<th scope="col"><?php esc_html_e( 'Cell colour', 'duty-schedule-board' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( Duty_Sched_Data::weekday_names() as $dow => $name ) : ?>
							<tr>
								<th scope="row" class="<?php echo esc_attr( Duty_Sched_Admin::dow_class( $dow ) ); ?>"><?php echo esc_html( $name ); ?></th>
								<td>
									<label>
										<input type="checkbox" class="dsb-week-closed" name="week[<?php echo esc_attr( $dow ); ?>][closed]" value="1" <?php checked( '1', $week[ $dow ]['closed'] ); ?>>
										<?php echo esc_html_x( 'Closed', 'weekday closed every week', 'duty-schedule-board' ); ?>
									</label>
								</td>
								<?php foreach ( $periods as $period ) : ?>
									<td>
										<input type="text" class="regular-text dsb-week-hours" maxlength="40"
											name="week[<?php echo esc_attr( $dow ); ?>][<?php echo esc_attr( $period ); ?>]"
											value="<?php echo esc_attr( $week[ $dow ][ $period ] ); ?>"
											placeholder="<?php esc_attr_e( 'e.g. 8:30–11:30', 'duty-schedule-board' ); ?>"
											aria-label="<?php echo esc_attr( $name . ' ' . Duty_Sched_Data::period_label( $period ) ); ?>">
									</td>
								<?php endforeach; ?>
								<td>
									<input type="text" class="dsb-week-color" name="week[<?php echo esc_attr( $dow ); ?>][color]"
										value="<?php echo esc_attr( $week[ $dow ]['color'] ); ?>"
										aria-label="<?php echo esc_attr( $name . ' ' . __( 'Cell colour', 'duty-schedule-board' ) ); ?>">
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="description">
					<?php esc_html_e( '"Closed" closes that weekday every week, morning and afternoon. To open one of those days, use its dialog on the calendar screen.', 'duty-schedule-board' ); ?>
					<br>
					<?php esc_html_e( 'Pale colours keep the names readable. Closed days without a colour stay grey.', 'duty-schedule-board' ); ?>
					<br>
					<?php
					printf(
						/* translators: 1: opening link tag, 2: closing link tag. */
						esc_html__( 'Closed only on some weeks (e.g. the 2nd Wednesday) or half a day? Use %1$sRepeating%2$s.', 'duty-schedule-board' ),
						'<a href="' . esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::RULES_SLUG, array( 'cal' => $cal_id ) ) ) . '">',
						'</a>'
					);
					?>
				</p>

				<p class="submit">
					<button type="submit" name="dutysched_week_save" value="1" class="button button-primary"><?php esc_html_e( 'Save', 'duty-schedule-board' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}
}
