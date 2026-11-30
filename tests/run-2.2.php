<?php
/**
 * Behaviour tests for 2.2.0 (calendars + repeating entries).
 *
 * WARNING: this DELETES every calendar entry, repeating entry and person on the site
 * before it starts. Only run it on a throw-away test site:
 *
 *   wp --exec="define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );" eval-file tests/run-2.2.php
 *
 * Without that constant it refuses to run. Not shipped in the distributed zip.
 *
 * @package duty-schedule-board
 */

// phpcs:ignoreFile

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS' ) || true !== DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS ) {
	echo "Refusing to run: these tests delete all schedule data.\n";
	echo "On a throw-away site only, run with --exec=\"define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );\"\n";
	return;
}

$GLOBALS['dsb_pass'] = 0;
$GLOBALS['dsb_fail'] = array();

function dsb_ok( $cond, $label ) {
	if ( $cond ) {
		$GLOBALS['dsb_pass']++;
	} else {
		$GLOBALS['dsb_fail'][] = $label;
	}
}

function dsb_eq( $expected, $actual, $label ) {
	dsb_ok( $expected === $actual, $label . ' — expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) );
}

global $wpdb;

$slots = Duty_Sched_Install::table_name();
$rules = Duty_Sched_Install::rules_table_name();

// ---------------------------------------------------------------- setup.
$wpdb->query( "DELETE FROM {$slots}" );
$wpdb->query( "DELETE FROM {$rules}" );
// Start without people left by other test files (counts below assume none).
foreach ( get_posts( array( 'post_type' => Duty_Sched_Staff::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old_id ) {
	wp_delete_post( $old_id, true );
}
Duty_Sched_Staff::flush();
update_option( Duty_Sched_Calendars::OPTION, array( 1 => array( 'id' => 1, 'name' => 'Main', 'slug' => 'main' ) ) );
update_option( Duty_Sched_Calendars::OPTION_DEFAULT, 1 );
Duty_Sched_Calendars::flush();
Duty_Sched_Rules::flush();

$ids = array();
foreach ( array( 'Sato', 'Suzuki', 'Takahashi', 'Gone' ) as $name ) {
	$ids[ $name ] = wp_insert_post( array( 'post_type' => 'dutysched_staff', 'post_title' => $name, 'post_status' => 'publish' ) );
}
Duty_Sched_Staff::flush();
list( $sato, $suzuki, $taka, $gone ) = array_values( $ids );

$sow = (int) get_option( 'start_of_week', 0 );

// Publishing is tested in run-edge.php; here every month counts as published.
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0 ) );

// ---------------------------------------------------------- calendars.
dsb_eq( 1, Duty_Sched_Calendars::default_id(), 'default id' );
$hira = Duty_Sched_Calendars::create( '平塚院', 'hiratsuka' );
dsb_eq( 2, $hira, 'create id' );
dsb_eq( 'hiratsuka', Duty_Sched_Calendars::get( $hira )['slug'], 'explicit slug' );
$jp = Duty_Sched_Calendars::create( '藤沢院' );
dsb_eq( 'calendar-3', Duty_Sched_Calendars::get( $jp )['slug'], 'non-latin name gets calendar-{id}' );
$dup = Duty_Sched_Calendars::create( 'Dup', 'hiratsuka' );
dsb_eq( 'hiratsuka-2', Duty_Sched_Calendars::get( $dup )['slug'], 'duplicate slug gets suffix' );
dsb_ok( is_wp_error( Duty_Sched_Calendars::create( '  ' ) ), 'empty name rejected' );
dsb_eq( $hira, Duty_Sched_Calendars::find( 'hiratsuka' )['id'], 'find by slug' );
dsb_eq( $hira, Duty_Sched_Calendars::find( (string) $hira )['id'], 'find by id' );
dsb_eq( 1, Duty_Sched_Calendars::find( '' )['id'], 'find empty = default' );
dsb_eq( null, Duty_Sched_Calendars::find( 'nope' ), 'find unknown' );
dsb_ok( true === Duty_Sched_Calendars::update( $dup, 'Dup2', 'dup' ), 'update' );
dsb_eq( 'dup', Duty_Sched_Calendars::get( $dup )['slug'], 'update slug' );
dsb_eq( 1, Duty_Sched_Calendars::resolve_id( 999 ), 'resolve unknown -> default' );

// ------------------------------------------------------- rule validation.
$bad = Duty_Sched_Rules::sanitize( array( 'start_date' => '2026-01-01' ) );
dsb_ok( is_wp_error( $bad ) && $bad->get_error_data( 'weekdays' ) === null && in_array( 'weekdays', $bad->get_error_codes(), true ), 'needs weekdays' );
dsb_ok( in_array( 'content', $bad->get_error_codes(), true ), 'needs content' );
$bad = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'repeat' => 'monthly', 'staff_ids' => array( $sato ), 'start_date' => '2026-01-01' ) );
dsb_ok( is_wp_error( $bad ) && in_array( 'month_weeks', $bad->get_error_codes(), true ), 'monthly needs weeks' );
$bad = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $sato ), 'start_date' => '2026-05-01', 'end_date' => '2026-04-01' ) );
dsb_ok( is_wp_error( $bad ) && in_array( 'end_date', $bad->get_error_codes(), true ), 'end before start' );
$bad = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( 99999 ), 'start_date' => '2026-05-01' ) );
dsb_ok( is_wp_error( $bad ) && in_array( 'content', $bad->get_error_codes(), true ), 'unknown staff only = no content' );
$good = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 3, 1, 1, 9 ), 'periods' => array( 'pm', 'am', 'x' ), 'staff_ids' => array( $suzuki, $sato ), 'is_closed' => 0, 'start_date' => '2026-05-01', 'repeat' => 'weekly-7' ) );
dsb_eq( array( 1, 3 ), $good['weekdays'], 'weekdays sorted/unique/valid' );
dsb_eq( array( 'am', 'pm' ), $good['periods'], 'periods ordered/valid' );
dsb_eq( 1, $good['interval_weeks'], 'bad interval -> 1' );
dsb_eq( array( $suzuki, $sato ), $good['staff_ids'], 'staff order kept' );
dsb_eq( null, $good['end_date'], 'no end -> null' );
$closed = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 0 ), 'periods' => array( 'all' ), 'is_closed' => 1, 'staff_ids' => array( $sato ), 'start_date' => '2026-05-01' ) );
dsb_eq( array(), $closed['staff_ids'], 'closed drops staff' );

