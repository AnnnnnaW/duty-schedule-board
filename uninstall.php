<?php
/**
 * Uninstall clean-up.
 *
 * Removes the schedule table, the staff posts and the plugin options.
 * To keep the data, add this to wp-config.php before deleting the plugin:
 *   define( 'DUTYSCHED_KEEP_DATA_ON_UNINSTALL', true );
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( defined( 'DUTYSCHED_KEEP_DATA_ON_UNINSTALL' ) && DUTYSCHED_KEEP_DATA_ON_UNINSTALL ) {
	return;
}

global $wpdb;

$table = $wpdb->prefix . 'dutysched_slots';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

$staff = get_posts(
	array(
		'post_type'      => 'dutysched_staff',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);

foreach ( $staff as $staff_id ) {
	wp_delete_post( $staff_id, true );
}

$terms = get_terms(
	array(
		'taxonomy'   => 'dutysched_group',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);

if ( ! is_wp_error( $terms ) ) {
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, 'dutysched_group' );
	}
}

delete_option( 'dutysched_db_version' );
delete_option( 'dutysched_settings' );
delete_option( 'dutysched_migrated_from_cs' );
