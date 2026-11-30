<?php
/**
 * Admin screen: add, rename, make default and delete calendars.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Calendars {

	/**
	 * Add / rename / default / delete calendars.
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['dutysched_cal_action'] ) ) {
			return;
		}
		Duty_Sched_Admin::require_capability();
		check_admin_referer( 'dutysched_calendars' );

		$action = sanitize_key( wp_unslash( $_POST['dutysched_cal_action'] ) );
		$id     = isset( $_POST['calendar_id'] ) ? absint( wp_unslash( $_POST['calendar_id'] ) ) : 0;
		$name   = isset( $_POST['calendar_name'] ) ? sanitize_text_field( wp_unslash( $_POST['calendar_name'] ) ) : '';
		$slug   = isset( $_POST['calendar_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['calendar_slug'] ) ) : '';
		$result = true;
		$msg    = '';

		switch ( $action ) {
			case 'add':
				$result = Duty_Sched_Calendars::create( $name, $slug );
				$msg    = 'cal_added';
				break;
			case 'update':
				$result = Duty_Sched_Calendars::update( $id, $name, $slug );
				$msg    = 'cal_updated';
				break;
			case 'default':
				$result = Duty_Sched_Calendars::set_default( $id ) ? true : new WP_Error( 'dutysched_calendar_missing' );
				$msg    = 'cal_default';
				break;
			case 'delete':
				$result = Duty_Sched_Calendars::delete( $id );
				$msg    = 'cal_deleted';
				break;
		}

		if ( is_wp_error( $result ) ) {
			$msg = 'cal_error_' . $result->get_error_code();
		}

		Duty_Sched_Admin::redirect( Duty_Sched_Admin::CALS_SLUG, array( 'dutysched_msg' => $msg ) );
	}

	/**
	 * The calendars screen.
	 */
	public static function render() {
		if ( ! current_user_can( Duty_Sched_Admin::capability() ) ) {
			return;
		}

		$calendars  = Duty_Sched_Calendars::all();
		$default_id = Duty_Sched_Calendars::default_id();
		$msg        = Duty_Sched_Admin::message();

		$notices = array(
			'cal_added'                           => array( 'success', __( 'Calendar added.', 'duty-schedule-board' ) ),
			'cal_updated'                         => array( 'success', __( 'Calendar saved.', 'duty-schedule-board' ) ),
			'cal_default'                         => array( 'success', __( 'Default calendar changed.', 'duty-schedule-board' ) ),
			'cal_deleted'                         => array( 'success', __( 'Calendar deleted.', 'duty-schedule-board' ) ),
			'cal_error_dutysched_calendar_name'   => array( 'error', __( 'Enter a name for the calendar.', 'duty-schedule-board' ) ),
			'cal_error_dutysched_calendar_last'   => array( 'error', __( 'The last calendar cannot be deleted.', 'duty-schedule-board' ) ),
			'cal_error_dutysched_calendar_default' => array( 'error', __( 'The default calendar cannot be deleted. Make another calendar the default first.', 'duty-schedule-board' ) ),
			'cal_error_dutysched_calendar_missing' => array( 'error', __( 'That calendar no longer exists.', 'duty-schedule-board' ) ),
		);
		?>
		<div class="wrap dsb-wrap dsb-calendars">
			<h1><?php esc_html_e( 'Calendars', 'duty-schedule-board' ); ?></h1>

			<?php
			if ( isset( $notices[ $msg ] ) ) {
				Duty_Sched_Admin::notice( $notices[ $msg ][1], $notices[ $msg ][0] );
			}
			?>

			<p class="dsb-lead">
				<?php esc_html_e( 'Keep a separate schedule for each branch, site or counter. People are shared between calendars; each calendar has its own days and repeating entries. Wording and slot settings apply to all calendars.', 'duty-schedule-board' ); ?>
			</p>

			<div class="dsb-cal-list">
				<?php foreach ( $calendars as $cal ) : ?>
					<?php
					$is_default = (int) $cal['id'] === $default_id;
					$attr       = $is_default ? '' : ' calendar="' . $cal['slug'] . '"';
					$rule_count = count( Duty_Sched_Rules::get_for_calendar( $cal['id'] ) );
					?>
					<div class="dsb-cal-card<?php echo $is_default ? ' is-default' : ''; ?>">
						<form method="post" class="dsb-cal-card__form">
							<?php wp_nonce_field( 'dutysched_calendars' ); ?>
							<input type="hidden" name="calendar_id" value="<?php echo esc_attr( $cal['id'] ); ?>">

							<div class="dsb-cal-card__fields">
								<label>
									<span><?php esc_html_e( 'Name', 'duty-schedule-board' ); ?></span>
									<input type="text" name="calendar_name" value="<?php echo esc_attr( $cal['name'] ); ?>" maxlength="60" required>
								</label>
								<label>
									<span><?php esc_html_e( 'Slug', 'duty-schedule-board' ); ?></span>
									<input type="text" name="calendar_slug" value="<?php echo esc_attr( $cal['slug'] ); ?>" maxlength="40" class="code"
										title="<?php esc_attr_e( 'Changing the slug breaks shortcodes that use the old one; update them too.', 'duty-schedule-board' ); ?>">
								</label>
								<?php if ( $is_default ) : ?>
									<span class="dsb-badge"><?php echo esc_html( _x( 'Default', 'default calendar', 'duty-schedule-board' ) ); ?></span>
								<?php endif; ?>
							</div>

							<?php if ( ! $is_default ) : ?>
								<p class="description dsb-cal-card__slug-note"><?php esc_html_e( 'Changing the slug breaks shortcodes that use the old one; update them too.', 'duty-schedule-board' ); ?></p>
							<?php endif; ?>

							<p class="dsb-cal-card__codes">
								<code><?php echo esc_html( '[duty_today' . $attr . ']' ); ?></code>
								<code><?php echo esc_html( '[duty_calendar' . $attr . ']' ); ?></code>
							</p>

							<p class="dsb-cal-card__meta">
								<a href="<?php echo esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::MENU_SLUG, array( 'cal' => $cal['id'] ) ) ); ?>"><?php esc_html_e( 'Open calendar', 'duty-schedule-board' ); ?></a>
								&middot;
								<a href="<?php echo esc_url( Duty_Sched_Admin::url( Duty_Sched_Admin::RULES_SLUG, array( 'cal' => $cal['id'] ) ) ); ?>">
									<?php
									printf(
										/* translators: %d: number of repeating entries. */
										esc_html__( 'Repeating entries (%d)', 'duty-schedule-board' ),
										(int) $rule_count
									);
									?>
								</a>
							</p>

							<p class="dsb-cal-card__actions">
								<button type="submit" name="dutysched_cal_action" value="update" class="button button-primary"><?php esc_html_e( 'Save', 'duty-schedule-board' ); ?></button>
								<?php if ( ! $is_default ) : ?>
									<button type="submit" name="dutysched_cal_action" value="default" class="button"
										data-dsb-confirm="<?php esc_attr_e( 'Make this the default calendar? Shortcodes without calendar="" will show it.', 'duty-schedule-board' ); ?>">
										<?php esc_html_e( 'Make default', 'duty-schedule-board' ); ?>
									</button>
								<?php endif; ?>
								<?php if ( ! $is_default ) : ?>
									<button type="submit" name="dutysched_cal_action" value="delete" class="button dsb-danger"
										data-dsb-confirm="<?php echo esc_attr( sprintf( /* translators: %s: calendar name. */ __( 'Delete "%s"? Its days and repeating entries are deleted too. This cannot be undone.', 'duty-schedule-board' ), $cal['name'] ) ); ?>">
										<?php esc_html_e( 'Delete', 'duty-schedule-board' ); ?>
									</button>
								<?php endif; ?>
							</p>
						</form>
					</div>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Add a calendar', 'duty-schedule-board' ); ?></h2>
			<form method="post" class="dsb-cal-add">
				<?php wp_nonce_field( 'dutysched_calendars' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dsb-new-cal-name"><?php esc_html_e( 'Name', 'duty-schedule-board' ); ?></label></th>
						<td><input type="text" id="dsb-new-cal-name" name="calendar_name" class="regular-text" maxlength="60" required
							placeholder="<?php esc_attr_e( 'e.g. Downtown branch', 'duty-schedule-board' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dsb-new-cal-slug"><?php esc_html_e( 'Slug', 'duty-schedule-board' ); ?></label></th>
						<td>
							<input type="text" id="dsb-new-cal-slug" name="calendar_slug" class="regular-text code" maxlength="40">
							<p class="description"><?php esc_html_e( 'Used in the shortcode, e.g. calendar="downtown". Letters, numbers and hyphens. Left empty, one is made for you.', 'duty-schedule-board' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" name="dutysched_cal_action" value="add" class="button button-primary"><?php esc_html_e( 'Add calendar', 'duty-schedule-board' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}
}
