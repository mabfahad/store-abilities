<?php
/**
 * Registers ability categories and abilities.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the list of our abilities and registers them on the Abilities API hooks.
 */
final class Registry {

	public const CATEGORY_INSIGHTS = 'store-insights';
	public const CATEGORY_ACTIONS  = 'store-actions';

	/**
	 * Ability instances keyed by full name.
	 *
	 * @var array<string, AbstractAbility>|null
	 */
	private static ?array $abilities = null;

	/**
	 * Hooks into the Abilities API.
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	/**
	 * Our ability instances, keyed by full name.
	 *
	 * @return array<string, AbstractAbility>
	 */
	public static function abilities(): array {
		if ( null === self::$abilities ) {
			$classes = array(
				StockLow::class,
				SalesSummary::class,
				RefundStatus::class,
				CouponInsights::class,
				StoreHealth::class,
				OrderDiagnose::class,
				FailedOrdersScan::class,
				CouponCreate::class,
			);

			/**
			 * Filters the ability classes Store Abilities registers.
			 *
			 * @param string[] $classes Class names extending AbstractAbility.
			 */
			$classes = (array) apply_filters( 'store_abilities_ability_classes', $classes );

			self::$abilities = array();
			foreach ( $classes as $class ) {
				if ( is_string( $class ) && is_subclass_of( $class, AbstractAbility::class ) ) {
					$ability                             = new $class();
					self::$abilities[ $ability->name() ] = $ability;
				}
			}
		}
		return self::$abilities;
	}

	/**
	 * Looks up one of our abilities by full name.
	 *
	 * @param string $name Full ability name.
	 */
	public static function get( string $name ): ?AbstractAbility {
		return self::abilities()[ $name ] ?? null;
	}

	/**
	 * Registers our ability categories.
	 */
	public static function register_categories(): void {
		wp_register_ability_category(
			self::CATEGORY_INSIGHTS,
			array(
				'label'       => __( 'Store insights', 'store-abilities' ),
				'description' => __( 'Read-only diagnostics and reports for WooCommerce stores.', 'store-abilities' ),
			)
		);
		wp_register_ability_category(
			self::CATEGORY_ACTIONS,
			array(
				'label'       => __( 'Store actions', 'store-abilities' ),
				'description' => __( 'Guarded write actions for WooCommerce stores. Changes wait for human approval.', 'store-abilities' ),
			)
		);
	}

	/**
	 * Registers our abilities.
	 */
	public static function register_abilities(): void {
		foreach ( self::abilities() as $ability ) {
			$ability->register();
		}
	}
}