// --------------------------------------------------------- occurs_on.
$weekly = array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'freq' => 'weekly', 'interval_weeks' => 1, 'month_weeks' => array(), 'start_date' => '2026-10-01', 'end_date' => '2027-03-31' );
dsb_ok( Duty_Sched_Rules::occurs_on( $weekly, '2026-10-06' ), 'weekly tue' );
dsb_ok( ! Duty_Sched_Rules::occurs_on( $weekly, '2026-10-07' ), 'weekly not wed' );
dsb_ok( ! Duty_Sched_Rules::occurs_on( $weekly, '2026-09-29' ), 'before start' );
dsb_ok( Duty_Sched_Rules::occurs_on( $weekly, '2027-03-30' ), 'last tue before end' );
dsb_ok( ! Duty_Sched_Rules::occurs_on( $weekly, '2027-04-06' ), 'after end' );
$weekly['end_date'] = '2026-10-13';
dsb_ok( Duty_Sched_Rules::occurs_on( $weekly, '2026-10-13' ), 'end date inclusive' );

// Every other week from Wed 2026-10-07. Week counting follows start_of_week.
$bi = array( 'weekdays' => array( 1, 3 ), 'periods' => array( 'am' ), 'freq' => 'weekly', 'interval_weeks' => 2, 'month_weeks' => array(), 'start_date' => '2026-10-07', 'end_date' => null );
dsb_ok( Duty_Sched_Rules::occurs_on( $bi, '2026-10-07' ), 'biweekly start day' );
dsb_ok( ! Duty_Sched_Rules::occurs_on( $bi, '2026-10-14' ), 'biweekly off week' );
dsb_ok( Duty_Sched_Rules::occurs_on( $bi, '2026-10-21' ), 'biweekly on week' );
dsb_ok( Duty_Sched_Rules::occurs_on( $bi, '2027-10-06' ), 'biweekly a year on (52 weeks later = even)' );
// Mon 2026-10-05: same week as the start when weeks begin on Monday, the week before when on Sunday... both before start date, so never.
dsb_ok( ! Duty_Sched_Rules::occurs_on( $bi, '2026-10-05' ), 'biweekly before start' );
// Mon 2026-10-19: with Monday weeks it is in the same week as Wed 10-21 (on).
// With Sunday weeks, Sun 10-18 starts the week -> Mon 10-19 also with 10-21 (on).
dsb_ok( Duty_Sched_Rules::occurs_on( $bi, '2026-10-19' ), 'biweekly monday of on-week' );
// Sunday matters: Sun 2026-10-18.
$bi_sun = $bi;
$bi_sun['weekdays'] = array( 0 );
$expect_sun = ( 1 === $sow ) ? false : true; // Mon-start: Sun 10-18 closes the off week; Sun-start: opens the on week.
dsb_eq( $expect_sun, Duty_Sched_Rules::occurs_on( $bi_sun, '2026-10-18' ), 'biweekly sunday follows start_of_week' );

