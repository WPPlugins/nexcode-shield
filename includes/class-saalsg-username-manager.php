<?php
/**
 * Administrator username-management service.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safely changes a user's user_login while preserving the account.
 *
 * WordPress provides no universal API to change an existing user_login, so a
 * single, narrowly-scoped prepared UPDATE is isolated here. User ID, roles,
 * capabilities, metadata and content ownership are never touched.
 */
class SAALSG_Username_Manager {

	/**
	 * Activity log.
	 *
	 * @var SAALSG_Activity_Log
	 */
	private $log;

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Activity_Log $log Activity log.
	 */
	public function __construct( SAALSG_Activity_Log $log ) {
		$this->log = $log;
	}

	/**
	 * Validate a proposed new login for a target user.
	 *
	 * @param string $raw            Raw input.
	 * @param int    $target_user_id Target user ID.
	 * @return string|WP_Error Sanitized login on success, WP_Error otherwise.
	 */
	public function validate_new_login( $raw, $target_user_id ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';

		if ( '' === $raw ) {
			return new WP_Error( 'saalsg_empty', __( 'Please enter a new username.', 'nexcode-shield' ) );
		}

		$sanitized = sanitize_user( $raw, false );

		if ( '' === $sanitized || $sanitized !== $raw ) {
			return new WP_Error( 'saalsg_invalid', __( 'The username contains characters that are not allowed.', 'nexcode-shield' ) );
		}

		if ( ! validate_username( $sanitized ) ) {
			return new WP_Error( 'saalsg_invalid', __( 'That username is not valid.', 'nexcode-shield' ) );
		}

		// WordPress usernames are ASCII after sanitize_user(); avoid requiring ext-mbstring.
		if ( strlen( $sanitized ) > 60 ) {
			return new WP_Error( 'saalsg_too_long', __( 'Usernames must be 60 characters or fewer.', 'nexcode-shield' ) );
		}

		$target = get_userdata( $target_user_id );
		if ( ! $target ) {
			return new WP_Error( 'saalsg_no_user', __( 'The target user could not be found.', 'nexcode-shield' ) );
		}

		if ( strtolower( $sanitized ) === strtolower( $target->user_login ) ) {
			return new WP_Error( 'saalsg_same', __( 'The new username matches the current one.', 'nexcode-shield' ) );
		}

		if ( username_exists( $sanitized ) ) {
			return new WP_Error( 'saalsg_exists', __( 'That username is already in use.', 'nexcode-shield' ) );
		}

		return $sanitized;
	}

	/**
	 * Verify the acting administrator's password for sensitive operations.
	 *
	 * The password is never stored or logged.
	 *
	 * @param WP_User $actor    Acting user.
	 * @param string  $password Submitted password.
	 * @return bool
	 */
	public function verify_reauth( WP_User $actor, $password ) {
		if ( ! is_string( $password ) || '' === $password ) {
			return false;
		}
		return wp_check_password( $password, $actor->user_pass, $actor->ID );
	}

	/**
	 * Change a user's login.
	 *
	 * @param int                 $target_user_id Target user ID.
	 * @param string              $new_login_raw  Proposed new login.
	 * @param array<string,mixed> $args Optional args (require_reauth, reauth_password).
	 * @return array{old:string,new:string,self:bool}|WP_Error
	 */
	public function change_username( $target_user_id, $new_login_raw, array $args = array() ) {
		global $wpdb;

		$target_user_id = absint( $target_user_id );

		// Authorization: plugin management capability + core user-edit capability.
		if ( ! SAALSG_Capabilities::current_user_can_manage() ) {
			$this->record_blocked( $target_user_id, __( 'Insufficient capability', 'nexcode-shield' ) );
			return new WP_Error( 'saalsg_forbidden', __( 'You are not allowed to change usernames.', 'nexcode-shield' ) );
		}

		if ( ! current_user_can( 'edit_user', $target_user_id ) ) {
			$this->record_blocked( $target_user_id, __( 'Cannot edit target user', 'nexcode-shield' ) );
			return new WP_Error( 'saalsg_forbidden', __( 'You are not allowed to edit this user.', 'nexcode-shield' ) );
		}

		$target = get_userdata( $target_user_id );
		if ( ! $target ) {
			return new WP_Error( 'saalsg_no_user', __( 'The target user could not be found.', 'nexcode-shield' ) );
		}

		$validation = $this->validate_new_login( $new_login_raw, $target_user_id );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}
		$new_login = $validation;
		$old_login = $target->user_login;

