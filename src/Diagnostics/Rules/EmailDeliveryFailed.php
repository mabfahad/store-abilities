<?php
/**
 * Rule: an email about the order failed to send.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics\Rules;

use StoreAbilities\Diagnostics\Cause;
use StoreAbilities\Diagnostics\Context;
use StoreAbilities\Diagnostics\MailFailureRecorder;
use StoreAbilities\Diagnostics\Rule;
use StoreAbilities\Support\LogReader;

defined( 'ABSPATH' ) || exit;

/**
 * Uses failures recorded by MailFailureRecorder and email error notes.
 */
final class EmailDeliveryFailed implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'email_failed';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$number  = preg_quote( (string) $context->order->get_order_number(), '/' );
		$pattern = '/#\s?' . $number . '\b|order\s+' . $number . '\b/i';
		$entries = LogReader::entries(
			MailFailureRecorder::SOURCE,
			$context->from,
			static fn( $e ) => (bool) preg_match( $pattern, (string) $e['message'] ),
			10
		);
		foreach ( $entries as $entry ) {
			$context->attach( (string) $entry['ref'], (int) $entry['ts'], 'email failed to send', 'wc_log:' . MailFailureRecorder::SOURCE, (string) $entry['message'] );
		}
		$notes = $context->notes_matching( '/(e-?mail).{0,40}(fail|not sent|could not|error|bounced)/i' );

		if ( ! $entries && ! $notes ) {
			return null;
		}

		return new Cause(
			'email_failed',
			$entries ? Cause::HIGH : Cause::MEDIUM,
			sprintf( '%d email(s) about this order failed to send, so the customer or the store may not have been notified.', max( 1, count( $entries ) ) ),
			array_merge( array_column( $entries, 'ref' ), array_column( $notes, 'ref' ) ),
			array(
				'Resend the email from the order screen (Order actions > Resend new order notification / order details to customer).',
				'Set up an SMTP or transactional email plugin; most hosts\' default mail is unreliable.',
			)
		);
	}
}
