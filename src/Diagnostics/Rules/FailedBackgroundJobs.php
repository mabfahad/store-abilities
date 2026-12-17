<?php
/**
 * Rule: background jobs for the order failed or never ran.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics\Rules;

use StoreAbilities\Diagnostics\Cause;
use StoreAbilities\Diagnostics\Context;
use StoreAbilities\Diagnostics\Rule;

defined( 'ABSPATH' ) || exit;

/**
 * Finds Action Scheduler actions whose arguments reference the order.
 */
final class FailedBackgroundJobs implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'background_job_failed';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		global $wpdb;
		$actions_table = $wpdb->prefix . 'actionscheduler_actions';
		$logs_table    = $wpdb->prefix . 'actionscheduler_logs';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $actions_table ) ) !== $actions_table ) {
			return null;
		}

		$id   = (int) $context->order->get_id();
		$like = array(
			'%"order_id":' . $id . '%',
			'%"order_id":"' . $id . '"%',
			'%"order":' . $id . '%',
			'[' . $id . ']',
			'[' . $id . ',%',
			'{"0":' . $id . '}%',
		);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names only; $like holds six values.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_id, hook, status, scheduled_date_gmt, last_attempt_gmt FROM {$actions_table}
				WHERE ( status = 'failed' OR ( status = 'pending' AND scheduled_date_gmt < %s ) )
				AND ( args LIKE %s OR args LIKE %s OR args LIKE %s OR args = %s OR args LIKE %s OR args LIKE %s )
				ORDER BY action_id DESC LIMIT 10",
				gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
				...$like
			)
		);
		// phpcs:enable
		if ( ! $rows ) {
			return null;
		}

		$failed   = array();
		$past_due = array();
		foreach ( $rows as $row ) {
			$ref = 'action:' . (int) $row->action_id;
			$ts  = (int) strtotime( ( 'failed' === $row->status ? $row->last_attempt_gmt : $row->scheduled_date_gmt ) . ' UTC' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
			$message = (string) $wpdb->get_var( $wpdb->prepare( "SELECT message FROM {$logs_table} WHERE action_id = %d ORDER BY log_id DESC LIMIT 1", (int) $row->action_id ) );
			$label   = 'failed' === $row->status ? 'background job failed: ' . $row->hook : 'background job overdue: ' . $row->hook;
			$context->attach( $ref, $ts, sanitize_text_field( $label ), 'action_scheduler', $message );
			if ( 'failed' === $row->status ) {
				$failed[ $ref ] = (string) $row->hook;
			} else {
				$past_due[ $ref ] = (string) $row->hook;
			}
		}

		$parts = array();
		if ( $failed ) {
			$parts[] = sprintf( '%d background job(s) for this order failed (%s)', count( $failed ), implode( ', ', array_unique( $failed ) ) );
		}
		if ( $past_due ) {
			$parts[] = sprintf( '%d are overdue and never ran (%s)', count( $past_due ), implode( ', ', array_unique( $past_due ) ) );
		}

		return new Cause(
			'background_job_failed',
			$failed ? Cause::MEDIUM : Cause::LOW,
			implode( '; ', $parts ) . '. Follow-up work such as emails, stock sync or fulfilment may not have happened.',
			array_merge( array_keys( $failed ), array_keys( $past_due ) ),
			array( 'Open Tools > Scheduled Actions, search for the order ID, read the failure log and run the action again once the cause is fixed.' )
		);
	}
}
