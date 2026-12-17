<?php
/**
 * Failure classifier tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Diagnostics\FailureClassifier;
use StoreAbilities\Tests\TestCase;

/**
 * @covers \StoreAbilities\Diagnostics\FailureClassifier
 */
class FailureClassifierTest extends TestCase {

	/**
	 * @dataProvider notes
	 *
	 * @param string      $text     Note text.
	 * @param string|null $expected Reason.
	 */
	public function test_reason_from_text( string $text, ?string $expected ): void {
		$this->assertSame( $expected, FailureClassifier::reason_from_text( $text ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public function notes(): array {
		return array(
			'declined'           => array( 'Stripe charge failed: Your card was declined. (card_declined)', 'card_declined' ),
			'insufficient funds' => array( 'Payment failed: insufficient funds.', 'insufficient_funds' ),
			'expired'            => array( 'The card has expired (expired_card).', 'expired_card' ),
			'3ds'                => array( 'Authentication required: 3D Secure was not completed.', 'authentication_required' ),
			'status change only' => array( 'Order status changed from Pending payment to Failed.', null ),
		);
	}
}
