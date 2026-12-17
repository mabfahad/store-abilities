<?php
/**
 * Records failed emails so order-diagnose can see them.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

use StoreAbilities\Support\Mask;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress does not keep a record of failed emails. This writes one WooCommerce log
 * entry per failure (source `store-abilities-mail`), with recipients masked.
 */
final class MailFailureRecorder {

	public const SOURCE = 'store-abilities-mail';

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_action( 'wp_mail_failed', array( self::class, 'record' ) );
	}

	/**
	 * Logs a failure.
	 *
	 * @param WP_Error $error Error passed by wp_mail().
	 */
	public static function record( $error ): void {
		if ( ! $error instanceof WP_Error || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$data    = (array) $error->get_error_data();
		$to      = array_map( static fn( $address ) => Mask::email( (string) $address ), (array) ( $data['to'] ?? array() ) );
		$subject = Mask::emails_in( wp_strip_all_tags( (string) ( $data['subject'] ?? '' ) ) );

		wc_get_logger()->error(
			sprintf(
				'Email failed: %s | Subject: %s | To: %s',
				Mask::emails_in( $error->get_error_message() ),
				$subject,
				implode( ', ', $to )
			),
			array( 'source' => self::SOURCE )
		);
	}
}
