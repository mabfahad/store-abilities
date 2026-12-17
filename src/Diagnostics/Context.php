<?php
/**
 * Evidence gathered about one order.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

use StoreAbilities\Support\LogReader;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the rules may look at for one order, loaded once.
 *
 * Every piece of evidence has a `ref` (e.g. `note:812`, `wc_log:woocommerce-gateway-stripe 2026-12-10 #3`,
 * `action:4411`) that causes cite, so the store owner can check it.
 */
final class Context {

	/**
	 * Order being diagnosed.
	 *
	 * @var WC_Order
	 */
	public WC_Order $order;

	/**
	 * Order notes, oldest first: ref, ts, content, customer_note, system.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $notes = array();

	/**
	 * Gateway log entries that mention this order: ref, ts, level, message, source.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $gateway_logs = array();

	/**
	 * Start of the evidence window (Unix time).
	 *
	 * @var int
	 */
	public int $from;

	/**
	 * End of the evidence window (Unix time).
	 *
	 * @var int
	 */
	public int $to;

	/**
	 * Extra evidence attached by rules (failed jobs, fatal errors, …): ref, ts, label, source, text.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $attached = array();

	/**
	 * Lazily loaded extra evidence.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = array();

	/**
	 * Known log sources per gateway ID.
	 */
	private const GATEWAY_LOG_SOURCES = array(
		'stripe'                   => array( 'woocommerce-gateway-stripe' ),
		'woocommerce_payments'     => array( 'woocommerce-payments' ),
		'ppcp-gateway'             => array( 'woocommerce-paypal-payments' ),
		'ppcp-credit-card-gateway' => array( 'woocommerce-paypal-payments' ),
		'paypal'                   => array( 'paypal' ),
		'square_credit_card'       => array( 'woocommerce-square' ),
	);

	/**
	 * Builds the context for an order.
	 *
	 * @param WC_Order $order Order.
	 */
	public function __construct( WC_Order $order ) {
		$this->order = $order;

		$created    = $order->get_date_created();
		$modified   = $order->get_date_modified();
		$this->from = ( $created ? $created->getTimestamp() : time() ) - 15 * MINUTE_IN_SECONDS;
		$this->to   = max( $this->from + 2 * DAY_IN_SECONDS, ( $modified ? $modified->getTimestamp() : 0 ) + HOUR_IN_SECONDS );

		$this->load_notes();
		$this->load_gateway_logs();
	}

	/**
	 * Notes whose content matches a regex.
	 *
	 * @param string $pattern PCRE pattern.
	 * @return array<int, array<string, mixed>>
	 */
	public function notes_matching( string $pattern ): array {
		return array_values( array_filter( $this->notes, static fn( $n ) => (bool) preg_match( $pattern, (string) $n['content'] ) ) );
	}

	/**
	 * Gateway log entries whose message matches a regex.
	 *
	 * @param string $pattern PCRE pattern.
	 * @return array<int, array<string, mixed>>
	 */
	public function logs_matching( string $pattern ): array {
		return array_values( array_filter( $this->gateway_logs, static fn( $e ) => (bool) preg_match( $pattern, (string) $e['message'] ) ) );
	}

	/**
	 * Memoizes extra evidence that only some rules need.
	 *
	 * @param string   $key     Cache key.
	 * @param callable $loader  fn(): mixed.
	 * @return mixed
	 */
	public function remember( string $key, callable $loader ) {
		if ( ! array_key_exists( $key, $this->cache ) ) {
			$this->cache[ $key ] = $loader();
		}
		return $this->cache[ $key ];
	}

	/**
	 * Attaches evidence found by a rule so it appears in the timeline and in `untrusted`.
	 *
	 * @param string $ref    Evidence ref, e.g. `action:4411`.
	 * @param int    $ts     Unix time.
	 * @param string $label  Fixed label written by the rule (never raw text).
	 * @param string $source Source name for the timeline.
	 * @param string $text   Raw text (goes to `untrusted`).
	 */
	public function attach( string $ref, int $ts, string $label, string $source, string $text = '' ): void {
		$this->attached[ $ref ] = array(
			'ref'    => $ref,
			'ts'     => $ts,
			'label'  => $label,
			'source' => $source,
			'text'   => $text,
		);
	}

	/**
	 * Order creation time (Unix), or 0.
	 */
	public function created_ts(): int {
		$created = $this->order->get_date_created();
		return $created ? $created->getTimestamp() : 0;
	}

	/**
	 * Identifiers that link log lines to this order: ID, number, transaction and intent IDs.
	 *
	 * @return string[]
	 */
	public function identifiers(): array {
		$ids = array( (string) $this->order->get_transaction_id() );
		foreach ( array( '_stripe_intent_id', '_stripe_charge_id', '_intent_id', '_charge_id', '_ppcp_paypal_order_id' ) as $key ) {
			$ids[] = (string) $this->order->get_meta( $key );
		}
		return array_values( array_unique( array_filter( $ids, static fn( $id ) => strlen( $id ) >= 6 ) ) );
	}

	/**
	 * Loads order notes.
	 */
	private function load_notes(): void {
		$notes = wc_get_order_notes(
			array(
				'order_id' => $this->order->get_id(),
				'orderby'  => 'date_created',
				'order'    => 'ASC',
			)
		);
		foreach ( (array) $notes as $note ) {
			$this->notes[] = array(
				'ref'           => 'note:' . (int) $note->id,
				'ts'            => $note->date_created ? $note->date_created->getTimestamp() : 0,
				'content'       => wp_strip_all_tags( (string) $note->content ),
				'customer_note' => (bool) $note->customer_note,
				'system'        => 'system' === strtolower( (string) $note->added_by ) || '' === (string) $note->added_by,
			);
		}
	}

	/**
	 * Loads gateway log lines that mention the order or its payment IDs.
	 */
	private function load_gateway_logs(): void {
		$gateway = (string) $this->order->get_payment_method();
		if ( '' === $gateway ) {
			return;
		}
		$sources = self::GATEWAY_LOG_SOURCES[ $gateway ] ?? array();
		foreach ( LogReader::sources( $this->from ) as $source ) {
			if ( false !== stripos( $source, $gateway ) ) {
				$sources[] = $source;
			}
		}

		/**
		 * Filters the WooCommerce log sources searched for an order's gateway messages.
		 *
		 * @param string[] $sources Log source names.
		 * @param string   $gateway Payment method ID.
		 * @param WC_Order $order   Order.
		 */
		$sources = array_unique( (array) apply_filters( 'store_abilities_gateway_log_sources', $sources, $gateway, $this->order ) );

		$id      = preg_quote( (string) $this->order->get_id(), '/' );
		$number  = preg_quote( (string) $this->order->get_order_number(), '/' );
		$extra   = array_map( static fn( $s ) => preg_quote( $s, '/' ), $this->identifiers() );
		$pattern = '/(?:order[^0-9a-z]{0,12}(?:id[^0-9]{0,4})?#?\s?(?:' . $id . '|' . $number . ')\b)' . ( $extra ? '|' . implode( '|', $extra ) : '' ) . '/i';

		foreach ( $sources as $source ) {
			$entries = LogReader::entries(
				(string) $source,
				$this->from,
				fn( $e ) => $e['ts'] <= $this->to && preg_match( $pattern, (string) $e['message'] ),
				100
			);
			foreach ( $entries as $entry ) {
				$this->gateway_logs[] = $entry;
			}
		}
		usort( $this->gateway_logs, static fn( $a, $b ) => $a['ts'] <=> $b['ts'] );
	}
}
