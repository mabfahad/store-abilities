<?php
/**
 * Runs the diagnosis rules for one order.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

use Throwable;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the context, runs every rule and ranks the causes.
 */
final class Diagnoser {

	/**
	 * Default rule classes.
	 *
	 * @return string[]
	 */
	public static function default_rules(): array {
		return array(
			Rules\GatewayDeclined::class,
			Rules\PaymentNotConfirmed::class,
			Rules\UnpaidTimeout::class,
			Rules\StockProblem::class,
			Rules\InvalidCoupon::class,
			Rules\CheckoutFatalError::class,
			Rules\FailedBackgroundJobs::class,
			Rules\StatusMismatch::class,
			Rules\EmailDeliveryFailed::class,
			Rules\AwaitingPayment::class,
		);
	}

	/**
	 * Rule instances, filterable.
	 *
	 * @return Rule[]
	 */
	public static function rules(): array {
		$rules = array_map( static fn( $class_name ) => new $class_name(), self::default_rules() );

		/**
		 * Filters the diagnosis rules run by order-diagnose.
		 *
		 * Add an object implementing StoreAbilities\Diagnostics\Rule to support another
		 * gateway or failure mode.
		 *
		 * @param Rule[] $rules Rule instances.
		 */
		$rules = (array) apply_filters( 'store_abilities_diagnosis_rules', $rules );

		return array_values( array_filter( $rules, static fn( $rule ) => $rule instanceof Rule ) );
	}

	/**
	 * Diagnoses an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{context: Context, causes: Cause[], actions: string[]}
	 */
	public static function diagnose( WC_Order $order ): array {
		$context = new Context( $order );
		$causes  = array();
		foreach ( self::rules() as $rule ) {
			try {
				$cause = $rule->evaluate( $context );
			} catch ( Throwable $e ) {
				// One broken rule (often a third-party one) must not break the diagnosis.
				$cause = null;
			}
			if ( $cause instanceof Cause ) {
				$causes[] = $cause;
			}
		}

		// "Awaiting payment" is only a fallback: drop it when something more specific was found.
		if ( count( $causes ) > 1 ) {
			$causes = array_values( array_filter( $causes, static fn( Cause $c ) => 'awaiting_payment' !== $c->id ) );
		}

		usort( $causes, static fn( Cause $a, Cause $b ) => $b->weight() <=> $a->weight() );

		$actions = array();
		foreach ( $causes as $cause ) {
			foreach ( $cause->actions as $action ) {
				$actions[ $action ] = true;
			}
		}

		return array(
			'context' => $context,
			'causes'  => $causes,
			'actions' => array_slice( array_keys( $actions ), 0, 8 ),
		);
	}
}
