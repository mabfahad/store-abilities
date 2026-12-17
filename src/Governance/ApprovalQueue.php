<?php
/**
 * Holds write requests until a human approves them.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Installer;
use StoreAbilities\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The approval queue (`{prefix}sa_approvals`).
 *
 * Two kinds of request end up here:
 * - our own write abilities (coupon-create) create a draft and queue it themselves;
 * - other managed write abilities (woocommerce/*) are held by the Guard: the call is stored and
 *   replayed when approved.
 *
 * Approving or rejecting runs a handler per ability (`store_abilities_approval_handlers` filter).
 */
final class ApprovalQueue {

	public const PENDING  = 'pending';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';
	public const EXPIRED  = 'expired';

	public const EXPIRE_HOOK = 'store_abilities_expire_approvals';

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_action(
			self::EXPIRE_HOOK,
			static function (): void {
				self::expire_due();
			}
		);
		add_action( 'action_scheduler_init', array( self::class, 'schedule' ) );
	}

	/**
	 * Schedules the hourly expiry job.
	 */
	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::EXPIRE_HOOK, array(), Maintenance::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS, self::EXPIRE_HOOK, array(), Maintenance::GROUP );
		}
	}

	/**
	 * Removes the expiry job.
	 */
	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::EXPIRE_HOOK, array(), Maintenance::GROUP );
		}
	}

	/**
	 * Adds a request.
	 *
	 * @param string               $ability     Ability name.
	 * @param mixed                $payload     What to do on approval (input).
	 * @param array<string, mixed> $preview     What the reviewer sees: fields, guardrails, reason.
	 * @param string               $object_type Draft object type, e.g. `shop_coupon`.
	 * @param int                  $object_id   Draft object ID.
	 * @return int Approval ID.
	 */
	public static function create( string $ability, $payload, array $preview, string $object_type = '', int $object_id = 0 ): int {
		global $wpdb;
		$hours = (int) Settings::get( 'approval_expiry_hours', 24 );
		$wpdb->insert(
			Installer::approvals_table(),
			array(
				'created_at'   => current_time( 'mysql', true ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + $hours * HOUR_IN_SECONDS ),
				'ability'      => $ability,
				'requested_by' => get_current_user_id(),
				'payload_json' => (string) wp_json_encode( $payload ),
				'preview_json' => (string) wp_json_encode( $preview ),
				'object_type'  => $object_type,
				'object_id'    => $object_id,
				'status'       => self::PENDING,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires when a request is queued for approval.
		 *
		 * @param int    $id      Approval ID.
		 * @param string $ability Ability name.
		 */
		do_action( 'store_abilities_approval_created', $id, $ability );
		return $id;
	}

	/**
	 * Holds a call to a managed write ability (Guard). Returns an error the agent can relay.
	 *
	 * @param string $ability Ability name.
	 * @param mixed  $input   Input.
	 */
	public static function hold( string $ability, $input ): WP_Error {
		$preview = array(
			'title'  => sprintf( 'Run %s', $ability ),
			'fields' => array(),
			'reason' => '',
		);
		foreach ( (array) $input as $key => $value ) {
			$preview['fields'][] = array(
				'field' => (string) $key,
				'value' => is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ),
			);
		}
		$id = self::create( $ability, $input, $preview );
		return new WP_Error(
			'store_abilities_approval_pending',
			sprintf( 'This change was not made yet. It is waiting for the store owner\'s approval as request #%d (WooCommerce > AI Abilities > Approvals). Tell the user; do not retry.', $id ),
			array(
				'status'      => 202,
				'approval_id' => $id,
			)
		);
	}

	/**
	 * Loads one request.
	 *
	 * @param int $id Approval ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Installer::approvals_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Lists requests, newest first.
	 *
	 * @param string $status Status filter, or '' for all.
	 * @param int    $limit  Max rows.
	 * @param int    $offset Offset.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list( string $status = self::PENDING, int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		self::expire_due();
		$table = Installer::approvals_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $status
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $status, $limit, $offset ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		// phpcs:enable
		return array_map( array( self::class, 'hydrate' ), (array) $rows );
	}

	/**
	 * Number of pending requests.
	 */
	public static function count_pending(): int {
		global $wpdb;
		$table = Installer::approvals_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s AND expires_at > %s", self::PENDING, current_time( 'mysql', true ) ) );
	}

	/**
	 * Approves a request and carries it out.
	 *
	 * @param int    $id   Approval ID.
	 * @param string $note Reviewer note.
	 * @return array<string, mixed>|WP_Error The result of carrying it out.
	 */
	public static function approve( int $id, string $note = '' ) {
		$request = self::pending( $id );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$handler = self::handler( (string) $request['ability'] );
		$result  = $handler ? call_user_func( $handler['approve'], $request ) : Guard::run_approved( (string) $request['ability'], $request['payload'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::decide( $id, self::APPROVED, $note );
		return is_array( $result ) ? $result : array( 'result' => $result );
	}

	/**
	 * Rejects a request and discards its draft.
	 *
	 * @param int    $id   Approval ID.
	 * @param string $note Reviewer note.
	 * @return true|WP_Error
	 */
	public static function reject( int $id, string $note = '' ) {
		$request = self::pending( $id );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$handler = self::handler( (string) $request['ability'] );
		if ( $handler && isset( $handler['discard'] ) ) {
			call_user_func( $handler['discard'], $request );
		}
		self::decide( $id, self::REJECTED, $note );
		return true;
	}

	/**
	 * Marks overdue requests as expired and discards their drafts.
	 *
	 * @return int Requests expired.
	 */
	public static function expire_due(): int {
		global $wpdb;
		$table = Installer::approvals_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s AND expires_at <= %s LIMIT 200", self::PENDING, current_time( 'mysql', true ) ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$request = self::hydrate( $row );
			$handler = self::handler( (string) $request['ability'] );
			if ( $handler && isset( $handler['discard'] ) ) {
				call_user_func( $handler['discard'], $request );
			}
			$wpdb->update( $table, array( 'status' => self::EXPIRED ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) );
		}
		return count( (array) $rows );
	}

	/**
	 * Loads a request that can still be decided.
	 *
	 * @param int $id Approval ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function pending( int $id ) {
		self::expire_due();
		$request = self::get( $id );
		if ( ! $request ) {
			return new WP_Error( 'store_abilities_approval_not_found', 'Approval request not found.', array( 'status' => 404 ) );
		}
		if ( self::PENDING !== $request['status'] ) {
			return new WP_Error( 'store_abilities_approval_closed', sprintf( 'Approval request #%d is already %s.', $id, $request['status'] ), array( 'status' => 409 ) );
		}
		return $request;
	}

	/**
	 * Records the decision.
	 *
	 * @param int    $id     Approval ID.
	 * @param string $status New status.
	 * @param string $note   Note.
	 */
	private static function decide( int $id, string $status, string $note ): void {
		global $wpdb;
		$wpdb->update(
			Installer::approvals_table(),
			array(
				'status'     => $status,
				'decided_by' => get_current_user_id(),
				'decided_at' => current_time( 'mysql', true ),
				'note'       => sanitize_textarea_field( $note ),
			),
			array(
				'id'     => $id,
				'status' => self::PENDING,
			),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d', '%s' )
		);

		/**
		 * Fires after an approval request was decided.
		 *
		 * @param int    $id     Approval ID.
		 * @param string $status approved or rejected.
		 */
		do_action( 'store_abilities_approval_decided', $id, $status );
	}

	/**
	 * Approve/discard handlers for abilities that create drafts.
	 *
	 * @param string $ability Ability name.
	 * @return array{approve: callable, discard?: callable}|null
	 */
	private static function handler( string $ability ): ?array {
		/**
		 * Filters approval handlers, keyed by ability name. Each handler has an `approve`
		 * callable (receives the request, returns an array or WP_Error) and optionally `discard`.
		 * Abilities without a handler are replayed through the Guard on approval.
		 *
		 * @param array<string, array<string, callable>> $handlers Handlers.
		 */
		$handlers = (array) apply_filters( 'store_abilities_approval_handlers', array() );
		$handler  = $handlers[ $ability ] ?? null;
		return is_array( $handler ) && isset( $handler['approve'] ) && is_callable( $handler['approve'] ) ? $handler : null;
	}

	/**
	 * Decodes JSON columns and casts IDs.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$row['id']           = (int) $row['id'];
		$row['object_id']    = (int) $row['object_id'];
		$row['requested_by'] = (int) $row['requested_by'];
		$row['decided_by']   = (int) $row['decided_by'];
		$row['payload']      = json_decode( (string) $row['payload_json'], true );
		$row['preview']      = json_decode( (string) $row['preview_json'], true ) ?: array();
		unset( $row['payload_json'], $row['preview_json'] );
		return $row;
	}
}
