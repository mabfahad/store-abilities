<?php
/**
 * Builds an order timeline from the evidence.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Turns notes and log lines into labelled events.
 *
 * Event labels are written by this class from fixed patterns. The raw note or log text is
 * never put in a label: it is returned separately in `untrusted`, keyed by the same ref.
 */
final class Timeline {

	/** Most events returned. */
	public const MAX_EVENTS = 60;

	/**
	 * Builds the timeline.
	 *
	 * @param Context $context Evidence.
	 * @return array{events: array<int, array<string, string>>, untrusted: array<string, string>}
	 */
	public static function build( Context $context ): array {
		$order     = $context->order;
		$events    = array();
		$untrusted = array();

		$add = static function ( int $ts, string $event, string $source, string $ref = '' ) use ( &$events ): void {
			$events[] = array(
				'ts'     => $ts,
				'at'     => (string) wp_date( 'Y-m-d H:i:s', $ts ),
				'event'  => $event,
				'source' => $source,
				'ref'    => $ref,
			);
		};

		$created = $order->get_date_created();
		if ( $created ) {
			$add( $created->getTimestamp(), sprintf( 'order created via %s, payment method "%s"', $order->get_created_via() ?: 'unknown', $order->get_payment_method() ?: 'none' ), 'order' );
		}
		$paid = $order->get_date_paid();
		if ( $paid ) {
			$add( $paid->getTimestamp(), 'order marked paid', 'order' );
		}
		$completed = $order->get_date_completed();
		if ( $completed ) {
			$add( $completed->getTimestamp(), 'order completed', 'order' );
		}

		foreach ( $context->notes as $note ) {
			$add( (int) $note['ts'], self::label_note( $note ), $note['customer_note'] ? 'order_note:customer' : 'order_note', (string) $note['ref'] );
			$untrusted[ (string) $note['ref'] ] = mb_substr( (string) $note['content'], 0, 500 );
		}

		foreach ( $context->gateway_logs as $entry ) {
			$add( (int) $entry['ts'], self::label_log( $entry ), 'wc_log:' . $entry['source'], (string) $entry['ref'] );
			$untrusted[ (string) $entry['ref'] ] = mb_substr( (string) $entry['message'], 0, 500 );
		}

		foreach ( $context->attached as $item ) {
			$add( (int) $item['ts'], (string) $item['label'], (string) $item['source'], (string) $item['ref'] );
			if ( '' !== (string) $item['text'] ) {
				$untrusted[ (string) $item['ref'] ] = mb_substr( (string) $item['text'], 0, 500 );
			}
		}

		usort( $events, static fn( $a, $b ) => $a['ts'] <=> $b['ts'] );
		if ( count( $events ) > self::MAX_EVENTS ) {
			// Keep the first few (how it started) and the most recent.
			$events = array_merge( array_slice( $events, 0, 10 ), array_slice( $events, -( self::MAX_EVENTS - 10 ) ) );
		}
		return array(
			'events'    => array_map( static fn( array $event ): array => array_diff_key( $event, array( 'ts' => true ) ), $events ),
			'untrusted' => $untrusted,
		);
	}

	/**
	 * Fixed label for an order note.
	 *
	 * @param array<string, mixed> $note Note.
	 */
	public static function label_note( array $note ): string {
		$text = (string) $note['content'];
		$who  = $note['system'] ? '' : ' (added by staff)';

		if ( preg_match( '/Unpaid order cancelled/i', $text ) ) {
			return 'cancelled: unpaid order time limit reached';
		}
		if ( preg_match( '/status changed from (.+?) to ([^.]+)/i', $text, $m ) ) {
			return sprintf( 'status: %s → %s%s', self::short_status( $m[1] ), self::short_status( $m[2] ), $who );
		}
		if ( preg_match( '/stock levels? (?:reduced|decreased)/i', $text ) ) {
			return 'stock reduced';
		}
		if ( preg_match( '/stock levels? (?:increased|restored)/i', $text ) ) {
			return 'stock restored';
		}
		if ( preg_match( '/coupon/i', $text ) ) {
			return 'coupon note' . $who;
		}
		if ( preg_match( '/refund/i', $text ) ) {
			return 'refund note' . $who;
		}
		if ( preg_match( '/declin|fail|error|unsuccessful|insufficient/i', $text ) ) {
			return 'payment problem reported' . $who;
		}
		if ( preg_match( '/(succeeded|captured|charge complete|payment complete|authorized)/i', $text ) ) {
			return 'payment confirmed' . $who;
		}
		if ( preg_match( '/webhook/i', $text ) ) {
			return 'webhook note';
		}
		if ( preg_match( '/email/i', $text ) ) {
			return 'email note';
		}
		return ( $note['customer_note'] ? 'note to customer' : 'order note' ) . $who;
	}

	/**
	 * Fixed label for a gateway log line.
	 *
	 * @param array<string, mixed> $entry Log entry.
	 */
	public static function label_log( array $entry ): string {
		$text  = (string) $entry['message'];
		$level = strtolower( (string) $entry['level'] );
		if ( preg_match( '/webhook/i', $text ) && preg_match( '/\b(4\d\d|5\d\d)\b|fail|error|invalid|reject/i', $text ) ) {
			return 'gateway log: webhook problem';
		}
		if ( preg_match( '/webhook/i', $text ) ) {
			return 'gateway log: webhook received';
		}
		if ( preg_match( '/declin|card_error|insufficient|do_not_honor/i', $text ) ) {
			return 'gateway log: payment declined';
		}
		if ( preg_match( '/succeeded|captured|charge\.succeeded/i', $text ) ) {
			return 'gateway log: payment succeeded';
		}
		return sprintf( 'gateway log (%s)', $level );
	}

	/**
	 * Normalises a status label from a note, e.g. "Pending payment" → "pending".
	 *
	 * @param string $label Status label.
	 */
	private static function short_status( string $label ): string {
		$label = strtolower( trim( $label ) );
		$map   = array(
			'pending payment' => 'pending',
			'on hold'         => 'on-hold',
		);
		return $map[ $label ] ?? $label;
	}
}