$tri = array( 'weekdays' => array( 5 ), 'periods' => array( 'am' ), 'freq' => 'weekly', 'interval_weeks' => 3, 'month_weeks' => array(), 'start_date' => '2026-10-02', 'end_date' => null );
dsb_ok( Duty_Sched_Rules::occurs_on( $tri, '2026-10-02' ) && ! Duty_Sched_Rules::occurs_on( $tri, '2026-10-09' ) && ! Duty_Sched_Rules::occurs_on( $tri, '2026-10-16' ) && Duty_Sched_Rules::occurs_on( $tri, '2026-10-23' ), 'every 3 weeks' );

// Monthly: 2nd and last Saturday. Oct 2026: Sat 3,10,17,24,31.
$mon = array( 'weekdays' => array( 6 ), 'periods' => array( 'all' ), 'freq' => 'monthly', 'interval_weeks' => 1, 'month_weeks' => array( '2', 'L' ), 'start_date' => '2026-01-01', 'end_date' => null );
$hits = array();
foreach ( array( '03', '10', '17', '24', '31' ) as $d ) {
	if ( Duty_Sched_Rules::occurs_on( $mon, '2026-10-' . $d ) ) {
		$hits[] = $d;
	}
}
dsb_eq( array( '10', '31' ), $hits, 'monthly 2nd + last' );
$fifth = $mon;
$fifth['month_weeks'] = array( '5' );
dsb_ok( Duty_Sched_Rules::occurs_on( $fifth, '2026-10-31' ) && ! Duty_Sched_Rules::occurs_on( $fifth, '2026-11-28' ), '5th only when it exists' );
$last = $mon;
$last['month_weeks'] = array( 'L' );
dsb_ok( Duty_Sched_Rules::occurs_on( $last, '2026-11-28' ) && ! Duty_Sched_Rules::occurs_on( $last, '2026-11-21' ), 'last sat of Nov' );
$feb = array( 'weekdays' => array( 0 ), 'periods' => array( 'all' ), 'freq' => 'monthly', 'interval_weeks' => 1, 'month_weeks' => array( '4', 'L' ), 'start_date' => '2026-01-01', 'end_date' => null );
dsb_ok( Duty_Sched_Rules::occurs_on( $feb, '2026-02-22' ), 'Feb 2026 4th sun = last sun' );
dsb_eq( array( '2026-02-22', '2026-03-22', '2026-03-29' ), Duty_Sched_Rules::next_dates( $feb, '2026-02-01', 3 ), 'next_dates no duplicates' );
dsb_eq( array( '2026-10-13' ), Duty_Sched_Rules::next_dates( $weekly, '2026-10-10', 3 ), 'next_dates stops at end' );

// -------------------------------------------------- saving & expanding.
$r1 = Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1, 3 ), 'periods' => array( 'am', 'pm' ), 'staff_ids' => array( $sato ), 'note' => 'A', 'start_date' => '2026-10-01', 'end_date' => '' ) );
dsb_ok( is_int( $r1 ) && $r1 > 0, 'save rule' );
dsb_eq( null, Duty_Sched_Rules::get( $r1 )['end_date'], 'end stored as NULL' );
$r2 = Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $suzuki, $sato ), 'note' => 'B', 'start_date' => '2026-10-01', 'end_date' => '2026-12-31' ) );
$r3 = Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 3 ), 'periods' => array( 'pm' ), 'repeat' => 'monthly', 'month_weeks' => array( '3' ), 'is_closed' => 1, 'start_date' => '2026-10-01' ) );
dsb_ok( is_wp_error( Duty_Sched_Rules::save( $hira, array(), $r1 ) ), 'cannot save rule to another calendar' );

