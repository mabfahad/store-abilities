<?php
/**
 * Rule: a PHP fatal error happened around checkout time.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics\Rules;

use StoreAbilities\Diagnostics\Cause;
use StoreAbilities\Diagnostics\Context;
use StoreAbilities\Diagnostics\Rule;
use StoreAbilities\Support\LogReader;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the `fatal-errors` WooCommerce log within ten minutes of the order being created.
 */
final class CheckoutFatalError implements Rule {

	private const WINDOW = 10 * MINUTE_IN_SECONDS;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'checkout_fatal_error';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $context Diagnosis context.
	 */
	public function evaluate( Context $context ): ?Cause {
		$created = $context->created_ts();
		if ( ! $created ) {
			return null;
		}
		$entries = LogReader::entries(
			'fatal-errors',
			$created - self::WINDOW,
			static fn( $e ) => abs( $e['ts'] - $created ) <= self::WINDOW,
			10
		);
		if ( ! $entries ) {
			return null;
		}

		$plugins = array();
		foreach ( $entries as $entry ) {
			$context->attach( (string) $entry['ref'], (int) $entry['ts'], 'fatal error logged', 'wc_log:fatal-errors', (string) $entry['message'] );
			if ( preg_match_all( '#wp-content/(plugins|themes)/([^/\s]+)/#', (string) $entry['message'], $m ) ) {
				foreach ( $m[2] as $i => $slug ) {
					$plugins[ $m[1][ $i ] . '/' . $slug ] = true;
				}
			}
		}
		// Our own frames show up in stack traces; they are not the culprit by default.
		unset( $plugins['plugins/store-abilities'], $plugins['plugins/woocommerce'] );

		$order      = $context->order;
		$confidence = $order->has_status( array( 'pending', 'failed' ) ) && ! $order->get_date_paid() ? Cause::HIGH : Cause::LOW;
		$suspects   = array_keys( $plugins );

		return new Cause(
			'checkout_fatal_error',
			$confidence,
			sprintf(
				'%d PHP fatal error(s) were logged within 10 minutes of this order being placed%s. A fatal error during checkout stops the order from being completed.',
				count( $entries ),
				$suspects ? ' (code from: ' . implode( ', ', array_slice( $suspects, 0, 3 ) ) . ')' : ''
			),
			array_column( $entries, 'ref' ),
			array(
				'Open WooCommerce > Status > Logs, source "fatal-errors", and read the error at the order time.',
				$suspects ? sprintf( 'Update or temporarily deactivate %s on a staging copy and test checkout.', $suspects[0] ) : 'Test checkout on a staging copy with plugins deactivated one by one.',
			)
		);
	}
}
