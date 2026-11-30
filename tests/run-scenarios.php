<?php
/**
 * Registration scenarios: a month filled the way people really fill it in
 * (repeating entries, one-day changes, people with and without categories,
 * colours, links, restricted calendars, drafts, deletions), then every day
 * checked on the site in each display setting.
 *
 * WARNING: deletes every calendar entry and repeating entry on the site.
 * Only on a throw-away site:
 *
 *   wp --exec="define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );" eval-file tests/run-scenarios.php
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

$GLOBALS['s_pass'] = 0;
$GLOBALS['s_fail'] = array();

$ok = function ( $cond, $label ) {
	if ( $cond ) {
		$GLOBALS['s_pass']++;
	} else {
		$GLOBALS['s_fail'][] = $label;
	}
};
$eq = function ( $expected, $actual, $label ) use ( $ok ) {
	$ok( $expected === $actual, $label . ' — expected ' . wp_json_encode( $expected, JSON_UNESCAPED_UNICODE ) . ', got ' . wp_json_encode( $actual, JSON_UNESCAPED_UNICODE ) );
};

/* ------------------------------------------------------------------
 * Clean slate
 * ------------------------------------------------------------------ */
global $wpdb;
$wpdb->query( 'DELETE FROM ' . Duty_Sched_Install::table_name() );
$wpdb->query( 'DELETE FROM ' . Duty_Sched_Install::rules_table_name() );
foreach ( get_posts( array( 'post_type' => Duty_Sched_Staff::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
foreach ( get_terms( array( 'taxonomy' => Duty_Sched_Staff::TAXONOMY, 'hide_empty' => false ) ) as $t ) {
	wp_delete_term( $t->term_id, Duty_Sched_Staff::TAXONOMY );
}
update_option( Duty_Sched_Calendars::OPTION, array( 1 => array( 'id' => 1, 'name' => '茅ヶ崎院', 'slug' => 'main' ) ) );
update_option( Duty_Sched_Calendars::OPTION_DEFAULT, 1 );
Duty_Sched_Calendars::flush();
Duty_Sched_Rules::flush();
$settings = function ( $extra = array() ) {
	Duty_Sched_Settings::update(
		array_merge(
			array(
				'slot_mode'       => Duty_Sched_Settings::MODE_AM_PM,
				'enable_group'    => 1,
				'load_css'        => 1,
				'require_publish' => 0,
				'hide_empty'      => 1,
				'font_switcher'   => 1,
			),
			$extra
		)
	);
	Duty_Sched_Rules::flush();
};
$settings();
$hira = Duty_Sched_Calendars::create( '平塚院', 'hira' );

/* ------------------------------------------------------------------
 * Categories and people
 * ------------------------------------------------------------------ */
$cat = function ( $name, $color ) {
	$t = wp_insert_term( $name, Duty_Sched_Staff::TAXONOMY );
	if ( $color ) {
		update_term_meta( $t['term_id'], Duty_Sched_Staff::TERM_COLOR, $color );
	}
	return (int) $t['term_id'];
};
$t_int  = $cat( '内科', '#3b82f6' );
$t_gi   = $cat( '消化器', '#22c55e' );
$t_surg = $cat( '外科', '' ); // No colour.

$order  = 0;
$person = function ( $name, $args = array() ) use ( &$order ) {
	$id = wp_insert_post(
		array(
			'post_type'   => Duty_Sched_Staff::POST_TYPE,
			'post_title'  => $name,
			'post_status' => isset( $args['status'] ) ? $args['status'] : 'publish',
			'menu_order'  => $order++,
		)
	);
	if ( ! empty( $args['role'] ) ) {
		update_post_meta( $id, Duty_Sched_Staff::META_ROLE, $args['role'] );
	}
	if ( ! empty( $args['url'] ) ) {
		update_post_meta( $id, Duty_Sched_Staff::META_URL, $args['url'] );
	}
	if ( ! empty( $args['cats'] ) ) {
		wp_set_object_terms( $id, $args['cats'], Duty_Sched_Staff::TAXONOMY );
	}
	if ( ! empty( $args['color_term'] ) ) {
		update_post_meta( $id, Duty_Sched_Staff::META_COLOR_TERM, $args['color_term'] );
	}
	if ( ! empty( $args['calendars'] ) ) {
		update_post_meta( $id, Duty_Sched_Staff::META_CALENDARS, $args['calendars'] );
	}
	return $id;
};

$A = $person( '青木', array( 'role' => '院長', 'url' => 'https://example.com/doctor/#aoki', 'cats' => array( $t_int ) ) );
$B = $person( '馬場', array( 'cats' => array( $t_int, $t_gi ), 'color_term' => $t_gi ) ); // Two categories, picks GI.
$C = $person( '千葉', array( 'cats' => array( $t_gi ) ) );
$D = $person( '土井' ); // No category.
$E = $person( '江藤', array( 'cats' => array( $t_surg ) ) ); // Category without colour.
$F = $person( '<b>藤井</b> & "F"', array( 'cats' => array( $t_int ), 'url' => 'javascript:alert(1)' ) );
$G = $person( '後藤', array( 'status' => 'draft' ) );
$H = $person( '原' );
$I = $person( '井上', array( 'cats' => array( $t_surg, $t_int ), 'calendars' => array( $hira ) ) ); // Only on 平塚院; first coloured category is 内科.
Duty_Sched_Staff::flush();

/* ------------------------------------------------------------------
 * Helpers
 * ------------------------------------------------------------------ */
$rule = function ( $cal, $data ) use ( $ok ) {
	$data = array_merge( array( 'repeat' => 'weekly-1', 'start_date' => '2026-11-01', 'staff_ids' => array() ), $data );
	$id   = Duty_Sched_Rules::save( $cal, $data );
	$ok( ! is_wp_error( $id ), 'rule saved: ' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) . ( is_wp_error( $id ) ? ' — ' . $id->get_error_message() : '' ) );
	return is_wp_error( $id ) ? 0 : $id;
};
// As the day dialog saves: the same as the rules leaves no row.
$day = function ( $date, $period, $ids, $closed = 0, $note = '', $cal = 1 ) {
	return Duty_Sched_Data::save_slot( $date, $period, $ids, $closed, $note, $cal );
};
$row_count = function ( $date, $cal = 1 ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Duty_Sched_Install::table_name() . ' WHERE calendar_id = %d AND slot_date = %s', $cal, $date ) );
};

