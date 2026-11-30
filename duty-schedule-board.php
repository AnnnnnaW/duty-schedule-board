<?php
/**
 * Plugin Name:       Duty Schedule Board
 * Plugin URI:        https://github.com/AnnnnnaW/duty-schedule-board
 * Description:       Register who is on duty each day on a monthly calendar, then show today's staff — or the whole month — anywhere with a shortcode. Works for clinics, shops, schools, support desks and anything else with a daily rota.
 * Version:           2.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Anna Arakawa
 * Author URI:        https://github.com/AnnnnnaW/duty-schedule-board
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       duty-schedule-board
 * Domain Path:       /languages
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DUTYSCHED_VERSION', '2.2.0' );
define( 'DUTYSCHED_PLUGIN_FILE', __FILE__ );
define( 'DUTYSCHED_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DUTYSCHED_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-install.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-settings.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-calendars.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-rules.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-staff.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-data.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-days.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-template.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-calendar.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-rules.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-calendars.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-week.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-settings.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/admin/class-duty-sched-admin-help.php';
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-shortcodes.php';

// Self-hosted updates from GitHub Releases.
// Remove this file and this require if the plugin is ever published on wordpress.org.
require_once DUTYSCHED_PLUGIN_DIR . 'includes/class-duty-sched-updater.php';

register_activation_hook( __FILE__, array( 'Duty_Sched_Install', 'activate' ) );

add_action( 'init', 'dutysched_load_textdomain', 0 );
/**
 * Load translations. Kept on init so nothing translates too early.
 */
function dutysched_load_textdomain() {
	load_plugin_textdomain(
		'duty-schedule-board',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);
}

add_action( 'plugins_loaded', 'dutysched_bootstrap' );
/**
 * Boot the plugin.
 */
function dutysched_bootstrap() {
	Duty_Sched_Install::maybe_upgrade();
	Duty_Sched_Staff::init();
	Duty_Sched_Admin::init();
	Duty_Sched_Shortcodes::init();

	if ( class_exists( 'Duty_Sched_Updater' ) ) {
		Duty_Sched_Updater::init();
	}
}
