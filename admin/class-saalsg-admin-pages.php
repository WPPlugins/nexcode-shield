<?php
/**
 * Admin page renderers.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepares view data and renders the six admin screens.
 */
class SAALSG_Admin_Pages {

	/**
	 * Plugin container.
	 *
	 * @var SAALSG_Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Plugin $plugin Plugin container.
	 */
	public function __construct( SAALSG_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Guard access to a screen.
	 *
	 * @return void
	 */
	private function guard() {
		if ( ! SAALSG_Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nexcode-shield' ), 403 );
		}
	}

	/**
	 * Render a view file with extracted data.
	 *
	 * @param string              $view View filename without extension.
	 * @param array<string,mixed> $data Data exposed to the view as $data.
	 * @return void
	 */
	private function view( $view, array $data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $data used by included view.
		$file = SAALSG_PATH . 'admin/views/' . $view . '.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		include $file;
	}

	/**
	 * Human-readable scope label.
	 *
	 * @param string $scope Scope key.
	 * @return string
	 */
	private function scope_label( $scope ) {
		switch ( $scope ) {
			case 'admins_editors':
				return __( 'Administrators & Editors', 'nexcode-shield' );
			case 'custom':
				return __( 'Selected roles', 'nexcode-shield' );
			case 'admins':
			default:
				return __( 'Administrators only', 'nexcode-shield' );
		}
	}

	/**
	 * CSS class for a severity badge.
	 *
	 * @param string $severity Severity key.
	 * @return string
	 */
	public function sev_class( $severity ) {
		$map = array(
			'info'    => 'saalsg-badge--info',
			'notice'  => 'saalsg-badge--notice',
			'warning' => 'saalsg-badge--warning',
			'error'   => 'saalsg-badge--error',
		);
		return isset( $map[ $severity ] ) ? $map[ $severity ] : 'saalsg-badge--info';
	}

	/**
	 * Human-readable severity label.
	 *
	 * @param string $severity Severity key.
	 * @return string
	 */
	public function sev_label( $severity ) {
		switch ( $severity ) {
			case 'warning':
				return __( 'Warning', 'nexcode-shield' );
			case 'error':
				return __( 'Error', 'nexcode-shield' );
			case 'notice':
				return __( 'Notice', 'nexcode-shield' );
			case 'info':
			default:
				return __( 'Info', 'nexcode-shield' );
		}
	}

	/**
	 * CSS class for a diagnostics state badge.
	 *
	 * @param string $state State key.
	 * @return string
	 */
	public function state_class( $state ) {
		$map = array(
			'pass'        => 'saalsg-state--pass',
			'warning'     => 'saalsg-state--warning',
			'fail'        => 'saalsg-state--fail',
			'notchecked'  => 'saalsg-state--muted',
			'unsupported' => 'saalsg-state--muted',
		);
		return isset( $map[ $state ] ) ? $map[ $state ] : 'saalsg-state--muted';
	}

	/**
	 * Human-readable diagnostics state label.
	 *
	 * @param string $state State key.
	 * @return string
	 */
	public function state_label( $state ) {
		switch ( $state ) {
			case 'pass':
				return __( 'Passed', 'nexcode-shield' );
			case 'warning':
				return __( 'Warning', 'nexcode-shield' );
			case 'fail':
				return __( 'Failed', 'nexcode-shield' );
			case 'unsupported':
				return __( 'Unsupported', 'nexcode-shield' );
			case 'notchecked':
			default:
				return __( 'Not checked', 'nexcode-shield' );
		}
	}

	/**
	 * Overview screen.
	 *
	 * @return void
	 */
	public function render_overview() {
		$this->guard();
		$s      = $this->plugin->settings->all();
		$result = $this->plugin->log->query( array( 'per_page' => 6 ) );

		$data = array(
			'settings'    => $s,
			'policy'      => $this->plugin->policy,
			'scope_label' => $this->scope_label( $s['scope'] ),
			'recent'      => $result['rows'],
			'diagnostics' => $this->plugin->diagnostics,
		);
		$this->view( 'overview', $data );
	}

	/**
	 * Session Security screen.
	 *
	 * @return void
	 */
	public function render_session() {
		$this->guard();
		$data = array(
			'settings'    => $this->plugin->settings->all(),
			'roles'       => wp_roles()->get_names(),
			'scope_label' => $this->scope_label( $this->plugin->settings->get( 'scope' ) ),
		);
		$this->view( 'session', $data );
	}

	/**
	 * Username Management screen.
	 *
	 * @return void
	 */
	public function render_username() {
		$this->guard();

		$enabled = (bool) $this->plugin->settings->get( 'username_mgmt', false );
		$current = wp_get_current_user();

		$data = array(
			'enabled'  => $enabled,
			'reauth'   => (bool) $this->plugin->settings->get( 'reauth', true ),
			'current'  => $current,
		);
		$this->view( 'username', $data );
	}

	/**
	 * Activity Logs screen.
	 *
	 * @return void
	 */
	public function render_logs() {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$category = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : 'all';
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$per_page = 25;
		$result   = $this->plugin->log->query(
			array(
				'category' => $category,
				'search'   => $search,
				'per_page' => $per_page,
				'page'     => $paged,
			)
		);

		$data = array(
			'rows'      => $result['rows'],
			'total'     => $result['total'],
			'category'  => $category,
			'search'    => $search,
			'paged'     => $paged,
			'per_page'  => $per_page,
			'retention' => (int) $this->plugin->settings->get( 'retention', 30 ),
		);
		$this->view( 'logs', $data );
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public function render_settings() {
		$this->guard();
		$data = array(
			'settings' => $this->plugin->settings->all(),
		);
		$this->view( 'settings', $data );
	}

	/**
	 * Diagnostics screen.
	 *
	 * @return void
	 */
	public function render_diagnostics() {
		$this->guard();
		$checks  = $this->plugin->diagnostics->run();
		$summary = $this->plugin->diagnostics->summarize( $checks );
		$data    = array(
			'checks'  => $checks,
			'summary' => $summary,
		);
		$this->view( 'diagnostics', $data );
	}
}
