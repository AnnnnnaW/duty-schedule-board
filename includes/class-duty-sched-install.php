<?php
/**
 * Table creation, schema upgrades and migration from Clinic Schedule 1.x.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Install {

	/** Schema version. Bump when the table definition changes. */
	const DB_VERSION = '2.2.0.2';

	const OPTION_DB_VERSION = 'dutysched_db_version';
	const OPTION_MIGRATED   = 'dutysched_migrated_from_cs';

	/**
	 * Slot table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'dutysched_slots';
	}

	/**
	 * Repeating rule table name.
	 *
	 * @return string
	 */
	public static function rules_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'dutysched_rules';
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::run();
	}

	/**
	 * Run pending upgrades on load.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::OPTION_DB_VERSION ) === self::DB_VERSION ) {
			return;
		}

		self::run();
	}

	/**
	 * Install or upgrade everything. Safe to run more than once.
	 *
	 * Runs on plugins_loaded, before init: nothing here may call a
	 * translation function.
	 */
	private static function run() {
		$previous   = (string) get_option( self::OPTION_DB_VERSION, '' );
		$default_id = Duty_Sched_Calendars::ensure_default();

		self::upgrade_slot_key( $default_id );
		self::create_tables();
		self::migrate_from_clinic_schedule( $default_id );

		// Publishing months arrived with 2.2: a site upgrading from an older
		// version keeps showing this month instead of switching to "being
		// prepared" the moment it updates.
		if ( '' !== $previous && version_compare( $previous, '2.2.0.2', '<' ) ) {
			self::publish_current_month();
		}

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	/**
	 * Mark the current month as published on every calendar.
	 */
	private static function publish_current_month() {
		$now = Duty_Sched_Data::this_month();
		foreach ( Duty_Sched_Calendars::all() as $cal ) {
			Duty_Sched_Calendars::set_published( $cal['id'], $now, true );
		}
	}

	/**
	 * 2.2.0: add calendar_id to the slot table and widen the unique key to
	 * (calendar_id, slot_date, period). dbDelta() cannot change an existing
	 * index, so this is done by hand before dbDelta() runs. Rows written by
	 * 2.1.0 and earlier move to the default calendar.
	 *
	 * @param int $default_id Default calendar ID.
	 */
	private static function upgrade_slot_key( $default_id ) {
		global $wpdb;

		$table = self::table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return; // Fresh install: dbDelta() creates the final shape.
		}

		$has_column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'calendar_id' ) );
		if ( ! $has_column ) {
			$wpdb->query( "ALTER TABLE {$table} ADD calendar_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER id" );
		}

		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET calendar_id = %d WHERE calendar_id = 0", (int) $default_id ) );

		$key_columns = $wpdb->get_col( "SHOW INDEX FROM {$table} WHERE Key_name = 'slot'", 4 ); // Column_name.
		if ( array( 'calendar_id', 'slot_date', 'period' ) !== array_map( 'strval', (array) $key_columns ) ) {
			if ( ! empty( $key_columns ) ) {
				$wpdb->query( "ALTER TABLE {$table} DROP INDEX slot" );
			}
			$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY slot (calendar_id,slot_date,period)" );
		}
		// phpcs:enable
	}

	/**
	 * Create or update the slot table.
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$rules           = self::rules_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// One row per calendar + date + period: a change for that day only
		// (it wins over the repeating rules). staff_ids is a comma separated list.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			calendar_id bigint(20) unsigned NOT NULL DEFAULT 0,
			slot_date date NOT NULL,
			period varchar(3) NOT NULL,
			staff_ids varchar(255) NOT NULL DEFAULT '',
			is_closed tinyint(1) NOT NULL DEFAULT 0,
			note varchar(191) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slot (calendar_id,slot_date,period),
			KEY slot_date (slot_date)
		) {$charset_collate};";

		dbDelta( $sql );

		// Repeating rules. Only the rule is stored; dates are worked out when
		// the calendar is shown, so an open-ended rule never needs refilling.
		// anchor_date: week that "every N weeks" counts from (NULL = start_date).
		// It is kept when a rule is split, so every-other-week stays in step.
		$sql = "CREATE TABLE {$rules} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			calendar_id bigint(20) unsigned NOT NULL DEFAULT 0,
			weekdays varchar(20) NOT NULL DEFAULT '',
			periods varchar(20) NOT NULL DEFAULT '',
			freq varchar(10) NOT NULL DEFAULT 'weekly',
			interval_weeks tinyint(3) unsigned NOT NULL DEFAULT 1,
			month_weeks varchar(20) NOT NULL DEFAULT '',
			staff_ids varchar(255) NOT NULL DEFAULT '',
			is_closed tinyint(1) NOT NULL DEFAULT 0,
			note varchar(191) NOT NULL DEFAULT '',
			start_date date NOT NULL,
			end_date date DEFAULT NULL,
			anchor_date date DEFAULT NULL,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY calendar_id (calendar_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Import data from Clinic Schedule 1.x (cs_* prefix) if it is present.
	 *
	 * Nothing is deleted: the old table and posts stay untouched so the previous
	 * plugin keeps working if it is reactivated.
	 *
	 * @param int $calendar_id Calendar that receives the imported entries.
	 */
	private static function migrate_from_clinic_schedule( $calendar_id ) {
		global $wpdb;

		if ( get_option( self::OPTION_MIGRATED ) ) {
			return;
		}

		$old_table = $wpdb->prefix . 'cs_schedule';
		$new_table = self::table_name();

		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $exists !== $old_table ) {
			update_option( self::OPTION_MIGRATED, 1 );
			return;
		}

		// 1. Staff posts: cs_doctor -> dutysched_staff (copy, keeping the originals).
		$old_posts = get_posts(
			array(
				'post_type'      => 'cs_doctor',
				'post_status'    => 'any',
				'posts_per_page' => -1,
			)
		);

		$id_map = array();

		foreach ( $old_posts as $old ) {
			$new_id = wp_insert_post(
				array(
					'post_type'   => Duty_Sched_Staff::POST_TYPE,
					'post_title'  => $old->post_title,
					'post_status' => 'publish' === $old->post_status ? 'publish' : 'draft',
					'menu_order'  => $old->menu_order,
				)
			);

			if ( is_wp_error( $new_id ) || ! $new_id ) {
				continue;
			}

			$id_map[ (int) $old->ID ] = (int) $new_id;

			$role = get_post_meta( $old->ID, '_cs_title', true );
			if ( '' !== $role ) {
				update_post_meta( $new_id, Duty_Sched_Staff::META_ROLE, $role );
			}

			$group = get_post_meta( $old->ID, '_cs_department', true );
			if ( '' !== $group ) {
				wp_set_object_terms( $new_id, array( $group ), Duty_Sched_Staff::TAXONOMY, false );
			}
		}

		// 2. Slots.
		$rows = $wpdb->get_results( "SELECT slot_date, period, doctor_ids, doctor_id, is_closed, note FROM {$old_table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $rows as $row ) {
			$ids = '' !== (string) $row['doctor_ids'] ? explode( ',', $row['doctor_ids'] ) : array();
			if ( empty( $ids ) && ! empty( $row['doctor_id'] ) ) {
				$ids = array( $row['doctor_id'] );
			}

			$mapped = array();
			foreach ( $ids as $old_id ) {
				$old_id = (int) $old_id;
				if ( isset( $id_map[ $old_id ] ) ) {
					$mapped[] = $id_map[ $old_id ];
				}
			}

			$imported = true;
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$new_table,
				array(
					'calendar_id' => (int) $calendar_id,
					'slot_date'  => $row['slot_date'],
					'period'     => $row['period'],
					'staff_ids'  => implode( ',', $mapped ),
					'is_closed'  => (int) $row['is_closed'],
					'note'       => (string) $row['note'],
					'updated_at' => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		// The imported schedule was already live: keep this month on the site.
		if ( ! empty( $imported ) ) {
			self::publish_current_month();
		}

		update_option( self::OPTION_MIGRATED, 1 );
	}
}
