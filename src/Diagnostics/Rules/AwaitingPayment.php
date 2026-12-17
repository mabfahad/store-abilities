<?php
/**
 * Fallback rule: the customer never completed payment.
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
 * Pending or failed with no other evidence: the payment was never completed.
 * The diagnoser drops this when a more specific cause is found.
 */
final class AwaitingPayment implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'awaiting_payment';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$order = $context->order;
		if ( ! $order->has_status( array( 'pending', 'failed' ) ) || $order->get_date_paid() ) {
			return null;
		}
		return new Cause(
			'awaiting_payment',
			Cause::LOW,
			sprintf( 'The order is %s and nothing shows a payment attempt reaching the gateway. The customer probably left checkout or closed the payment page.', $order->get_status() ),
			array( sprintf( 'status = %s', $order->get_status() ), 'no gateway success or decline evidence' ),
			array( 'Send the customer the "Customer payment page" link from the order screen so they can pay.' )
		);
	}
}
