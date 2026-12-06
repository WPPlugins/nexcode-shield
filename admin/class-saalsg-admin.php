<?php
/**
 * Admin controller: menu, assets and action routing.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the admin menu, enqueues assets, and renders pages.
 */
class SAALSG_Admin {

	/**
	 * Plugin container.
	 *
	 * @var SAALSG_Plugin
	 */
	private $plugin;

	/**
	 * Pages renderer.
	 *
	 * @var SAALSG_Admin_Pages
	 */
	private $pages;

	/**
	 * Actions handler.
	 *
	 * @var SAALSG_Admin_Actions
	 */
	private $actions;

	/**
	 * Admin menu slug.
	 */
	const SLUG = 'saalsg';

	/**
	 * Hook suffixes of our screens.
	 *
	 * @var string[]
	 */
	private $screen_hooks = array();

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Plugin $plugin Plugin container.
	 */
	public function __construct( SAALSG_Plugin $plugin ) {
		$this->plugin  = $plugin;
		$this->pages   = new SAALSG_Admin_Pages( $plugin );
		$this->actions = new SAALSG_Admin_Actions( $plugin );
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $this, 'maybe_render_debug_footer' ) );
		$this->actions->register_hooks();
	}

	/**
	 * Register the plugin menu and submenus.
	 *
	 * @return void
	 */
	public function register_menu() {
		$cap = SAALSG_CAP;

		$this->screen_hooks[] = add_menu_page(
			__( 'Nexcode Shield', 'nexcode-shield' ),
			__( 'Nexcode Shield', 'nexcode-shield' ),
			$cap,
			self::SLUG,
			array( $this->pages, 'render_overview' ),
			'dashicons-shield-alt',
			75
		);

		$subpages = array(
			array( 'saalsg', __( 'Overview', 'nexcode-shield' ), 'render_overview' ),
			array( 'saalsg-session', __( 'Session Security', 'nexcode-shield' ), 'render_session' ),
			array( 'saalsg-username', __( 'Username Management', 'nexcode-shield' ), 'render_username' ),
			array( 'saalsg-logs', __( 'Activity Logs', 'nexcode-shield' ), 'render_logs' ),
			array( 'saalsg-settings', __( 'Settings', 'nexcode-shield' ), 'render_settings' ),
			array( 'saalsg-diagnostics', __( 'Diagnostics', 'nexcode-shield' ), 'render_diagnostics' ),
		);

		foreach ( $subpages as $sub ) {
			$this->screen_hooks[] = add_submenu_page(
				self::SLUG,
				$sub[1],
				$sub[1],
				$cap,
				$sub[0],
				array( $this->pages, $sub[2] )
			);
		}
	}

	/**
	 * Conditionally enqueue admin assets.
	 *
	 * The CSS loads only on our screens. The lightweight session script loads
	 * on every admin screen (so idle logout works everywhere) but only when
	 * enforcement is active for the current user.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		$on_plugin_screen = in_array( $hook_suffix, $this->screen_hooks, true );

		if ( $on_plugin_screen ) {
			wp_enqueue_style(
				'saalsg-admin',
				SAALSG_URL . 'admin/css/admin.css',
				array(),
				SAALSG_VERSION
			);
		}

		// Session monitor: load across the whole admin when enforcement applies.
		$config             = $this->plugin->enforcer->js_config();
		$needs_session_css  = $on_plugin_screen || ! empty( $config['enforced'] );

		// Warning dialog CSS must travel with session.js (and the Session screen preview).
		if ( $needs_session_css ) {
			wp_enqueue_style(
				'saalsg-session',
				SAALSG_URL . 'admin/css/session.css',
				array(),
				SAALSG_VERSION
			);
		}

		if ( ! empty( $config['enforced'] ) ) {
			wp_enqueue_script(
				'saalsg-session',
				SAALSG_URL . 'admin/js/session.js',
				array(),
				SAALSG_VERSION,
				true
			);
			wp_localize_script( 'saalsg-session', 'SAALSG', $config );
		}

		if ( $on_plugin_screen ) {
			wp_enqueue_script(
				'saalsg-admin',
				SAALSG_URL . 'admin/js/admin.js',
				array(),
				SAALSG_VERSION,
				true
			);
			wp_localize_script(
				'saalsg-admin',
				'SAALSGAdmin',
				array(
					'i18n' => array(
						'usernameInvalid' => __( 'The username contains characters that are not allowed.', 'nexcode-shield' ),
						'usernameOk'      => __( 'Format looks valid. Uniqueness is verified on the server.', 'nexcode-shield' ),
						'previewTitle'    => __( 'Session about to expire', 'nexcode-shield' ),
						'previewBody'     => __( 'Preview only — no real session is affected. “Stay logged in” sends a server-verified activity confirmation in live mode.', 'nexcode-shield' ),
						'previewUntil'    => __( 'until automatic logout', 'nexcode-shield' ),
						'previewStay'     => __( 'Stay logged in', 'nexcode-shield' ),
						'previewLogout'   => __( 'Log out now', 'nexcode-shield' ),
					),
				)
			);
		}
	}

	/**
	 * Optional debug footer showing remaining idle seconds for managers.
	 *
	 * @return void
	 */
	public function maybe_render_debug_footer() {
		if ( ! $this->plugin->settings->get( 'debug', false ) ) {
			return;
		}
		if ( ! SAALSG_Capabilities::current_user_can_manage() ) {
			return;
		}

		$config = $this->plugin->enforcer->js_config();
		if ( empty( $config['enforced'] ) ) {
			return;
		}

		$remaining = isset( $config['remaining'] ) ? (int) $config['remaining'] : 0;
		printf(
			'<p class="saalsg-debug-footer" style="margin:8px 20px;color:#646970;font-size:12px;">%s</p>',
			esc_html(
				sprintf(
					/* translators: %d: remaining idle seconds. */
					__( 'Nexcode Shield debug: %d seconds remaining before idle logout.', 'nexcode-shield' ),
					$remaining
				)
			)
		);
	}
}
