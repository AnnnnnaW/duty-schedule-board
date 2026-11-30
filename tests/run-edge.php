<?php
/**
 * Edge-case tests: calendar maths checked against PHP's own date handling,
 * slot modes, deleted people, escaping, calendars, copy/clear and shortcodes.
 *
 * WARNING: deletes every calendar entry and repeating entry on the site.
 * Only on a throw-away site:
 *
 *   wp --exec="define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );" eval-file tests/run-edge.php
 *
 * Not shipped in the distributed zip.
 *
 * @package duty-schedule-board
 */

// phpcs:ignoreFile

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS' ) || true !== DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS ) {
	echo "Refusing to run: these tests delete all schedule data.\n";
	return;
}

$GLOBALS['e_pass'] = 0;
$GLOBALS['e_fail'] = array();

$ok = function ( $cond, $label ) {
	if ( $cond ) {
		$GLOBALS['e_pass']++;
	} else {
		$GLOBALS['e_fail'][] = $label;
	}
};
$eq = function ( $expected, $actual, $label ) use ( $ok ) {
	$ok( $expected === $actual, $label . ' — expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) );
};

global $wpdb;
$slots = Duty_Sched_Install::table_name();
$rules = Duty_Sched_Install::rules_table_name();

$reset = function () use ( $wpdb, $slots, $rules ) {
	$wpdb->query( "DELETE FROM {$slots}" );
	$wpdb->query( "DELETE FROM {$rules}" );
	update_option( Duty_Sched_Calendars::OPTION, array( 1 => array( 'id' => 1, 'name' => 'Main', 'slug' => 'main' ) ) );
	update_option( Duty_Sched_Calendars::OPTION_DEFAULT, 1 );
	Duty_Sched_Calendars::flush();
	Duty_Sched_Rules::flush();
	Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1 ) );
};
$reset();

$people = array();
foreach ( array( 'Aoki', 'Baba', 'Chiba', 'Doi' ) as $i => $n ) {
	$people[ $n ] = wp_insert_post( array( 'post_type' => 'dutysched_staff', 'post_title' => $n, 'post_status' => 'publish', 'menu_order' => $i ) );
}
Duty_Sched_Staff::flush();
list( $aoki, $baba, $chiba, $doi ) = array_values( $people );

$rule = function ( $over ) {
	return array_merge(
		array(
			'id' => 0, 'calendar_id' => 1, 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'freq' => 'weekly',
			'interval_weeks' => 1, 'month_weeks' => array(), 'staff_ids' => array(), 'is_closed' => 0, 'note' => '',
			'start_date' => '2024-01-01', 'end_date' => null, 'anchor_date' => null,
		),
		$over
	);
};

$dow_names = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' );

// ============================================================ calendar maths.

// Monthly nth / last weekday vs PHP's "first monday of" / "last monday of", 2024–2030 (incl. leap Feb 2024, 2028).
$bad = array();
for ( $y = 2024; $y <= 2030; $y++ ) {
	for ( $m = 1; $m <= 12; $m++ ) {
		$ym = sprintf( '%04d-%02d', $y, $m );
		foreach ( range( 0, 6 ) as $dow ) {
			$expected = array();
			foreach ( array( 'first' => '1', 'second' => '2', 'third' => '3', 'fourth' => '4', 'fifth' => '5', 'last' => 'L' ) as $word => $key ) {
				$d = new DateTimeImmutable( "{$word} {$dow_names[ $dow ]} of {$ym}", new DateTimeZone( 'UTC' ) );
				if ( $d->format( 'Y-m' ) === $ym ) { // "fifth" may spill into the next month.
					$expected[ $key ][] = $d->format( 'Y-m-d' );
				}
			}
			foreach ( $expected as $key => $dates ) {
				$r      = $rule( array( 'weekdays' => array( $dow ), 'freq' => 'monthly', 'month_weeks' => array( (string) $key ), 'start_date' => '2024-01-01' ) );
				$actual = array();
				$days   = (int) Duty_Sched_Data::month_start( $y, $m )->format( 't' );
				for ( $day = 1; $day <= $days; $day++ ) {
					$date = sprintf( '%s-%02d', $ym, $day );
					if ( Duty_Sched_Rules::occurs_on( $r, $date ) ) {
						$actual[] = $date;
					}
				}
				if ( $actual !== $dates ) {
					$bad[] = "$ym {$dow_names[$dow]} $key";
				}
			}
			// No "fifth" in this month -> the rule never fires.
			if ( ! isset( $expected['5'] ) ) {
				$r = $rule( array( 'weekdays' => array( $dow ), 'freq' => 'monthly', 'month_weeks' => array( '5' ) ) );
				for ( $day = 29; $day <= (int) Duty_Sched_Data::month_start( $y, $m )->format( 't' ); $day++ ) {
					if ( Duty_Sched_Rules::occurs_on( $r, sprintf( '%s-%02d', $ym, $day ) ) ) {
						$bad[] = "$ym {$dow_names[$dow]} 5 spurious";
					}
				}
			}
		}
	}
}
$eq( array(), array_slice( $bad, 0, 5 ), 'monthly nth/last weekday matches PHP for 2024–2030' );

