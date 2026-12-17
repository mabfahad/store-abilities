<?php
/**
 * Sales helpers built on the WooCommerce Analytics lookup tables.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only queries against wc_order_stats / wc_order_product_lookup.
 * These tables exist with and without HPOS, so the queries are HPOS-safe.
 */
final class Sales {

	/** Order statuses counted as sales (same as WooCommerce Analytics defaults). */
	public const PAID_STATUSES = array( 'wc-completed', 'wc-processing', 'wc-on-hold' );

	/**
	 * Units sold per product or variation ID over the last N days.
	 *
	 * @param int[] $product_ids Product or variation IDs.
	 * @param int   $days        Window length in days.
	 * @return array<int, int> Units keyed by ID.
	 */
	public static function units_sold_since( array $product_ids, int $days ): array {
		global $wpdb;

		$product_ids = array_values( array_filter( array_map( 'intval', $product_ids ) ) );
		if ( ! $product_ids ) {
			return array();
		}

		$since        = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$id_list      = implode( ',', $product_ids );
		$status_list  = "'" . implode( "','", array_map( 'esc_sql', self::PAID_STATUSES ) ) . "'";
		$lookup_table = $wpdb->prefix . 'wc_order_product_lookup';
		$stats_table  = $wpdb->prefix . 'wc_order_stats';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are cast to int, statuses are constants.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT IF(l.variation_id > 0 AND l.variation_id IN ({$id_list}), l.variation_id, l.product_id) AS id,
					SUM(l.product_qty) AS units
				FROM {$lookup_table} l
				INNER JOIN {$stats_table} s ON s.order_id = l.order_id
				WHERE s.status IN ({$status_list})
				AND l.date_created >= %s
				AND ( l.product_id IN ({$id_list}) OR l.variation_id IN ({$id_list}) )
				GROUP BY id",
				$since
			)
		);
		// phpcs:enable

		$units = array();
		foreach ( (array) $rows as $row ) {
			$units[ (int) $row->id ] = (int) $row->units;
		}
		return $units;
	}
}
