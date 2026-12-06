<?php
/**
 * Settings storage, defaults, validation and Settings API registration.
 *
 * @package NexcodeShield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the single settings option (SAALSG_OPTION).
 */
class SAALSG_Settings {

	/**
	 * Minimum allowed idle timeout, in minutes.
	 */
	const MIN_TIMEOUT = 5;

	/**
	 * Maximum allowed idle timeout, in minutes.
	 */
	const MAX_TIMEOUT = 120;

	/**
	 * Settings group used by the Settings API.
	 */
	const GROUP = 'saalsg_settings_group';

	/**
	 * Allowed policy scopes.
	 *
	 * @var string[]
	 */
	const SCOPES = array( 'admins', 'admins_editors', 'custom' );

	/**
	 * Cached settings for the current request.
	 *
	 * @var array<string,mixed>|null
	 */
	private $cache = null;

	/**
	 * Default settings. Represents a known-safe configuration.
	 *
	 * @return array<string,mixed>
	 */
	public function defaults() {
		return array(
			'enabled'       => false,
			'timeout'       => 15,
			'warn_enabled'  => true,
			'warn_interval' => 2,
			'scope'         => 'admins',
			'custom_roles'  => array(),
			'multi_tab'     => true,
			'username_mgmt' => false,
			'reauth'        => true,
			'safe_redirect' => true,
			'retention'     => 30,
			'debug'         => false,
			'log_events'    => array( 'policy', 'session', 'username', 'security', 'compat' ),
			'last_update'   => '',
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( SAALSG_OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			$this->cache = wp_parse_args( $stored, $this->defaults() );
		}
		return $this->cache;
	}

	/**
	 * Retrieve a single setting.
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $fallback_value Fallback value.
	 * @return mixed
	 */
	public function get( $key, $fallback_value = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback_value;
	}

	/**
	 * Persist a full or partial settings array (sanitized).
	 *
	 * @param array<string,mixed> $values Values to merge and store.
	 * @return array<string,mixed> The stored, sanitized settings.
	 */
	public function update( array $values ) {
		$merged    = wp_parse_args( $values, $this->all() );
		$sanitized = $this->sanitize( $merged );
		update_option( SAALSG_OPTION, $sanitized );
		$this->cache = $sanitized;
		return $sanitized;
	}

	/**
	 * Reset settings to defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function reset() {
		$defaults                = $this->defaults();
		$defaults['last_update'] = $this->now_stamp();
		update_option( SAALSG_OPTION, $defaults );
		$this->cache = $defaults;
		return $defaults;
	}

	/**
	 * Register the option with the Settings API.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Register setting + sanitize callback.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			SAALSG_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => $this->defaults(),
			)
		);
	}

	/**
	 * Sanitize and validate an incoming settings array.
	 *
	 * Every value is validated server-side regardless of client input.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ) {
		$defaults = $this->defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		$out['enabled']       = ! empty( $input['enabled'] );
		$out['warn_enabled']  = ! empty( $input['warn_enabled'] );
		$out['multi_tab']     = ! empty( $input['multi_tab'] );
		$out['username_mgmt'] = ! empty( $input['username_mgmt'] );
		$out['reauth']        = ! empty( $input['reauth'] );
		$out['safe_redirect'] = ! empty( $input['safe_redirect'] );
		$out['debug']         = ! empty( $input['debug'] );

		// Timeout: clamp into the validated range. Never allow 0/unbounded.
		$timeout         = isset( $input['timeout'] ) ? absint( $input['timeout'] ) : $defaults['timeout'];
		$out['timeout']  = max( self::MIN_TIMEOUT, min( self::MAX_TIMEOUT, $timeout ) );

		// Warning interval: 1, 2 or 5 minutes, and strictly less than timeout.
		$allowed_warn        = array( 1, 2, 5 );
		$warn                = isset( $input['warn_interval'] ) ? absint( $input['warn_interval'] ) : $defaults['warn_interval'];
		$warn                = in_array( $warn, $allowed_warn, true ) ? $warn : $defaults['warn_interval'];
		if ( $out['timeout'] <= $warn ) {
			$warn = 1;
		}
		$out['warn_interval'] = $warn;

		// Scope.
		$scope         = isset( $input['scope'] ) ? sanitize_key( $input['scope'] ) : $defaults['scope'];
		$out['scope']  = in_array( $scope, self::SCOPES, true ) ? $scope : 'admins';

		// Custom roles: validate against existing roles on this install.
		$roles        = isset( $input['custom_roles'] ) && is_array( $input['custom_roles'] ) ? $input['custom_roles'] : array();
		$valid_roles  = array_keys( wp_roles()->roles );
		$custom       = array();
		foreach ( $roles as $role ) {
			$role = sanitize_key( $role );
			if ( in_array( $role, $valid_roles, true ) ) {
				$custom[] = $role;
			}
		}
		$out['custom_roles'] = array_values( array_unique( $custom ) );

		// Retention: 1 - 365 days.
		$retention        = isset( $input['retention'] ) ? absint( $input['retention'] ) : $defaults['retention'];
		$out['retention'] = max( 1, min( 365, $retention ) );

		// Log event categories.
		$allowed_events    = array( 'policy', 'session', 'username', 'security', 'compat' );
		$events            = isset( $input['log_events'] ) && is_array( $input['log_events'] ) ? $input['log_events'] : $defaults['log_events'];
		$clean_events      = array();
		foreach ( $events as $event ) {
			$event = sanitize_key( $event );
			if ( in_array( $event, $allowed_events, true ) ) {
				$clean_events[] = $event;
			}
		}
		$out['log_events'] = $clean_events ? array_values( array_unique( $clean_events ) ) : $allowed_events;

		// Timestamp of last change (display only).
		$out['last_update'] = $this->now_stamp();

		return $out;
	}

	/**
	 * Human-readable "last updated" stamp in site timezone.
	 *
	 * @return string
	 */
	private function now_stamp() {
		return wp_date( 'M j, Y · H:i' );
	}
}
