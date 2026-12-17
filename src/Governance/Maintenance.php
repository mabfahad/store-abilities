<?php
/**
 * Daily housekeeping through Action Scheduler.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Installer;
use StoreAbilities\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prunes the audit log after the retention period, and runs other daily jobs.
 */
final class Maintenance {

	public const HOOK  = 'store_abilities_daily_maintenance';
	public const GROUP = 'store-abilities';

	/** Rows deleted per query, to keep locks short on big logs. */
	private const BATCH = 5000;

	/**
	 * Hooks in and makes sure the recurring job exists.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'action_scheduler_init', array( self::class, 'schedule' ) );
	}

	/**
	 * Schedules the daily job once.
	 */
	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 03:15' ), DAY_IN_SECONDS, self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Removes the scheduled job (deactivation).
	 */
	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Runs all daily jobs.
	 */
	public static function run(): void {
		self::prune_audit_log();

		/**
		 * Fires during the daily maintenance run.
		 */
		do_action( 'store_abilities_maintenance' );
	}

	/**
	 * Deletes audit rows older than the retention period.
	 *
	 * @return int Rows deleted.
	 */
	public static function prune_audit_log(): int {
		global $wpdb;
		$days    = (int) Settings::get( 'retention_days', 30 );
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table   = Installer::audit_table();
		$deleted = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
			$rows     = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT %d", $cutoff, self::BATCH ) );
			$deleted += $rows;
		} while ( self::BATCH === $rows );
		return $deleted;
	}
}