// Every rendered piece of HTML must be balanced and must never leak raw markup.
$audit = function ( $html, $label ) use ( $ok ) {
	foreach ( array( 'span', 'div', 'td', 'tr', 'li', 'ul', 'a', 'p', 'dl', 'dt', 'dd', 'table' ) as $tag ) {
		$open  = preg_match_all( '#<' . $tag . '[\s>]#', $html );
		$close = substr_count( $html, '</' . $tag . '>' );
		$ok( $open === $close, "$label: <$tag> balanced ($open/$close)" );
	}
	$ok( false === strpos( $html, '<b>藤井' ), "$label: names are escaped" );
	$ok( false === stripos( $html, 'javascript:' ), "$label: no javascript: link" );
	$ok( false === strpos( $html, '後藤' ), "$label: drafts never shown" );
};

// What one day of the month calendar shows: slots (period => names) or 'closed'.
$cell = function ( $html, $day_num ) {
	if ( ! preg_match( '#<span class="dsb-calendar__day">' . $day_num . '<span[^>]*>[^<]*</span></span>([\s\S]*?)</td>#', $html, $m ) ) {
		return null;
	}
	$body = $m[1];
	$out  = array( 'closed_day' => false !== strpos( $body, 'dsb-calendar__closed' ), 'slots' => array(), 'notes' => array() );
	preg_match_all( '#<span class="dsb-calendar__slot dsb-calendar__slot--(am|pm|all)( is-closed)?">([\s\S]*?)</span>\s*(?=<span class="dsb-calendar__slot|$)#', $body, $slots, PREG_SET_ORDER );
	foreach ( $slots as $s ) {
		preg_match_all( '#<span class="dsb-calendar__person[^"]*"[^>]*>(?:<a [^>]*>)?(.*?)(?:</a>)?</span>#', $s[3], $names );
		$text = array_map( 'html_entity_decode', $names[1] );
		if ( ! $text ) {
			$text = trim( $s[2] ) ? 'closed' : ( preg_match( '#dsb-calendar__name is-empty">([^<]*)<#', $s[3], $e ) ? 'empty' : '?' );
		}
		$out['slots'][ $s[1] ] = $text;
		if ( preg_match( '#dsb-calendar__note">([^<]*)<#', $s[3], $n ) ) {
			$out['notes'][ $s[1] ] = $n[1];
		}
	}
	return $out;
};

$cal_html = function ( $atts = '' ) {
	return do_shortcode( '[duty_calendar month="2026-12" ' . $atts . ']' );
};

/* ------------------------------------------------------------------
 * Repeating entries (茅ヶ崎院). December 2026 starts on a Tuesday.
 * ------------------------------------------------------------------ */
$rule( 1, array( 'weekdays' => array( '1', '2' ), 'periods' => array( 'am' ), 'staff_ids' => array( $A, $B ) ) );
$rule( 1, array( 'weekdays' => array( '1', '2' ), 'periods' => array( 'pm' ), 'staff_ids' => array( $A ) ) );
$rule( 1, array( 'weekdays' => array( '3' ), 'periods' => array( 'am' ), 'repeat' => 'weekly-2', 'staff_ids' => array( $C ), 'start_date' => '2026-12-02' ) );
$rule( 1, array( 'weekdays' => array( '5' ), 'periods' => array( 'am', 'pm' ), 'repeat' => 'monthly', 'month_weeks' => array( 'L' ), 'is_closed' => 1 ) );
$rule( 1, array( 'weekdays' => array( '4' ), 'periods' => array( 'am' ), 'staff_ids' => array( $D ), 'note' => '午前のみ' ) );
$rule( 1, array( 'weekdays' => array( '6' ), 'periods' => array( 'am' ), 'staff_ids' => array( $A, $F ) ) );
$rule( 1, array( 'weekdays' => array( '6' ), 'periods' => array( 'pm' ), 'staff_ids' => array( $H ) ) );
$rule( 1, array( 'weekdays' => array( '0' ), 'periods' => array( 'am', 'pm' ), 'is_closed' => 1 ) );
$r7 = $rule( 1, array( 'weekdays' => array( '1' ), 'periods' => array( 'am' ), 'staff_ids' => array( $C ) ) );
$rule( 1, array( 'weekdays' => array( '2' ), 'periods' => array( 'am' ), 'is_closed' => 1, 'start_date' => '2026-12-15', 'end_date' => '2026-12-22' ) );
$ok( is_wp_error( Duty_Sched_Rules::save( 1, array( 'weekdays' => array( '1' ), 'periods' => array( 'am' ), 'repeat' => 'weekly-1', 'staff_ids' => array( $G ), 'start_date' => '2026-12-01' ) ) ), 'a rule with only a draft person is refused (nobody to show)' );

// 平塚院.
$rule( $hira, array( 'weekdays' => array( '2' ), 'periods' => array( 'am' ), 'staff_ids' => array( $I ) ) );

/* ------------------------------------------------------------------
 * One-day changes (as the day dialog saves them)
 * ------------------------------------------------------------------ */
