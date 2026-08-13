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
	const DB_VERSION = '2.0.0';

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
	 * Activation hook.
	 */
	public static function activate() {
		self::create_tables();
		self::migrate_from_clinic_schedule();
		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	/**
	 * Run pending upgrades on load.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::OPTION_DB_VERSION ) === self::DB_VERSION ) {
			return;
		}

		self::create_tables();
		self::migrate_from_clinic_schedule();
		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	/**
	 * Create or update the slot table.
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// One row per date + period. staff_ids holds a comma separated list.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slot_date date NOT NULL,
			period varchar(3) NOT NULL,
			staff_ids varchar(255) NOT NULL DEFAULT '',
			is_closed tinyint(1) NOT NULL DEFAULT 0,
			note varchar(191) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slot (slot_date,period),
			KEY slot_date (slot_date)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Import data from Clinic Schedule 1.x (cs_* prefix) if it is present.
	 *
	 * Nothing is deleted: the old table and posts stay untouched so the previous
	 * plugin keeps working if it is reactivated.
	 */
	private static function migrate_from_clinic_schedule() {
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

			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$new_table,
				array(
					'slot_date'  => $row['slot_date'],
					'period'     => $row['period'],
					'staff_ids'  => implode( ',', $mapped ),
					'is_closed'  => (int) $row['is_closed'],
					'note'       => (string) $row['note'],
					'updated_at' => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		update_option( self::OPTION_MIGRATED, 1 );
	}
}
