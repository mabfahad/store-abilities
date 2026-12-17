<?php
/**
 * coupon-create and the approval queue.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Integration;

use StoreAbilities\Governance\ApprovalQueue;
use StoreAbilities\Tests\TestCase;
use WC_Coupon;
use WP_Error;

/**
 * @covers \StoreAbilities\Abilities\CouponCreate
 * @covers \StoreAbilities\Governance\ApprovalQueue
 */
class CouponApprovalTest extends TestCase {

	/**
	 * Asks for a coupon as the agent.
	 *
	 * @param array<string, mixed> $input Overrides.
	 * @return mixed
	 */
	private function request( array $input = array() ) {
		return $this->run_ability(
			'coupon-create',
			$input + array(
				'discount_type' => 'percent',
				'amount'        => 15,
				'expires'       => wp_date( 'Y-m-d', strtotime( '+14 days' ) ),
				'usage_limit'   => 100,
				'reason'        => 'Win-back offer for lapsed customers.',
			),
			$this->agent()
		);
	}

	public function test_creates_an_unusable_draft_waiting_for_approval(): void {
		$result = $this->request();
		$this->assertSame( 'pending_approval', $result['status'] );
		$this->assertStringStartsWith( 'AI-', $result['code'] );
		$this->assertSame( 'draft', get_post_status( $result['coupon_id'] ) );

		$coupon = new WC_Coupon( $result['code'] );
		$this->assertFalse( $coupon->is_valid(), 'A draft coupon must not be usable at checkout.' );
		$this->assertSame( 1, ApprovalQueue::count_pending() );
	}

	public function test_guardrails_refuse_before_anything_is_created(): void {
		$result = $this->request( array( 'amount' => 90 ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'store_abilities_guardrail', $result->get_error_code() );
		$this->assertSame( 0, ApprovalQueue::count_pending() );
	}

	public function test_approval_publishes_the_coupon(): void {
		$result = $this->request();
		wp_set_current_user( $this->manager() );
		$approved = ApprovalQueue::approve( (int) $result['approval_id'] );
		$this->assertIsArray( $approved );
		$this->assertSame( 'publish', get_post_status( $result['coupon_id'] ) );
		$this->assertSame( 'approved', ApprovalQueue::get( (int) $result['approval_id'] )['status'] );

		$again = ApprovalQueue::approve( (int) $result['approval_id'] );
		$this->assertInstanceOf( WP_Error::class, $again, 'A request can only be decided once.' );
	}

	public function test_rejection_trashes_the_draft(): void {
		$result = $this->request();
		wp_set_current_user( $this->manager() );
		ApprovalQueue::reject( (int) $result['approval_id'], 'No thanks' );
		$this->assertSame( 'trash', get_post_status( $result['coupon_id'] ) );
		$this->assertSame( 'rejected', ApprovalQueue::get( (int) $result['approval_id'] )['status'] );
	}

	public function test_expired_requests_are_closed(): void {
		global $wpdb;
		$result = $this->request();
		$wpdb->update( \StoreAbilities\Installer::approvals_table(), array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $result['approval_id'] ) );
		$this->assertSame( 1, ApprovalQueue::expire_due() );
		$this->assertSame( 'expired', ApprovalQueue::get( (int) $result['approval_id'] )['status'] );
		$this->assertSame( 'trash', get_post_status( $result['coupon_id'] ) );
	}
}
