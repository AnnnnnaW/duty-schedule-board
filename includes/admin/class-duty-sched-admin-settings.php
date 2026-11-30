<?php
/**
 * Admin screen: settings (wording, slot mode, styling, updates).
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Settings {

	/**
	 * Save the settings form.
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['dutysched_settings_submit'] ) && ! isset( $_POST['dutysched_check_update'] ) ) {
			return;
		}

		Duty_Sched_Admin::require_capability();
		check_admin_referer( 'dutysched_save_settings' );

		// "Check now" on the updates panel.
		if ( isset( $_POST['dutysched_check_update'] ) ) {
			if ( class_exists( 'Duty_Sched_Updater' ) ) {
				Duty_Sched_Updater::flush();
				Duty_Sched_Updater::get_release( true );
				delete_site_transient( 'update_plugins' );
			}
			Duty_Sched_Admin::redirect( Duty_Sched_Admin::SETTINGS_SLUG, array( 'dutysched_msg' => 'checked' ) );
		}

		$raw = isset( $_POST['dutysched'] ) ? wp_unslash( $_POST['dutysched'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per key in Duty_Sched_Settings::update().
		Duty_Sched_Settings::update( is_array( $raw ) ? $raw : array() );

		Duty_Sched_Admin::redirect( Duty_Sched_Admin::SETTINGS_SLUG, array( 'dutysched_msg' => 'saved' ) );
	}

	/**
	 * Settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( Duty_Sched_Admin::capability() ) ) {
			return;
		}

		$settings = Duty_Sched_Settings::all();
		$defaults = Duty_Sched_Settings::defaults();
		$msg      = Duty_Sched_Admin::message();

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
			'pending_text' => array(
				'label' => __( 'Text for a month not published yet', 'duty-schedule-board' ),
				'help'  => __( 'Shown on the site instead of the schedule while this month is not published.', 'duty-schedule-board' ),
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
					<tr>
						<th scope="row"><?php esc_html_e( 'Next months on the site', 'duty-schedule-board' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dutysched[require_publish]" value="1" <?php checked( 1, (int) $settings['require_publish'] ); ?>>
								<?php esc_html_e( 'Show a month on the site only after it is published', 'duty-schedule-board' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Repeating entries fill future months automatically, so visitors could mistake an unfinished month for the final schedule. With this on, press "Publish this month on the site" on the calendar screen once a month is final. Next month stays hidden until then; if a new month starts unpublished, visitors see the "not published yet" text instead of the schedule.', 'duty-schedule-board' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'How the site shows it', 'duty-schedule-board' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Category colours', 'duty-schedule-board' ); ?></th>
						<td>
							<fieldset>
								<?php
								$styles = array(
									'pill' => __( 'Names in a tinted bubble, side by side', 'duty-schedule-board' ),
									'band' => __( 'A band left of each name, one name per line', 'duty-schedule-board' ),
								);
								foreach ( $styles as $key => $label ) :
									?>
									<label style="display:block;margin-bottom:4px;">
										<input type="radio" name="dutysched[name_style]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $settings['name_style'] ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
								<p style="margin-top:8px;">
									<?php esc_html_e( 'Legend:', 'duty-schedule-board' ); ?>
									<?php
									$places = array(
										'below' => __( 'Below the calendar', 'duty-schedule-board' ),
										'above' => __( 'Above the calendar', 'duty-schedule-board' ),
									);
									foreach ( $places as $key => $label ) :
										?>
										<label style="margin-left:10px;">
											<input type="radio" name="dutysched[legend_position]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $settings['legend_position'] ); ?>>
											<?php echo esc_html( $label ); ?>
										</label>
									<?php endforeach; ?>
								</p>
								<p class="description">
									<?php esc_html_e( 'Colours are set on each category. With bubbles, a name whose category has no colour gets a grey bubble.', 'duty-schedule-board' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Empty slots', 'duty-schedule-board' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dutysched[hide_empty]" value="1" <?php checked( 1, (int) $settings['hide_empty'] ); ?>>
								<?php esc_html_e( 'Show only the slots that have something in them', 'duty-schedule-board' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'A day with people in the morning only shows just the morning, instead of a "—" row for the afternoon. A day with nothing at all still shows every slot.', 'duty-schedule-board' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Text size of the calendar', 'duty-schedule-board' ); ?></th>
						<td>
							<fieldset>
								<?php
								$sizes = array(
									's' => __( 'Small', 'duty-schedule-board' ),
									'm' => __( 'Medium', 'duty-schedule-board' ),
									'l' => __( 'Large', 'duty-schedule-board' ),
								);
								foreach ( $sizes as $key => $label ) :
									?>
									<label style="margin-right:14px;">
										<input type="radio" name="dutysched[font_size]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $settings['font_size'] ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
								<br>
								<label style="display:inline-block;margin-top:8px;">
									<input type="checkbox" name="dutysched[font_switcher]" value="1" <?php checked( 1, (int) $settings['font_switcher'] ); ?>>
									<?php esc_html_e( 'Let visitors change the text size (S / M / L buttons above the calendar)', 'duty-schedule-board' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Visitors who pick a size keep it on their device.', 'duty-schedule-board' ); ?>
								</p>
							</fieldset>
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
			<?php // The update source is only shown once it is set up in wp-config.php (see the updater class). ?>
			<?php if ( '' !== $repo ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Update source', 'duty-schedule-board' ); ?></th>
				<td>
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
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}
}
