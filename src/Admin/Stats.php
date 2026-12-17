<?php
/**
 * Aggregates the audit log for the admin screens.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Admin;

use StoreAbilities\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only queries for the Overview and Abilities screens.
 */
final class Stats {

	/**
	 * Calls by status in a window.
	 *
	 * @param int $since Unix time.
	 * @param int $until Unix time.
	 * @return array<string, int>
	 */
	public static function counts( int $since, int $until ): array {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE created_at >= %s AND created_at < %s GROUP BY status", gmdate( 'Y-m-d H:i:s', $since ), gmdate( 'Y-m-d H:i:s', $until ) ) );
		$out  = array(
			'total'   => 0,
			'ok'      => 0,
			'denied'  => 0,
			'error'   => 0,
			'pending' => 0,
		);
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->status ] = (int) $row->n;
			$out['total']                += (int) $row->n;
		}
		return $out;
	}

	/**
	 * Denials by reason in a window, e.g. rate-limited vs disabled.
	 *
	 * @param int $since Unix time.
	 * @return array<string, int>
	 */
	public static function denial_reasons( int $since ): array {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT result_summary FROM {$table} WHERE status = 'denied' AND created_at >= %s LIMIT 1000", gmdate( 'Y-m-d H:i:s', $since ) ) );
		$out  = array(
			'rate_limited' => 0,
			'disabled'     => 0,
			'paused'       => 0,
			'forbidden'    => 0,
		);
		foreach ( (array) $rows as $text ) {
			$text = (string) $text;
			if ( str_contains( $text, 'Rate limit' ) ) {
				++$out['rate_limited'];
			} elseif ( str_contains( $text, 'switched off' ) ) {
				++$out['disabled'];
			} elseif ( str_contains( $text, 'paused' ) ) {
				++$out['paused'];
			} else {
				++$out['forbidden'];
			}
		}
		return $out;
	}

	/**
	 * 95th percentile duration of successful calls.
	 *
	 * @param int $since Unix time.
	 */
	public static function p95_ms( int $since ): ?int {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$values = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT duration_ms FROM {$table} WHERE status = 'ok' AND created_at >= %s ORDER BY duration_ms ASC LIMIT 10000", gmdate( 'Y-m-d H:i:s', $since ) ) ) );
		if ( ! $values ) {
			return null;
		}
		return $values[ (int) max( 0, ceil( 0.95 * count( $values ) ) - 1 ) ];
	}

	/**
	 * Calls and errors per ability.
	 *
	 * @param int $since Unix time.
	 * @return array<string, array{calls: int, errors: int}>
	 */
	public static function per_ability( int $since ): array {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ability, COUNT(*) AS calls, SUM(status = 'error') AS errors FROM {$table} WHERE created_at >= %s GROUP BY ability ORDER BY calls DESC", gmdate( 'Y-m-d H:i:s', $since ) ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->ability ] = array(
				'calls'  => (int) $row->calls,
				'errors' => (int) $row->errors,
			);
		}
		return $out;
	}

	/**
	 * Most recent call, optionally by one user.
	 *
	 * @param int $user_id User ID, or 0 for anyone.
	 * @return array<string, mixed>|null
	 */
	public static function last_call( int $user_id = 0 ): ?array {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$row = $user_id
			? $wpdb->get_row( $wpdb->prepare( "SELECT id, created_at, user_id, ability, status, client_info FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT 1", $user_id ), ARRAY_A )
			: $wpdb->get_row( "SELECT id, created_at, user_id, ability, status, client_info FROM {$table} ORDER BY id DESC LIMIT 1", ARRAY_A );
		// phpcs:enable
		return $row ?: null;
	}
}
