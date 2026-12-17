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
	 * Original execute callbacks, for replaying approved requests.
	 *
	 * @var array<string, callable>
	 */
	private static array $originals = array();

	/**
	 * Abilities that run their own draft-then-approve flow (they are not held by the Guard).
	 *
	 * @var array<string, bool>
	 */
	private static array $self_approving = array();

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

		self::$originals[ $name ] = $original_execute;
		if ( ! empty( $args['meta']['store_abilities']['self_approval'] ) ) {
			self::$self_approving[ $name ] = true;
		}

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
	 * Runs a governed call: runtime checks, rate limit, approval hold, execute, audit, redact.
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

		if ( Gate::requires_approval( $name ) && empty( self::$self_approving[ $name ] ) ) {
			$held = ApprovalQueue::hold( $name, $input );
			AuditLog::record( $name, $input, $held, self::elapsed_ms( $start ), AuditLog::STATUS_PENDING );
			return $held;
		}

		$result = self::call( $execute, $input );
		$status = is_array( $result ) && 'pending_approval' === ( $result['status'] ?? '' ) ? AuditLog::STATUS_PENDING : '';
		AuditLog::record( $name, $input, $result, self::elapsed_ms( $start ), $status );

		return is_wp_error( $result ) ? $result : Redactor::apply( $name, $result );
	}

	/**
	 * Carries out an approved request for an ability without its own approval handler.
	 * Runs as the approving user and is written to the audit log.
	 *
	 * @param string $name  Ability name.
	 * @param mixed  $input Stored input.
	 * @return mixed
	 */
	public static function run_approved( string $name, $input ) {
		if ( ! isset( self::$originals[ $name ] ) ) {
			wp_get_ability( $name ); // Make sure abilities are registered (and wrapped).
		}
		if ( ! isset( self::$originals[ $name ] ) ) {
			return new WP_Error( 'store_abilities_ability_missing', sprintf( 'The ability %s is no longer registered, so the request cannot be carried out.', $name ), array( 'status' => 410 ) );
		}
		$start  = hrtime( true );
		$result = self::call( self::$originals[ $name ], $input );
		AuditLog::record( $name, $input, $result, self::elapsed_ms( $start ) );
		return $result;
	}

	/**
	 * Calls a callback, turning exceptions into WP_Error.
	 *
	 * @param callable $callback Callback.
	 * @param mixed    $input    Input.
	 * @return mixed
	 */
	private static function call( callable $callback, $input ) {
		try {
			return call_user_func( $callback, $input );
		} catch ( Throwable $e ) {
			return new WP_Error( 'store_abilities_exception', $e->getMessage() );
		}
	}

	/**
	 * Milliseconds since an hrtime() start.
	 *
	 * @param int|float $start Start.
	 */
	private static function elapsed_ms( $start ): int {
		return (int) round( ( hrtime( true ) - $start ) / 1e6 );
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
