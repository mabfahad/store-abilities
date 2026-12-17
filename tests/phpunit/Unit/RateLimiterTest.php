<?php
/**
 * Rate limiter tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Governance\RateLimiter;
use StoreAbilities\Tests\TestCase;

/**
 * @covers \StoreAbilities\Governance\RateLimiter
 */
class RateLimiterTest extends TestCase {

	public function test_allows_up_to_the_limit_then_refuses(): void {
		$this->assertTrue( RateLimiter::consume( 'store-abilities/x', 7, 3 ) );
		$this->assertTrue( RateLimiter::consume( 'store-abilities/x', 7, 3 ) );
		$this->assertTrue( RateLimiter::consume( 'store-abilities/x', 7, 3 ) );
		$this->assertFalse( RateLimiter::consume( 'store-abilities/x', 7, 3 ) );
		$this->assertIsInt( RateLimiter::peek( 'store-abilities/x', 7, 3 ) );
	}

	public function test_limits_are_per_user_and_ability(): void {
		RateLimiter::consume( 'store-abilities/x', 7, 1 );
		$this->assertTrue( RateLimiter::consume( 'store-abilities/x', 8, 1 ) );
		$this->assertTrue( RateLimiter::consume( 'store-abilities/y', 7, 1 ) );
	}

	public function test_zero_means_unlimited(): void {
		for ( $i = 0; $i < 50; $i++ ) {
			$this->assertTrue( RateLimiter::consume( 'store-abilities/x', 9, 0 ) );
		}
	}

	public function test_reset(): void {
		RateLimiter::consume( 'store-abilities/x', 7, 1 );
		RateLimiter::reset( 'store-abilities/x', 7 );
		$this->assertTrue( RateLimiter::peek( 'store-abilities/x', 7, 1 ) );
	}
}
