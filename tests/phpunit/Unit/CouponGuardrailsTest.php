<?php
/**
 * Coupon guardrail tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Abilities\CouponCreate;
use StoreAbilities\Settings;
use StoreAbilities\Tests\TestCase;

/**
 * @covers \StoreAbilities\Abilities\CouponCreate::guardrails
 */
class CouponGuardrailsTest extends TestCase {

	/**
	 * Checks for an input against the default limits, keyed by rule.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, bool>
	 */
	private function check( array $input ): array {
		$input += array(
			'discount_type' => 'percent',
			'amount'        => 10,
			'expires'       => wp_date( 'Y-m-d', strtotime( '+10 days' ) ),
			'usage_limit'   => 100,
		);
		$checks = CouponCreate::guardrails( $input, Settings::get( 'coupon' ) );
		return array_column( $checks, 'ok', 'rule' );
	}

	public function test_a_modest_coupon_passes_every_rule(): void {
		$this->assertNotContains( false, $this->check( array() ) );
	}

	public function test_percentage_above_the_limit_fails(): void {
		$this->assertContains( false, $this->check( array( 'amount' => 21 ) ) );
	}

	public function test_fixed_amount_above_the_limit_fails(): void {
		$this->assertContains(
			false,
			$this->check(
				array(
					'discount_type' => 'fixed_cart',
					'amount'        => 51,
				)
			)
		);
	}

	public function test_expiry_in_the_past_or_too_far_fails(): void {
		$this->assertContains( false, $this->check( array( 'expires' => wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ) ) );
		$this->assertContains( false, $this->check( array( 'expires' => wp_date( 'Y-m-d', strtotime( '+61 days' ) ) ) ) );
	}

	public function test_usage_limit_above_the_limit_fails(): void {
		$this->assertContains( false, $this->check( array( 'usage_limit' => 501 ) ) );
	}

	public function test_limits_follow_settings(): void {
		Settings::update( array( 'coupon' => array( 'max_percent' => 50 ) ) );
		$this->assertNotContains( false, $this->check( array( 'amount' => 40 ) ) );
	}
}
