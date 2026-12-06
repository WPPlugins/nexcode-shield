<?php
/**
 * Idle enforcement orchestration.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces the server-side idle deadline across admin, AJAX, heartbeat and
 * REST request flows, and records activity for genuine navigation.
 */
class SAALSG_Idle_Enforcer {

	/**
	 * Policy helper.
	 *
	 * @var SAALSG_Session_Policy
	 */
	private $policy;

	/**
	 * Activity store.
	 *
	 * @var SAALSG_Session_Activity
	 */
	private $activity;

	/**
	 * Activity log.
	 *
	 * @var SAALSG_Activity_Log
	 */
	private $log;

	/**
	 * Validator.
	 *
	 * @var SAALSG_Session_Validator
	 */
	private $validator;

	/**
	 * Our own AJAX actions that must not be treated as background requests.
	 *
	 * @var string[]
	 */
	private $own_actions = array( 'saalsg_ping', 'saalsg_status' );

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Session_Policy   $policy   Policy helper.
	 * @param SAALSG_Session_Activity $activity Activity store.
	 * @param SAALSG_Activity_Log     $log      Activity log.
	 */
	public function __construct( SAALSG_Session_Policy $policy, SAALSG_Session_Activity $activity, SAALSG_Activity_Log $log ) {
		$this->policy    = $policy;
		$this->activity  = $activity;
		$this->log       = $log;
		$this->validator = new SAALSG_Session_Validator( $policy, $activity );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'maybe_enforce' ), 1 );

		add_action( 'wp_ajax_saalsg_ping', array( $this, 'ajax_ping' ) );
		add_action( 'wp_ajax_saalsg_status', array( $this, 'ajax_status' ) );

		add_filter( 'heartbeat_received', array( $this, 'on_heartbeat' ), 10, 2 );
		add_filter( 'rest_authentication_errors', array( $this, 'on_rest_auth' ), 20 );

		// Surface a message on the login screen after an idle logout.
		add_filter( 'login_message', array( $this, 'login_message' ) );
	}

	/**
	 * Whether enforcement is active for the current user/environment.
	 *
	 * @return bool
	 */
	private function active() {
		if ( SAALSG_DISABLE ) {
			return false;
		}
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( ! $this->policy->applies_to() ) {
			return false;
		}
		if ( ! $this->activity->is_supported() ) {
			$this->note_unsupported();
			return false;
		}
		return true;
	}

	/**
	 * Entry point hooked to admin_init (fires for admin pages and admin-ajax).
	 *
	 * @return void
	 */
	public function maybe_enforce() {
		if ( ! $this->active() ) {
			return;
		}

		// Establish a baseline for brand-new sessions; never log out
		// immediately when no activity metadata exists yet.
		$last = $this->activity->get_last_activity();
		if ( null === $last ) {
			$this->activity->ensure_baseline();
			return;
		}

		if ( wp_doing_ajax() ) {
			$this->enforce_ajax();
			return;
		}

		// Non-AJAX admin page load.
		if ( $this->validator->is_expired() ) {
			$this->logout_expired( true );
			return;
		}

		// Genuine administrative navigation counts as activity.
		$this->activity->touch();
	}

	/**
	 * Enforcement for background admin-ajax requests.
	 *
	 * Background requests never refresh the deadline. An expired session is
	 * invalidated so subsequent requests fail authentication, but the current
	 * in-flight request is allowed to complete to avoid breaking operations.
	 *
	 * @return void
	 */
	private function enforce_ajax() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Our own endpoints manage activity explicitly.
		if ( in_array( $action, $this->own_actions, true ) ) {
			return;
		}

		if ( $this->validator->is_expired() ) {
			$this->logout_expired( false );
		}
	}

	/**
	 * Handle expiry: log, invalidate the session, and (optionally) redirect.
	 *
	 * @param bool $redirect Whether to redirect to the login screen.
	 * @return void
	 */
	private function logout_expired( $redirect ) {
		$user = wp_get_current_user();

		$this->log->record(
			array(
				'category'    => 'session',
				'severity'    => 'warning',
				'event'       => 'idle_logout',
				'user_id'     => $user->ID,
				'user_label'  => $user->user_login,
				'description' => __( 'Session expired due to inactivity', 'nexcode-shield' ),
				'result'      => __( 'Logged out', 'nexcode-shield' ),
			)
		);

		// Destroy the current session token, then clear auth cookies.
		$token = wp_get_session_token();
		if ( $token && class_exists( 'WP_Session_Tokens' ) ) {
			$manager = WP_Session_Tokens::get_instance( $user->ID );
			if ( $manager ) {
				$manager->destroy( $token );
			}
		}
		wp_logout();

		if ( $redirect ) {
			$redirect_to = $this->policy_safe_redirect_target();
			$login_url   = wp_login_url( $redirect_to );
			$login_url   = add_query_arg( 'saalsg', 'timeout', $login_url );
			wp_safe_redirect( $login_url );
			exit;
		}
	}

	/**
	 * Determine a safe post-login redirect target.
	 *
	 * @return string
	 */
	private function policy_safe_redirect_target() {
		if ( ! saalsg()->settings->get( 'safe_redirect', true ) ) {
			return admin_url();
		}

		$requested = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $requested ) {
			return admin_url();
		}

		// Only allow same-host admin paths as redirect targets.
		$path = wp_parse_url( $requested, PHP_URL_PATH );
		if ( ! is_string( $path ) || false === strpos( $path, '/wp-admin' ) ) {
			return admin_url();
		}

		return home_url( $requested );
	}

	/**
	 * AJAX: confirm activity ("Stay logged in" or passive activity ping).
	 *
	 * @return void
	 */
	public function ajax_ping() {
		check_ajax_referer( 'saalsg_session', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'reason' => 'unauthenticated' ), 401 );
		}

		if ( ! $this->policy->applies_to() || ! $this->activity->is_supported() ) {
			wp_send_json_success( array( 'enforced' => false ) );
		}

		$last = $this->activity->get_last_activity();
		if ( null === $last ) {
			$this->activity->ensure_baseline();
			wp_send_json_success(
				array(
					'enforced'  => true,
					'remaining' => $this->policy->timeout_seconds(),
					'expired'   => false,
				)
			);
		}

		// Never resurrect an already-expired session.
		if ( $this->validator->is_expired() ) {
			wp_send_json_success(
				array(
					'enforced'  => true,
					'remaining' => 0,
					'expired'   => true,
				)
			);
		}

		$this->activity->touch();

		// Log explicit "Stay logged in" confirmations only (not passive pings).
		$explicit = isset( $_POST['explicit'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['explicit'] ) );
		if ( $explicit ) {
			$user = wp_get_current_user();
			$this->log->record(
				array(
					'category'    => 'session',
					'severity'    => 'info',
					'event'       => 'session_extended',
					'user_id'     => $user->ID,
					'user_label'  => $user->user_login,
					'description' => __( 'Session extended via "Stay logged in"', 'nexcode-shield' ),
					'result'      => __( 'Confirmed', 'nexcode-shield' ),
				)
			);
		}

		wp_send_json_success(
			array(
				'enforced'  => true,
				'remaining' => $this->validator->remaining_seconds(),
				'expired'   => false,
			)
		);
	}

	/**
	 * AJAX: read-only remaining-time status (no refresh).
	 *
	 * @return void
	 */
	public function ajax_status() {
		check_ajax_referer( 'saalsg_session', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'reason' => 'unauthenticated' ), 401 );
		}

		if ( ! $this->policy->applies_to() || ! $this->activity->is_supported() ) {
			wp_send_json_success( array( 'enforced' => false ) );
		}

		$remaining = $this->validator->remaining_seconds();

		wp_send_json_success(
			array(
				'enforced'  => true,
				'remaining' => null === $remaining ? $this->policy->timeout_seconds() : $remaining,
				'expired'   => ( 0 === $remaining ),
				'warn'      => $this->policy->warn_seconds(),
			)
		);
	}

	/**
	 * Heartbeat: report expiry without refreshing the deadline.
	 *
	 * @param array $response Heartbeat response.
	 * @param array $data     Heartbeat data from the client.
	 * @return array
	 */
	public function on_heartbeat( $response, $data ) {
		unset( $data );

		if ( ! $this->active() ) {
			return $response;
		}

		$remaining = $this->validator->remaining_seconds();
		if ( null === $remaining ) {
			return $response;
		}

		$response['saalsg'] = array(
			'remaining' => $remaining,
			'expired'   => ( 0 === $remaining ),
		);

		if ( 0 === $remaining ) {
			$this->logout_expired( false );
		}

		return $response;
	}

	/**
	 * REST: block cookie-authenticated requests from idle sessions.
	 *
	 * @param WP_Error|null|bool $result Current authentication result.
	 * @return WP_Error|null|bool
	 */
	public function on_rest_auth( $result ) {
		// Respect an already-decided result.
		if ( null !== $result && false !== $result ) {
			return $result;
		}

		if ( ! $this->active() ) {
			return $result;
		}

		if ( $this->validator->is_expired() ) {
			$this->logout_expired( false );
			return new WP_Error(
				'saalsg_idle',
				__( 'Your administrative session has expired due to inactivity. Please sign in again.', 'nexcode-shield' ),
				array( 'status' => 401 )
			);
		}

		return $result;
	}

	/**
	 * Show a notice on the login screen after an idle logout.
	 *
	 * @param string $message Existing login message.
	 * @return string
	 */
	public function login_message( $message ) {
		if ( isset( $_GET['saalsg'] ) && 'timeout' === sanitize_key( wp_unslash( $_GET['saalsg'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice  = '<p class="message">';
			$notice .= esc_html__( 'You were signed out due to inactivity. Please log in again to continue.', 'nexcode-shield' );
			$notice .= '</p>';
			return $notice . $message;
		}
		return $message;
	}

	/**
	 * Record an unsupported-environment compatibility note (throttled).
	 *
	 * @return void
	 */
	private function note_unsupported() {
		if ( get_transient( 'saalsg_unsupported_note' ) ) {
			return;
		}
		set_transient( 'saalsg_unsupported_note', 1, DAY_IN_SECONDS );
		$this->log->record(
			array(
				'category'    => 'compat',
				'severity'    => 'warning',
				'event'       => 'session_api_unsupported',
				'user_id'     => 0,
				'user_label'  => 'system',
				'description' => __( 'Session token API unavailable; idle enforcement cannot run in this environment', 'nexcode-shield' ),
				'result'      => __( 'Warning', 'nexcode-shield' ),
			)
		);
	}

	/**
	 * Build the JavaScript configuration for the admin bundle.
	 *
	 * Never includes tokens or credentials.
	 *
	 * @return array<string,mixed>
	 */
	public function js_config() {
		$remaining = null;
		if ( $this->active() ) {
			$remaining = $this->validator->remaining_seconds();
		}

		return array(
			'enforced'   => $this->active(),
			'timeout'    => $this->policy->timeout_seconds(),
			'warn'       => $this->policy->warn_seconds(),
			'warnEnable' => (bool) saalsg()->settings->get( 'warn_enabled', true ),
			'multiTab'   => (bool) saalsg()->settings->get( 'multi_tab', true ),
			'remaining'  => null === $remaining ? $this->policy->timeout_seconds() : $remaining,
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'saalsg_session' ),
			'loginUrl'   => wp_login_url( admin_url() ),
			'pingThrottle' => 60, // Seconds between passive activity pings.
			'pollEvery'    => 30, // Seconds between status polls.
			'i18n'          => array(
				'title'     => __( 'Session about to expire', 'nexcode-shield' ),
				'body'      => __( 'You have been inactive. For security, you will be signed out automatically. Choose “Stay logged in” to send a server-verified activity confirmation.', 'nexcode-shield' ),
				'until'     => __( 'until automatic logout', 'nexcode-shield' ),
				'stay'      => __( 'Stay logged in', 'nexcode-shield' ),
				'logout'    => __( 'Log out now', 'nexcode-shield' ),
				'expired'   => __( 'Signed out due to inactivity', 'nexcode-shield' ),
			),
		);
	}
}
