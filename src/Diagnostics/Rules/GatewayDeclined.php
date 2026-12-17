<?php
/**
 * Rule: the payment gateway declined the payment.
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
 * Looks for decline codes from Stripe, WooPayments, PayPal and generic gateways.
 */
final class GatewayDeclined implements Rule {

	/** Decline code => what to tell the store owner. */
	private const CODES = array(
		'insufficient_funds'      => 'The card had insufficient funds.',
		'expired_card'            => 'The card has expired.',
		'incorrect_cvc'           => 'The security code (CVC) was wrong.',
		'incorrect_number'        => 'The card number was wrong.',
		'do_not_honor'            => 'The bank refused the payment without a reason (do_not_honor).',
		'lost_card'               => 'The card was reported lost.',
		'stolen_card'             => 'The card was reported stolen.',
		'fraudulent'              => 'The payment was flagged as fraudulent.',
		'authentication_required' => 'The bank required 3D Secure authentication, which was not completed.',
		'card_velocity_exceeded'  => 'The card exceeded its spending or attempt limit.',
		'processing_error'        => 'The gateway had a processing error; a retry usually works.',
		'generic_decline'         => 'The bank declined the card without a specific reason.',
		'card_declined'           => 'The card was declined.',
	);

	private const PATTERN = '/card was declined|declined|insufficient[ _]funds|do_not_honor|expired[ _]card|incorrect[ _]cvc|authentication[ _]required|3D ?Secure|fraudulent|lost[ _]card|stolen[ _]card|card_velocity_exceeded|processing_error/i';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'payment_declined';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$notes = $context->notes_matching( self::PATTERN );
		$logs  = $context->logs_matching( self::PATTERN );
		if ( ! $notes && ! $logs ) {
			return null;
		}

		$text = implode( "\n", array_merge( array_column( $notes, 'content' ), array_column( $logs, 'message' ) ) );
		$code = 'card_declined';
		foreach ( array_keys( self::CODES ) as $candidate ) {
			if ( false !== stripos( $text, $candidate ) || false !== stripos( $text, str_replace( '_', ' ', $candidate ) ) ) {
				$code = $candidate;
				break;
			}
		}
		if ( 'card_declined' === $code && preg_match( '/3D ?Secure/i', $text ) ) {
			$code = 'authentication_required';
		}

		$order      = $context->order;
		$unpaid     = ! $order->get_date_paid() && $order->has_status( array( 'failed', 'pending', 'cancelled' ) );
		$confidence = $unpaid ? Cause::HIGH : Cause::LOW;
		$explain    = self::CODES[ $code ] . ( $unpaid ? ' The order was not paid.' : ' A later attempt may have succeeded; the order was paid.' );

		$actions = array( 'Ask the customer to pay with another card or contact their bank, then send them the "Customer payment page" link from the order screen.' );
		if ( 'authentication_required' === $code ) {
			$actions = array( 'Ask the customer to retry and finish the 3D Secure step in their banking app.' );
		} elseif ( 'processing_error' === $code ) {
			$actions = array( 'Ask the customer to retry; processing errors are usually temporary.' );
		} elseif ( in_array( $code, array( 'fraudulent', 'stolen_card', 'lost_card' ), true ) ) {
			$actions = array( 'Do not ship. Check the order for other fraud signals before contacting the customer.' );
		}

		return new Cause(
			'payment_declined:' . $code,
			$confidence,
			$explain,
			array_merge( array_column( $notes, 'ref' ), array_column( $logs, 'ref' ) ),
			$actions
		);
	}
}
