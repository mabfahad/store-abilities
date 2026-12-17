<?php
/**
 * Per-user, per-ability token bucket.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

defined( 'ABSPATH' ) || exit;

/**
 * A bucket holds `limit` tokens and refills continuously at `limit` per hour.
 * State is kept in a transient (object cache when available).
 * A limit of 0 means unlimited.
 */
final class RateLimiter {

	/**
	 * Whether a call is allowed now, without taking a token.
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 * @param int    $limit   Calls per hour.
	 * @return true|int True, or seconds until a token is available.
	 */
	public static function peek( string $ability, int $user_id, int $limit ) {
		if ( $limit <= 0 ) {
			return true;
		}
		$tokens = self::tokens( $ability, $user_id, $limit );
		if ( $tokens >= 1 ) {
			return true;
		}
		return (int) ceil( ( 1 - $tokens ) * HOUR_IN_SECONDS / $limit );
	}

	/**
	 * Takes a token.
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 * @param int    $limit   Calls per hour.
	 * @return bool Whether a token was available.
	 */
	public static function consume( string $ability, int $user_id, int $limit ): bool {
		if ( $limit <= 0 ) {
			return true;
		}
		$tokens = self::tokens( $ability, $user_id, $limit );
		if ( $tokens < 1 ) {
			return false;
		}
		set_transient(
			self::key( $ability, $user_id ),
			array(
				't'  => $tokens - 1,
				'at' => microtime( true ),
			),
			HOUR_IN_SECONDS
		);
		return true;
	}

	/**
	 * Resets a bucket.
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 */
	public static function reset( string $ability, int $user_id ): void {
		delete_transient( self::key( $ability, $user_id ) );
	}

	/**
	 * Current token count after refill.
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 * @param int    $limit   Bucket size and hourly refill.
	 */
	private static function tokens( string $ability, int $user_id, int $limit ): float {
		$state = get_transient( self::key( $ability, $user_id ) );
		if ( ! is_array( $state ) ) {
			return (float) $limit;
		}
		$elapsed = max( 0.0, microtime( true ) - (float) $state['at'] );
		return min( (float) $limit, (float) $state['t'] + $elapsed * $limit / HOUR_IN_SECONDS );
	}

	/**
	 * Transient key.
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 */
	private static function key( string $ability, int $user_id ): string {
		return 'sa_rl_' . md5( $ability . '|' . $user_id );
	}
}