// Every N weeks: consecutive occurrences are exactly 7N days apart, over 3 years and every start weekday.
$bad = array();
foreach ( array( 2, 3, 4 ) as $n ) {
	foreach ( range( 0, 6 ) as $dow ) {
		foreach ( array( '2025-12-29', '2026-02-26', '2026-03-07' ) as $start ) {
			$r     = $rule( array( 'weekdays' => array( $dow ), 'interval_weeks' => $n, 'start_date' => $start ) );
			$dates = Duty_Sched_Rules::next_dates( $r, $start, 60 );
			for ( $i = 1; $i < count( $dates ); $i++ ) {
				$gap = ( strtotime( $dates[ $i ] . ' UTC' ) - strtotime( $dates[ $i - 1 ] . ' UTC' ) ) / 86400;
				if ( 7 * $n !== (int) $gap ) {
					$bad[] = "n=$n dow=$dow start=$start gap=$gap at {$dates[$i]}";
					break;
				}
			}
			if ( ! $dates || $dates[0] < $start || ( strtotime( $dates[0] . ' UTC' ) - strtotime( $start . ' UTC' ) ) / 86400 >= 7 * $n ) {
				$bad[] = "n=$n dow=$dow start=$start first=" . ( $dates ? $dates[0] : 'none' );
			}
		}
	}
}
$eq( array(), array_slice( $bad, 0, 5 ), 'every N weeks keeps an exact rhythm across years' );

// Two weekdays in one every-other-week rule fire in the same week (as the site defines a week).
$sow = (int) get_option( 'start_of_week', 0 );
$r   = $rule( array( 'weekdays' => array( 1, 5 ), 'interval_weeks' => 2, 'start_date' => '2026-10-05' ) ); // Mon.
$ok( Duty_Sched_Rules::occurs_on( $r, '2026-10-05' ) && Duty_Sched_Rules::occurs_on( $r, '2026-10-09' ), 'Mon+Fri same on-week' );
$ok( ! Duty_Sched_Rules::occurs_on( $r, '2026-10-12' ) && ! Duty_Sched_Rules::occurs_on( $r, '2026-10-16' ), 'Mon+Fri same off-week' );

// DST weeks in America/Los_Angeles etc. do not matter: dates only.
$r = $rule( array( 'weekdays' => array( 0 ), 'start_date' => '2026-03-01' ) );
$eq( array( '2026-03-01', '2026-03-08', '2026-03-15' ), Duty_Sched_Rules::next_dates( $r, '2026-03-01', 3 ), 'weekly across US DST start' );
$r = $rule( array( 'weekdays' => array( 0 ), 'interval_weeks' => 2, 'start_date' => '2026-10-25' ) );
$eq( array( '2026-10-25', '2026-11-08', '2026-11-22' ), Duty_Sched_Rules::next_dates( $r, '2026-10-25', 3 ), 'biweekly across US DST end' );

// Year end and leap day.
$r = $rule( array( 'weekdays' => array( 4 ), 'start_date' => '2027-12-23' ) );
$eq( array( '2027-12-23', '2027-12-30', '2028-01-06' ), Duty_Sched_Rules::next_dates( $r, '2027-12-20', 3 ), 'weekly across New Year' );
$r = $rule( array( 'weekdays' => array( 2 ), 'start_date' => '2028-02-29', 'end_date' => '2028-02-29' ) );
$eq( array( '2028-02-29' ), Duty_Sched_Rules::next_dates( $r, '2028-01-01', 5 ), 'single-day rule on 29 Feb' );
$r = $rule( array( 'weekdays' => array( 2 ), 'start_date' => '2028-03-01', 'end_date' => '2028-02-29' ) );
$eq( array(), Duty_Sched_Rules::next_dates( $r, '2028-01-01', 5 ), 'end before start never fires' );

// ============================================================ validation.
$s = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( '1', 'x', '7', '-1', 1 ), 'periods' => array( 'am', 'AM', 'zz' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-01-01' ) );
$eq( array( 1 ), is_wp_error( $s ) ? 'err' : $s['weekdays'], 'weekday junk filtered' ); // 'x' -> 0 would be Sunday: see below.
$ok( ! is_wp_error( Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 0 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-01-01' ) ) ), 'Sunday (0) accepted' );
$ok( is_wp_error( Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-02-30' ) ) ), '30 Feb rejected' );
$ok( is_wp_error( Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '26-1-1' ) ) ), 'short date rejected' );
$s = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'note' => '  <b>予約のみ</b>  ', 'start_date' => '2026-01-01' ) );
$eq( '予約のみ', is_wp_error( $s ) ? 'err' : $s['note'], 'note stripped of tags and trimmed; note alone is enough' );
$s = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'note' => str_repeat( 'あ', 150 ), 'start_date' => '2026-01-01' ) );
$eq( 100, is_wp_error( $s ) ? -1 : mb_strlen( $s['note'] ), 'multibyte note clipped to 100' );
$s = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 6 ), 'periods' => array( 'am' ), 'repeat' => 'monthly', 'month_weeks' => array( 'l', '9', 'L', '2' ), 'is_closed' => 1, 'start_date' => '2026-01-01' ) );
$eq( array( '2', 'L' ), is_wp_error( $s ) ? 'err' : $s['month_weeks'], 'month weeks normalised and ordered' );
$s = Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 6 ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'month_weeks' => array( '1' ), 'is_closed' => 1, 'start_date' => '2026-01-01' ) );
$eq( array(), is_wp_error( $s ) ? 'err' : $s['month_weeks'], 'month weeks dropped for weekly rules' );