$day( '2026-12-03', 'pm', array( $E, $B ) );               // Adds an afternoon.
$day( '2026-12-07', 'am', array() );                       // Cancels the morning rule.
$day( '2026-12-08', 'am', array( $A, $B, $C ) );           // One more than the rules -> kept.
$day( '2026-12-01', 'am', array( $A, $B ) );               // Exactly the rules -> no row.
$day( '2026-12-10', 'am', array(), 1, '臨時休診' );        // Morning closed, afternoon untouched.
$day( '2026-12-11', 'am', array( $G ) );                   // Only a draft person.
$day( '2026-12-12', 'pm', array(), 0, '要予約' );          // Note only.
$day( '2026-12-14', 'am', array( $F, $E, $D, $C, $B, $A ) ); // Six people, entered back to front.
$day( '2026-12-16', 'am', array( $I ) );                   // Someone limited to 平塚院, entered by hand.
$day( '2026-12-18', 'am', array( $A ) );
$day( '2026-12-18', 'pm', array( $A ) );                   // Same person twice a day.
$day( '2026-12-25', 'pm', array( $A ) );                   // Last Friday is closed by rule; afternoon opened by hand.
$day( '2026-12-24', 'all', array( $D ) );                  // An all-day entry, invisible in AM/PM mode.

$eq( 0, $row_count( '2026-12-01' ), 'saving exactly the rules keeps no row' );
$eq( 1, $row_count( '2026-12-07' ), 'emptying a ruled slot keeps an empty row' );

// Changes after the fact: a rule deleted, a person deleted.
Duty_Sched_Rules::delete( $r7 );
Duty_Sched_Data::prune_overrides( 1 );
wp_trash_post( $H );
Duty_Sched_Staff::flush();
Duty_Sched_Rules::flush();
$eq( 1, $row_count( '2026-12-07' ), 'deleting a rule keeps the hand-made change of that day' );
$eq( 1, $row_count( '2026-12-14' ), 'deleting a rule keeps hand-made changes with content' );

/* ------------------------------------------------------------------
 * The month on the site (bubbles, empty slots hidden)
 * ------------------------------------------------------------------ */
$html = $cal_html();
$audit( $html, 'calendar' );

$aoki = '院長 青木';
$fuji = '<b>藤井</b> & "F"';
$expect = array(
	1  => array( 'am' => array( $aoki, '馬場' ), 'pm' => array( $aoki ) ),
	2  => array( 'am' => array( '千葉' ) ),
	3  => array( 'am' => array( '土井' ), 'pm' => array( '馬場', '江藤' ) ),          // Entered 江藤, 馬場: shown in the staff order.
	4  => array( 'am' => 'empty', 'pm' => 'empty' ),
	5  => array( 'am' => array( $aoki, $fuji ) ),                        // Afternoon person trashed.
	6  => 'closed',
	7  => array( 'pm' => array( $aoki ) ),                                // Morning cancelled by hand.
	8  => array( 'am' => array( $aoki, '馬場', '千葉' ), 'pm' => array( $aoki ) ),
	9  => array( 'am' => 'empty', 'pm' => 'empty' ),                      // Off week of the fortnightly rule.
	10 => array( 'am' => 'closed' ),                                      // Not a closed day.
	11 => array( 'am' => 'empty', 'pm' => 'empty' ),                      // Only a draft was entered.
	12 => array( 'am' => array( $aoki, $fuji ), 'pm' => 'note' ),
	13 => 'closed',
	14 => array( 'am' => array( $aoki, '馬場', '千葉', '土井', '江藤', $fuji ), 'pm' => array( $aoki ) ),
	15 => array( 'am' => 'closed', 'pm' => array( $aoki ) ),
	16 => array( 'am' => array( '井上' ) ),
	17 => array( 'am' => array( '土井' ) ),
	18 => array( 'am' => array( $aoki ), 'pm' => array( $aoki ) ),
	21 => array( 'am' => array( $aoki, '馬場' ), 'pm' => array( $aoki ) ), // Deleted Monday rule gone.
	22 => array( 'am' => 'closed', 'pm' => array( $aoki ) ),
	24 => array( 'am' => array( '土井' ) ),                               // All-day entry not shown; Thursday rule is.
	25 => array( 'am' => 'closed', 'pm' => array( $aoki ) ),
	29 => array( 'am' => array( $aoki, '馬場' ), 'pm' => array( $aoki ) ), // Closed rule ended.
	30 => array( 'am' => array( '千葉' ) ),
	31 => array( 'am' => array( '土井' ) ),
);
foreach ( $expect as $d => $want ) {
	$got = $cell( $html, $d );
	if ( 'closed' === $want ) {
		$ok( $got && $got['closed_day'] && empty( $got['slots'] ), "Dec $d: closed day" );
		continue;
	}
	$ok( $got && ! $got['closed_day'], "Dec $d: not a closed day" );
	$shown = array();
	foreach ( (array) ( $got ? $got['slots'] : array() ) as $period => $names ) {
		$shown[ $period ] = ( isset( $got['notes'][ $period ] ) && 'empty' === $names ) ? 'note' : $names;
	}
	foreach ( $want as $period => $names ) {
		if ( 'note' === $names ) {
			$ok( isset( $got['notes'][ $period ] ), "Dec $d $period: note shown" );
			continue;
		}
		$eq( $names, isset( $shown[ $period ] ) ? $shown[ $period ] : null, "Dec $d $period" );
	}
	$eq( array_keys( $want ), array_keys( $shown ), "Dec $d: slots shown" );
}
$ok( false !== strpos( $cell( $html, 3 ) ? $html : '', '午前のみ' ), 'rule note shown' );
$eq( array( '臨時休診' ), array_values( $cell( $html, 10 )['notes'] ), 'Dec 10: note of the closed morning' );

