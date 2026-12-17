<?php
/**
 * Period tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Support\Period;
use StoreAbilities\Tests\TestCase;
use WP_Error;

/**
 * @covers \StoreAbilities\Support\Period
 */
class PeriodTest extends TestCase {

	public function test_last_7_days_ends_today_and_compares_with_the_7_before(): void {
		$period = Period::from_input( array( 'period' => 'last_7_days' ) );
		$this->assertInstanceOf( Period::class, $period );
		$range = $period->to_array();
		$this->assertSame( wp_date( 'Y-m-d' ), $range['to'] );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( '-6 days' ) ), $range['from'] );

		$previous = $period->previous()->to_array();
		$this->assertSame( wp_date( 'Y-m-d', strtotime( '-7 days' ) ), $previous['to'] );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( '-13 days' ) ), $previous['from'] );
	}

	public function test_custom_range_is_inclusive(): void {
		$range = Period::from_input(
			array(
				'from' => '2025-01-01',
				'to'   => '2025-01-31',
			)
		)->to_array();
		$this->assertSame( '2025-01-01', $range['from'] );
		$this->assertSame( '2025-01-31', $range['to'] );
	}

	public function test_last_month_compares_with_the_calendar_month_before(): void {
		$previous = Period::from_input( array( 'period' => 'last_month' ) )->previous()->to_array();
		$this->assertSame( '01', substr( $previous['from'], -2 ) );
		$this->assertSame( wp_date( 'Y-m-t', strtotime( 'first day of -2 months' ) ), $previous['to'] );
	}

	/**
	 * @dataProvider invalid_ranges
	 *
	 * @param array<string, string> $input Input.
	 */
	public function test_invalid_ranges_are_rejected( array $input ): void {
		$result = Period::from_input( $input );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'store_abilities_invalid_range', $result->get_error_code() );
	}

	/**
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function invalid_ranges(): array {
		return array(
			'to before from' => array(
				array(
					'from' => '2025-02-01',
					'to'   => '2025-01-01',
				),
			),
			'missing to'     => array( array( 'from' => '2025-02-01' ) ),
			'bad format'     => array(
				array(
					'from' => '01/02/2025',
					'to'   => '2025-03-01',
				),
			),
		);
	}
}
