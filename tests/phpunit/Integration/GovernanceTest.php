<?php
/**
 * Governance tests: who may call, kill switch, per-ability switch, rate limits, audit log.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Integration;

use StoreAbilities\Installer;
use StoreAbilities\Settings;
use StoreAbilities\Tests\TestCase;
use WP_Error;

/**
 * @covers \StoreAbilities\Governance\Guard
 * @covers \StoreAbilities\Governance\Gate
 * @covers \StoreAbilities\Governance\AuditLog
 */
class GovernanceTest extends TestCase {

	/**
	 * Audit rows for an ability, newest first.
	 *
	 * @param string $ability Ability name.
	 * @return array<int, object>
	 */
	private function audit( string $ability ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Installer::audit_table() . ' WHERE ability = %s ORDER BY id DESC', $ability ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_agent_can_run_a_read_ability_and_the_call_is_logged(): void {
		$result = $this->run_ability( 'store-health', array(), $this->agent() );
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'checks', $result );

		$rows = $this->audit( 'store-abilities/store-health' );
		$this->assertNotEmpty( $rows );
		$this->assertSame( 'ok', $rows[0]->status );
	}

	public function test_customers_are_refused_and_the_denial_is_logged(): void {
		// Core flags a failed permission check inside execute() as incorrect usage.
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$result = $this->run_ability( 'store-health', array(), $this->customer() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'denied', $this->audit( 'store-abilities/store-health' )[0]->status );
	}

	public function test_kill_switch_stops_every_call(): void {
		Settings::update( array( 'paused' => true ) );
		$result = $this->run_ability( 'store-health', array(), $this->agent() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'store_abilities_paused', $result->get_error_code() );
	}

	public function test_a_switched_off_ability_is_refused(): void {
		Settings::update( array( 'abilities' => array( 'store-abilities/stock-low' => array( 'enabled' => false ) ) ) );
		$result = $this->run_ability( 'stock-low', array(), $this->agent() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'store_abilities_disabled', $result->get_error_code() );
	}

	public function test_rate_limit(): void {
		Settings::update( array( 'abilities' => array( 'store-abilities/store-health' => array( 'rate_limit' => 2 ) ) ) );
		$agent = $this->agent();
		$this->assertIsArray( $this->run_ability( 'store-health', array(), $agent ) );
		$this->assertIsArray( $this->run_ability( 'store-health', array(), $agent ) );
		$third = $this->run_ability( 'store-health', array(), $agent );
		$this->assertInstanceOf( WP_Error::class, $third );
		$this->assertSame( 'store_abilities_rate_limited', $third->get_error_code() );
	}

	public function test_results_are_redacted(): void {
		$order  = $this->order( 'completed' );
		$result = $this->run_ability( 'refund-status', array( 'order_id' => $order->get_id() ), $this->agent() );
		$this->assertStringNotContainsString( 'alice@example.com', (string) wp_json_encode( $result ) );
	}

	public function test_the_agent_user_cannot_log_in_with_a_password(): void {
		$agent = get_userdata( $this->agent() );
		wp_set_password( 'correct horse battery staple', $agent->ID );
		$this->assertInstanceOf( WP_Error::class, wp_authenticate( $agent->user_login, 'correct horse battery staple' ) );
	}
}
