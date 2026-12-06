<?php
/**
 * Activation routine.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SAALSG_PATH . 'includes/class-saalsg-capabilities.php';
require_once SAALSG_PATH . 'includes/class-saalsg-settings.php';
require_once SAALSG_PATH . 'includes/class-saalsg-activity-log.php';

/**
 * Handles plugin activation: capabilities, default options, log table, cron.
 */
class SAALSG_Activator {

	/**
	 * Run on activation.
	 *
	 * On network-wide activation, every site on the network receives its own
	 * audit table, defaults, capability grant, and cleanup schedule.
	 *
	 * @param bool $network_wide Whether the plugin is network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( (array) $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}

			return;
		}

		self::activate_site();
	}

	/**
	 * Activate for a newly created site when the plugin is network-active.
	 *
	 * @param WP_Site $new_site New site object.
	 * @return void
	 */
	public static function activate_new_site( $new_site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active_for_network( SAALSG_BASENAME ) ) {
			return;
		}

		$blog_id = is_object( $new_site ) && isset( $new_site->blog_id )
			? (int) $new_site->blog_id
			: 0;

		if ( $blog_id < 1 ) {
			return;
		}

		switch_to_blog( $blog_id );
		self::activate_site();
		restore_current_blog();
	}

	/**
	 * Per-site activation work (capabilities, options, table, cron).
	 *
	 * @return void
	 */
	public static function activate_site() {
		// Grant the management capability to administrators.
		SAALSG_Capabilities::grant();

		// Seed default settings only if none exist (preserve existing config).
		if ( false === get_option( SAALSG_OPTION, false ) ) {
			$settings = new SAALSG_Settings();
			add_option( SAALSG_OPTION, $settings->defaults() );
		}

		// Create / upgrade the activity log table.
		SAALSG_Activity_Log::install_table();

		// Schedule the daily retention cleanup.
		if ( ! wp_next_scheduled( 'saalsg_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'saalsg_daily_cleanup' );
		}

		// Store the installed DB version for future migrations.
		update_option( 'saalsg_db_version', SAALSG_VERSION );
	}
}
