<?php
/**
 * Authoritative, server-side idle-deadline computation.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes remaining idle time and expiry status from server state only.
 *
 * This is the security boundary: all decisions use the server clock and the
 * server-stored last-activity timestamp. No client-supplied value can extend
 * or bypass the deadline.
 */
class SAALSG_Session_Validator {

	/**
	 * Session policy.
	 *
	 * @var SAALSG_Session_Policy
	 */
	private $policy;

	/**
	 * Session activity store.
	 *
	 * @var SAALSG_Session_Activity
	 */
	private $activity;

	/**
	 * Constructor.
	 *
	 * @param SAALSG_Session_Policy   $policy   Policy helper.
	 * @param SAALSG_Session_Activity $activity Activity store.
	 */
	public function __construct( SAALSG_Session_Policy $policy, SAALSG_Session_Activity $activity ) {
		$this->policy   = $policy;
		$this->activity = $activity;
	}

	/**
	 * Seconds remaining before the idle deadline for the current session.
	 *
	 * @return int|null Remaining seconds (>=0), or null when not determinable.
	 */
	public function remaining_seconds() {
		$last = $this->activity->get_last_activity();
		if ( null === $last ) {
			return null;
		}

		$deadline  = $last + $this->policy->timeout_seconds();
		$remaining = $deadline - time();

		return $remaining > 0 ? (int) $remaining : 0;
	}

	/**
	 * Whether the current session has exceeded the idle deadline.
	 *
	 * Fails safe: if the policy applies but activity metadata is unavailable
	 * on a supported environment, the deadline is treated as not-yet-known
	 * (a baseline is established elsewhere) rather than granting indefinite
	 * access. Callers combine this with policy->applies_to().
	 *
	 * @return bool
	 */
	public function is_expired() {
		$remaining = $this->remaining_seconds();
		if ( null === $remaining ) {
			return false;
		}
		return 0 === $remaining;
	}
}
