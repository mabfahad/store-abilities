<?php
/**
 * Rule: a coupon on the order was invalid at checkout.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics\Rules;

use StoreAbilities\Diagnostics\Cause;
use StoreAbilities\Diagnostics\Context;
use StoreAbilities\Diagnostics\Rule;
use WC_Coupon;

defined( 'ABSPATH' ) || exit;

/**
 * Detects coupon errors in notes or logs, and coupons that were expired, deleted or
 * over their usage limit when the order was placed.
 */
final class InvalidCoupon implements Rule {

	private const PATTERN = '/coupon.{0,60}(not valid|invalid|expired|usage limit|does not exist|removed|not applicable)/i';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'coupon_invalid';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$evidence = array_merge(
			array_column( $context->notes_matching( self::PATTERN ), 'ref' ),
			array_column( $context->logs_matching( self::PATTERN ), 'ref' )
		);
		$problems = array();
		$created  = $context->created_ts();

		foreach ( $context->order->get_coupon_codes() as $code ) {
			$id = wc_get_coupon_id_by_code( $code );
			if ( ! $id ) {
				$problems[] = sprintf( 'coupon %s no longer exists', $code );
				continue;
			}
			$coupon  = new WC_Coupon( $id );
			$expires = $coupon->get_date_expires();
			if ( $expires && $created && $expires->getTimestamp() < $created ) {
				$problems[] = sprintf( 'coupon %s expired on %s, before the order was placed', $code, $expires->date( 'Y-m-d' ) );
			}
			if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() > $coupon->get_usage_limit() ) {
				$problems[] = sprintf( 'coupon %s was used %d times against a limit of %d', $code, $coupon->get_usage_count(), $coupon->get_usage_limit() );
			}
		}

		if ( ! $evidence && ! $problems ) {
			return null;
		}

		return new Cause(
			'coupon_invalid',
			$evidence ? Cause::MEDIUM : Cause::LOW,
			'A coupon on this order was rejected or invalid at checkout' . ( $problems ? ': ' . implode( '; ', $problems ) . '.' : '.' ) . ' Customers often abandon checkout when a coupon fails.',
			array_merge( $evidence, $problems ),
			array( 'Run coupon-insights for the coupon code to see its restrictions and status.' )
		);
	}
}