		// Reauthentication for sensitive account changes.
		if ( ! empty( $args['require_reauth'] ) ) {
			$actor    = wp_get_current_user();
			$password = isset( $args['reauth_password'] ) ? (string) $args['reauth_password'] : '';
			if ( ! $this->verify_reauth( $actor, $password ) ) {
				$this->record_blocked( $target_user_id, __( 'Reauthentication failed', 'nexcode-shield' ) );
				return new WP_Error( 'saalsg_reauth', __( 'Password confirmation failed. The username was not changed.', 'nexcode-shield' ) );
			}
		}

		// Final uniqueness re-check immediately before the write (reduces races).
		if ( username_exists( $new_login ) ) {
			return new WP_Error( 'saalsg_exists', __( 'That username is already in use.', 'nexcode-shield' ) );
		}

		// Narrowly-scoped prepared update: only user_login, only this ID.
		$updated = $wpdb->update(
			$wpdb->users,
			array( 'user_login' => $new_login ),
			array( 'ID' => $target_user_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			$this->log->record(
				array(
					'category'    => 'username',
					'severity'    => 'error',
					'event'       => 'username_change_db_error',
					'user_id'     => $target_user_id,
					'user_label'  => $old_login,
					'description' => __( 'Database error while changing username', 'nexcode-shield' ),
					'result'      => __( 'Failed', 'nexcode-shield' ),
				)
			);
			return new WP_Error( 'saalsg_db', __( 'A database error prevented the change. No changes were made.', 'nexcode-shield' ) );
		}

		clean_user_cache( $target_user_id );

		// Verify the final persisted state.
		$fresh = get_userdata( $target_user_id );
		if ( ! $fresh || $fresh->user_login !== $new_login ) {
			$this->log->record(
				array(
					'category'    => 'username',
					'severity'    => 'error',
					'event'       => 'username_change_verify_failed',
					'user_id'     => $target_user_id,
					'user_label'  => $old_login,
					'description' => __( 'Username change could not be verified after writing', 'nexcode-shield' ),
					'result'      => __( 'Failed', 'nexcode-shield' ),
				)
			);
			return new WP_Error( 'saalsg_verify', __( 'The change could not be verified. Please check the user account.', 'nexcode-shield' ) );
		}

		$self_change = ( get_current_user_id() === $target_user_id );
		$this->invalidate_sessions( $target_user_id, $self_change );

		$this->log->record(
			array(
				'category'    => 'username',
				'severity'    => 'notice',
				'event'       => 'username_changed',
				'user_id'     => $target_user_id,
				'user_label'  => $new_login,
				/* translators: 1: old username, 2: new username. */
				'description' => sprintf( __( 'Username changed (%1$s → %2$s)', 'nexcode-shield' ), $old_login, $new_login ),
				'result'      => __( 'Success', 'nexcode-shield' ),
			)
		);

		return array(
			'old'  => $old_login,
			'new'  => $new_login,
			'self' => $self_change,
		);
	}

	/**
	 * Invalidate sessions after a username change.
	 *
	 * For a self-change, all sessions are destroyed and a fresh session is
	 * issued to the acting administrator so they are not locked out. The old
	 * auth cookie would otherwise become invalid because the login changed.
	 *
	 * @param int  $user_id     Target user ID.
	 * @param bool $self_change Whether the target is the current user.
	 * @return void
	 */
	private function invalidate_sessions( $user_id, $self_change ) {
		if ( ! class_exists( 'WP_Session_Tokens' ) ) {
			return;
		}

		$manager = WP_Session_Tokens::get_instance( $user_id );
		if ( ! $manager ) {
			return;
		}

		$manager->destroy_all();

		if ( $self_change ) {
			// Re-issue a valid cookie for the acting admin with the new login.
			wp_set_auth_cookie( $user_id, false );
		}
	}

	/**
	 * Record a blocked username-change attempt.
	 *
	 * @param int    $target_user_id Target user ID.
	 * @param string $reason         Short reason.
	 * @return void
	 */
	private function record_blocked( $target_user_id, $reason ) {
		$actor = wp_get_current_user();
		$this->log->record(
			array(
				'category'    => 'security',
				'severity'    => 'warning',
				'event'       => 'username_change_blocked',
				'user_id'     => $actor ? $actor->ID : 0,
				'user_label'  => $actor && $actor->ID ? $actor->user_login : 'unknown',
				/* translators: %s: reason the change was blocked. */
				'description' => sprintf( __( 'Username change blocked — %s', 'nexcode-shield' ), $reason ),
				'result'      => __( 'Blocked', 'nexcode-shield' ),
			)
		);
	}
}
