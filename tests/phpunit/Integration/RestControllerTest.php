<?php
/**
 * Admin REST API.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Integration;

use StoreAbilities\Settings;
use StoreAbilities\Tests\TestCase;
use WP_REST_Request;

/**
 * @covers \StoreAbilities\Rest\Controller
 */
class RestControllerTest extends TestCase {

	/**
	 * Dispatches a request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route under store-abilities/v1.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function call( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, '/store-abilities/v1' . $route );
		if ( $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @dataProvider routes
	 *
	 * @param string $route Route.
	 */
	public function test_manager_can_read( string $route ): void {
		wp_set_current_user( $this->manager() );
		$this->assertSame( 200, $this->call( 'GET', $route )->get_status() );
	}

	/**
	 * @dataProvider routes
	 *
	 * @param string $route Route.
	 */
	public function test_agent_and_customer_are_refused( string $route ): void {
		foreach ( array( $this->agent(), $this->customer() ) as $user ) {
			wp_set_current_user( $user );
			$this->assertSame( 403, $this->call( 'GET', $route )->get_status() );
		}
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function routes(): array {
		return array_combine(
			array( 'overview', 'abilities', 'activity', 'approvals', 'settings' ),
			array( array( '/overview' ), array( '/abilities' ), array( '/activity' ), array( '/approvals' ), array( '/settings' ) )
		);
	}

	public function test_pause_and_resume(): void {
		wp_set_current_user( $this->manager() );
		$this->call( 'POST', '/pause', array( 'paused' => true ) );
		Settings::flush();
		$this->assertTrue( Settings::get( 'paused' ) );
		$this->call( 'POST', '/pause', array( 'paused' => false ) );
		Settings::flush();
		$this->assertFalse( Settings::get( 'paused' ) );
	}

	public function test_settings_are_sanitized(): void {
		wp_set_current_user( $this->manager() );
		$response = $this->call(
			'POST',
			'/settings',
			array(
				'redaction'      => 'nonsense',
				'retention_days' => 9999,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'partial', $data['redaction'] );
		$this->assertSame( 365, $data['retention_days'] );
	}
}