// Colours and links.
$ok( 1 === preg_match( '#class="dsb-calendar__person has-color" style="--dsb-person-color:\#3b82f6;--dsb-person-tint:\#[0-9a-f]{6}" title="内科"><a class="dsb-person__link" href="https://example.com/doctor/\#aoki">院長 青木</a>#', $html ), 'Aoki: 内科 colour and link (with #anchor)' );
$ok( 1 === preg_match( '#--dsb-person-color:\#22c55e[^"]*" title="消化器">馬場<#', $html ), 'Baba: the chosen category (消化器) colours him' );
$ok( 1 === preg_match( '#<span class="dsb-calendar__person">土井</span>#', $html ), 'Doi: no category, no colour' );
$ok( 1 === preg_match( '#<span class="dsb-calendar__person">江藤</span>#', $html ), 'Eto: category without colour, no colour' );
$ok( 1 === preg_match( '#title="内科">井上<#', $html ), 'Inoue: first coloured category (外科 has none)' );
$ok( 1 === preg_match( '#title="内科">&lt;b&gt;藤井&lt;/b&gt; &amp; &quot;F&quot;</span>#', $html ), 'Fujii: escaped, unsafe link dropped' );
preg_match_all( '#<li class="dsb-legend__item"[^>]*>([^<]*)</li>#', $html, $legend );
$eq( array( '内科', '消化器' ), $legend[1], 'legend: each coloured category once, in order of appearance' );
$ok( strpos( $html, 'dsb-calendar__foot' ) > strpos( $html, '</table>' ), 'legend below the calendar' );
$ok( false !== strpos( $html, 'dsb-names-pill' ), 'bubble style by default' );
$eq( 0, substr_count( $html, 'dsb-calendar__cell ' ) % 7 === 0 ? 0 : 1, 'whole weeks' );

/* ------------------------------------------------------------------
 * Other display settings on the same data
 * ------------------------------------------------------------------ */
$html = $cal_html( 'hide_empty="no"' );
$audit( $html, 'calendar hide_empty=no' );
$eq( array( 'am', 'pm' ), array_keys( $cell( $html, 2 )['slots'] ), 'hide_empty=no: both slots on a morning-only day' );
$eq( 'empty', $cell( $html, 7 )['slots']['am'], 'hide_empty=no: cancelled morning shows "—"' );
$ok( ! $cell( $html, 10 )['closed_day'], 'hide_empty=no: closed morning is still not a closed day' );

$html = $cal_html( 'name_style="band" legend_position="above"' );
$audit( $html, 'calendar band' );
$ok( false !== strpos( $html, 'dsb-names-band' ) && strpos( $html, 'dsb-legend' ) < strpos( $html, '<table' ), 'band style, legend above' );
$eq( $expect[14]['am'], $cell( $html, 14 )['slots']['am'], 'band: same people' );

$html = $cal_html( 'legend="no" with_role="no" show_note="no" font_switcher="no"' );
$audit( $html, 'calendar plain' );
$ok( false === strpos( $html, 'dsb-legend' ) && false === strpos( $html, 'dsb-fontsize' ) && false === strpos( $html, '午前のみ' ), 'no legend, no buttons, no notes' );
$eq( array( '青木', '馬場' ), $cell( $html, 1 )['slots']['am'], 'with_role="no"' );

$settings( array( 'enable_group' => 0 ) );
$html = $cal_html();
$audit( $html, 'calendar categories off' );
$ok( false === strpos( $html, 'has-color' ) && false === strpos( $html, 'dsb-legend' ), 'categories off: no colours, no legend' );
$settings();

/* ------------------------------------------------------------------
 * [duty_today] on the same days, every template
 * ------------------------------------------------------------------ */
foreach ( array( 'default', 'inline', 'single' ) as $tpl ) {
	foreach ( array( 1, 6, 7, 10, 12, 14, 25 ) as $d ) {
		$out = do_shortcode( sprintf( '[duty_today date="2026-12-%02d" template="%s"]', $d, $tpl ) );
		$audit( $out, "today $tpl Dec $d" );
	}
}
$out = do_shortcode( '[duty_today date="2026-12-06" template="single"]' );
$ok( false !== strpos( $out, 'dsb-single__name is-closed' ), 'today single: Sunday closed' );
$out = do_shortcode( '[duty_today date="2026-12-10" template="single"]' );
$ok( false === strpos( $out, 'is-closed' ) && false !== strpos( $out, '臨時休診' ), 'today single: closed morning + empty afternoon is not "closed"' );
$out = do_shortcode( '[duty_today date="2026-12-10"]' );
$eq( 1, substr_count( $out, 'dsb-today__row ' ), 'today: only the closed morning row' );
$out = do_shortcode( '[duty_today date="2026-12-18" template="single"]' );
$eq( 1, substr_count( $out, 'dsb-single__staff' ), 'today single: same person morning and afternoon listed once' );
$out = do_shortcode( '[duty_today date="2026-12-14" template="inline"]' );
$eq( 5, substr_count( $out, 'class="dsb-inline__sep"' ), 'today inline: separators are marked up (hidden with bubbles)' );
$out = do_shortcode( '[duty_today date="2026-12-14"]' );
$eq( 7, substr_count( $out, 'dsb-today__staff' ), 'today: six in the morning, one in the afternoon' );

/* ------------------------------------------------------------------
 * 平塚院 and calendars side by side
 * ------------------------------------------------------------------ */
