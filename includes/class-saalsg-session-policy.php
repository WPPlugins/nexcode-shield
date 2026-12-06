<?php
/**
 * Session policy helper.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the effective idle policy and whether it applies to a user.
 */
class SAALSG_Session_Policy {

	/**
	 * Settings module.
	 *
	 * @var SAALSG_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Settings $settings Settings module.
	 */
	public function __construct( SAALSG_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether idle enforcement is enabled by policy.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( 'enabled', false );
	}

	/**
	 * Idle timeout in seconds (always within validated bounds).
	 *
	 * @return int
	 */
	public function timeout_seconds() {
		$minutes = (int) $this->settings->get( 'timeout', 15 );
		$minutes = max( SAALSG_Settings::MIN_TIMEOUT, min( SAALSG_Settings::MAX_TIMEOUT, $minutes ) );
		return $minutes * MINUTE_IN_SECONDS;
	}

	/**
	 * Warning interval in seconds, 0 when warnings are disabled.
	 *
	 * @return int
	 */
	public function warn_seconds() {
		if ( ! $this->settings->get( 'warn_enabled', true ) ) {
			return 0;
		}
		return (int) $this->settings->get( 'warn_interval', 2 ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Roles covered by the policy on this installation.
	 *
	 * @return string[]
	 */
	public function covered_roles() {
		$scope = $this->settings->get( 'scope', 'admins' );

		switch ( $scope ) {
			case 'admins_editors':
				$roles = array( 'administrator', 'editor' );
				break;
			case 'custom':
				$roles = (array) $this->settings->get( 'custom_roles', array() );
				if ( empty( $roles ) ) {
					$roles = array( 'administrator' );
				}
				break;
			case 'admins':
			default:
				$roles = array( 'administrator' );
				break;
		}

		// Only return roles that exist on this install.
		$valid = array_keys( wp_roles()->roles );
		return array_values( array_intersect( $roles, $valid ) );
	}

	/**
	 * Whether the policy applies to the given user.
	 *
	 * @param WP_User|null $user User object. Defaults to current user.
	 * @return bool
	 */
	public function applies_to( $user = null ) {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		if ( null === $user ) {
			$user = wp_get_current_user();
		}

		if ( ! $user instanceof WP_User || 0 === $user->ID ) {
			return false;
		}

		$covered = $this->covered_roles();
		$roles   = (array) $user->roles;

		return (bool) array_intersect( $covered, $roles );
	}
}
