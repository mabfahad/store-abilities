<?php
/**
 * Base test case.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests;

use StoreAbilities\Governance\AgentRole;
use StoreAbilities\Settings;
use WC_Order;
use WP_UnitTestCase;

/**
 * Shared helpers: users, orders and settings.
 */
abstract class TestCase extends WP_UnitTestCase {

	/**
	 * Fresh settings for every test.
	 */
	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		Settings::flush();
	}

	/**
	 * A shop manager.
	 */
	protected function manager(): int {
		return self::factory()->user->create( array( 'role' => 'shop_manager' ) );
	}

	/**
	 * The AI agent user.
	 */
	protected function agent(): int {
		$user = AgentRole::ensure_user();
		return $user instanceof \WP_User ? $user->ID : 0;
	}

	/**
	 * A customer.
	 */
	protected function customer(): int {
		return self::factory()->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * Creates an order with one product.
	 *
	 * @param string   $status Status.
	 * @param string[] $notes  Order notes, oldest first.
	 * @param string   $method Payment method.
	 */
	protected function order( string $status = 'pending', array $notes = array(), string $method = 'stripe' ): WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Test product' );
		$product->set_regular_price( '10' );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_billing_email( 'alice@example.com' );
		$order->set_billing_phone( '+44 7700 900123' );
		$order->set_payment_method( $method );
		$order->calculate_totals();
		$order->set_status( $status );
		$order->save();
		foreach ( $notes as $note ) {
			$order->add_order_note( $note );
		}
		return wc_get_order( $order->get_id() );
	}

	/**
	 * Runs an ability as a user.
	 *
	 * @param string               $name    Ability name without namespace.
	 * @param array<string, mixed> $input   Input.
	 * @param int                  $user_id User.
	 * @return mixed
	 */
	protected function run_ability( string $name, array $input, int $user_id ) {
		wp_set_current_user( $user_id );
		return wp_get_ability( 'store-abilities/' . $name )->execute( $input );
	}
}