// ============================================================ slot modes.
$reset();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1 ), 'periods' => array( 'pm' ), 'staff_ids' => array( $baba ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Data::save_slot( '2026-10-12', 'am', array( $chiba ), 0, '', 1 );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_ALLDAY, 'enable_group' => 1, 'load_css' => 1 ) );
Duty_Sched_Rules::flush();
$day = Duty_Sched_Data::get_day( '2026-10-05' );
$eq( array( $aoki, $baba ), isset( $day['all'] ) ? $day['all']['staff_ids'] : 'missing', 'AM/PM rules show as one slot in all-day mode' );
$out = do_shortcode( '[duty_today date="2026-10-05"]' );
$ok( false !== strpos( $out, 'Aoki' ) && false !== strpos( $out, 'Baba' ), 'all-day [duty_today] shows the rule people' );
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 3 ), 'periods' => array( 'all' ), 'staff_ids' => array( $doi ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1 ) );
Duty_Sched_Rules::flush();
$day = Duty_Sched_Data::get_day( '2026-10-07' );
$ok( isset( $day['am'], $day['pm'] ) && array( $doi ) === $day['am']['staff_ids'] && array( $doi ) === $day['pm']['staff_ids'], 'all-day rule shows in both AM and PM' );
$eq( array( $chiba ), Duty_Sched_Data::get_day( '2026-10-12' )['am']['staff_ids'], 'AM override kept through mode switches' );

// ============================================================ people.
$reset();
$ghost = wp_insert_post( array( 'post_type' => 'dutysched_staff', 'post_title' => 'Ghost', 'post_status' => 'publish' ) );
$draft = wp_insert_post( array( 'post_type' => 'dutysched_staff', 'post_title' => 'Drafty', 'post_status' => 'draft' ) );
Duty_Sched_Staff::flush();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $ghost, $aoki ), 'start_date' => '2026-10-01' ) );
$ok( is_wp_error( Duty_Sched_Rules::sanitize( array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $draft ), 'start_date' => '2026-10-01' ) ) ), 'draft person cannot be the only one in a rule' );
wp_delete_post( $ghost, true );
Duty_Sched_Staff::flush();
$out = do_shortcode( '[duty_today date="2026-10-06"]' );
$ok( false === strpos( $out, 'Ghost' ) && false !== strpos( $out, 'Aoki' ), 'deleted person disappears from display' );
Duty_Sched_Data::save_slot( '2026-10-13', 'am', array( $aoki ), 0, '', 1 );
$eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots}" ), 'rule with a deleted person still matches the day (no stray row)' );
$eq( array(), Duty_Sched_Staff::get_display_names( array( $draft ) ), 'draft person not displayed' );

// Staff role prefix and order.
update_post_meta( $baba, Duty_Sched_Staff::META_ROLE, '院長' );
$out = do_shortcode( '[duty_today date="2026-10-20" template="inline"]' );
Duty_Sched_Data::save_slot( '2026-10-20', 'am', array( $baba ), 0, '', 1 );
$ok( false !== strpos( do_shortcode( '[duty_today date="2026-10-20"]' ), '院長 Baba' ), 'role prefix shown' );
$ok( false === strpos( do_shortcode( '[duty_today date="2026-10-20" with_role="no"]' ), '院長' ), 'with_role="no"' );
$ok( false === strpos( do_shortcode( '[today_doctors date="2026-10-20" with_title="no"]' ), '院長' ), 'legacy with_title="no"' );
delete_post_meta( $baba, Duty_Sched_Staff::META_ROLE );

// ============================================================ escaping.
$evil = wp_insert_post( array( 'post_type' => 'dutysched_staff', 'post_title' => 'Eve</script><script>alert(1)</script><!--', 'post_status' => 'publish' ) );
Duty_Sched_Staff::flush();
Duty_Sched_Data::save_slot( '2026-10-21', 'am', array( $evil ), 0, '<img src=x onerror=alert(2)>', 1 );
$cal_id = Duty_Sched_Calendars::create( 'X<svg onload=alert(3)>', 'evil' );
$out    = do_shortcode( '[duty_calendar month="2026-10"]' ) . do_shortcode( '[duty_today date="2026-10-21"]' ) . do_shortcode( '[duty_calendar calendar="evil" class="a b&quot;onmouseover=x"]' );
$ok( false === strpos( $out, '<script>alert' ) && false === strpos( $out, '<img src=x' ) && false === strpos( $out, '<svg' ), 'front output escaped' );
$ok( false === strpos( $out, '"onmouseover' ) && preg_match( '#class="dsb-calendar[^"]* a bquotonmouseoverx[^"]*"#', $out ) === 1, 'class attribute: several classes, sanitised' );
wp_delete_post( $evil, true );
Duty_Sched_Staff::flush();
Duty_Sched_Calendars::delete( $cal_id );

