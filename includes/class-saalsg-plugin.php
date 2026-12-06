<?php
/**
 * Main plugin bootstrapper.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads modules and wires them together.
 */
final class SAALSG_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SAALSG_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings module.
	 *
	 * @var SAALSG_Settings
	 */
	public $settings;

	/**
	 * Activity log module.
	 *
	 * @var SAALSG_Activity_Log
	 */
	public $log;

	/**
	 * Session policy helper.
	 *
	 * @var SAALSG_Session_Policy
	 */
	public $policy;

	/**
	 * Session activity store.
	 *
	 * @var SAALSG_Session_Activity
	 */
	public $activity;

	/**
	 * Idle enforcer.
	 *
	 * @var SAALSG_Idle_Enforcer
	 */
	public $enforcer;

	/**
	 * Username manager service.
	 *
	 * @var SAALSG_Username_Manager
	 */
	public $username;

	/**
	 * Diagnostics module.
	 *
	 * @var SAALSG_Diagnostics
	 */
	public $diagnostics;

	/**
	 * Admin controller.
	 *
	 * @var SAALSG_Admin|null
	 */
	public $admin = null;

	/**
	 * Retrieve the singleton.
	 *
	 * @return SAALSG_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->load();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Private constructor (singleton).
	 */
	private function __construct() {}

	/**
	 * Require module files.
	 *
	 * @return void
	 */
	private function load() {
		require_once SAALSG_PATH . 'includes/class-saalsg-capabilities.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-settings.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-activity-log.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-session-policy.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-session-activity.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-session-validator.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-idle-enforcer.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-username-manager.php';
		require_once SAALSG_PATH . 'includes/class-saalsg-diagnostics.php';

		$this->settings    = new SAALSG_Settings();
		$this->log         = new SAALSG_Activity_Log();
		$this->policy      = new SAALSG_Session_Policy( $this->settings );
		$this->activity    = new SAALSG_Session_Activity();
		$this->enforcer    = new SAALSG_Idle_Enforcer( $this->policy, $this->activity, $this->log );
		$this->username    = new SAALSG_Username_Manager( $this->log );
		$this->diagnostics = new SAALSG_Diagnostics( $this->settings, $this->policy );

		if ( is_admin() ) {
			require_once SAALSG_PATH . 'admin/class-saalsg-admin.php';
			require_once SAALSG_PATH . 'admin/class-saalsg-admin-pages.php';
			require_once SAALSG_PATH . 'admin/class-saalsg-admin-actions.php';
			$this->admin = new SAALSG_Admin( $this );
		}
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function init() {
		$this->settings->register_hooks();
		$this->enforcer->register_hooks();

		if ( $this->admin instanceof SAALSG_Admin ) {
			$this->admin->register_hooks();
		}

		// Daily retention cleanup for the activity log.
		add_action( 'saalsg_daily_cleanup', array( $this->log, 'purge_expired' ) );
	}
}
