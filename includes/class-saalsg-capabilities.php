<?php
/**
 * Capability management.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Grants and revokes the plugin's custom management capability.
 *
 * The plugin never grants or removes WordPress core capabilities. It only
 * manages its own SAALSG_CAP capability, mapped to the administrator role.
 */
class SAALSG_Capabilities {

	/**
	 * Add the management capability to the administrator role.
	 *
	 * @return void
	 */
	public static function grant() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( SAALSG_CAP ) ) {
			$role->add_cap( SAALSG_CAP );
		}
	}

	/**
	 * Remove the management capability from all roles.
	 *
	 * @return void
	 */
	public static function revoke() {
		if ( ! function_exists( 'wp_roles' ) ) {
			return;
		}
		foreach ( wp_roles()->roles as $slug => $details ) {
			$role = get_role( $slug );
			if ( $role && $role->has_cap( SAALSG_CAP ) ) {
				$role->remove_cap( SAALSG_CAP );
			}
		}
	}

	/**
	 * Whether the current user may manage the plugin.
	 *
	 * Requires both the custom capability and manage_options so that a
	 * mis-assigned custom capability can never, on its own, expose
	 * security-sensitive controls.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( SAALSG_CAP ) && current_user_can( 'manage_options' );
	}
}