// ============================================================ calendars.
$reset();
$eq( 'calendar-2', Duty_Sched_Calendars::get( Duty_Sched_Calendars::create( '123' ) )['slug'], 'numeric name -> calendar-{id}' );
$id = Duty_Sched_Calendars::create( 'Shop', 'My Shop!' );
$eq( 'my-shop', Duty_Sched_Calendars::get( $id )['slug'], 'slug sanitised' );
Duty_Sched_Calendars::update( $id, 'Shop', '' );
$eq( 'shop', Duty_Sched_Calendars::get( $id )['slug'], 'empty slug -> from name' );
$eq( null, Duty_Sched_Calendars::find( 'MY-SHOP' ), 'slug lookup is exact' );
$ok( is_wp_error( Duty_Sched_Calendars::delete( 1 ) ), 'default calendar cannot be deleted' );
Duty_Sched_Calendars::set_default( $id );
$ok( true === Duty_Sched_Calendars::delete( 1 ), 'old default deletable after switching' );
$eq( $id, Duty_Sched_Calendars::default_id(), 'default stays' );
$ok( false === Duty_Sched_Calendars::set_default( 999 ), 'unknown default refused' );
$ok( false === Duty_Sched_Data::save_slot( '2026-10-01', 'am', array( $aoki ), 0, '', 1 ), 'write to deleted calendar refused' );
$ok( true === Duty_Sched_Data::save_slot( '2026-10-01', 'am', array( $aoki ), 0, '', 0 ), 'calendar 0 writes to default' );
$eq( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$slots} WHERE calendar_id = %d", $id ) ), 'written to the default' );
$ok( is_wp_error( Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-10-01' ) ) ), 'rule for deleted calendar refused' );
$ok( is_wp_error( Duty_Sched_Calendars::update( 1, 'x', 'x' ) ), 'update deleted calendar refused' );

// First calendar name from a site title with entities.
$reset();
delete_option( Duty_Sched_Calendars::OPTION );
delete_option( Duty_Sched_Calendars::OPTION_DEFAULT );
$old_name = get_option( 'blogname' );
update_option( 'blogname', 'A &amp; B &lt;Clinic&gt;' );
Duty_Sched_Calendars::ensure_default();
$eq( 'A & B', Duty_Sched_Calendars::get( 1 )['name'], 'first calendar name decodes entities and drops tags' );
update_option( 'blogname', $old_name );

// Staff limited to calendars.
$reset();
$two = Duty_Sched_Calendars::create( 'Two', 'two' );
update_post_meta( $chiba, Duty_Sched_Staff::META_CALENDARS, array( $two ) );
$ok( ! in_array( $chiba, wp_list_pluck( Duty_Sched_Staff::get_for_calendar( 1 ), 'ID' ), true ), 'limited person not offered on other calendar' );
Duty_Sched_Data::save_slot( '2026-10-02', 'am', array( $chiba ), 0, '', 1 ); // Still allowed by hand (e.g. a one-off cover).
$ok( false !== strpos( do_shortcode( '[duty_today date="2026-10-02"]' ), 'Chiba' ), 'but still shown when assigned' );
delete_post_meta( $chiba, Duty_Sched_Staff::META_CALENDARS );

// ============================================================ copy / clear.
$reset();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 1 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-09-01' ) );
Duty_Sched_Data::save_slot( '2026-09-08', 'am', array( $baba ), 0, '', 1 );   // 2nd Tue, no rule.
Duty_Sched_Data::save_slot( '2026-09-14', 'am', array(), 0, '', 1 );          // 2nd Mon: blank override of the rule.
Duty_Sched_Data::save_slot( '2026-09-29', 'pm', array( $chiba ), 0, '', 1 );  // 5th Tue: no 5th Tue in Oct? (Oct has 4 Tue? -> 6,13,20,27) none.
Duty_Sched_Data::copy_from_previous_month( 2026, 10, 1 );
$eq( array( $baba ), Duty_Sched_Data::get_day( '2026-10-13' )['am']['staff_ids'], 'copy: 2nd Tue -> 2nd Tue' );
$eq( Duty_Sched_Data::empty_slot(), Duty_Sched_Data::get_day( '2026-10-12' )['am'], 'copy: blanked Monday stays blanked' );
$eq( array( $aoki ), Duty_Sched_Data::get_day( '2026-10-05' )['am']['staff_ids'], 'copy: rule days unaffected' );
$eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date = '2026-10-05'" ), 'copy: no row for rule-equal day' );
$eq( '2', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date BETWEEN '2026-10-01' AND '2026-10-31'" ), 'copy: only the two real changes' );
$two = Duty_Sched_Calendars::create( 'Two', 'two' );
Duty_Sched_Data::save_slot( '2026-10-13', 'am', array( $doi ), 0, '', $two );
Duty_Sched_Data::clear_month( 2026, 10, 1 );
$eq( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date BETWEEN '2026-10-01' AND '2026-10-31'" ), 'clear: other calendar untouched' );
$eq( '3', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date < '2026-10-01'" ), 'clear: other months untouched (3 September rows)' );
$eq( 0, Duty_Sched_Data::copy_from_previous_month( 2026, 10, 999 ), 'copy into unknown calendar refused' );

// ============================================================ save_slot details.
$reset();
$ok( false === Duty_Sched_Data::save_slot( '2026-10-01', 'evening', array( $aoki ), 0 ), 'unknown period refused' );
$ok( false === Duty_Sched_Data::save_slot( '2026-13-01', 'am', array( $aoki ), 0 ), 'invalid date refused' );
Duty_Sched_Data::save_slot( '2026-10-01', 'am', '3,3,0,-1,' . $aoki, 0 );
$eq( array( 3, $aoki ), Duty_Sched_Data::normalize_ids( $wpdb->get_var( "SELECT staff_ids FROM {$slots} WHERE slot_date = '2026-10-01'" ) ), 'ids normalised (dupes/zero/negative)' );
Duty_Sched_Data::save_slot( '2026-10-02', 'am', array( $aoki ), 1, 'x' );
$eq( array( 'staff_ids' => '', 'is_closed' => '1' ), $wpdb->get_row( "SELECT staff_ids, is_closed FROM {$slots} WHERE slot_date = '2026-10-02'", ARRAY_A ), 'closed slot drops people' );
Duty_Sched_Data::save_slot( '2026-10-02', 'am', array(), 0, '' );
$eq( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$slots} WHERE slot_date = '2026-10-02'" ), 'emptied day without rule leaves no row' );

// get_range_detail across a year boundary.
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 4 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-12-01' ) );
$det = Duty_Sched_Data::get_range_detail( 1, '2026-12-28', '2027-01-03' );
$ok( isset( $det['2026-12-31'] ) && ! isset( $det['2027-01-01'] ) && isset( Duty_Sched_Data::get_range_detail( 1, '2027-01-07', '2027-01-07' )['2027-01-07'] ), 'range across New Year (Thu 31 Dec, Thu 7 Jan)' );

// ============================================================ shortcodes.
$reset();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 0, 1, 2, 3, 4, 5, 6 ), 'periods' => array( 'am', 'pm' ), 'is_closed' => 1, 'note' => '休診', 'start_date' => '2026-01-01' ) );
$out = do_shortcode( '[duty_today date="2026-10-01" template="single"]' );
$ok( false !== strpos( $out, 'is-closed' ) && false !== strpos( $out, '休診' ), 'single template: all closed + note' );
$out = do_shortcode( '[duty_today date="not-a-date" title=""]' );
$ok( false === strpos( $out, 'dsb-today__title' ), 'empty title hides heading; bad date falls back to today' );
$out = do_shortcode( '[duty_calendar month="2026-10" nav="no"]' );
$ok( false === strpos( $out, 'dsb-calendar__nav' ), 'fixed month without navigation' );
$ok( 31 === substr_count( $out, 'is-closed-day' ), 'every closed day marked' );
$out = do_shortcode( '[duty_calendar month="2026-13"]' );
$ok( false !== strpos( $out, 'dsb-calendar__month' ), 'invalid fixed month falls back to this month' );
$_GET = array( 'dutysched_month' => '9999-99' );
$ok( false !== strpos( do_shortcode( '[duty_calendar]' ), Duty_Sched_Data::format_date( Duty_Sched_Data::month_from_now( 0 )->format( 'Y-m-d' ), __( 'F Y', 'duty-schedule-board' ) ) ), 'junk month param -> this month' );
$_GET = array();
$ok( false === strpos( do_shortcode( '[duty_calendar months_ahead="0"]' ), 'dsb-calendar__nav--next" href' ), 'months_ahead="0": no next link' );
$ok( false !== strpos( do_shortcode( '[duty_calendar months_ahead="-3"]' ), 'dsb-calendar__month' ), 'negative months_ahead tolerated' );

// One person per line in the calendar.
$reset();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 3 ), 'periods' => array( 'am' ), 'staff_ids' => array( $doi, $aoki, $chiba, $baba ), 'start_date' => '2026-10-01' ) );
$out = do_shortcode( '[duty_calendar month="2026-10"]' );
$ok( preg_match( '#<span class="dsb-calendar__person">Aoki</span>\s*<span class="dsb-calendar__person">Baba</span>\s*<span class="dsb-calendar__person">Chiba</span>\s*<span class="dsb-calendar__person">Doi</span>#', $out ), 'four people, one per line, in staff order' );
$ok( false === strpos( $out, 'Aoki、' ) && false === strpos( $out, 'Aoki, ' ), 'no separator between people' );