$html = $cal_html( 'calendar="hira"' );
$audit( $html, 'hira calendar' );
$eq( array( '井上' ), $cell( $html, 1 )['slots']['am'], '平塚院: its own rule' );
$eq( array( 'am', 'pm' ), array_keys( $cell( $html, 3 )['slots'] ), '平塚院: Thursday empty (茅ヶ崎院 entries do not leak)' );
$ok( false !== strpos( $html, 'dsb-cal-hira' ) && false !== strpos( $html, 'id="dutysched-calendar-hira"' ), '平塚院: own class and anchor' );
$ids_main = wp_list_pluck( Duty_Sched_Staff::get_for_calendar( 1 ), 'ID' );
$ids_hira = wp_list_pluck( Duty_Sched_Staff::get_for_calendar( $hira ), 'ID' );
$ok( ! in_array( $I, $ids_main, true ) && in_array( $I, $ids_hira, true ), 'Inoue only offered on 平塚院' );
$ok( ! in_array( $G, $ids_main, true ) && ! in_array( $H, $ids_main, true ), 'drafts and trashed people not offered' );

/* ------------------------------------------------------------------
 * One slot per day mode
 * ------------------------------------------------------------------ */
$settings( array( 'slot_mode' => Duty_Sched_Settings::MODE_ALLDAY ) );
$html = $cal_html();
$audit( $html, 'calendar all-day' );
$eq( array( $aoki, '馬場' ), $cell( $html, 1 )['slots']['all'], 'all-day: morning and afternoon rules merged' );
$eq( array( '土井' ), $cell( $html, 24 )['slots']['all'], 'all-day: the all-day entry wins' );
$ok( $cell( $html, 6 )['closed_day'], 'all-day: Sunday closed' );
$ok( false === strpos( $html, 'dsb-calendar__period' ), 'all-day: no slot labels' );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$audit( $out, 'today all-day' );
$settings();

/* ------------------------------------------------------------------
 * Publishing
 * ------------------------------------------------------------------ */
$settings( array( 'require_publish' => 1 ) );
Duty_Sched_Calendars::set_published( 1, '2026-12', false );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$ok( false !== strpos( $out, 'dsb-pending' ), 'unpublished month: today shows "being prepared"' );
$ok( false === strpos( $cal_html(), 'dsb-pending' ), 'a fixed month="" is shown anyway' );
Duty_Sched_Calendars::set_published( 1, '2026-12', true );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$ok( false === strpos( $out, 'dsb-pending' ) && false !== strpos( $out, '青木' ), 'published month: shown' );
$settings();

/* ------------------------------------------------------------------
 * Admin month view of the same data (no notices, every name present)
 * ------------------------------------------------------------------ */
wp_set_current_user( 1 );
set_current_screen( 'toplevel_page_dutysched-calendar' );
$_GET['cal'] = '1';
$_GET['ym']  = '2026-12';
ob_start();
Duty_Sched_Admin_Calendar::render();
$admin = ob_get_clean();
unset( $_GET['cal'], $_GET['ym'] );
$ok( false !== strpos( $admin, 'dsb-day-dialog' ) && false !== strpos( $admin, '青木' ), 'admin month view renders' );
$ok( false === strpos( $admin, '<b>藤井' ), 'admin month view escapes names' );
$ok( false !== strpos( $admin, '"colors"' ), 'admin month view passes colours to the editor' );

/* ------------------------------------------------------------------
 * Weekdays (hours, colours), a person's own hours, day colours, month notes
 * ------------------------------------------------------------------ */
$settings();
Duty_Sched_Calendars::set_week(
	1,
	array(
		1 => array( 'am' => '8:30〜11:30', 'pm' => '14:30〜17:30' ),
		2 => array( 'am' => '8:30〜11:30', 'pm' => '<b>14:30〜19:30</b>' ),
		4 => array( 'color' => '#f6d5d5' ),
		6 => array( 'am' => '8:30〜12:00', 'color' => '#1e3a8a' ), // Dark: light text.
		0 => array( 'color' => '#f6d5d5' ),
		3 => array( 'color' => 'red' ),                             // Not a colour: dropped.
		9 => array( 'am' => 'nope' ),                               // Not a weekday: dropped.
	)
);
$week = Duty_Sched_Calendars::week( 1 );
$eq( 7, count( $week ), 'week: seven weekdays' );
$eq( '14:30〜19:30', $week[2]['pm'], 'week: tags stripped from hours' );
$eq( '', $week[3]['color'], 'week: invalid colour dropped' );
$eq( '8:30〜11:30', Duty_Sched_Calendars::hours( 1, 1, 'am' ), 'hours(): weekday and slot' );
// Own hours per calendar: the same person keeps different hours at each clinic.
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, array( 2 => array( 'pm' => '16:30〜19:30' ) ) ); // Saved before the split by calendar.
$eq( '16:30〜19:30', Duty_Sched_Staff::hours( $A, 1, 2, 'pm' ), 'old one-table hours: count for the first calendar' );
$eq( '16:30〜19:30', Duty_Sched_Staff::hours( $A, $hira, 2, 'pm' ), 'old one-table hours: count for every calendar' );
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, array( 1 => array( 2 => array( 'pm' => '16:30〜19:30' ) ), $hira => array( 2 => array( 'pm' => '15:00〜17:30' ) ) ) );
$eq( '16:30〜19:30', Duty_Sched_Staff::hours( $A, 1, 2, 'pm' ), 'a person\'s own hours' );
$eq( '15:00〜17:30', Duty_Sched_Staff::hours( $A, $hira, 2, 'pm' ), 'own hours differ on the other calendar' );
$eq( '', Duty_Sched_Staff::hours( $A, 1, 1, 'pm' ), 'no own hours on other days' );
$eq( '', Duty_Sched_Staff::hours( $A, 99, 2, 'pm' ), 'no own hours on an unknown calendar' );
Duty_Sched_Data::save_slot( '2026-12-08', 'pm', array( $A ), false, '', $hira ); // A Tuesday at 平塚院.
$hira_html = $cal_html( 'calendar="hira"' );
$ok( false !== strpos( $hira_html, '<span class="dsb-person__hours">15:00〜17:30</span>' ), 'hira calendar: the hours for this clinic' );
$ok( false === strpos( $hira_html, '16:30〜19:30' ), 'hira calendar: not the hours of the other clinic' );
Duty_Sched_Data::revert_slot( '2026-12-08', 'pm', $hira );
$ok( false === strpos( $cal_html(), '15:00〜17:30' ), 'main calendar: not the hours of the other clinic' );
$tmp = Duty_Sched_Calendars::create( 'Temp hours', 'temp-hours' );
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, get_post_meta( $A, Duty_Sched_Staff::META_HOURS, true ) + array( $tmp => array( 3 => array( 'am' => 'x' ) ) ) );
Duty_Sched_Calendars::delete( $tmp );
$left = get_post_meta( $A, Duty_Sched_Staff::META_HOURS, true );
$ok( ! isset( $left[ $tmp ] ) && isset( $left[1], $left[ $hira ] ), 'deleted calendar: its own hours go, the others stay' );
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, array( 1 => array( 2 => array( 'pm' => '16:30〜19:30' ) ) ) );

