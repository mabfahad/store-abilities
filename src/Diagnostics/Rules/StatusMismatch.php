<?php
/**
 * Rule: the current status does not match the status history.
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
 * The last "status changed to X" note says one thing, the order says another: the status was
 * changed outside WooCommerce's normal flow (import tool, direct database edit, sync bug).
 */
final class StatusMismatch implements Rule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'status_mismatch';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$changes = $context->notes_matching( '/status changed from .+? to [^.]+/i' );
		if ( ! $changes ) {
			return null;
		}
		$last = end( $changes );
		if ( ! preg_match( '/status changed from .+? to ([^.]+)/i', (string) $last['content'], $m ) ) {
			return null;
		}
		$noted   = strtolower( trim( $m[1] ) );
		$current = strtolower( (string) wc_get_order_status_name( $context->order->get_status() ) );
		if ( $noted === $current ) {
			return null;
		}

		return new Cause(
			'status_mismatch',
			Cause::MEDIUM,
			sprintf(
				'The order history says the status was last changed to "%s", but the order is now "%s" with no note explaining the change. It was probably changed outside WooCommerce\'s normal flow, for example by an import tool or a direct database edit, so emails, stock and reports may not match.',
				$noted,
				$current
			),
			array( (string) $last['ref'], 'current status = ' . $context->order->get_status() ),
			array( 'Check whether an import or sync plugin touched this order, then set the status that matches its real state from the order screen so WooCommerce runs its normal actions.' )
		);
	}
}
