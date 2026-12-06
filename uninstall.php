<?php
/**
 * Uninstall routine.
 *
 * Removes all plugin data: settings, the activity log table, the custom
 * capability, scheduled events and transients. Runs only on real uninstall.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for the current site.
 *
 * @return void
 */
function saalsg_uninstall_site() {
	global $wpdb;

	delete_option( 'saalsg_settings' );
	delete_option( 'saalsg_db_version' );
	delete_transient( 'saalsg_unsupported_note' );

	$table = $wpdb->prefix . 'saalsg_log';
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

	if ( function_exists( 'wp_roles' ) ) {
		foreach ( wp_roles()->roles as $role_slug => $details ) {
			unset( $details );
			$role_obj = get_role( $role_slug );
			if ( $role_obj && $role_obj->has_cap( 'saalsg_manage' ) ) {
				$role_obj->remove_cap( 'saalsg_manage' );
			}
		}
	}

	$timestamp = wp_next_scheduled( 'saalsg_daily_cleanup' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'saalsg_daily_cleanup' );
	}
	wp_clear_scheduled_hook( 'saalsg_daily_cleanup' );
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( (array) $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		saalsg_uninstall_site();
		restore_current_blog();
	}
} else {
	saalsg_uninstall_site();
}
