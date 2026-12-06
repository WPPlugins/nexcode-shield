<?php
/**
 * Per-session activity metadata, keyed to the WordPress session token.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores a "last activity" timestamp inside the WordPress session token
 * record for the current authenticated session.
 *
 * This uses the native WP_Session_Tokens API, which already stores sessions
 * keyed by a one-way hash (the "verifier") of the raw token. The plugin never
 * stores the raw token or any credential: it only adds a plugin-owned numeric
 * timestamp to the existing session record.
 */
class SAALSG_Session_Activity {

	/**
	 * Key under which the activity timestamp is stored in the session array.
	 */
	const META_KEY = 'saalsg_last_activity';

	/**
	 * Resolve the session token manager for a user.
	 *
	 * @param int $user_id User ID.
	 * @return WP_Session_Tokens|null
	 */
	private function manager( $user_id ) {
		if ( ! class_exists( 'WP_Session_Tokens' ) || $user_id <= 0 ) {
			return null;
		}
		return WP_Session_Tokens::get_instance( $user_id );
	}

	/**
	 * Whether the environment supports per-session metadata.
	 *
	 * @return bool
	 */
	public function is_supported() {
		return class_exists( 'WP_Session_Tokens' ) && function_exists( 'wp_get_session_token' );
	}

	/**
	 * Get the last-activity timestamp for the current session.
	 *
	 * @return int|null Unix timestamp, or null when unavailable.
	 */
	public function get_last_activity() {
		if ( ! $this->is_supported() ) {
			return null;
		}

		$token = wp_get_session_token();
		if ( empty( $token ) ) {
			return null;
		}

		$manager = $this->manager( get_current_user_id() );
		if ( ! $manager ) {
			return null;
		}

		$session = $manager->get( $token );
		if ( ! is_array( $session ) ) {
			return null;
		}

		if ( isset( $session[ self::META_KEY ] ) ) {
			return (int) $session[ self::META_KEY ];
		}

		// No activity recorded yet: fall back to the login time.
		return isset( $session['login'] ) ? (int) $session['login'] : null;
	}

	/**
	 * Record activity "now" for the current session.
	 *
	 * The timestamp is always generated server-side; client-supplied
	 * timestamps are never trusted.
	 *
	 * @return bool True when the session record was updated.
	 */
	public function touch() {
		if ( ! $this->is_supported() ) {
			return false;
		}

		$token = wp_get_session_token();
		if ( empty( $token ) ) {
			return false;
		}

		$manager = $this->manager( get_current_user_id() );
		if ( ! $manager ) {
			return false;
		}

		$session = $manager->get( $token );
		if ( ! is_array( $session ) ) {
			return false;
		}

		$session[ self::META_KEY ] = time();
		$manager->update( $token, $session );

		return true;
	}

	/**
	 * Ensure a baseline activity timestamp exists for the current session.
	 *
	 * Used as a grace step so a brand-new session is never immediately
	 * logged out when no metadata exists yet.
	 *
	 * @return void
	 */
	public function ensure_baseline() {
		if ( ! $this->is_supported() ) {
			return;
		}

		$token = wp_get_session_token();
		if ( empty( $token ) ) {
			return;
		}

		$manager = $this->manager( get_current_user_id() );
		if ( ! $manager ) {
			return;
		}

		$session = $manager->get( $token );
		if ( is_array( $session ) && ! isset( $session[ self::META_KEY ] ) ) {
			$session[ self::META_KEY ] = time();
			$manager->update( $token, $session );
		}
	}
}
