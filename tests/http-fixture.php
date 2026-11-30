<?php
/**
 * Puts a throw-away site into the state tests/http-tests.js expects:
 * two calendars (茅ヶ崎院 "main", 平塚院 "hiratsuka"), a few people, a
 * Monday rule, this month published on both, a page with both calendars,
 * and the users author1 / editor1 (password "pass").
 *
 * WARNING: deletes every calendar entry, repeating entry, person and category.
 *
 *   wp --exec="define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );" eval-file tests/http-fixture.php
 *
 * Prints the page URL to pass to http-tests.js as DSB_PAGE.
 *
 * @package duty-schedule-board
 */

// phpcs:ignoreFile

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS' ) || true !== DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS ) {
	echo "Refusing to run: this deletes all schedule data.\n";
	return;
}

global $wpdb;
$wpdb->query( 'DELETE FROM ' . Duty_Sched_Install::table_name() );
$wpdb->query( 'DELETE FROM ' . Duty_Sched_Install::rules_table_name() );
foreach ( get_posts( array( 'post_type' => Duty_Sched_Staff::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
foreach ( get_terms( array( 'taxonomy' => Duty_Sched_Staff::TAXONOMY, 'hide_empty' => false ) ) as $t ) {
	wp_delete_term( $t->term_id, Duty_Sched_Staff::TAXONOMY );
}

update_option(
	Duty_Sched_Calendars::OPTION,
	array(
		1 => array( 'id' => 1, 'name' => '茅ヶ崎院', 'slug' => 'main', 'published' => array() ),
		2 => array( 'id' => 2, 'name' => '平塚院', 'slug' => 'hiratsuka', 'published' => array() ),
	)
);
update_option( Duty_Sched_Calendars::OPTION_DEFAULT, 1 );
delete_option( Duty_Sched_Days::OPTION_COLORS );
delete_option( Duty_Sched_Days::OPTION_NOTES );
Duty_Sched_Calendars::flush();
Duty_Sched_Settings::update( array( 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 1, 'hide_empty' => 1, 'font_switcher' => 1 ) );

$staff = array();
foreach ( array( '佐藤', '鈴木', '高橋', '</script><script>alert(9)</script>' ) as $i => $name ) {
	$staff[ $name ] = wp_insert_post( array( 'post_type' => Duty_Sched_Staff::POST_TYPE, 'post_title' => $name, 'post_status' => 'publish', 'menu_order' => $i ) );
}
Duty_Sched_Staff::flush();

$from = Duty_Sched_Data::month_from_now( -1 )->format( 'Y-m-01' );
foreach ( array( 1, 2 ) as $cal ) {
	Duty_Sched_Rules::save( $cal, array( 'weekdays' => array( '1' ), 'periods' => array( 'am' ), 'repeat' => 'weekly-1', 'staff_ids' => array( $staff['佐藤'] ), 'start_date' => $from ) );
	Duty_Sched_Calendars::set_published( $cal, Duty_Sched_Data::this_month(), true );
}

foreach ( array( 'author1' => 'author', 'editor1' => 'editor' ) as $login => $role ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'pass', 'role' => $role, 'user_email' => $login . '@example.com' ) );
	} else {
		wp_set_password( 'pass', $user->ID );
		$user->set_role( $role );
	}
}

$page = get_page_by_path( 'dsb-http-test' );
$post = array(
	'post_type'    => 'page',
	'post_name'    => 'dsb-http-test',
	'post_title'   => 'DSB http test',
	'post_status'  => 'publish',
	'post_content' => "<h2>茅ヶ崎院</h2>\n[duty_calendar]\n<h2>平塚院</h2>\n[duty_calendar calendar=\"hiratsuka\"]",
);
if ( $page ) {
	$post['ID'] = $page->ID;
}
$id = wp_insert_post( $post );
echo '/?page_id=' . $id . "\n";