$ok( Duty_Sched_Days::set_color( 1, '2026-12-29', '#fde68a' ), 'day colour saved' );
Duty_Sched_Days::set_color( 1, '2026-12-17', Duty_Sched_Days::NO_COLOR ); // A Thursday without its colour.
$ok( ! Duty_Sched_Days::set_color( 1, '2026-02-30', '#ffffff' ), 'day colour: invalid date refused' );
$ok( ! Duty_Sched_Days::set_color( 999, '2026-12-01', '#ffffff' ), 'day colour: unknown calendar refused' );
$eq( '#f6d5d5', Duty_Sched_Days::color( 1, '2026-12-10' ), 'day colour: the weekday\'s' );
$eq( '#fde68a', Duty_Sched_Days::color( 1, '2026-12-29' ), 'day colour: its own' );
$eq( '', Duty_Sched_Days::color( 1, '2026-12-17' ), 'day colour: "none" beats the weekday' );
$eq( '', Duty_Sched_Days::color( 1, '2026-12-01' ), 'day colour: none set' );
Duty_Sched_Days::set_color( 1, '2026-12-03', '#bbf7d0' );
Duty_Sched_Days::set_color( 1, '2026-12-03', '' );
$eq( '#f6d5d5', Duty_Sched_Days::color( 1, '2026-12-03' ), 'day colour: emptied, back to the weekday' );

$ok( Duty_Sched_Days::set_note( 1, '2026-12', "12/27〜1/3は年末年始の休診になります。\n<script>alert(1)</script>土曜は福田医師です。" ), 'month note saved' );
$ok( ! Duty_Sched_Days::set_note( 1, '2026-13', 'x' ), 'month note: invalid month refused' );
Duty_Sched_Days::set_note( 1, '2027-01', str_repeat( 'あ', 1200 ) );
$eq( 1000, mb_strlen( Duty_Sched_Days::note( 1, '2027-01' ) ), 'month note: cut to 1000 characters' );
Duty_Sched_Days::set_note( 1, '2027-01', '   ' );
$eq( '', Duty_Sched_Days::note( 1, '2027-01' ), 'month note: blank removes it' );
$eq( '', Duty_Sched_Days::note( $hira, '2026-12' ), 'month note: per calendar' );

$html = $cal_html();
$audit( $html, 'calendar with week settings' );
$ok( 1 === preg_match( '#<th scope="col" class="dsb-dow-1">\s*Mon\s*<span class="dsb-calendar__hours dsb-calendar__hours--am"><span class="dsb-calendar__hours-label">AM:</span><span class="dsb-calendar__hours-time">8:30〜11:30</span></span>\s*<span class="dsb-calendar__hours dsb-calendar__hours--pm"><span class="dsb-calendar__hours-label">PM:</span><span class="dsb-calendar__hours-time">14:30〜17:30</span></span>#u', $html ), 'hours under the weekday names, with the slot label' );
$ok( false === strpos( $html, 'PM:</span><span class="dsb-calendar__hours-time">8:30' ), 'no afternoon hours where none are set' );
$c1 = preg_match( '#<span class="dsb-calendar__day">1<span[\s\S]*?</td>#', $html, $m1 ) ? $m1[0] : '';
$ok( false !== strpos( $c1, 'dsb-calendar__slot-hours">8:30〜11:30<' ) && false !== strpos( $c1, 'dsb-calendar__slot-hours">14:30〜19:30<' ), 'hours next to each slot (phones)' );
$ok( 1 === preg_match( '#院長 青木</a> <span class="dsb-person__hours">16:30〜19:30</span>#', $c1 ), 'a person\'s own hours under the name on Tuesday afternoon' );
$ok( false === strpos( preg_match( '#<span class="dsb-calendar__day">7<span[\s\S]*?</td>#', $html, $m7 ) ? $m7[0] : '', 'dsb-person__hours' ), 'no own hours on Monday' );
$c15 = preg_match( '#<span class="dsb-calendar__day">15<span[\s\S]*?</td>#', $html, $m15 ) ? $m15[0] : '';
$ok( false === strpos( $c15, 'slot-hours">8:30' ), 'a closed slot shows no hours' );
$ok( 1 === preg_match( '#<td class="dsb-calendar__cell dsb-dow-4 has-cell-color is-light-cell" style="--dsb-cell-color:\#f6d5d5">\s*<span class="dsb-calendar__day">10<#', $html ), 'Thursday cell coloured' );
$ok( 1 === preg_match( '#<td class="dsb-calendar__cell dsb-dow-0 is-closed-day has-cell-color is-light-cell" style="--dsb-cell-color:\#f6d5d5">\s*<span class="dsb-calendar__day">6<#', $html ), 'closed Sunday coloured (the colour wins over the closed grey)' );
$ok( 1 === preg_match( '#dsb-dow-6[^"]*has-cell-color is-dark-cell" style="--dsb-cell-color:\#1e3a8a">\s*<span class="dsb-calendar__day">5<#', $html ), 'dark colour: light text' );
$ok( 1 === preg_match( '#style="--dsb-cell-color:\#fde68a">\s*<span class="dsb-calendar__day">29<#', $html ), 'a day\'s own colour' );
$ok( 1 === preg_match( '#<td class="dsb-calendar__cell dsb-dow-4">\s*<span class="dsb-calendar__day">17<#', $html ), '"no colour" day: no colour although its weekday has one' );
$ok( false !== strpos( $html, '<div class="dsb-calendar__note-month">12/27〜1/3は年末年始の休診になります。<br />' ), 'month note under the calendar, line breaks kept' );
$ok( false === strpos( $html, '<script>alert(1)' ), 'month note: no markup' );
$ok( false === strpos( $cal_html( 'calendar="hira"' ), 'dsb-calendar__note-month' ), 'month note only on its calendar' );
$ok( false === strpos( do_shortcode( '[duty_calendar month="2027-01"]' ), 'dsb-calendar__note-month' ), 'month note only in its month' );
$out = do_shortcode( '[duty_today date="2026-12-01"]' );
$ok( false !== strpos( $out, 'dsb-today__hours">8:30〜11:30<' ), 'today: hours next to the slot' );