// ============================================================ publishing months.
$reset();
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 1 ) );
$two   = Duty_Sched_Calendars::create( 'Two', 'two' );
$prev  = Duty_Sched_Data::month_from_now( -1 )->format( 'Y-m' );
$now   = Duty_Sched_Data::month_from_now( 0 )->format( 'Y-m' );
$next  = Duty_Sched_Data::month_from_now( 1 )->format( 'Y-m' );
$after = Duty_Sched_Data::month_from_now( 2 )->format( 'Y-m' );
$today = Duty_Sched_Data::today();
Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 0, 1, 2, 3, 4, 5, 6 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => $prev . '-01' ) );
$month_of = function ( $html ) {
	return preg_match( '#<p class="dsb-calendar__month">(.*?)</p>#', $html, $m ) ? $m[1] : '';
};
$label = function ( $ym ) {
	return esc_html( Duty_Sched_Data::format_date( $ym . '-01', __( 'F Y', 'duty-schedule-board' ) ) );
};
$pending = function ( $html ) {
	return false !== strpos( $html, 'dsb-pending' );
};

// A month that starts unpublished shows "being prepared", not the names.
$ok( ! Duty_Sched_Calendars::is_month_visible( 1, $now ), 'unpublished current month not visible' );
$ok( Duty_Sched_Calendars::is_month_visible( 1, $prev ), 'past month counts as visible (history)' );
$out = do_shortcode( '[duty_calendar]' );
$ok( $pending( $out ) && false === strpos( $out, 'Aoki' ) && false === strpos( $out, 'dsb-calendar__table' ), 'calendar: being prepared, no names' );
$eq( $label( $now ), $month_of( $out ), 'calendar: month label still shown' );
$ok( false !== strpos( $out, Duty_Sched_Settings::get( 'pending_text' ) ), 'calendar: pending text' );
$out = do_shortcode( '[duty_today]' );
$ok( $pending( $out ) && false === strpos( $out, 'Aoki' ), '[duty_today]: being prepared, no names' );
$ok( false !== strpos( do_shortcode( '[duty_today template="inline" pending_text="準備中"]' ), '準備中' ), 'pending_text attribute' );
$ok( false !== strpos( do_shortcode( '[duty_today date="' . $prev . '-15"]' ), 'Aoki' ), 'past date still shown' );
$ok( ! $pending( do_shortcode( '[duty_calendar month="' . $now . '"]' ) ), 'fixed month="" is not limited' );
$eq( array( 1, $two ), wp_list_pluck( Duty_Sched_Calendars::pending_this_month(), 'id' ), 'both calendars listed as pending' );