$exp = Duty_Sched_Rules::expand( 1, '2026-10-01', '2026-10-31' );
// Mon 10-05 AM: r1 (Sato) + r2 (Suzuki, Sato) -> Sato, Suzuki; notes A / B.
dsb_eq( array( $sato, $suzuki ), $exp['2026-10-05']['am']['staff_ids'], 'merge staff in rule order' );
dsb_eq( 'A / B', $exp['2026-10-05']['am']['note'], 'merge notes' );
dsb_eq( array( $sato ), $exp['2026-10-05']['pm']['staff_ids'], 'pm only r1' );
// Wed 10-21 is the 3rd Wednesday -> PM closed wins.
dsb_eq( 1, $exp['2026-10-21']['pm']['is_closed'], 'closed rule' );
dsb_eq( array(), $exp['2026-10-21']['pm']['staff_ids'], 'closed wins over staff' );
dsb_eq( array( $sato ), $exp['2026-10-14']['pm']['staff_ids'], '2nd wed not closed' );
dsb_ok( ! isset( $exp['2026-10-06'] ), 'tuesday empty' );
$exp_jan = Duty_Sched_Rules::expand( 1, '2027-01-04', '2027-01-04' );
dsb_eq( array( $sato ), $exp_jan['2027-01-04']['am']['staff_ids'], 'r2 ended, r1 continues' );
$far = Duty_Sched_Data::get_day( '2030-06-03' ); // Monday, years later.
dsb_eq( array( $sato ), $far['am']['staff_ids'], 'open-ended rule years later' );

// ------------------------------------------------ one-day changes.
$d = '2026-10-07'; // Wed: r1 Sato am+pm.
dsb_ok( Duty_Sched_Data::save_slot( $d, 'am', array( $sato ), 0, 'A' ), 'save same as rule' );
dsb_eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'same as rule -> no row' );
Duty_Sched_Data::save_slot( $d, 'am', array( $sato, $gone ), 0, 'A' );
wp_delete_post( $gone, true );
Duty_Sched_Staff::flush();
dsb_eq( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'different -> row' );
Duty_Sched_Data::save_slot( $d, 'am', array( $sato, $gone ), 0, 'A' );
dsb_eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'deleted staff ignored when comparing' );
Duty_Sched_Data::save_slot( $d, 'am', array( $taka ), 0, '' );
$det = Duty_Sched_Data::get_range_detail( 1, $d, $d );
dsb_eq( 'entry', $det[ $d ]['am']['source'], 'override source' );
dsb_eq( array( $sato ), $det[ $d ]['am']['base']['staff_ids'], 'override keeps base' );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( $d )['am']['staff_ids'], 'override wins' );
dsb_eq( 'rule', $det[ $d ]['pm']['source'], 'pm still rule' );
Duty_Sched_Data::save_slot( $d, 'pm', array(), 0, '' );
dsb_eq( Duty_Sched_Data::empty_slot(), Duty_Sched_Data::get_day( $d )['pm'], 'emptied rule day -> cancelled' );
dsb_eq( '2', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'empty row stored' );
Duty_Sched_Data::revert_slot( $d, 'pm' );
dsb_eq( array( $sato ), Duty_Sched_Data::get_day( $d )['pm']['staff_ids'], 'revert -> rule again' );
Duty_Sched_Data::save_slot( '2026-10-06', 'am', array(), 0, '' );
dsb_eq( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'empty on non-rule day -> no row' );
Duty_Sched_Data::save_slot( '2026-10-06', 'am', array( $taka, $sato ), 1, 'x' );
dsb_eq( array(), Duty_Sched_Data::get_day( '2026-10-06' )['am']['staff_ids'], 'closed entry drops staff' );

