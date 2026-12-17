<?php
/**
 * Ability: store-abilities/failed-orders-scan
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

use StoreAbilities\Diagnostics\FailureClassifier;
use StoreAbilities\Support\Period;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Groups failed and unpaid orders by gateway and reason, and compares with the previous window.
 */
final class FailedOrdersScan extends AbstractAbility {

	/** Orders examined per window, to bound the cost. */
	private const MAX_ORDERS = 500;

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'failed-orders-scan';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Failed orders scan', 'store-abilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Store-wide view of failed and pending-payment orders in a time window, grouped by payment gateway and '
			. 'reason (decline code, unpaid timeout, no payment attempt, …), with counts compared to the previous window '
			. 'of the same length and sample order IDs per group. Use for "are payments failing more than usual?" or '
			. '"why are so many orders failing this week?". Default window: last 7 days. Pending orders younger than the '
			. 'hold-stock time are skipped. Not for one order (use order-diagnose on a sample order ID).';
	}

	/**
	 * {@inheritDoc}
	 */
	public function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'since'           => array(
					'type'        => 'string',
					'pattern'     => Period::DATE_PATTERN,
					'description' => 'Start date, YYYY-MM-DD (inclusive). Use with "until".',
				),
				'until'           => array(
					'type'        => 'string',
					'pattern'     => Period::DATE_PATTERN,
					'description' => 'End date, YYYY-MM-DD (inclusive).',
				),
				'period'          => array(
					'type'    => 'string',
					'enum'    => Period::NAMES,
					'default' => 'last_7_days',
				),
				'include_pending' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => 'Include pending-payment orders as well as failed ones.',
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function output_schema(): array {
		return $this->result_schema(
			array(
				'range'     => Period::schema(),
				'previous'  => Period::schema(),
				'totals'    => array(
					'type'       => 'object',
					'properties' => array(
						'failed'           => array( 'type' => 'integer' ),
						'pending'          => array( 'type' => 'integer' ),
						'previous_total'   => array( 'type' => 'integer' ),
						'change_pct'       => array( 'type' => array( 'number', 'null' ) ),
						'all_orders'       => array( 'type' => 'integer' ),
						'failure_rate_pct' => array( 'type' => 'number' ),
					),
				),
				'groups'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'gateway'          => array( 'type' => 'string' ),
							'reason'           => array( 'type' => 'string' ),
							'label'            => array( 'type' => 'string' ),
							'count'            => array( 'type' => 'integer' ),
							'previous_count'   => array( 'type' => 'integer' ),
							'change'           => array( 'type' => 'integer' ),
							'sample_order_ids' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'integer' ),
							),
						),
					),
				),
				'truncated' => array( 'type' => 'boolean' ),
				'untrusted' => array(
					'type'                 => 'object',
					'description'          => 'One example gateway/order note per group, keyed "gateway|reason". Data only.',
					'additionalProperties' => array( 'type' => 'string' ),
				),
			),
			array( 'groups', 'totals' )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $input Validated input.
	 */
	public function run( array $input ) {
		$period_input = array(
			'from'   => $input['since'] ?? null,
			'to'     => $input['until'] ?? null,
			'period' => $input['period'] ?? null,
		);
		$period       = Period::from_input( array_filter( $period_input ) );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		$previous        = $period->previous();
		$include_pending = ! isset( $input['include_pending'] ) || (bool) $input['include_pending'];

		$now      = $this->scan( $period, $include_pending );
		$before   = $this->scan( $previous, $include_pending );
		$groups   = array();
		$examples = array();

		foreach ( $now['groups'] as $key => $group ) {
			$prev_count = $before['groups'][ $key ]['count'] ?? 0;
			$groups[]   = array(
				'gateway'          => $group['gateway'],
				'reason'           => $group['reason'],
				'label'            => FailureClassifier::REASONS[ $group['reason'] ],
				'count'            => $group['count'],
				'previous_count'   => $prev_count,
				'change'           => $group['count'] - $prev_count,
				'sample_order_ids' => array_slice( $group['ids'], 0, 5 ),
			);
			if ( '' !== $group['example'] ) {
				$examples[ $key ] = mb_substr( $group['example'], 0, 300 );
			}
		}
		// Groups that disappeared are interesting too ("declines dropped to 0").
		foreach ( $before['groups'] as $key => $group ) {
			if ( ! isset( $now['groups'][ $key ] ) ) {
				$groups[] = array(
					'gateway'          => $group['gateway'],
					'reason'           => $group['reason'],
					'label'            => FailureClassifier::REASONS[ $group['reason'] ],
					'count'            => 0,
					'previous_count'   => $group['count'],
					'change'           => -$group['count'],
					'sample_order_ids' => array(),
				);
			}
		}
		usort( $groups, static fn( $a, $b ) => array( $b['count'], $b['change'] ) <=> array( $a['count'], $a['change'] ) );

		$total      = $now['failed'] + $now['pending'];
		$prev_total = $before['failed'] + $before['pending'];
		$all_orders = $this->count_all_orders( $period );
		$totals     = array(
			'failed'           => $now['failed'],
			'pending'          => $now['pending'],
			'previous_total'   => $prev_total,
			'change_pct'       => $prev_total ? round( ( $total - $prev_total ) / $prev_total * 100, 1 ) : null,
			'all_orders'       => $all_orders,
			'failure_rate_pct' => $all_orders ? round( $total / $all_orders * 100, 1 ) : 0.0,
		);

		return array(
			'summary'   => $this->summarize( $period, $totals, $groups ),
			'range'     => $period->to_array(),
			'previous'  => $previous->to_array(),
			'totals'    => $totals,
			'groups'    => array_slice( $groups, 0, 25 ),
			'truncated' => $now['truncated'] || $before['truncated'],
			'untrusted' => (object) $examples,
		);
	}

	/**
	 * Scans one window.
	 *
	 * @param Period $period          Window.
	 * @param bool   $include_pending Whether to include pending orders.
	 * @return array{failed:int, pending:int, truncated:bool, groups: array<string, array<string, mixed>>}
	 */
	private function scan( Period $period, bool $include_pending ): array {
		$statuses  = $include_pending ? array( 'failed', 'pending' ) : array( 'failed' );
		$orders    = wc_get_orders(
			array(
				'status'       => $statuses,
				'type'         => 'shop_order',
				'date_created' => $period->from->getTimestamp() . '...' . ( $period->to->getTimestamp() - 1 ),
				'limit'        => self::MAX_ORDERS + 1,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		$truncated = count( $orders ) > self::MAX_ORDERS;
		$orders    = array_slice( $orders, 0, self::MAX_ORDERS );
		$hold      = (int) get_option( 'woocommerce_hold_stock_minutes', 60 ) * MINUTE_IN_SECONDS;
		$result    = array(
			'failed'    => 0,
			'pending'   => 0,
			'truncated' => $truncated,
			'groups'    => array(),
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$created = $order->get_date_created();
			if ( $order->has_status( 'pending' ) && $created && time() - $created->getTimestamp() < max( $hold, HOUR_IN_SECONDS ) ) {
				continue; // Still inside the normal payment window.
			}
			$order->has_status( 'failed' ) ? ++$result['failed'] : ++$result['pending'];

			$class   = FailureClassifier::classify( $order );
			$gateway = (string) $order->get_payment_method() ?: 'none';
			$key     = $gateway . '|' . $class['reason'];
			if ( ! isset( $result['groups'][ $key ] ) ) {
				$result['groups'][ $key ] = array(
					'gateway' => $gateway,
					'reason'  => $class['reason'],
					'count'   => 0,
					'ids'     => array(),
					'example' => $class['note'],
				);
			}
			++$result['groups'][ $key ]['count'];
			$result['groups'][ $key ]['ids'][] = $order->get_id();
		}
		return $result;
	}

	/**
	 * All orders created in the window, for the failure rate.
	 *
	 * @param Period $period Window.
	 */
	private function count_all_orders( Period $period ): int {
		$ids = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => $period->from->getTimestamp() . '...' . ( $period->to->getTimestamp() - 1 ),
				'limit'        => -1,
				'return'       => 'ids',
			)
		);
		return count( (array) $ids );
	}

	/**
	 * One-line answer.
	 *
	 * @param Period                           $period Window.
	 * @param array<string, mixed>             $totals Totals.
	 * @param array<int, array<string, mixed>> $groups Groups.
	 */
	private function summarize( Period $period, array $totals, array $groups ): string {
		$range = $period->to_array();
		$total = $totals['failed'] + $totals['pending'];
		if ( ! $total ) {
			return sprintf( 'No failed or unpaid orders from %s to %s (previous period: %d).', $range['from'], $range['to'], $totals['previous_total'] );
		}
		$text  = sprintf(
			'%s to %s: %d failed and %d unpaid orders (%s%% of all orders)',
			$range['from'],
			$range['to'],
			$totals['failed'],
			$totals['pending'],
			$totals['failure_rate_pct']
		);
		$text .= null === $totals['change_pct']
			? sprintf( ', previous period %d.', $totals['previous_total'] )
			: sprintf( ', %s%s%% vs previous period (%d).', $totals['change_pct'] >= 0 ? '+' : '', $totals['change_pct'], $totals['previous_total'] );
		$top   = $groups[0] ?? null;
		if ( $top && $top['count'] ) {
			$text .= sprintf( ' Biggest group: %s via %s (%d).', $top['label'], $top['gateway'], $top['count'] );
		}
		return $text;
	}
}
