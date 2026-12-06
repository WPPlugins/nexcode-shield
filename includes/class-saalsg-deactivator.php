<?php
/**
 * Deactivation routine.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin deactivation.
 *
 * Deactivation is non-destructive: settings, logs and capabilities are
 * preserved. Only the scheduled cleanup event is cleared. Data removal
 * happens in uninstall.php.
 */
class SAALSG_Deactivator {

	/**
	 * Run on deactivation.
	 *
	 * @param bool $network_wide Whether the plugin is network-deactivated.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( (array) $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_site();
				restore_current_blog();
			}

			return;
		}

		self::deactivate_site();
	}

	/**
	 * Per-site deactivation work (clear scheduled cleanup).
	 *
	 * @return void
	 */
	public static function deactivate_site() {
		$timestamp = wp_next_scheduled( 'saalsg_daily_cleanup' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'saalsg_daily_cleanup' );
		}
		wp_clear_scheduled_hook( 'saalsg_daily_cleanup' );
	}
}