// Rule edits reach untouched days only.
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1, 3 ), 'periods' => array( 'am', 'pm' ), 'staff_ids' => array( $suzuki ), 'note' => 'A', 'start_date' => '2026-10-01' ), $r1 );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( '2026-10-14' )['pm']['staff_ids'], 'rule change reaches untouched day' );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( $d )['am']['staff_ids'], 'rule change keeps override' );

// clear_month removes changes only; rules stay.
Duty_Sched_Data::clear_month( 2026, 10 );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( $d )['am']['staff_ids'], 'clear month -> back to rule' );
dsb_eq( array(), Duty_Sched_Data::get_day( '2026-10-06' ), 'clear month removes plain entries' );

// copy_from_previous_month keeps rule days rowless.
Duty_Sched_Data::save_slot( '2026-10-06', 'am', array( $taka ), 0, '' ); // 1st Tue.
Duty_Sched_Data::copy_from_previous_month( 2026, 11 );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( '2026-11-03' )['am']['staff_ids'], 'copy plain entry' );
dsb_eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date = '2026-11-02'" ), 'copy: rule days stay rowless' );

// ------------------------------------------------ hand entries made before a rule.
$hc = Duty_Sched_Calendars::create( 'Hand', 'hand' );
Duty_Sched_Data::save_slot( '2026-12-15', 'am', array( $sato ), 0, '', $hc ); // Tue, no rule yet.
Duty_Sched_Data::save_slot( '2026-12-22', 'am', array(), 1, '年末', $hc );
Duty_Sched_Rules::save( $hc, array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $sato ), 'start_date' => '2026-10-01' ) );
dsb_eq( '2', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $hc ) ), 'adding a rule keeps earlier hand entries' );
dsb_eq( 1, Duty_Sched_Data::get_day( '2026-12-22', $hc )['am']['is_closed'], 'hand closed day wins over new rule' );
$hr = Duty_Sched_Rules::get_for_calendar( $hc );
Duty_Sched_Rules::save( $hc, array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $suzuki ), 'start_date' => '2026-10-01' ), $hr[0]['id'] );
dsb_eq( array( $sato ), Duty_Sched_Data::get_day( '2026-12-15', $hc )['am']['staff_ids'], 'hand entry kept after rule edit' );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( '2026-12-08', $hc )['am']['staff_ids'], 'untouched day follows edit' );
dsb_eq( 'entry', Duty_Sched_Data::get_range_detail( $hc, '2026-12-15', '2026-12-15' )['2026-12-15']['am']['source'], 'hand entry shown as one-day change' );
Duty_Sched_Calendars::delete( $hc );

// ------------------------------------------------ calendars are separate.
dsb_eq( array(), Duty_Sched_Data::get_day( '2026-10-14', $hira ), 'other calendar empty' );
Duty_Sched_Rules::save( $hira, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'staff_ids' => array( $taka ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Data::save_slot( '2026-10-15', 'am', array( $sato ), 0, '', $hira );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( '2026-10-14', $hira )['am']['staff_ids'], 'hira rule' );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( '2026-10-14' )['am']['staff_ids'], 'main unaffected' );
dsb_eq( array(), Duty_Sched_Data::get_day( '2026-10-15' ), 'main has no hira entry' );
dsb_ok( true === Duty_Sched_Rules::has_rules( $hira ) && false === Duty_Sched_Rules::has_rules( $jp ), 'has_rules' );

// Staff limited to calendars.
update_post_meta( $taka, Duty_Sched_Staff::META_CALENDARS, array( $hira ) );
dsb_eq( array( $sato, $suzuki ), wp_list_pluck( Duty_Sched_Staff::get_for_calendar( 1 ), 'ID' ), 'staff limited away from main' );
dsb_eq( 3, count( Duty_Sched_Staff::get_for_calendar( $hira ) ), 'staff on hira' );
update_post_meta( $taka, Duty_Sched_Staff::META_CALENDARS, array( 999 ) );
dsb_eq( array(), Duty_Sched_Staff::calendar_ids( $taka ), 'deleted calendar ids ignored' );

