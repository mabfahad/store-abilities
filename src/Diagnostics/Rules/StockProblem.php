<?php
/**
 * Rule: stock was unavailable, or reserved and then released.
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
 * Detects "not enough stock" errors and the reserve-then-release pattern.
 */
final class StockProblem implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'stock';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$unavailable = $context->notes_matching( '/out of stock|insufficient stock|not enough stock|not enough units|sold out/i' );
		if ( $unavailable ) {
			return new Cause(
				'stock_unavailable',
				Cause::HIGH,
				'A product in the order did not have enough stock, so the order could not go through as placed.',
				array_column( $unavailable, 'ref' ),
				array(
					'Run stock-low to see which products are out of stock and restock them.',
					'Contact the customer to offer a substitute or a partial order.',
				)
			);
		}

		$reduced  = $context->notes_matching( '/stock levels? (?:reduced|decreased)/i' );
		$restored = $context->notes_matching( '/stock levels? (?:increased|restored)/i' );
		if ( ! $reduced || ! $restored ) {
			return null;
		}
		$last_reduced  = max( array_column( $reduced, 'ts' ) );
		$last_restored = max( array_column( $restored, 'ts' ) );
		$order         = $context->order;
		if ( $last_restored < $last_reduced || ( $order->get_date_paid() && ! $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) ) {
			return null;
		}

		return new Cause(
			'stock_released',
			Cause::MEDIUM,
			'Stock was reserved for this order and then put back, which happens when an order is cancelled, fails or times out. If the order is revived now, the items may already have been sold to someone else.',
			array_merge( array_column( $reduced, 'ref' ), array_column( $restored, 'ref' ) ),
			array( 'Before setting the order back to Processing, check that the items are still in stock (stock levels are not reduced again automatically).' )
		);
	}
}