// Publishing this month shows it.
Duty_Sched_Calendars::set_published( 1, $now, true );
$out = do_shortcode( '[duty_calendar]' );
$ok( ! $pending( $out ) && false !== strpos( $out, 'Aoki' ), 'published current month shown' );
$ok( false !== strpos( do_shortcode( '[duty_today]' ), 'Aoki' ), '[duty_today] shown once published' );
$ok( $pending( do_shortcode( '[duty_calendar calendar="two"]' ) ), 'other calendar still being prepared' );
$eq( array( $two ), wp_list_pluck( Duty_Sched_Calendars::pending_this_month(), 'id' ), 'only the other calendar pending' );

// Next months.
$ok( ! Duty_Sched_Calendars::is_month_visible( 1, $next ), 'next month hidden until published' );
$ok( false === strpos( $out, 'dsb-calendar__nav--next" href' ), 'no link to an unpublished month' );
$_GET = array( 'dutysched_month' => $next );
$eq( $label( $now ), $month_of( do_shortcode( '[duty_calendar]' ) ), 'URL to unpublished month shows this month' );
$_GET = array();
$ok( Duty_Sched_Calendars::set_published( 1, $next, true ), 'publish next month' );
$ok( Duty_Sched_Calendars::is_published( 1, $next ) && ! Duty_Sched_Calendars::is_published( $two, $next ), 'published per calendar' );
$_GET = array( 'dutysched_month' => $next );
$eq( $label( $next ), $month_of( do_shortcode( '[duty_calendar]' ) ), 'published month reachable' );
$_GET = array( 'dutysched_month_two' => $next );
$eq( $label( $now ), $month_of( do_shortcode( '[duty_calendar calendar="two"]' ) ), 'other calendar still hidden' );
$_GET = array();
// Current month unpublished but next published: next is reachable, this month says "being prepared".
Duty_Sched_Calendars::set_published( $two, $next, true );
$out = do_shortcode( '[duty_calendar calendar="two"]' );
$ok( $pending( $out ) && false !== strpos( $out, 'dsb-calendar__nav--next" href' ), 'pending this month can still link to a published next month' );
// months_ahead=2 stops at the first unpublished month.
Duty_Sched_Calendars::set_published( 1, $after, true );
Duty_Sched_Calendars::set_published( 1, $next, false );
$_GET = array( 'dutysched_month' => $after );
$eq( $label( $now ), $month_of( do_shortcode( '[duty_calendar months_ahead="2"]' ) ), 'a gap stops the range' );
Duty_Sched_Calendars::set_published( 1, $next, true );
$eq( $label( $after ), $month_of( do_shortcode( '[duty_calendar months_ahead="2"]' ) ), 'both published: two months ahead' );
$_GET = array();
$ok( false === Duty_Sched_Calendars::set_published( 1, '2026-13', true ) && false === Duty_Sched_Calendars::set_published( 999, $next, true ), 'bad month / calendar refused' );
// Old months are dropped from the list on the next change; the current one is kept.
$all = get_option( Duty_Sched_Calendars::OPTION );
$all[1]['published'][] = '2001-01';
update_option( Duty_Sched_Calendars::OPTION, $all );
Duty_Sched_Calendars::flush();
Duty_Sched_Calendars::set_published( 1, $next, true );
$ok( ! in_array( '2001-01', Duty_Sched_Calendars::get( 1 )['published'], true ) && Duty_Sched_Calendars::is_published( 1, $now ), 'past months pruned, current kept' );
Duty_Sched_Calendars::update( 1, 'Renamed', 'main' );
$ok( Duty_Sched_Calendars::is_published( 1, $next ), 'rename keeps published months' );
$three = Duty_Sched_Calendars::create( 'Three', 'three' );
$ok( ! Duty_Sched_Calendars::is_published( $three, $now ), 'a new calendar starts unpublished' );
// Switching publishing off shows everything.
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0 ) );
$ok( Duty_Sched_Calendars::is_month_visible( $three, $now ) && Duty_Sched_Calendars::is_month_visible( $three, $next ), 'publishing off: all visible' );
$ok( ! $pending( do_shortcode( '[duty_calendar calendar="three"]' ) ), 'publishing off: no pending text' );
$eq( array(), Duty_Sched_Calendars::pending_this_month(), 'publishing off: nothing pending' );
// Saved settings without the key (older installs) default to on.
update_option( Duty_Sched_Settings::OPTION, array( 'slot_mode' => '' ) );
Duty_Sched_Settings::flush();
$ok( Duty_Sched_Settings::requires_publish(), 'default for existing installs: publishing on' );

// ============================================================ colours, links, hide-empty, font size.
$reset();
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'hide_empty' => 1, 'font_switcher' => 1, 'font_size' => 'm' ) );
$t_int = wp_insert_term( 'Internal', 'dutysched_group' );
$t_gi  = wp_insert_term( 'GI', 'dutysched_group' );
$t_int = is_wp_error( $t_int ) ? (int) get_term_by( 'name', 'Internal', 'dutysched_group' )->term_id : (int) $t_int['term_id'];
$t_gi  = is_wp_error( $t_gi ) ? (int) get_term_by( 'name', 'GI', 'dutysched_group' )->term_id : (int) $t_gi['term_id'];
update_term_meta( $t_int, Duty_Sched_Staff::TERM_COLOR, '#2b6cb0' );
update_term_meta( $t_gi, Duty_Sched_Staff::TERM_COLOR, '#e67e22' );
wp_set_object_terms( $aoki, array( $t_int ), 'dutysched_group' );
wp_set_object_terms( $baba, array( $t_int, $t_gi ), 'dutysched_group' );
wp_set_object_terms( $chiba, array( $t_gi ), 'dutysched_group' );
update_post_meta( $baba, Duty_Sched_Staff::META_COLOR_TERM, $t_gi );
update_post_meta( $aoki, Duty_Sched_Staff::META_URL, 'https://example.com/dr/aoki/' );
update_post_meta( $doi, Duty_Sched_Staff::META_URL, 'javascript:alert(1)' );