// --------------------------------------------------------- shortcodes.
wp_set_current_user( 0 );
$out = do_shortcode( '[duty_today date="2026-10-14" calendar="hiratsuka"]' );
dsb_ok( false !== strpos( $out, 'Takahashi' ) && false !== strpos( $out, 'dsb-cal-hiratsuka' ), 'today with calendar' );
$out = do_shortcode( '[duty_today date="2026-10-14"]' );
dsb_ok( false !== strpos( $out, 'Suzuki' ) && false === strpos( $out, 'Takahashi' ) && false !== strpos( $out, 'dsb-cal-main' ), 'today default calendar' );
dsb_eq( '', do_shortcode( '[duty_today calendar="nope"]' ), 'unknown calendar silent for visitors' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admin[0]->ID );
dsb_ok( false !== strpos( do_shortcode( '[duty_calendar calendar="nope"]' ), 'dsb-error' ), 'unknown calendar shown to editors' );
wp_set_current_user( 0 );
$out = do_shortcode( '[duty_calendar month="2026-10" calendar="hiratsuka"]' );
dsb_ok( false !== strpos( $out, 'id="dutysched-calendar-hiratsuka"' ), 'calendar anchor per slug' );
dsb_ok( substr_count( $out, 'Takahashi' ) === 4, 'rule fills Oct Wednesdays (4)' );
$out = do_shortcode( '[duty_calendar month="2026-10"]' );
dsb_ok( false !== strpos( $out, 'id="dutysched-calendar"' ), 'default calendar anchor unchanged' );
$out = do_shortcode( '[today_doctors date="2026-10-14" with_title="no"]' );
dsb_ok( false !== strpos( $out, 'Suzuki' ), 'legacy shortcode' );

// ------------------------------------------------ change from a date on.
$sp_cal = Duty_Sched_Calendars::create( 'Split', 'split' );
$sp = Duty_Sched_Rules::save( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $sato ), 'start_date' => '2026-10-07' ) );
// Biweekly Wed from 10-07: on 10-07, 10-21, 11-04, 11-18, 12-02 ...
$new = Duty_Sched_Rules::save_from( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $suzuki ), 'start_date' => '2000-01-01' ), $sp, '2026-11-11' );
dsb_ok( is_int( $new ) && $new !== $sp, 'split creates new rule' );
dsb_eq( '2026-11-10', Duty_Sched_Rules::get( $sp )['end_date'], 'old rule ends day before' );
dsb_eq( '2026-11-11', Duty_Sched_Rules::get( $new )['start_date'], 'new rule starts on from' );
dsb_eq( array( $sato ), Duty_Sched_Data::get_day( '2026-11-04', $sp_cal )['am']['staff_ids'], 'past keeps old staff' );
dsb_eq( array(), Duty_Sched_Data::get_day( '2026-11-11', $sp_cal ), 'off-week stays off after split (parity kept)' );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( '2026-11-18', $sp_cal )['am']['staff_ids'], 'new staff on next on-week' );
dsb_eq( array( $suzuki ), Duty_Sched_Data::get_day( '2027-06-02', $sp_cal )['am']['staff_ids'], 'parity kept months later' );
// Whole-period edit of the new rule with same start keeps its anchor.
Duty_Sched_Rules::save( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $taka ), 'start_date' => '2026-11-11' ), $new );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( '2026-11-18', $sp_cal )['am']['staff_ids'], 'whole edit keeps anchor' );
// from <= start: plain edit, no new rule.
$count = count( Duty_Sched_Rules::get_for_calendar( $sp_cal ) );
Duty_Sched_Rules::save_from( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $sato ), 'start_date' => '2026-01-01' ), $new, '2026-11-01' );
dsb_eq( $count, count( Duty_Sched_Rules::get_for_calendar( $sp_cal ) ), 'from before start = plain edit' );
dsb_eq( '2026-11-11', Duty_Sched_Rules::get( $new )['start_date'], 'plain edit keeps start' );
// Validation errors leave everything as it was.
$err = Duty_Sched_Rules::save_from( $sp_cal, array( 'weekdays' => array(), 'periods' => array( 'am' ), 'staff_ids' => array( $sato ) ), $new, '2027-01-06' );
dsb_ok( is_wp_error( $err ), 'split validates' );
dsb_eq( null, Duty_Sched_Rules::get( $new )['end_date'], 'failed split does not end old rule' );
// Override on a future day that equals the new content is tidied away.
Duty_Sched_Data::save_slot( '2027-01-13', 'am', array( $taka ), 0, '', $sp_cal ); // 2027-01-13 is an on-week; differs from sato -> row.
dsb_eq( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $sp_cal ) ), 'override stored' );
Duty_Sched_Rules::save_from( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $taka ), 'start_date' => '' ), $new, '2027-01-01' );
dsb_eq( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $sp_cal ) ), 'hand-set day kept even when rule now matches' );
// ...so a later rule change does not reach it.
$sp_now = Duty_Sched_Rules::get_for_calendar( $sp_cal );
$sp_now = end( $sp_now );
Duty_Sched_Rules::save_from( $sp_cal, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $sato ), 'start_date' => '' ), $sp_now['id'], '2027-01-01' );
dsb_eq( array( $taka ), Duty_Sched_Data::get_day( '2027-01-13', $sp_cal )['am']['staff_ids'], 'hand-set day survives rule changes' );
dsb_eq( array( $sato ), Duty_Sched_Data::get_day( '2027-01-27', $sp_cal )['am']['staff_ids'], 'other days follow the rule' );
Duty_Sched_Data::revert_slot( '2027-01-13', 'am', $sp_cal );
// Stop from a date.
$sp_rules = Duty_Sched_Rules::get_for_calendar( $sp_cal );
$last     = end( $sp_rules );
dsb_ok( true === Duty_Sched_Rules::end_from( $last['id'], '2027-03-01' ), 'end_from' );
dsb_eq( '2027-02-28', Duty_Sched_Rules::get( $last['id'] )['end_date'], 'end_from sets end' );
dsb_eq( array(), Duty_Sched_Data::get_day( '2027-03-10', $sp_cal ), 'nothing after end' );
dsb_eq( array( $sato ), Duty_Sched_Data::get_day( '2027-02-24', $sp_cal )['am']['staff_ids'], 'kept before end' );
Duty_Sched_Rules::end_from( $last['id'], '2026-01-01' );
dsb_eq( null, Duty_Sched_Rules::get( $last['id'] ), 'end before start deletes' );
// A blank override on a day the rules no longer fill is tidied.
Duty_Sched_Data::save_slot( '2026-10-21', 'am', array(), 0, '', $sp_cal ); // blanks sato.
dsb_eq( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $sp_cal ) ), 'blank override stored' );
Duty_Sched_Rules::delete( $sp );
dsb_eq( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $sp_cal ) ), 'blank override pruned after rule delete' );

