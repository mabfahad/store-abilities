<?php
/**
 * Constants and APIs PHPStan cannot see in the WordPress stubs.
 *
 * @package StoreAbilities
 */

define( 'STORE_ABILITIES_VERSION', '0.0.0' );
define( 'STORE_ABILITIES_FILE', __DIR__ . '/../../store-abilities.php' );
define( 'STORE_ABILITIES_DIR', __DIR__ . '/../../' );
define( 'STORE_ABILITIES_URL', 'https://example.org/wp-content/plugins/store-abilities/' );

// Action Scheduler (bundled with WooCommerce, not in the WooCommerce stubs).
if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
	/**
	 * Stub.
	 *
	 * @param int                  $timestamp First run.
	 * @param int                  $interval  Seconds between runs.
	 * @param string               $hook      Hook.
	 * @param array<mixed>         $args      Arguments.
	 * @param string               $group     Group.
	 * @param bool                 $unique    Unique.
	 * @param int                  $priority  Priority.
	 */
	function as_schedule_recurring_action( $timestamp, $interval, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ): int {
		return 0;
	}
	/**
	 * Stub.
	 *
	 * @param string       $hook  Hook.
	 * @param array<mixed> $args  Arguments.
	 * @param string       $group Group.
	 */
	function as_has_scheduled_action( $hook, $args = null, $group = '' ): bool {
		return false;
	}
	/**
	 * Stub.
	 *
	 * @param string       $hook  Hook.
	 * @param array<mixed> $args  Arguments.
	 * @param string       $group Group.
	 */
	function as_unschedule_all_actions( $hook, $args = array(), $group = '' ): void {}
}
