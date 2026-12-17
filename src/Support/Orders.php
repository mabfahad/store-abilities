<?php
/**
 * Order helpers.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Support;

use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Shared order lookups. Uses wc_get_order() so it works with and without HPOS.
 */
final class Orders {

	/**
	 * Loads a real order (not a refund) or returns an error the model can act on.
	 *
	 * @param int $order_id Order ID.
	 * @return WC_Order|WP_Error
	 */
	public static function get( int $order_id ) {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order || 'shop_order_refund' === $order->get_type() ) {
			return new WP_Error(
				'store_abilities_order_not_found',
				sprintf( 'Order #%d was not found. Check the number; it is the order ID shown in WooCommerce, not a payment ID.', $order_id ),
				array( 'status' => 404 )
			);
		}
		return $order;
	}

	/**
	 * Compact order header used by several abilities.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function header( WC_Order $order ): array {
		$created = $order->get_date_created();
		return array(
			'id'       => $order->get_id(),
			'number'   => (string) $order->get_order_number(),
			'status'   => $order->get_status(),
			'total'    => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'currency' => $order->get_currency(),
			'gateway'  => (string) $order->get_payment_method(),
			'created'  => $created ? $created->date( 'Y-m-d H:i:s' ) : '',
			'customer' => (string) $order->get_billing_email(),
		);
	}

	/**
	 * Schema for header().
	 *
	 * @return array<string, mixed>
	 */
	public static function header_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'       => array( 'type' => 'integer' ),
				'number'   => array( 'type' => 'string' ),
				'status'   => array( 'type' => 'string' ),
				'total'    => array( 'type' => 'string' ),
				'currency' => array( 'type' => 'string' ),
				'gateway'  => array( 'type' => 'string' ),
				'created'  => array( 'type' => 'string' ),
				'customer' => array(
					'type'        => 'string',
					'description' => 'Customer email (masked by the redactor).',
				),
			),
		);
	}

	/**
	 * Order notes, oldest first.
	 *
	 * @param int $order_id Order ID.
	 * @return array<int, array{id:int, at:string, content:string, customer_note:bool, added_by:string}>
	 */
	public static function notes( int $order_id ): array {
		$notes = wc_get_order_notes(
			array(
				'order_id' => $order_id,
				'orderby'  => 'date_created',
				'order'    => 'ASC',
			)
		);
		$out   = array();
		foreach ( (array) $notes as $note ) {
			$out[] = array(
				'id'            => (int) $note->id,
				'at'            => $note->date_created ? $note->date_created->date( 'Y-m-d H:i:s' ) : '',
				'content'       => wp_strip_all_tags( (string) $note->content ),
				'customer_note' => (bool) $note->customer_note,
				'added_by'      => (string) $note->added_by,
			);
		}
		return $out;
	}
}