// Names follow staff order, not rule order.
wp_update_post( array( 'ID' => $taka, 'menu_order' => -5 ) );
Duty_Sched_Staff::flush();
Duty_Sched_Rules::save( $sp_cal, array( 'weekdays' => array( 5 ), 'periods' => array( 'am' ), 'staff_ids' => array( $sato ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Rules::save( $sp_cal, array( 'weekdays' => array( 5 ), 'periods' => array( 'am' ), 'staff_ids' => array( $taka ), 'start_date' => '2026-10-01' ) );
dsb_eq( array( $taka, $sato ), Duty_Sched_Data::get_day( '2026-10-16', $sp_cal )['am']['staff_ids'], 'merged names in staff order' );
wp_update_post( array( 'ID' => $taka, 'menu_order' => 0 ) );
Duty_Sched_Staff::flush();

// Month navigation is per calendar, and visitors see this month and next only.
// (Publishing is tested in run-edge.php; here every month counts as published.)
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0 ) );
$this_ym = Duty_Sched_Data::month_from_now( 0 )->format( 'Y-m' );
$next_ym = Duty_Sched_Data::month_from_now( 1 )->format( 'Y-m' );
$far_ym  = Duty_Sched_Data::month_from_now( 5 )->format( 'Y-m' );
$past_ym = Duty_Sched_Data::month_from_now( -3 )->format( 'Y-m' );
$label   = function ( $ym ) {
	return wp_date( __( 'F Y', 'duty-schedule-board' ), ( new DateTimeImmutable( $ym . '-01 12:00:00', wp_timezone() ) )->getTimestamp() );
};
$month_of = function ( $html ) {
	return preg_match( '#<p class="dsb-calendar__month">(.*?)</p>#', $html, $m ) ? $m[1] : '';
};

$_GET = array( 'dutysched_month' => $next_ym );
$out  = do_shortcode( '[duty_calendar calendar="split"]' );
dsb_ok( false !== strpos( $out, 'dutysched_month_split=' ) && false !== strpos( $out, 'dutysched_month=' . $next_ym ), 'nav keeps other calendar month' );
dsb_eq( esc_html( $label( $this_ym ) ), $month_of( $out ), 'other calendar month param ignored' );
dsb_ok( false === strpos( $out, 'dsb-calendar__nav--prev" href' ) && false !== strpos( $out, 'dsb-calendar__nav--none' ), 'no link before this month' );

$_GET = array( 'dutysched_month_split' => $next_ym );
$out  = do_shortcode( '[duty_calendar calendar="split"]' );
dsb_eq( esc_html( $label( $next_ym ) ), $month_of( $out ), 'own month param used' );
dsb_ok( false !== strpos( $out, '#dutysched-calendar-split' ), 'anchor per calendar' );
dsb_ok( false !== strpos( $out, 'dsb-calendar__nav--prev" href' ) && false === strpos( $out, 'dsb-calendar__nav--next" href' ), 'next month: back link only' );
dsb_eq( esc_html( $label( $this_ym ) ), $month_of( do_shortcode( '[duty_calendar]' ) ), 'default calendar not moved by split param' );

$_GET = array( 'dutysched_month' => $far_ym );
dsb_eq( esc_html( $label( $next_ym ) ), $month_of( do_shortcode( '[duty_calendar]' ) ), 'far future clamped to next month' );
$_GET = array( 'dutysched_month' => $past_ym );
dsb_eq( esc_html( $label( $this_ym ) ), $month_of( do_shortcode( '[duty_calendar]' ) ), 'past clamped to this month' );
$_GET = array( 'dutysched_month' => $far_ym );
dsb_eq( esc_html( $label( $far_ym ) ), $month_of( do_shortcode( '[duty_calendar months_ahead="6"]' ) ), 'months_ahead widens the range' );
$_GET = array();
dsb_eq( esc_html( $label( $past_ym ) ), $month_of( do_shortcode( '[duty_calendar month="' . $past_ym . '"]' ) ), 'fixed month attribute not limited' );
Duty_Sched_Calendars::delete( $sp_cal );

// ------------------------------------------------------------ deleting.
dsb_ok( true === Duty_Sched_Calendars::set_default( $hira ), 'set default' );
dsb_eq( $hira, Duty_Sched_Calendars::find( '' )['id'], 'new default used' );
dsb_ok( is_wp_error( Duty_Sched_Calendars::delete( $hira ) ), 'default calendar cannot be deleted' );
Duty_Sched_Calendars::set_default( 1 );
dsb_ok( true === Duty_Sched_Calendars::delete( $hira ), 'delete calendar' );
dsb_eq( 1, Duty_Sched_Calendars::default_id(), 'default unchanged after deleting another' );
dsb_eq( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $hira ) ), 'entries deleted with calendar' );
dsb_eq( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$rules} WHERE calendar_id = %d", $hira ) ), 'rules deleted with calendar' );
Duty_Sched_Calendars::delete( $jp );
Duty_Sched_Calendars::delete( $dup );
dsb_ok( is_wp_error( Duty_Sched_Calendars::delete( 1 ) ), 'last calendar kept' );

dsb_ok( Duty_Sched_Rules::delete( $r3 ), 'delete rule' );
dsb_eq( 0, Duty_Sched_Data::get_day( '2026-10-21' )['pm']['is_closed'], 'deleted closed rule no longer applies' );

// ------------------------------------------------------------- cleanup.
$wpdb->query( "DELETE FROM {$slots}" );
$wpdb->query( "DELETE FROM {$rules}" );
foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}

Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 1 ) );

$total = $GLOBALS['dsb_pass'] + count( $GLOBALS['dsb_fail'] );
echo 'TZ=' . wp_timezone_string() . ' start_of_week=' . $sow . ' : ' . $GLOBALS['dsb_pass'] . '/' . $total . " passed\n";
foreach ( $GLOBALS['dsb_fail'] as $f ) {
	echo '  FAIL: ' . $f . "\n";
}
