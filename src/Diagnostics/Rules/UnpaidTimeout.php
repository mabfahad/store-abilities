<?php
/**
 * Rule: WooCommerce cancelled the order because it stayed unpaid too long.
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
 * Detects the "Hold stock (minutes)" timeout.
 */
final class UnpaidTimeout implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'hold_stock_timeout';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$notes = $context->notes_matching( '/Unpaid order cancelled/i' );
		if ( ! $notes ) {
			return null;
		}
		$minutes = (int) get_option( 'woocommerce_hold_stock_minutes', 60 );
		return new Cause(
			'hold_stock_timeout',
			Cause::HIGH,
			sprintf( 'The order stayed unpaid for longer than the "Hold stock" limit (%d minutes), so WooCommerce cancelled it and released its stock.', $minutes ),
			array_merge( array_column( $notes, 'ref' ), array( sprintf( 'woocommerce_hold_stock_minutes = %d', $minutes ) ) ),
			array(
				'If the customer was charged anyway, confirm it in the gateway dashboard, then set the order to Processing.',
				'If customers often pay late (bank transfer, slow 3D Secure), raise "Hold stock (minutes)" in WooCommerce > Settings > Products > Inventory.',
			)
		);
	}
}