$eq( '#2b6cb0', Duty_Sched_Staff::color_group( $aoki )['color'], 'colour from the category' );
$eq( 'GI', Duty_Sched_Staff::color_group( $baba )['name'], 'chosen category wins when in several' );
$eq( null, Duty_Sched_Staff::color_group( $doi ), 'no category -> no colour' );
update_term_meta( $t_gi, Duty_Sched_Staff::TERM_COLOR, 'red' );
$eq( '', Duty_Sched_Staff::term_color( $t_gi ), 'invalid colour ignored' );
update_term_meta( $t_gi, Duty_Sched_Staff::TERM_COLOR, '#e67e22' );

Duty_Sched_Data::save_slot( '2026-12-01', 'am', array( $aoki, $baba, $doi ), 0, '', 1 );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$ok( false !== strpos( $out, '--dsb-person-color:#2b6cb0' ) && false !== strpos( $out, '--dsb-person-color:#e67e22' ), 'bands in [duty_today]' );
$ok( false !== strpos( $out, 'href="https://example.com/dr/aoki/"' ), 'profile link' );
$ok( false === strpos( $out, 'javascript:' ), 'unsafe URL dropped' );
$ok( preg_match( '#<span class="dsb-today__staff"[^>]*>Doi</span>#', $out ) === 1, 'no colour, no link -> plain name' );
$out = do_shortcode( '[duty_today date="2026-12-01" template="inline"]' );
$ok( substr_count( $out, 'dsb-inline__staff' ) === 3 && false !== strpos( $out, 'https://example.com/dr/aoki/' ), 'inline template: people' );
$out = do_shortcode( '[duty_today date="2026-12-01" template="single"]' );
$ok( substr_count( $out, 'dsb-single__staff' ) === 3, 'single template: people' );

// Legend: each category once, only colours in use.
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( substr_count( $out, 'dsb-legend__item' ) === 2 && false !== strpos( $out, '>Internal</li>' ) && false !== strpos( $out, '>GI</li>' ), 'legend lists both categories once' );
$ok( false === strpos( do_shortcode( '[duty_calendar month="2026-12" legend="no"]' ), 'dsb-legend' ), 'legend="no"' );
wp_set_object_terms( $chiba, array(), 'dutysched_group' );
$ok( substr_count( do_shortcode( '[duty_calendar month="2026-12"]' ), 'dsb-legend__item' ) === 2, 'legend unchanged by people not shown' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 0, 'load_css' => 1, 'require_publish' => 0 ) );
Duty_Sched_Staff::flush();
$ok( null === Duty_Sched_Staff::color_group( $aoki ) && false === strpos( do_shortcode( '[duty_calendar month="2026-12"]' ), 'dsb-legend' ), 'categories off: no colours, no legend' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'hide_empty' => 1, 'font_switcher' => 1 ) );

// Hide empty slots.
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( preg_match( '#<td[^>]*>\s*<span class="dsb-calendar__day">1<span[^>]*>[^<]*</span></span>\s*<span class="dsb-calendar__slot dsb-calendar__slot--am[^"]*">#', $out ) === 1, 'day 1: morning shown' );
$ok( preg_match( '#dsb-calendar__slot--am[\s\S]*?Doi[\s\S]*?</span>\s*</span>\s*</td>#', $out ) === 1, 'day 1: no afternoon row' );
$ok( preg_match( '#<span class="dsb-calendar__day">2<span[\s\S]*?slot--am[\s\S]*?slot--pm[\s\S]*?</td>#', $out ) === 1, 'empty day keeps both slots' );
$ok( preg_match( '#<span class="dsb-calendar__day">1<span[\s\S]*?slot--am[\s\S]*?slot--pm[\s\S]*?<span class="dsb-calendar__day">2<#', do_shortcode( '[duty_calendar month="2026-12" hide_empty="no"]' ) ) === 1, 'hide_empty="no" keeps the afternoon' );
Duty_Sched_Data::save_slot( '2026-12-02', 'pm', array(), 1, '', 1 );
$cell2 = preg_match( '#<span class="dsb-calendar__day">2<span[\s\S]*?</td>#', do_shortcode( '[duty_calendar month="2026-12"]' ), $m2 ) ? $m2[0] : '';
$ok( false !== strpos( $cell2, 'slot--pm' ) && false !== strpos( $cell2, 'is-closed' ) && false === strpos( $cell2, 'slot--am' ), 'closed afternoon counts as filled; empty morning hidden' );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$ok( substr_count( $out, 'dsb-today__row ' ) === 1, '[duty_today] shows only the morning' );
$ok( substr_count( do_shortcode( '[duty_today date="2026-12-01" hide_empty="no"]' ), 'dsb-today__row ' ) === 2, '[duty_today] hide_empty="no"' );
$ok( substr_count( do_shortcode( '[duty_today date="2026-12-03"]' ), 'dsb-today__row ' ) === 2, 'all-empty day keeps both rows' );