// The same week in every display setting.
$html = $cal_html( 'name_style="band" legend_position="above" hide_empty="no"' );
$audit( $html, 'band + legend above + empty slots, with week settings' );
$c2 = preg_match( '#<span class="dsb-calendar__day">2<span[\s\S]*?</td>#', $html, $m2 ) ? $m2[0] : '';
$ok( false !== strpos( $c2, 'slot--pm' ) && false === strpos( $c2, 'slot-hours">14:30' ), 'empty afternoon shown, without hours where none are set (Wednesday)' );
$c7 = preg_match( '#<span class="dsb-calendar__day">7<span[\s\S]*?</td>#', $html, $m7b ) ? $m7b[0] : '';
$ok( false !== strpos( $c7, 'dsb-calendar__name is-empty' ) && false !== strpos( $c7, 'slot-hours">8:30〜11:30<' ), 'an empty slot still shows its hours' );
$foot = substr( $html, strpos( $html, '</table>' ) );
$ok( false !== strpos( $foot, 'dsb-calendar__note-month' ) && false === strpos( $foot, 'dsb-legend' ), 'legend above: the foot holds only the note' );
$out = do_shortcode( '[duty_today date="2026-12-01" template="inline"]' );
$ok( false !== strpos( $out, 'dsb-inline__hours">8:30〜11:30<' ), 'today inline: hours next to the slot' );
$audit( $out, 'today inline with hours' );

// One slot per day: the all-day hours and colours.
$settings( array( 'slot_mode' => Duty_Sched_Settings::MODE_ALLDAY ) );
Duty_Sched_Calendars::set_week( 1, array_replace( Duty_Sched_Calendars::week( 1 ), array( 1 => array_merge( Duty_Sched_Calendars::week( 1 )[1], array( 'all' => '9:00〜18:00' ) ) ) ) );
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, array( 1 => array( 1 => array( 'all' => '10:00〜' ), 2 => array( 'pm' => '16:30〜19:30' ) ) ) );
$html = $cal_html();
$audit( $html, 'all-day mode with week settings' );
$ok( false !== strpos( $html, 'dsb-calendar__hours--all"><span class="dsb-calendar__hours-time">9:00〜18:00<' ) && false === strpos( $html, 'dsb-calendar__hours--am' ), 'all-day: only the all-day hours in the header' );
$ok( 1 === preg_match( '#院長 青木</a> <span class="dsb-person__hours">10:00〜</span>#', $html ), 'all-day: a person\'s all-day hours' );
$ok( false === strpos( $html, '16:30〜19:30' ), 'all-day: afternoon-only own hours not shown' );
$ok( false !== strpos( $html, '--dsb-cell-color:#f6d5d5' ), 'all-day: colours kept' );
$settings();
$eq( '8:30〜11:30', Duty_Sched_Calendars::hours( 1, 1, 'am' ), 'back to AM/PM: the AM/PM hours were kept' );
update_post_meta( $A, Duty_Sched_Staff::META_HOURS, array( 1 => array( 2 => array( 'pm' => '16:30〜19:30' ) ) ) );

// Tampered values never break anything.
Duty_Sched_Calendars::set_week( 1, array( 1 => 'x', 2 => array( 'am' => array( 'a' ), 'color' => array( '#fff' ) ), 'z' => 1 ) );
$week = Duty_Sched_Calendars::week( 1 );
$ok( '' === $week[1]['am'] && '' === $week[2]['am'] && '' === $week[2]['color'], 'week: arrays and strings in the wrong place are ignored' );
update_post_meta( $B, Duty_Sched_Staff::META_HOURS, array( 1 => 'x', 2 => array( 'am' => array( 'a' ) ) ) );
$eq( '', Duty_Sched_Staff::hours( $B, 1, 2, 'am' ), 'own hours: arrays ignored' );
update_post_meta( $B, Duty_Sched_Staff::META_HOURS, 'x' );
$eq( '', Duty_Sched_Staff::hours( $B, 1, 2, 'am' ), 'own hours: a string ignored' );
update_post_meta( $B, Duty_Sched_Staff::META_HOURS, array( 1 => array( 2 => 'x', 3 => array( 'am' => array( 'a' ), 'pm' => '<b>9:00</b>' ) ) ) );
$eq( '9:00', Duty_Sched_Staff::hours( $B, 1, 3, 'pm' ), 'own hours: tags stripped, wrong shapes ignored' );
$ok( Duty_Sched_Days::set_note( 1, '2026-11', array( 'x' ) ) && '' === Duty_Sched_Days::note( 1, '2026-11' ), 'month note: an array saves nothing' );
$ok( Duty_Sched_Days::set_color( 1, '2026-12-02', array( '#fff' ) ) && '' === Duty_Sched_Days::own_color( 1, '2026-12-02' ), 'day colour: an array means "as the weekday"' );
delete_post_meta( $B, Duty_Sched_Staff::META_HOURS );

