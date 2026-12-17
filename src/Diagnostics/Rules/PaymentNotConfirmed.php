<?php
/**
 * Rule: the gateway took the payment but WooCommerce never got the confirmation.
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
 * Detects "customer was charged but the order is not paid", usually a blocked or
 * missing webhook, and webhook errors in the gateway log.
 */
final class PaymentNotConfirmed implements Rule {

	private const SUCCESS       = '/succeeded|captured|charge\.succeeded|payment_intent\.succeeded|PAYMENT\.CAPTURE\.COMPLETED|charge complete/i';
	private const WEBHOOK_ERROR = '/webhook.*(\b(4\d\d|5\d\d)\b|fail|error|invalid signature|reject|forbidden|timed? ?out)|(\b(4\d\d|5\d\d)\b|fail|error|invalid signature|reject|forbidden).*webhook/is';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'webhook_blocked';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$order         = $context->order;
		$webhook_error = $context->logs_matching( self::WEBHOOK_ERROR );
		$captured      = array_merge( $context->logs_matching( self::SUCCESS ), $context->notes_matching( self::SUCCESS ) );
		$captured_meta = 'yes' === $order->get_meta( '_stripe_charge_captured' );
		// A status history that reached Processing/Completed means WooCommerce did confirm payment
		// at some point, even if the status was changed again later.
		$was_confirmed = (bool) $context->notes_matching( '/status changed from .+? to (processing|completed)/i' );
		$is_paid       = (bool) $order->get_date_paid() || $order->is_paid() || $was_confirmed;

		if ( $is_paid ) {
			if ( $webhook_error ) {
				return new Cause(
					'webhook_errors',
					Cause::LOW,
					'The gateway log shows webhook errors for this order, but the order was confirmed anyway. Other orders may not be so lucky.',
					array_column( $webhook_error, 'ref' ),
					array( 'Check the webhook status in your gateway dashboard and make sure its endpoint URL is reachable.' )
				);
			}
			return null;
		}

		if ( ! $captured && ! $captured_meta && ! $webhook_error ) {
			return null;
		}

		$gateway  = $order->get_payment_method();
		$endpoint = 'stripe' === $gateway ? '/?wc-api=wc_stripe' : '/?wc-api=' . $gateway;
		$evidence = array_merge( array_column( $captured, 'ref' ), array_column( $webhook_error, 'ref' ) );
		if ( $captured_meta ) {
			$evidence[] = 'order meta _stripe_charge_captured = yes';
		}
		$evidence[] = 'no "order marked paid" event';

		if ( $webhook_error ) {
			$explain = 'The gateway reports the payment, but its confirmation webhook to your site failed, so WooCommerce never marked the order as paid. The customer was most likely charged.';
			if ( preg_match( '/\b403\b|forbidden/i', implode( ' ', array_column( $webhook_error, 'message' ) ) ) ) {
				$explain .= ' HTTP 403 usually means a firewall or security plugin blocked the webhook.';
			}
			return new Cause(
				'webhook_blocked',
				Cause::HIGH,
				$explain,
				$evidence,
				array(
					sprintf( 'Allow-list %s in your firewall or security plugin.', $endpoint ),
					'Confirm the charge in the gateway dashboard, then set the order to Processing.',
				)
			);
		}

		return new Cause(
			'payment_not_confirmed',
			Cause::MEDIUM,
			'The gateway reports a successful payment, but the order was never marked as paid. The confirmation (webhook or return redirect) did not reach WooCommerce.',
			$evidence,
			array(
				'Confirm the charge in the gateway dashboard, then set the order to Processing.',
				'Check the webhook delivery log in the gateway dashboard for failed deliveries.',
			)
		);
	}
}