// Font size.
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( false !== strpos( $out, 'class="dsb-calendar dsb-size-m' ) && substr_count( $out, 'dsb-fontsize__btn' ) === 3 && false !== strpos( $out, 'data-dsb-size="m" aria-pressed="true"' ), 'switcher with medium default' );
$ok( false !== strpos( do_shortcode( '[duty_calendar month="2026-12" font_size="l"]' ), 'dsb-size-l' ), 'font_size attribute' );
$ok( false === strpos( do_shortcode( '[duty_calendar month="2026-12" font_switcher="no"]' ), 'dsb-fontsize' ), 'font_switcher="no"' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'hide_empty' => 1, 'font_switcher' => 0, 'font_size' => 's' ) );
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( false !== strpos( $out, 'dsb-size-s' ) && false === strpos( $out, 'dsb-fontsize' ), 'settings: small, no switcher' );

// Name style (bubble / band) and legend position.
$eq( '#c5dcf0', Duty_Sched_Template::tint( '#3c8acd' ), 'tint mixes with white' );
$eq( '#ffffff', Duty_Sched_Template::tint( '#fff', 0 ), 'tint: short form, amount 0' );
$eq( '', Duty_Sched_Template::tint( 'red' ), 'tint: invalid colour' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'hide_empty' => 1, 'font_switcher' => 1 ) );
$eq( 'pill', Duty_Sched_Settings::get( 'name_style' ), 'name_style defaults to pill' );
$eq( 'below', Duty_Sched_Settings::get( 'legend_position' ), 'legend defaults to below' );
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( false !== strpos( $out, 'dsb-names-pill' ) && false !== strpos( $out, '--dsb-person-tint:#' ), 'pill class and tint' );
$ok( strpos( $out, 'dsb-calendar__foot' ) > strpos( $out, '</table>' ) && false === strpos( substr( $out, 0, strpos( $out, '<table' ) ), 'dsb-legend' ), 'legend below the table' );
$out = do_shortcode( '[duty_calendar month="2026-12" legend_position="above" name_style="band"]' );
$ok( false !== strpos( $out, 'dsb-names-band' ) && strpos( $out, 'dsb-legend' ) < strpos( $out, '<table' ) && false === strpos( $out, 'dsb-calendar__foot' ), 'attributes: band, legend above' );
$out = do_shortcode( '[duty_calendar month="2026-12" name_style="x" legend_position="x"]' );
$ok( false !== strpos( $out, 'dsb-names-pill' ) && false !== strpos( $out, 'dsb-calendar__foot' ), 'invalid attributes fall back to settings' );
$ok( false !== strpos( do_shortcode( '[duty_today date="2026-12-01" name_style="band"]' ), 'dsb-names-band' ) && false !== strpos( do_shortcode( '[duty_today date="2026-12-01"]' ), 'dsb-names-pill' ), '[duty_today] name_style' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'name_style' => 'band', 'legend_position' => 'above' ) );
$raw = get_option( Duty_Sched_Settings::OPTION );
$ok( 'band' === $raw['name_style'] && 'above' === $raw['legend_position'], 'settings: band, above stored' );
$out = do_shortcode( '[duty_calendar month="2026-12"]' );
$ok( false !== strpos( $out, 'dsb-names-band' ) && false === strpos( $out, 'dsb-calendar__foot' ), 'settings: band, above used' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 0, 'name_style' => 'pill', 'legend_position' => 'below' ) );
$raw = get_option( Duty_Sched_Settings::OPTION );
$ok( '' === $raw['name_style'] && '' === $raw['legend_position'], 'defaults stored empty' );
Duty_Sched_Settings::update( array( 'slot_mode' => Duty_Sched_Settings::MODE_AM_PM, 'enable_group' => 1, 'load_css' => 1, 'require_publish' => 1, 'hide_empty' => 1, 'font_switcher' => 1 ) );
delete_post_meta( $aoki, Duty_Sched_Staff::META_URL );
delete_post_meta( $doi, Duty_Sched_Staff::META_URL );
wp_delete_term( $t_int, 'dutysched_group' );
wp_delete_term( $t_gi, 'dutysched_group' );

// ============================================================ overrides survive.
$reset();
Duty_Sched_Data::save_slot( '2026-12-15', 'am', array( $aoki ), 0, '', 1 );
$r = Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $aoki ), 'start_date' => '2026-10-01' ) );
Duty_Sched_Rules::delete( $r );
$eq( array( $aoki ), Duty_Sched_Data::get_day( '2026-12-15' )['am']['staff_ids'], 'hand entry survives rule add + delete' );
$r = Duty_Sched_Rules::save( 1, array( 'weekdays' => array( 2 ), 'periods' => array( 'am' ), 'staff_ids' => array( $baba ), 'start_date' => '2026-10-01' ) );
$eq( 1, Duty_Sched_Rules::count_overrides( Duty_Sched_Rules::get( $r ), '2026-10-01' ), 'override counted for the rule' );
$eq( 0, Duty_Sched_Rules::count_overrides( Duty_Sched_Rules::get( $r ), '2027-01-01' ), 'past overrides not counted' );

// ============================================================ cleanup.
$reset();
foreach ( array_merge( array_values( $people ), array( $draft ) ) as $pid ) {
	wp_delete_post( $pid, true );
}
foreach ( Duty_Sched_Calendars::all() as $c ) {
	if ( 1 !== (int) $c['id'] ) {
		Duty_Sched_Calendars::delete( $c['id'] );
	}
}

$total = $GLOBALS['e_pass'] + count( $GLOBALS['e_fail'] );
echo 'edge TZ=' . wp_timezone_string() . ' start_of_week=' . get_option( 'start_of_week' ) . ' : ' . $GLOBALS['e_pass'] . '/' . $total . " passed\n";
foreach ( $GLOBALS['e_fail'] as $f ) {
	echo '  FAIL: ' . $f . "\n";
}
