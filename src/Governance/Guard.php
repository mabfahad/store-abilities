<?php
/**
 * Wraps managed abilities' callbacks at registration.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces governance on every managed ability. See docs/adr/0001.
 */
final class Guard {

	/**
	 * Attaches the registration filter. Must run before `wp_abilities_api_init`.
	 */
	public static function init(): void {
		add_filter( 'wp_register_ability_args', array( self::class, 'wrap' ), 10, 2 );
	}

	/**
	 * Replaces permission and execute callbacks with governed versions.
	 *
	 * @param array<string, mixed> $args Ability args.
	 * @param string               $name Ability name.
	 * @return array<string, mixed>
	 */
	public static function wrap( array $args, string $name ): array {
		if ( ! self::manages( $name ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}

		Gate::remember( $name, (array) ( $args['meta']['annotations'] ?? array() ) );

		$original_permission = $args['permission_callback'] ?? null;
		$required_caps       = (array) ( $args['required_capabilities'] ?? array() );
		$original_execute    = $args['execute_callback'];

		// Core checks required_capabilities before the permission callback, which would skip our
		// logging. Check them ourselves instead.
		unset( $args['required_capabilities'] );

		$args['permission_callback'] = static function ( $input = null ) use ( $name, $original_permission, $required_caps ) {
			$decision = Gate::check_access( $name );
			if ( true === $decision ) {
				foreach ( $required_caps as $cap ) {
					if ( ! current_user_can( (string) $cap ) ) {
						$decision = new WP_Error( 'store_abilities_missing_capability', sprintf( 'The user lacks the %s capability.', $cap ), array( 'status' => 403 ) );
						break;
					}
				}
			}
			if ( true === $decision && is_callable( $original_permission ) ) {
				$result   = call_user_func( $original_permission, $input );
				$decision = true === $result ? true : ( is_wp_error( $result ) ? $result : new WP_Error( 'store_abilities_permission_denied', 'The ability\'s own permission check denied this user.', array( 'status' => 403 ) ) );
			} elseif ( true === $decision && ! $required_caps && ! is_callable( $original_permission ) ) {
				$decision = new WP_Error( 'store_abilities_no_permission_check', 'The ability has no permission check.', array( 'status' => 403 ) );
			}

			if ( true !== $decision ) {
				AuditLog::denied( $name, $input, $decision );
			}
			return $decision;
		};

		$args['execute_callback'] = static function ( $input = null ) use ( $name, $original_execute ) {
			return Guard::run( $name, $original_execute, $input );
		};

		return $args;
	}

	/**
	 * Runs a governed call: runtime checks, rate limit, execute, audit, redact.
	 *
	 * @param string   $name     Ability name.
	 * @param callable $execute  Original execute callback.
	 * @param mixed    $input    Input.
	 * @return mixed
	 */
	public static function run( string $name, callable $execute, $input ) {
		$decision = Gate::check_runtime( $name );
		if ( true !== $decision ) {
			AuditLog::denied( $name, $input, $decision );
			return $decision;
		}

		$config = Gate::config( $name );
		if ( ! RateLimiter::consume( $name, get_current_user_id(), $config['rate_limit'] ) ) {
			$error = new WP_Error( 'store_abilities_rate_limited', sprintf( 'Rate limit reached for %s.', $name ), array( 'status' => 429 ) );
			AuditLog::denied( $name, $input, $error );
			return $error;
		}

		$start = hrtime( true );
		try {
			$result = call_user_func( $execute, $input );
		} catch ( Throwable $e ) {
			$result = new WP_Error( 'store_abilities_exception', $e->getMessage() );
		}
		$ms = (int) round( ( hrtime( true ) - $start ) / 1e6 );

		AuditLog::record( $name, $input, $result, $ms );

		return is_wp_error( $result ) ? $result : Redactor::apply( $name, $result );
	}

	/**
	 * Whether this guard governs the ability.
	 *
	 * @param string $name Ability name.
	 */
	private static function manages( string $name ): bool {
		return Gate::manages( $name );
	}
}
