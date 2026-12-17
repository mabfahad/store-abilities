<?php
/**
 * Puts a failed or unpaid order in a reason bucket, cheaply.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Notes-only classification used for store-wide scans, where running the full
 * diagnosis (logs, jobs) for hundreds of orders would be too slow.
 */
final class FailureClassifier {

	/** Reason key => label. Keys are stable; labels are fixed text. */
	public const REASONS = array(
		'insufficient_funds'      => 'Card declined: insufficient funds',
		'expired_card'            => 'Card declined: expired card',
		'incorrect_cvc'           => 'Card declined: wrong security code',
		'do_not_honor'            => 'Card declined by bank (do_not_honor)',
		'authentication_required' => '3D Secure authentication not completed',
		'fraudulent'              => 'Blocked as fraudulent',
		'card_declined'           => 'Card declined (no specific reason)',
		'processing_error'        => 'Gateway processing error',
		'unpaid_timeout'          => 'Cancelled: unpaid order time limit',
		'payment_error'           => 'Payment error reported by the gateway',
		'awaiting_payment'        => 'No payment attempt recorded',
	);

	/**
	 * Classifies one order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{reason: string, label: string, note_id: int, note: string}
	 */
	public static function classify( WC_Order $order ): array {
		$notes = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'orderby'  => 'date_created',
				'order'    => 'DESC',
				'limit'    => 20,
			)
		);
		foreach ( (array) $notes as $note ) {
			$text   = wp_strip_all_tags( (string) $note->content );
			$reason = self::reason_from_text( $text );
			if ( $reason ) {
				return array(
					'reason'  => $reason,
					'label'   => self::REASONS[ $reason ],
					'note_id' => (int) $note->id,
					'note'    => $text,
				);
			}
		}
		return array(
			'reason'  => 'awaiting_payment',
			'label'   => self::REASONS['awaiting_payment'],
			'note_id' => 0,
			'note'    => '',
		);
	}

	/**
	 * Reason key found in a note, or null.
	 *
	 * @param string $text Note text.
	 */
	public static function reason_from_text( string $text ): ?string {
		// WooCommerce appends "Order status changed from X to Y." to notes. Status names such as
		// "Pending payment" and "Failed" are not evidence of a payment error, so drop that sentence.
		$text = trim( (string) preg_replace( '/Order status changed from .+? to [^.]+\.?/i', '', $text ) );
		if ( '' === $text ) {
			return null;
		}
		if ( preg_match( '/Unpaid order cancelled/i', $text ) ) {
			return 'unpaid_timeout';
		}
		foreach ( array( 'insufficient_funds', 'expired_card', 'incorrect_cvc', 'do_not_honor', 'authentication_required', 'fraudulent', 'processing_error' ) as $code ) {
			if ( false !== stripos( $text, $code ) || false !== stripos( $text, str_replace( '_', ' ', $code ) ) ) {
				return $code;
			}
		}
		if ( preg_match( '/3D ?Secure/i', $text ) ) {
			return 'authentication_required';
		}
		if ( preg_match( '/declined/i', $text ) ) {
			return 'card_declined';
		}
		if ( preg_match( '/payment.{0,40}(fail|error|unsuccessful)|(fail|error).{0,40}payment/i', $text ) ) {
			return 'payment_error';
		}
		return null;
	}
}
