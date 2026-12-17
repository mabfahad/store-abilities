<?php
/**
 * Decides whether a managed ability may run.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime checks layered on top of each ability's own permission callback:
 * kill switch, per-ability switch, who may use abilities, and the rate limit.
 */
final class Gate {

	/** Capability that lets a user call managed abilities at all. */
	public const CAPABILITY = 'sa_use_abilities';

	/**
	 * Annotations seen at registration, by ability name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $annotations = array();

	/**
	 * Namespaces under governance.
	 *
	 * @return string[]
	 */
	public static function namespaces(): array {
		/**
		 * Filters the ability namespaces Store Abilities governs.
		 *
		 * @param string[] $namespaces Namespaces without the trailing slash.
		 */
		return (array) apply_filters( 'store_abilities_managed_namespaces', array( 'store-abilities', 'woocommerce' ) );
	}

	/**
	 * Whether an ability is governed.
	 *
	 * @param string $name Ability name.
	 */
	public static function manages( string $name ): bool {
		foreach ( self::namespaces() as $namespace ) {
			if ( str_starts_with( $name, $namespace . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * `ours` or `core` for the audit log and admin screens.
	 *
	 * @param string $name Ability name.
	 */
	public static function source( string $name ): string {
		return str_starts_with( $name, 'store-abilities/' ) ? 'ours' : 'core';
	}

	/**
	 * Remembers an ability's annotations (called at registration).
	 *
	 * @param string               $name        Ability name.
	 * @param array<string, mixed> $annotations Annotations.
	 */
	public static function remember( string $name, array $annotations ): void {
		self::$annotations[ $name ] = $annotations;
	}

	/**
	 * Effective configuration for an ability.
	 *
	 * @param string $name Ability name.
	 * @return array{enabled: bool, rate_limit: int, approval: bool}
	 */
	public static function config( string $name ): array {
		return Settings::ability( $name, self::$annotations[ $name ] ?? array() );
	}

	/**
	 * Whether the ability only reads.
	 *
	 * @param string $name Ability name.
	 */
	public static function is_readonly( string $name ): bool {
		return ! empty( self::$annotations[ $name ]['readonly'] );
	}

	/**
	 * Who may call: the user must hold the agent capability or manage WooCommerce.
	 *
	 * Runs in the permission callback. Core reports any permission failure to the client as a
	 * generic "no permission" error, which is right for this check.
	 *
	 * @param string $name Ability name.
	 * @return true|WP_Error
	 */
	public static function check_access( string $name ) {
		if ( ! self::user_may_use() ) {
			return new WP_Error(
				'store_abilities_forbidden',
				'This user is not allowed to use store abilities.',
				array(
					'status'  => 403,
					'ability' => $name,
				)
			);
		}
		return true;
	}

	/**
	 * Whether the call may run now: kill switch, per-ability switch, rate limit.
	 *
	 * Runs in the execute callback, so the agent gets a specific reason ("paused", "retry in 40
	 * seconds") instead of core's generic permission error. Does not consume a token.
	 *
	 * @param string $name Ability name.
	 * @return true|WP_Error
	 */
	public static function check_runtime( string $name ) {
		if ( Settings::get( 'paused' ) ) {
			return new WP_Error( 'store_abilities_paused', 'AI access to this store is paused by the store owner. Do not retry; tell the user.', array( 'status' => 503 ) );
		}

		$config = self::config( $name );
		if ( ! $config['enabled'] ) {
			return new WP_Error( 'store_abilities_disabled', sprintf( 'The ability %s is switched off by the store owner. Do not retry; tell the user.', $name ), array( 'status' => 403 ) );
		}

		$wait = RateLimiter::peek( $name, get_current_user_id(), $config['rate_limit'] );
		if ( true !== $wait ) {
			return new WP_Error(
				'store_abilities_rate_limited',
				sprintf( 'Rate limit reached for %s (%d calls per hour). Try again in %d seconds.', $name, $config['rate_limit'], $wait ),
				array(
					'status'      => 429,
					'retry_after' => $wait,
				)
			);
		}

		/**
		 * Filters the runtime decision for a managed ability call.
		 *
		 * @param true|WP_Error $decision Decision.
		 * @param string        $name     Ability name.
		 */
		return apply_filters( 'store_abilities_gate_check', true, $name );
	}

	/**
	 * Whether the current user may use managed abilities: the AI Agent role or a store manager.
	 */
	public static function user_may_use(): bool {
		return current_user_can( self::CAPABILITY ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Whether calls must wait for a human.
	 *
	 * @param string $name Ability name.
	 */
	public static function requires_approval( string $name ): bool {
		return ! self::is_readonly( $name ) && self::config( $name )['approval'];
	}
}
