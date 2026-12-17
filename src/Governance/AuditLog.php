<?php
/**
 * Writes and reads the audit log.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Installer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One row per managed ability call, including denials, errors and approval holds.
 */
final class AuditLog {

	public const STATUS_OK      = 'ok';
	public const STATUS_DENIED  = 'denied';
	public const STATUS_ERROR   = 'error';
	public const STATUS_PENDING = 'pending';

	/**
	 * Denials already logged in this request (permission checks can run twice per call).
	 *
	 * @var array<string, bool>
	 */
	private static array $denied_seen = array();

	/**
	 * Records a finished call.
	 *
	 * @param string $ability     Ability name.
	 * @param mixed  $input       Input.
	 * @param mixed  $result      Result or WP_Error.
	 * @param int    $duration_ms Duration in milliseconds.
	 * @param string $status      Optional explicit status.
	 */
	public static function record( string $ability, $input, $result, int $duration_ms, string $status = '' ): int {
		if ( '' === $status ) {
			$status = is_wp_error( $result ) ? self::STATUS_ERROR : self::STATUS_OK;
		}
		return self::insert( $ability, $input, $status, self::summarize( $result ), $duration_ms );
	}

	/**
	 * Records a denial, once per request for the same ability, reason and input.
	 *
	 * @param string   $ability Ability name.
	 * @param mixed    $input   Input.
	 * @param WP_Error $reason  Why it was denied.
	 */
	public static function denied( string $ability, $input, WP_Error $reason ): void {
		$key = $ability . '|' . $reason->get_error_code() . '|' . md5( (string) wp_json_encode( $input ) );
		if ( isset( self::$denied_seen[ $key ] ) ) {
			return;
		}
		self::$denied_seen[ $key ] = true;
		self::insert( $ability, $input, self::STATUS_DENIED, $reason->get_error_message(), 0 );
	}

	/**
	 * Inserts a row.
	 *
	 * @param string $ability     Ability name.
	 * @param mixed  $input       Input (redacted before storage).
	 * @param string $status      Status.
	 * @param string $summary     Result summary.
	 * @param int    $duration_ms Duration.
	 */
	private static function insert( string $ability, $input, string $status, string $summary, int $duration_ms ): int {
		global $wpdb;

		/**
		 * Filters whether a call is written to the audit log.
		 *
		 * @param bool   $log     Whether to log.
		 * @param string $ability Ability name.
		 * @param string $status  Status.
		 */
		if ( ! apply_filters( 'store_abilities_audit_log_enabled', true, $ability, $status ) ) {
			return 0;
		}

		$wpdb->insert(
			Installer::audit_table(),
			array(
				'created_at'     => current_time( 'mysql', true ),
				'user_id'        => get_current_user_id(),
				'ability'        => substr( $ability, 0, 191 ),
				'source'         => Gate::source( $ability ),
				'status'         => $status,
				'input_json'     => null === $input ? null : (string) wp_json_encode( Redactor::for_log( $input ) ),
				'result_summary' => mb_substr( $summary, 0, 500 ),
				'duration_ms'    => max( 0, $duration_ms ),
				'client_info'    => self::client_info(),
				'ip_hash'        => self::ip_hash(),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		/**
		 * Fires after a call was written to the audit log.
		 *
		 * @param int    $id      Row ID.
		 * @param string $ability Ability name.
		 * @param string $status  Status.
		 */
		do_action( 'store_abilities_audit_logged', (int) $wpdb->insert_id, $ability, $status );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Short text for the result column: the result's summary, or the error.
	 *
	 * @param mixed $result Result.
	 */
	private static function summarize( $result ): string {
		if ( is_wp_error( $result ) ) {
			return $result->get_error_code() . ': ' . $result->get_error_message();
		}
		if ( is_array( $result ) && isset( $result['summary'] ) && is_string( $result['summary'] ) ) {
			return (string) Redactor::for_log( $result['summary'] );
		}
		if ( is_array( $result ) ) {
			return sprintf( '%d item(s)', count( $result ) );
		}
		return is_scalar( $result ) ? (string) Redactor::for_log( (string) $result ) : '';
	}

	/**
	 * Channel and client, e.g. `mcp · claude-desktop/1.2`.
	 */
	public static function client_info(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$channel = 'cli';
		} elseif ( isset( $_SERVER['REQUEST_URI'] ) && str_contains( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), '/mcp/' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$channel = 'mcp';
		} elseif ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) {
			$channel = 'rest';
		} else {
			$channel = 'php';
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( $agent ? $channel . ' · ' . $agent : $channel, 0, 191 );
	}

	/**
	 * Keyed hash of the client IP (the IP itself is never stored).
	 */
	private static function ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return '' === $ip ? '' : hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}
}
