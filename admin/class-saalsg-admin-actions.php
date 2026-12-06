<?php
/**
 * Admin form/action handling (admin-post endpoints).
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes state-changing admin requests with capability + nonce checks.
 */
class SAALSG_Admin_Actions {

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
	 * Register admin_post handlers.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_post_saalsg_save_session', array( $this, 'save_session' ) );
		add_action( 'admin_post_saalsg_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_saalsg_reset', array( $this, 'reset' ) );
		add_action( 'admin_post_saalsg_change_username', array( $this, 'change_username' ) );
		add_action( 'admin_notices', array( $this, 'maybe_render_notice' ) );
	}

	/**
	 * Authorize a state-changing request or die.
	 *
	 * @param string $action Nonce action name.
	 * @param string $field  Nonce request field.
	 * @return void
	 */
	private function authorize( $action, $field = '_wpnonce' ) {
		if ( ! SAALSG_Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'nexcode-shield' ), 403 );
		}
		check_admin_referer( $action, $field );
	}

	/**
	 * Redirect back to a plugin screen with a status code.
	 *
	 * @param string $page   Admin page slug.
	 * @param string $status Short status key.
	 * @param array  $extra  Extra query args.
	 * @return void
	 */
	private function redirect( $page, $status, array $extra = array() ) {
		$args = array_merge(
			array(
				'page'          => $page,
				'saalsg_notice' => $status,
			),
			$extra
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Save Session Security settings.
	 *
	 * @return void
	 */
	public function save_session() {
		$this->authorize( 'saalsg_save_session' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$input = array(
			'enabled'       => isset( $_POST['enabled'] ),
			'timeout'       => isset( $_POST['timeout'] ) ? absint( wp_unslash( $_POST['timeout'] ) ) : 15,
			'warn_enabled'  => isset( $_POST['warn_enabled'] ),
			'warn_interval' => isset( $_POST['warn_interval'] ) ? absint( wp_unslash( $_POST['warn_interval'] ) ) : 2,
			'scope'         => isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'admins',
			'custom_roles'  => isset( $_POST['custom_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['custom_roles'] ) ) : array(),
			'multi_tab'     => isset( $_POST['multi_tab'] ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$stored = $this->plugin->settings->update( $input );

		$this->plugin->log->record(
			array(
				'category'    => 'policy',
				'severity'    => 'info',
				'event'       => 'policy_saved',
				'user_id'     => get_current_user_id(),
				'description' => sprintf(
					/* translators: 1: timeout minutes, 2: enabled/disabled. */
					__( 'Session policy saved (timeout %1$d minutes, %2$s)', 'nexcode-shield' ),
					(int) $stored['timeout'],
					$stored['enabled'] ? __( 'enabled', 'nexcode-shield' ) : __( 'disabled', 'nexcode-shield' )
				),
				'result'      => __( 'Saved', 'nexcode-shield' ),
			)
		);

		$this->redirect( 'saalsg-session', 'session_saved' );
	}

	/**
	 * Save the Settings screen (logging + advanced).
	 *
	 * @return void
	 */
	public function save_settings() {
		$this->authorize( 'saalsg_save_settings' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$input = array(
			'username_mgmt' => isset( $_POST['username_mgmt'] ),
			'reauth'        => isset( $_POST['reauth'] ),
			'safe_redirect' => isset( $_POST['safe_redirect'] ),
			'retention'     => isset( $_POST['retention'] ) ? absint( wp_unslash( $_POST['retention'] ) ) : 30,
			'debug'         => isset( $_POST['debug'] ),
			'log_events'    => isset( $_POST['log_events'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['log_events'] ) ) : array(),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$this->plugin->settings->update( $input );
		$this->redirect( 'saalsg-settings', 'settings_saved' );
	}

	/**
	 * Reset all settings to defaults.
	 *
	 * @return void
	 */
	public function reset() {
		$this->authorize( 'saalsg_reset' );

		$this->plugin->settings->reset();
		$this->plugin->log->record(
			array(
				'category'    => 'policy',
				'severity'    => 'notice',
				'event'       => 'reset_defaults',
				'user_id'     => get_current_user_id(),
				'description' => __( 'All settings reset to defaults', 'nexcode-shield' ),
				'result'      => __( 'Reset', 'nexcode-shield' ),
			)
		);

		$this->redirect( 'saalsg-settings', 'reset_done' );
	}

	/**
	 * Change a user's username.
	 *
	 * @return void
	 */
	public function change_username() {
		$this->authorize( 'saalsg_change_username' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$target_user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$new_login      = isset( $_POST['new_username'] ) ? sanitize_user( wp_unslash( $_POST['new_username'] ), false ) : '';
		// Passwords must not be altered by sanitize_* helpers; only unslash.
		$reauth_pass = '';
		if ( isset( $_POST['reauth_password'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password must remain unmodified.
			$reauth_pass = (string) wp_unslash( $_POST['reauth_password'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 0 === $target_user_id ) {
			$target_user_id = get_current_user_id();
		}

		$require_reauth = (bool) $this->plugin->settings->get( 'reauth', true );

		$result = $this->plugin->username->change_username(
			$target_user_id,
			$new_login,
			array(
				'require_reauth'  => $require_reauth,
				'reauth_password' => $reauth_pass,
			)
		);

		// Never retain the password beyond this scope.
		unset( $reauth_pass );

		if ( is_wp_error( $result ) ) {
			$this->redirect(
				'saalsg-username',
				'username_error',
				array( 'saalsg_msg' => rawurlencode( $result->get_error_message() ) )
			);
		}

		$this->redirect(
			'saalsg-username',
			'username_ok',
			array( 'saalsg_msg' => rawurlencode( $result['new'] ) )
		);
	}

	/**
	 * Render admin notices based on redirect status codes.
	 *
	 * @return void
	 */
	public function maybe_render_notice() {
		if ( ! isset( $_GET['saalsg_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! SAALSG_Capabilities::current_user_can_manage() ) {
			return;
		}

		$notice = sanitize_key( wp_unslash( $_GET['saalsg_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg    = '';
		if ( isset( $_GET['saalsg_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = sanitize_text_field( wp_unslash( $_GET['saalsg_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$map = array(
			'session_saved'  => array( 'success', __( 'Session policy saved.', 'nexcode-shield' ) ),
			'settings_saved' => array( 'success', __( 'Settings saved.', 'nexcode-shield' ) ),
			'reset_done'     => array( 'success', __( 'All settings were reset to defaults.', 'nexcode-shield' ) ),
			'username_ok'    => array( 'success', __( 'Username updated successfully.', 'nexcode-shield' ) ),
			'username_error' => array( 'error', __( 'Username change failed.', 'nexcode-shield' ) ),
		);

		if ( ! isset( $map[ $notice ] ) ) {
			return;
		}

		$type = $map[ $notice ][0];
		$text = $map[ $notice ][1];

		if ( 'username_ok' === $notice && '' !== $msg ) {
			/* translators: %s: new username. */
			$text = sprintf( __( 'Username updated successfully to “%s”.', 'nexcode-shield' ), $msg );
		} elseif ( 'username_error' === $notice && '' !== $msg ) {
			$text = $msg;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}
}