// The print page does not mark today; the site still does afterwards.
$now_ym = substr( Duty_Sched_Data::today(), 0, 7 );
$ok( false === strpos( Duty_Sched_Shortcodes::render_calendar_for_print( array( 'calendar' => '1', 'month' => $now_ym ) ), 'is-today' ), 'print: today not marked' );
$ok( false !== strpos( Duty_Sched_Shortcodes::render_calendar( array( 'calendar' => '1', 'month' => $now_ym ) ), 'is-today' ), 'site: today marked again after printing' );

// Deleting a calendar forgets its colours and notes.
$tmp = Duty_Sched_Calendars::create( 'Temp', 'temp' );
Duty_Sched_Days::set_color( $tmp, '2026-12-01', '#ffffff' );
Duty_Sched_Days::set_note( $tmp, '2026-12', 'x' );
Duty_Sched_Calendars::delete( $tmp );
$colors = get_option( Duty_Sched_Days::OPTION_COLORS );
$notes  = get_option( Duty_Sched_Days::OPTION_NOTES );
$ok( ! isset( $colors[ $tmp ] ) && ! isset( $notes[ $tmp ] ), 'deleted calendar: colours and notes gone' );

// A weekday closed every week from the Weekdays screen (平塚院, Wednesdays).
$hira_week         = Duty_Sched_Calendars::week( $hira );
$hira_week[3]['am'] = '10:00〜13:00';
$hira_week[3]['closed'] = '1';
Duty_Sched_Calendars::set_week( $hira, $hira_week );
$eq( array( 3 ), Duty_Sched_Calendars::closed_weekdays( $hira ), 'closed weekday saved' );
$eq( array(), Duty_Sched_Calendars::closed_weekdays( 1 ), 'other calendar not closed' );
$ok( Duty_Sched_Rules::has_rules( $hira ), 'a closed weekday counts as something that repeats' );
$wed = Duty_Sched_Data::get_day( '2026-12-09', $hira );
$ok( ! empty( $wed['am']['is_closed'] ) && ! empty( $wed['pm']['is_closed'] ) && empty( $wed['am']['staff_ids'] ), 'closed weekday: every slot closed, nobody on' );
$wed1 = Duty_Sched_Data::get_day( '2026-12-09', 1 );
$ok( empty( $wed1['am']['is_closed'] ), 'closed weekday: only on its calendar' );
$thu = Duty_Sched_Data::get_day( '2026-12-10', $hira );
$ok( empty( $thu['am']['is_closed'] ), 'closed weekday: other days open' );
Duty_Sched_Data::save_slot( '2026-12-16', 'am', array( $I ), false, '', $hira ); // Open one Wednesday by hand.
$wed = Duty_Sched_Data::get_day( '2026-12-16', $hira );
$ok( empty( $wed['am']['is_closed'] ) && array( $I ) === $wed['am']['staff_ids'] && ! empty( $wed['pm']['is_closed'] ), 'closed weekday: one day opened by hand, the other slot still closed' );
Duty_Sched_Data::revert_slot( '2026-12-16', 'am', $hira );
$hira_html = $cal_html( 'calendar="hira"' );
$audit( $hira_html, 'hira with a closed weekday' );
$ok( false === strpos( $hira_html, '10:00〜13:00' ), 'closed weekday: no hours under its name' );
$hira_week[3]['closed'] = '';
Duty_Sched_Calendars::set_week( $hira, $hira_week );
$wed = Duty_Sched_Data::get_day( '2026-12-09', $hira );
$ok( empty( $wed['am']['is_closed'] ), 'closed weekday: unticked, open again' );
foreach ( array( 'yes', array( '1' ), 1.5, '0' ) as $bad ) {
	Duty_Sched_Calendars::set_week( $hira, array( 3 => array( 'closed' => $bad ) ) );
	$eq( array(), Duty_Sched_Calendars::closed_weekdays( $hira ), 'closed weekday: odd value ' . wp_json_encode( $bad ) . ' ignored' );
}
Duty_Sched_Calendars::set_week( $hira, array() );

Duty_Sched_Calendars::set_week( 1, array() );
delete_option( Duty_Sched_Days::OPTION_COLORS );
delete_option( Duty_Sched_Days::OPTION_NOTES );

/* ------------------------------------------------------------------
 * Leave no people or categories behind for the other test files
 * ------------------------------------------------------------------ */
foreach ( array( $A, $B, $C, $D, $E, $F, $G, $H, $I ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( array( $t_int, $t_gi, $t_surg ) as $id ) {
	wp_delete_term( $id, Duty_Sched_Staff::TAXONOMY );
}
Duty_Sched_Calendars::delete( $hira );
Duty_Sched_Staff::flush();

/* ------------------------------------------------------------------
 * Result
 * ------------------------------------------------------------------ */
printf( "scenarios TZ=%s start_of_week=%d : %d/%d passed\n", wp_timezone_string(), (int) get_option( 'start_of_week' ), $GLOBALS['s_pass'], $GLOBALS['s_pass'] + count( $GLOBALS['s_fail'] ) );
foreach ( $GLOBALS['s_fail'] as $f ) {
	echo '  FAIL: ' . $f . "\n";
}
