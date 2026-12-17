<?php
/**
 * Ability: store-abilities/stock-low
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

use StoreAbilities\Support\Sales;

defined( 'ABSPATH' ) || exit;

/**
 * Lists products at or below their low-stock threshold, plus out-of-stock and
 * backordered items, with 30-day sales velocity and estimated days of stock left.
 */
final class StockLow extends AbstractAbility {

	/** Days of sales used to compute velocity. */
	private const VELOCITY_DAYS = 30;

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'stock-low';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Low-stock products', 'store-abilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Lists products and variations at or below their low-stock threshold, plus out-of-stock and '
			. 'backordered items, with 30-day sales velocity (units/day) and estimated days of stock left. '
			. 'Sorted most urgent first. Use for restocking questions such as "what is low on stock?" or '
			. '"what should I reorder?". Not for single-product lookups or price questions.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'threshold'            => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'Override the low-stock threshold for every product. Omit to use each product\'s own threshold (or the store default).',
				),
				'include_out_of_stock' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => 'Include out-of-stock and backordered items.',
				),
				'limit'                => $this->limit_property( 25 ),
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
				'counts'    => array(
					'type'       => 'object',
					'properties' => array(
						'low_stock'    => array( 'type' => 'integer' ),
						'out_of_stock' => array( 'type' => 'integer' ),
						'on_backorder' => array( 'type' => 'integer' ),
					),
				),
				'items'     => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'        => array( 'type' => 'integer' ),
							'parent_id' => array( 'type' => 'integer' ),
							'sku'       => array( 'type' => 'string' ),
							'name'      => array( 'type' => 'string' ),
							'status'    => array(
								'type' => 'string',
								'enum' => array( 'low_stock', 'out_of_stock', 'on_backorder' ),
							),
							'stock'     => array( 'type' => array( 'integer', 'null' ) ),
							'threshold' => array( 'type' => 'integer' ),
							'velocity'  => array(
								'type'        => 'number',
								'description' => 'Units sold per day over the last 30 days.',
							),
							'days_left' => array(
								'type'        => array( 'number', 'null' ),
								'description' => 'Estimated days until stock runs out. Null when there were no recent sales or stock is not tracked.',
							),
						),
					),
				),
				'truncated' => array( 'type' => 'boolean' ),
			),
			array( 'items' )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>
	 */
	public function run( array $input ) {
		global $wpdb;

		$override       = isset( $input['threshold'] ) ? max( 0, (int) $input['threshold'] ) : null;
		$include_out    = ! isset( $input['include_out_of_stock'] ) || (bool) $input['include_out_of_stock'];
		$limit          = $this->limit( $input );
		$store_default  = max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
		$candidate_max  = $override ?? $this->highest_threshold( $store_default );
		$statuses_extra = $include_out ? "OR l.stock_status IN ('outofstock','onbackorder')" : '';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static fragment, values prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id, l.sku, l.stock_quantity, l.stock_status
				FROM {$wpdb->wc_product_meta_lookup} l
				INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				WHERE p.post_type IN ('product','product_variation')
				AND p.post_status = 'publish'
				AND ( ( l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d ) {$statuses_extra} )",
				$candidate_max
			)
		);
		// phpcs:enable

		$items  = array();
		$counts = array(
			'low_stock'    => 0,
			'out_of_stock' => 0,
			'on_backorder' => 0,
		);
		foreach ( (array) $rows as $row ) {
			$product = wc_get_product( (int) $row->product_id );
			if ( ! $product ) {
				continue;
			}
			$stock     = null === $row->stock_quantity ? null : (int) $row->stock_quantity;
			$threshold = $override ?? $this->threshold_for( $product, $store_default );
			$status    = $this->classify( (string) $row->stock_status, $stock, $threshold );
			if ( null === $status || ( ! $include_out && 'low_stock' !== $status ) ) {
				continue;
			}
			++$counts[ $status ];
			$items[] = array(
				'id'        => $product->get_id(),
				'parent_id' => $product->get_parent_id(),
				'sku'       => (string) $product->get_sku(),
				'name'      => wp_strip_all_tags( $product->get_name() ),
				'status'    => $status,
				'stock'     => $stock,
				'threshold' => $threshold,
			);
		}

		$units = Sales::units_sold_since( array_column( $items, 'id' ), self::VELOCITY_DAYS );
		foreach ( $items as &$item ) {
			$velocity          = round( ( $units[ $item['id'] ] ?? 0 ) / self::VELOCITY_DAYS, 2 );
			$item['velocity']  = $velocity;
			$item['days_left'] = ( null !== $item['stock'] && $velocity > 0 )
				? round( max( 0, $item['stock'] ) / $velocity, 1 )
				: ( ( null !== $item['stock'] && $item['stock'] <= 0 ) ? 0.0 : null );
		}
		unset( $item );

		usort( $items, array( $this, 'compare_urgency' ) );

		$total     = count( $items );
		$truncated = $total > $limit;
		$items     = array_slice( $items, 0, $limit );

		return array(
			'summary'   => $this->summarize( $counts, $items ),
			'counts'    => $counts,
			'items'     => $items,
			'truncated' => $truncated,
		);
	}

	/**
	 * Highest threshold any product could have, to bound the SQL candidate set.
	 *
	 * @param int $store_default Store-wide threshold.
	 */
	private function highest_threshold( int $store_default ): int {
		global $wpdb;
		$max = (int) $wpdb->get_var(
			"SELECT MAX(CAST(meta_value AS SIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = '_low_stock_amount' AND meta_value <> ''"
		);
		return max( $store_default, $max );
	}

	/**
	 * Threshold for one product: its own, the parent's (variations), or the store default.
	 *
	 * @param \WC_Product $product       Product.
	 * @param int         $store_default Store-wide threshold.
	 */
	private function threshold_for( \WC_Product $product, int $store_default ): int {
		if ( function_exists( 'wc_get_low_stock_amount' ) ) {
			return max( 0, (int) wc_get_low_stock_amount( $product ) );
		}
		$own = $product->get_low_stock_amount();
		return '' === $own || null === $own ? $store_default : (int) $own;
	}

	/**
	 * Classifies a row, or returns null when it is not a problem.
	 *
	 * @param string   $stock_status WooCommerce stock status.
	 * @param int|null $stock        Stock quantity (null when not managed).
	 * @param int      $threshold    Low-stock threshold.
	 */
	private function classify( string $stock_status, ?int $stock, int $threshold ): ?string {
		if ( 'outofstock' === $stock_status ) {
			return 'out_of_stock';
		}
		if ( 'onbackorder' === $stock_status ) {
			return 'on_backorder';
		}
		if ( null !== $stock && $stock <= $threshold ) {
			return $stock <= 0 ? 'out_of_stock' : 'low_stock';
		}
		return null;
	}

	/**
	 * Most urgent first: fewest days left, then lowest stock, then fastest selling.
	 *
	 * @param array<string, mixed> $a Item.
	 * @param array<string, mixed> $b Item.
	 */
	private function compare_urgency( array $a, array $b ): int {
		$da = $a['days_left'] ?? PHP_FLOAT_MAX;
		$db = $b['days_left'] ?? PHP_FLOAT_MAX;
		if ( $da !== $db ) {
			return $da <=> $db;
		}
		$sa = $a['stock'] ?? PHP_INT_MAX;
		$sb = $b['stock'] ?? PHP_INT_MAX;
		if ( $sa !== $sb ) {
			return $sa <=> $sb;
		}
		return $b['velocity'] <=> $a['velocity'];
	}

	/**
	 * One-line answer.
	 *
	 * @param array<string, int>              $counts Counts by status.
	 * @param array<int, array<string,mixed>> $items  Items shown.
	 */
	private function summarize( array $counts, array $items ): string {
		if ( ! array_sum( $counts ) ) {
			return 'No products are low on stock, out of stock or on backorder.';
		}
		$summary = sprintf(
			'%d low on stock, %d out of stock, %d on backorder.',
			$counts['low_stock'],
			$counts['out_of_stock'],
			$counts['on_backorder']
		);
		$first   = $items[0] ?? null;
		if ( $first && null !== $first['days_left'] ) {
			$summary .= sprintf( ' Most urgent: %s (%s days left).', $first['name'], $first['days_left'] );
		} elseif ( $first ) {
			$summary .= sprintf( ' Most urgent: %s.', $first['name'] );
		}
		return $summary;
	}
}
