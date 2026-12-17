<?php
/**
 * Ability: store-abilities/coupon-insights
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

use StoreAbilities\Support\Sales;
use WC_Coupon;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Explains whether a coupon works, how it is used and why customers might see it rejected.
 */
final class CouponInsights extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'coupon-insights';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Coupon insights', 'store-abilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Explains one coupon: whether it can be used right now (status), its discount and restrictions, '
			. 'how often it was used, the revenue of orders that used it, and configuration issues that commonly '
			. 'make WooCommerce reject it at checkout (expired, usage limit reached, minimum spend, email or product '
			. 'restrictions, sale items excluded). Use for "is SUMMER20 working?" or "why does my coupon not apply?". '
			. 'Needs the exact coupon code (case-insensitive). Not for creating coupons (use coupon-create).';
	}

	/**
	 * {@inheritDoc}
	 */
	public function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'code' => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 100,
				),
			),
			'required'             => array( 'code' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function output_schema(): array {
		return $this->result_schema(
			array(
				'status'       => array(
					'type' => 'string',
					'enum' => array( 'active', 'expired', 'scheduled', 'disabled', 'usage_limit_reached' ),
				),
				'coupon'       => array( 'type' => 'object' ),
				'usage'        => array(
					'type'       => 'object',
					'properties' => array(
						'count'              => array( 'type' => 'integer' ),
						'limit'              => array( 'type' => array( 'integer', 'null' ) ),
						'orders_30d'         => array( 'type' => 'integer' ),
						'discount_total'     => array( 'type' => 'number' ),
						'revenue_influenced' => array(
							'type'        => 'number',
							'description' => 'Net sales of paid orders that used the coupon.',
						),
						'last_used'          => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'restrictions' => array( 'type' => 'object' ),
				'issues'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'       => array( 'type' => 'string' ),
							'severity' => array(
								'type' => 'string',
								'enum' => array( 'blocking', 'warning', 'info' ),
							),
							'detail'   => array( 'type' => 'string' ),
						),
					),
				),
			),
			array( 'status', 'issues' )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $input Validated input.
	 */
	public function run( array $input ) {
		$code      = wc_format_coupon_code( (string) ( $input['code'] ?? '' ) );
		$coupon_id = $code ? wc_get_coupon_id_by_code( $code ) : 0;
		if ( ! $coupon_id ) {
			return $this->not_found( $code );
		}
		$coupon = new WC_Coupon( $coupon_id );
		$post   = get_post( $coupon_id );

		$status       = $this->status( $coupon, $post ? $post->post_status : '' );
		$usage        = $this->usage( $coupon );
		$restrictions = $this->restrictions( $coupon );
		$issues       = $this->issues( $coupon, $status, $restrictions );
		$expires      = $coupon->get_date_expires();

		return array(
			'summary'      => $this->summarize( $coupon, $status, $usage, $issues ),
			'status'       => $status,
			'coupon'       => array(
				'id'            => $coupon->get_id(),
				'code'          => $coupon->get_code(),
				'discount_type' => $coupon->get_discount_type(),
				'amount'        => (float) $coupon->get_amount(),
				'free_shipping' => $coupon->get_free_shipping(),
				'expires'       => $expires ? $expires->date( 'Y-m-d' ) : null,
				'post_status'   => $post ? $post->post_status : '',
			),
			'usage'        => $usage,
			'restrictions' => $restrictions,
			'issues'       => $issues,
		);
	}

	/**
	 * Not-found error, with similar codes so the model can ask the owner.
	 *
	 * @param string $code Code searched.
	 */
	private function not_found( string $code ): WP_Error {
		global $wpdb;
		$similar = $code ? $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_status <> 'trash' AND post_title LIKE %s LIMIT 5",
				'%' . $wpdb->esc_like( substr( $code, 0, 4 ) ) . '%'
			)
		) : array();
		$message = sprintf( 'No coupon with the code "%s" exists.', $code );
		if ( $similar ) {
			$message .= ' Similar codes: ' . implode( ', ', array_map( 'strval', $similar ) ) . '.';
		}
		return new WP_Error( 'store_abilities_coupon_not_found', $message, array( 'status' => 404 ) );
	}

	/**
	 * Whether a customer could use the coupon right now.
	 *
	 * @param WC_Coupon $coupon      Coupon.
	 * @param string    $post_status Post status.
	 */
	private function status( WC_Coupon $coupon, string $post_status ): string {
		if ( 'publish' !== $post_status ) {
			return 'future' === $post_status ? 'scheduled' : 'disabled';
		}
		$expires = $coupon->get_date_expires();
		if ( $expires && $expires->getTimestamp() < time() ) {
			return 'expired';
		}
		if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
			return 'usage_limit_reached';
		}
		return 'active';
	}

	/**
	 * Usage figures from the coupon and the Analytics coupon lookup table.
	 *
	 * @param WC_Coupon $coupon Coupon.
	 * @return array<string, mixed>
	 */
	private function usage( WC_Coupon $coupon ): array {
		global $wpdb;
		$lookup   = $wpdb->prefix . 'wc_order_coupon_lookup';
		$stats    = $wpdb->prefix . 'wc_order_stats';
		$statuses = "'" . implode( "','", array_map( 'esc_sql', Sales::PAID_STATUSES ) ) . "'";
		$since    = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and constant statuses.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT c.order_id) AS orders, COALESCE(SUM(c.discount_amount),0) AS discount,
					COALESCE(SUM(s.net_total),0) AS revenue, MAX(c.date_created) AS last_used,
					COUNT(DISTINCT IF(c.date_created >= %s, c.order_id, NULL)) AS orders_30d
				FROM {$lookup} c INNER JOIN {$stats} s ON s.order_id = c.order_id
				WHERE c.coupon_id = %d AND s.status IN ({$statuses})",
				$since,
				$coupon->get_id()
			)
		);
		// phpcs:enable

		$limit = (int) $coupon->get_usage_limit();
		return array(
			'count'              => (int) $coupon->get_usage_count(),
			'limit'              => $limit > 0 ? $limit : null,
			'orders_30d'         => (int) ( $row->orders_30d ?? 0 ),
			'discount_total'     => round( (float) ( $row->discount ?? 0 ), 2 ),
			'revenue_influenced' => round( (float) ( $row->revenue ?? 0 ), 2 ),
			'last_used'          => $row && $row->last_used ? (string) $row->last_used : null,
		);
	}

	/**
	 * Restrictions, summarised. Email allow-lists are reported as a count (PII).
	 *
	 * @param WC_Coupon $coupon Coupon.
	 * @return array<string, mixed>
	 */
	private function restrictions( WC_Coupon $coupon ): array {
		return array(
			'minimum_amount'         => $coupon->get_minimum_amount() ? (float) $coupon->get_minimum_amount() : null,
			'maximum_amount'         => $coupon->get_maximum_amount() ? (float) $coupon->get_maximum_amount() : null,
			'individual_use'         => $coupon->get_individual_use(),
			'exclude_sale_items'     => $coupon->get_exclude_sale_items(),
			'usage_limit_per_user'   => $coupon->get_usage_limit_per_user() ?: null,
			'limit_usage_to_x_items' => $coupon->get_limit_usage_to_x_items() ?: null,
			'product_ids'            => count( $coupon->get_product_ids() ),
			'excluded_product_ids'   => count( $coupon->get_excluded_product_ids() ),
			'category_ids'           => count( $coupon->get_product_categories() ),
			'excluded_category_ids'  => count( $coupon->get_excluded_product_categories() ),
			'allowed_emails'         => count( $coupon->get_email_restrictions() ),
		);
	}

	/**
	 * Configuration issues that commonly cause rejections at checkout.
	 *
	 * @param WC_Coupon            $coupon       Coupon.
	 * @param string               $status       Status.
	 * @param array<string, mixed> $restrictions Restrictions.
	 * @return array<int, array{id:string, severity:string, detail:string}>
	 */
	private function issues( WC_Coupon $coupon, string $status, array $restrictions ): array {
		$issues = array();
		$add    = static function ( string $id, string $severity, string $detail ) use ( &$issues ): void {
			$issues[] = array(
				'id'       => $id,
				'severity' => $severity,
				'detail'   => $detail,
			);
		};

		switch ( $status ) {
			case 'expired':
				$add( 'expired', 'blocking', sprintf( 'Expired on %s. WooCommerce shows "This coupon has expired."', $coupon->get_date_expires()->date( 'Y-m-d' ) ) );
				break;
			case 'usage_limit_reached':
				$add( 'usage_limit_reached', 'blocking', sprintf( 'Used %d of %d times. WooCommerce shows "Coupon usage limit has been reached."', $coupon->get_usage_count(), $coupon->get_usage_limit() ) );
				break;
			case 'disabled':
				$add( 'not_published', 'blocking', 'The coupon is not published (draft, pending or private), so WooCommerce treats it as non-existent.' );
				break;
			case 'scheduled':
				$add( 'scheduled', 'blocking', 'The coupon is scheduled and not live yet.' );
				break;
		}

		$expires = $coupon->get_date_expires();
		if ( 'active' === $status && $expires && $expires->getTimestamp() < time() + 7 * DAY_IN_SECONDS ) {
			$add( 'expires_soon', 'warning', sprintf( 'Expires on %s.', $expires->date( 'Y-m-d' ) ) );
		}
		if ( $restrictions['usage_limit_per_user'] ) {
			$add( 'per_user_limit', 'info', sprintf( 'Each customer can use it %d time(s); repeat customers are rejected after that.', $restrictions['usage_limit_per_user'] ) );
		}
		if ( $restrictions['minimum_amount'] ) {
			$add( 'minimum_spend', 'info', sprintf( 'Needs a cart subtotal of at least %s.', wc_format_decimal( $restrictions['minimum_amount'], 2 ) ) );
		}
		if ( $restrictions['maximum_amount'] ) {
			$add( 'maximum_spend', 'info', sprintf( 'Rejected when the cart subtotal is above %s.', wc_format_decimal( $restrictions['maximum_amount'], 2 ) ) );
		}
		if ( $restrictions['allowed_emails'] ) {
			$add( 'email_restricted', 'warning', sprintf( 'Restricted to %d allowed email address(es); everyone else is rejected.', $restrictions['allowed_emails'] ) );
		}
		if ( $restrictions['product_ids'] || $restrictions['category_ids'] ) {
			$add( 'product_restricted', 'info', 'Only applies when the cart contains the selected products or categories.' );
		}
		if ( $restrictions['exclude_sale_items'] ) {
			$add( 'excludes_sale_items', 'warning', 'Excludes sale items. Carts with only sale items are rejected; for cart discounts any sale item blocks it.' );
		}
		if ( $restrictions['individual_use'] ) {
			$add( 'individual_use', 'info', 'Cannot be combined with other coupons.' );
		}
		if ( in_array( $coupon->get_discount_type(), array( 'percent', 'fixed_cart', 'fixed_product' ), true ) && (float) $coupon->get_amount() <= 0 && ! $coupon->get_free_shipping() ) {
			$add( 'zero_amount', 'warning', 'The discount amount is 0, so the coupon applies but gives no discount.' );
		}
		if ( 'percent' === $coupon->get_discount_type() && (float) $coupon->get_amount() >= 100 ) {
			$add( 'full_discount', 'warning', 'Percentage is 100% or more: orders using it are free.' );
		}
		return $issues;
	}

	/**
	 * One-line answer.
	 *
	 * @param WC_Coupon                        $coupon Coupon.
	 * @param string                           $status Status.
	 * @param array<string, mixed>             $usage  Usage.
	 * @param array<int, array<string,string>> $issues Issues.
	 */
	private function summarize( WC_Coupon $coupon, string $status, array $usage, array $issues ): string {
		$blocking = array_values( array_filter( $issues, static fn( $i ) => 'blocking' === $i['severity'] ) );
		$text     = sprintf( 'Coupon %s is %s', $coupon->get_code(), str_replace( '_', ' ', $status ) );
		$text    .= $blocking ? ': ' . $blocking[0]['detail'] : '.';
		$text    .= sprintf(
			' Used %d time(s)%s; %d paid order(s) in the last 30 days.',
			$usage['count'],
			$usage['limit'] ? ' of ' . $usage['limit'] : '',
			$usage['orders_30d']
		);
		$warnings = count( array_filter( $issues, static fn( $i ) => 'warning' === $i['severity'] ) );
		if ( $warnings ) {
			$text .= sprintf( ' %d warning(s) about restrictions.', $warnings );
		}
		return $text;
	}
}
