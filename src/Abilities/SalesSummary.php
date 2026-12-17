<?php
/**
 * Ability: store-abilities/sales-summary
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

use StoreAbilities\Support\Period;
use StoreAbilities\Support\Sales;

defined( 'ABSPATH' ) || exit;

/**
 * Gross and net sales, orders, AOV, refunds and top products for a period,
 * compared with the previous period of the same length.
 */
final class SalesSummary extends AbstractAbility {

	/** Seconds to cache a summary. */
	private const CACHE_TTL = 300;

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'sales-summary';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Sales summary', 'store-abilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Sales report for a period: gross sales, net sales, orders, average order value, refunds, items sold '
			. 'and top products, with percentage change against the previous period of the same length. '
			. 'Use for "how did we do last week?", "sales this month vs last month", "best sellers". '
			. 'Pass "period" (e.g. last_week) or both "from" and "to" (YYYY-MM-DD, inclusive). '
			. 'Counts completed, processing and on-hold orders, like WooCommerce Analytics. '
			. 'Not for a single order (use order-diagnose) or refund details of one order (use refund-status).';
	}

	/**
	 * {@inheritDoc}
	 */
	public function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'period'  => array(
					'type'        => 'string',
					'enum'        => Period::NAMES,
					'default'     => 'last_7_days',
					'description' => 'Named period in the store time zone. Ignored when from/to are given.',
				),
				'from'    => array(
					'type'    => 'string',
					'pattern' => Period::DATE_PATTERN,
				),
				'to'      => array(
					'type'    => 'string',
					'pattern' => Period::DATE_PATTERN,
				),
				'compare' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => 'Compare with the previous period of the same length.',
				),
				'top'     => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 20,
					'default' => 5,
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function output_schema(): array {
		$totals = array(
			'type'       => 'object',
			'properties' => array(
				'gross_sales' => array( 'type' => 'number' ),
				'net_sales'   => array( 'type' => 'number' ),
				'orders'      => array( 'type' => 'integer' ),
				'aov'         => array( 'type' => 'number' ),
				'refunds'     => array( 'type' => 'number' ),
				'items_sold'  => array( 'type' => 'integer' ),
			),
		);
		return $this->result_schema(
			array(
				'currency'     => array( 'type' => 'string' ),
				'range'        => Period::schema(),
				'totals'       => $totals,
				'previous'     => array( 'type' => array( 'object', 'null' ) ),
				'deltas'       => array(
					'type'                 => array( 'object', 'null' ),
					'description'          => 'Percentage change vs previous period. Null for a metric when the previous value was 0.',
					'additionalProperties' => array( 'type' => array( 'number', 'null' ) ),
				),
				'top_products' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'        => array( 'type' => 'integer' ),
							'name'      => array( 'type' => 'string' ),
							'units'     => array( 'type' => 'integer' ),
							'net_sales' => array( 'type' => 'number' ),
						),
					),
				),
			),
			array( 'totals' )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $input Validated input.
	 */
	public function run( array $input ) {
		$period = Period::from_input( $input );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		$compare = ! isset( $input['compare'] ) || (bool) $input['compare'];
		$top     = isset( $input['top'] ) ? max( 0, min( 20, (int) $input['top'] ) ) : 5;

		// WooCommerce bumps the orders version whenever an order changes, which retires old entries.
		$version   = class_exists( '\WC_Cache_Helper' ) ? \WC_Cache_Helper::get_transient_version( 'orders' ) : '';
		$cache_key = 'sa_sales_' . md5( wp_json_encode( array( $period->from_sql(), $period->to_sql(), $compare, $top, $version ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$totals   = $this->totals( $period );
		$previous = $compare ? $this->totals( $period->previous() ) : null;
		$deltas   = $previous ? $this->deltas( $totals, $previous ) : null;
		$currency = get_woocommerce_currency();

		$result = array(
			'summary'      => $this->summarize( $period, $totals, $deltas, $currency ),
			'currency'     => $currency,
			'range'        => $period->to_array(),
			'totals'       => $totals,
			'previous'     => $previous ? array_merge( $previous, array( 'range' => $period->previous()->to_array() ) ) : null,
			'deltas'       => $deltas,
			'top_products' => $top ? $this->top_products( $period, $top ) : array(),
		);

		set_transient( $cache_key, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * Totals for a period.
	 *
	 * @param Period $period Period.
	 * @return array<string, int|float>
	 */
	private function totals( Period $period ): array {
		global $wpdb;
		$table    = $wpdb->prefix . 'wc_order_stats';
		$statuses = "'" . implode( "','", array_map( 'esc_sql', Sales::PAID_STATUSES ) ) . "'";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and constant statuses.
		$orders = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders, COALESCE(SUM(total_sales),0) AS gross, COALESCE(SUM(net_total),0) AS net,
					COALESCE(SUM(num_items_sold),0) AS items
				FROM {$table}
				WHERE parent_id = 0 AND status IN ({$statuses})
				AND date_created >= %s AND date_created < %s",
				$period->from_sql(),
				$period->to_sql()
			)
		);
		// Refund rows have parent_id set and negative totals.
		$refunds = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(ABS(total_sales)),0) AS refunded, COALESCE(SUM(net_total),0) AS net
				FROM {$table}
				WHERE parent_id > 0 AND status NOT IN ('wc-trash','trash')
				AND date_created >= %s AND date_created < %s",
				$period->from_sql(),
				$period->to_sql()
			)
		);
		// phpcs:enable

		$count = (int) ( $orders->orders ?? 0 );
		$net   = (float) ( $orders->net ?? 0 ) + (float) ( $refunds->net ?? 0 );
		return array(
			'gross_sales' => round( (float) ( $orders->gross ?? 0 ), 2 ),
			'net_sales'   => round( $net, 2 ),
			'orders'      => $count,
			'aov'         => $count ? round( $net / $count, 2 ) : 0.0,
			'refunds'     => round( (float) ( $refunds->refunded ?? 0 ), 2 ),
			'items_sold'  => (int) ( $orders->items ?? 0 ),
		);
	}

	/**
	 * Percentage change per metric.
	 *
	 * @param array<string, int|float> $now  Current totals.
	 * @param array<string, int|float> $prev Previous totals.
	 * @return array<string, float|null>
	 */
	private function deltas( array $now, array $prev ): array {
		$out = array();
		foreach ( $now as $key => $value ) {
			$before      = (float) ( $prev[ $key ] ?? 0 );
			$out[ $key ] = 0.0 === $before ? null : round( ( (float) $value - $before ) / abs( $before ) * 100, 1 );
		}
		return $out;
	}

	/**
	 * Best sellers by net revenue.
	 *
	 * @param Period $period Period.
	 * @param int    $limit  How many.
	 * @return array<int, array<string, mixed>>
	 */
	private function top_products( Period $period, int $limit ): array {
		global $wpdb;
		$lookup   = $wpdb->prefix . 'wc_order_product_lookup';
		$stats    = $wpdb->prefix . 'wc_order_stats';
		$statuses = "'" . implode( "','", array_map( 'esc_sql', Sales::PAID_STATUSES ) ) . "'";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and constant statuses.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id AS id, SUM(l.product_qty) AS units, SUM(l.product_net_revenue) AS net
				FROM {$lookup} l INNER JOIN {$stats} s ON s.order_id = l.order_id
				WHERE s.status IN ({$statuses}) AND l.date_created >= %s AND l.date_created < %s
				GROUP BY l.product_id ORDER BY net DESC LIMIT %d",
				$period->from_sql(),
				$period->to_sql(),
				$limit
			)
		);
		// phpcs:enable

		$out = array();
		foreach ( (array) $rows as $row ) {
			$product = wc_get_product( (int) $row->id );
			$out[]   = array(
				'id'        => (int) $row->id,
				'name'      => $product ? wp_strip_all_tags( $product->get_name() ) : sprintf( '#%d (deleted)', (int) $row->id ),
				'units'     => (int) $row->units,
				'net_sales' => round( (float) $row->net, 2 ),
			);
		}
		return $out;
	}

	/**
	 * One-line answer.
	 *
	 * @param Period                    $period   Period.
	 * @param array<string, int|float>  $totals   Totals.
	 * @param array<string, float|null> $deltas   Deltas or null.
	 * @param string                    $currency Currency code.
	 */
	private function summarize( Period $period, array $totals, ?array $deltas, string $currency ): string {
		$range = $period->to_array();
		$text  = sprintf(
			'%s to %s: %s %s net sales from %d orders (AOV %s).',
			$range['from'],
			$range['to'],
			number_format( (float) $totals['net_sales'], 2, '.', '' ),
			$currency,
			$totals['orders'],
			number_format( (float) $totals['aov'], 2, '.', '' )
		);
		if ( $deltas && null !== $deltas['net_sales'] ) {
			$text .= sprintf( ' Net sales %s%s%% vs previous period.', $deltas['net_sales'] >= 0 ? '+' : '', $deltas['net_sales'] );
		}
		if ( $totals['refunds'] > 0 ) {
			$text .= sprintf( ' Refunds: %s %s.', number_format( (float) $totals['refunds'], 2, '.', '' ), $currency );
		}
		return $text;
	}
}
