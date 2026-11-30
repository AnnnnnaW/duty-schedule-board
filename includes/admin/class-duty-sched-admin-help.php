<?php
/**
 * Admin screen: how to use.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Admin_Help {

	/**
	 * Help screen.
	 */
	public static function render() {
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

			<p>
				<?php
				printf(
					/* translators: %s: category label, e.g. "Category". */
					esc_html__( 'Give each %s a colour (on its edit screen) and the names of its people are marked with it on the site, in a pale bubble or with a band (see the settings), with a legend of the colours. A person in several categories can choose which one colours them. Add a profile page URL to a person to make their name a link.', 'duty-schedule-board' ),
					esc_html( Duty_Sched_Settings::get( 'group_label' ) )
				);
				?>
			</p>

			<h2><?php esc_html_e( '2. Set up the usual pattern', 'duty-schedule-board' ); ?></h2>
			<ul style="list-style:disc;margin-left:20px;">
				<li><?php esc_html_e( 'Under "Repeating", register the regular schedule: every week, every other week, every 3 or 4 weeks, or chosen weeks of the month (e.g. 1st and 3rd Saturday, last Friday).', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Give an end date ("until March 2027") or leave it empty to repeat with no end. Future months fill themselves — nothing to copy each month.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Changing or deleting a repeating entry updates every day that was not changed by hand.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Under "Weekdays", set the hours of each slot and a cell colour per weekday (e.g. closed Thursdays in pink). A person whose hours differ gets their own hours on their edit screen.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'On the calendar screen, a month can get a note shown under it (e.g. holiday closures), and "Print" gives the month on one A4 landscape page.', 'duty-schedule-board' ); ?></li>
			</ul>

			<h2><?php esc_html_e( '3. Adjust single days on the calendar', 'duty-schedule-board' ); ?></h2>
			<ul style="list-style:disc;margin-left:20px;">
				<li><?php esc_html_e( 'Click a day on the calendar to change that day only — for example a substitute, or closing for a holiday. Several people can be on the same slot.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Slots with a blue line come from a repeating entry; an orange line means the day was changed by hand and wins over the repeating entry.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Tick "Go back to repeating" on a changed slot to drop the change.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'Tick "Closed" for days off. Anyone assigned to a closed slot is removed when you save.', 'duty-schedule-board' ); ?></li>
				<li><?php esc_html_e( 'A month appears on the site only after you open it and press "Publish this month on the site", so visitors never take an unfinished month for the final schedule. Until then next month stays hidden, and a month that starts unpublished shows "being prepared" instead of the schedule. (Can be switched off in the settings.)', 'duty-schedule-board' ); ?></li>
			</ul>

			<h2><?php esc_html_e( '4. Several calendars', 'duty-schedule-board' ); ?></h2>
			<p><?php esc_html_e( 'Under "Calendars", add one calendar per branch or counter. People are shared; in each person\'s screen you can limit which calendars they are offered on. Add calendar="slug" to a shortcode to show that calendar; without it the default calendar is shown.', 'duty-schedule-board' ); ?></p>

			<h2><?php esc_html_e( '5. Show it on the site', 'duty-schedule-board' ); ?></h2>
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
					<tr><td><code>[duty_calendar months_ahead="2"]</code></td><td><?php esc_html_e( 'Let visitors move up to two months ahead (default: this month and next only).', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_calendar legend="no" font_switcher="no" font_size="l"]</code></td><td><?php esc_html_e( 'No colour legend, no text-size buttons, large text. Each defaults to the settings.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_calendar month="2026-09" nav="no"]</code></td><td><?php esc_html_e( 'One fixed month, without navigation.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>[duty_today calendar="hiratsuka"]</code></td><td><?php esc_html_e( 'Another calendar, picked by its slug (works on both shortcodes).', 'duty-schedule-board' ); ?></td></tr>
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
					<tr><td><code>calendar</code></td><td><?php esc_html_e( '(default calendar)', 'duty-schedule-board' ); ?></td><td><?php esc_html_e( 'Slug or ID of the calendar to show.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>template</code></td><td>default</td><td>default / inline / single</td></tr>
					<tr><td><code>title</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'front_title' ) ); ?></td><td><?php esc_html_e( 'Empty hides the heading.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>show_date</code></td><td>yes</td><td><?php esc_html_e( 'no hides the date.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>date_format</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'date_format' ) ); ?></td><td><?php esc_html_e( 'PHP date format.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>date</code></td><td><?php esc_html_e( '(today)', 'duty-schedule-board' ); ?></td><td><?php esc_html_e( 'Show a specific day, e.g. 2026-09-01.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>with_role</code></td><td>yes</td><td><?php esc_html_e( 'no drops the role prefix.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>separator</code></td><td><?php echo esc_html( Duty_Sched_Settings::get( 'separator' ) ); ?></td><td><?php esc_html_e( 'Between names.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>empty_text</code> / <code>closed_text</code></td><td>—</td><td><?php esc_html_e( 'Override the wording for this shortcode only.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>class</code></td><td>—</td><td><?php esc_html_e( 'Extra CSS class on the wrapper.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>hide_empty</code></td><td><?php esc_html_e( '(setting)', 'duty-schedule-board' ); ?></td><td><?php esc_html_e( 'yes shows only the filled slots of a day; no always shows every slot.', 'duty-schedule-board' ); ?></td></tr>
					<tr><td><code>name_style</code></td><td><?php esc_html_e( '(setting)', 'duty-schedule-board' ); ?></td><td><?php esc_html_e( 'pill puts names in a pale bubble of their category colour; band marks them with a band on the left. Also on [duty_calendar], which takes legend_position="above" or "below" too.', 'duty-schedule-board' ); ?></td></tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'In a theme template', 'duty-schedule-board' ); ?></h3>
			<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;max-width:900px;overflow:auto;">&lt;?php echo do_shortcode( '[duty_today]' ); ?&gt;</pre>

			<h2><?php esc_html_e( '6. Change the design', 'duty-schedule-board' ); ?></h2>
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
