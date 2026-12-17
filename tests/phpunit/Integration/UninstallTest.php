<?php
/**
 * uninstall.php.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Integration;

use StoreAbilities\Governance\AgentRole;
use StoreAbilities\Governance\RateLimiter;
use StoreAbilities\Settings;
use StoreAbilities\Tests\TestCase;

/**
 * @coversNothing
 */
class UninstallTest extends TestCase {

	/**
	 * Queries run during uninstall.
	 *
	 * @var string[]
	 */
	private array $queries = array();

	public function tear_down(): void {
		// Later tests expect the role in memory; the database is rolled back anyway.
		AgentRole::register();
		parent::tear_down();
	}

	/**
	 * Runs uninstall.php.
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'store-abilities/store-abilities.php' );
		}
		add_filter(
			'query',
			function ( $query ) {
				$this->queries[] = $query;
				return $query;
			}
		);
		include dirname( __DIR__, 3 ) . '/uninstall.php';
	}

	public function test_removes_options_role_transients_and_tables(): void {
		Settings::update( array( 'paused' => true ) );
		RateLimiter::consume( 'store-abilities/store-health', 1, 5 );
		$this->agent();

		$this->uninstall();

		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( 'store_abilities_version' ) );
		$this->assertFalse( get_option( 'store_abilities_db_version' ) );
		$this->assertNull( get_role( AgentRole::ROLE ) );
		$this->assertFalse( get_transient( 'sa_rl_' . md5( 'store-abilities/store-health|1' ) ) );

		$drops = preg_grep( '/^DROP .*TABLE IF EXISTS/', $this->queries );
		$this->assertCount( 2, $drops );
		$this->assertMatchesRegularExpression( '/sa_audit_log/', implode( ' ', $drops ) );
		$this->assertMatchesRegularExpression( '/sa_approvals/', implode( ' ', $drops ) );
	}

	public function test_agent_without_content_is_deleted(): void {
		$agent = $this->agent();
		$this->uninstall();
		$this->assertFalse( get_userdata( $agent ) );
	}

	public function test_agent_who_drafted_a_published_coupon_is_kept_without_role(): void {
		$agent = $this->agent();
		self::factory()->post->create(
			array(
				'post_type'   => 'shop_coupon',
				'post_author' => $agent,
				'post_status' => 'publish',
			)
		);
		$this->uninstall();

		$user = get_userdata( $agent );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array(), $user->roles );
		$this->assertFalse( user_can( $user, 'view_woocommerce_reports' ) );
	}

	public function test_pending_drafts_are_trashed_and_published_coupons_kept(): void {
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'shop_coupon',
				'post_status' => 'draft',
				'meta_input'  => array( '_store_abilities_draft' => '1' ),
			)
		);
		$live  = self::factory()->post->create(
			array(
				'post_type'   => 'shop_coupon',
				'post_status' => 'publish',
			)
		);
		$this->uninstall();

		$this->assertSame( 'trash', get_post_status( $draft ) );
		$this->assertSame( 'publish', get_post_status( $live ) );
	}
}
