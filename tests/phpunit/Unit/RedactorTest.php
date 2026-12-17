<?php
/**
 * Redactor tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Governance\Redactor;
use StoreAbilities\Settings;
use StoreAbilities\Tests\TestCase;

/**
 * @covers \StoreAbilities\Governance\Redactor
 */
class RedactorTest extends TestCase {

	/**
	 * A result with personal data in keys and in free text.
	 *
	 * @return array<string, mixed>
	 */
	private function result(): array {
		return array(
			'order'   => array(
				'email'      => 'alice@example.com',
				'phone'      => '+44 7700 900123',
				'first_name' => 'Alice',
				'last_name'  => 'Smith',
				'postcode'   => 'E1 6AN',
				'ip_address' => '203.0.113.9',
			),
			'summary' => 'Customer alice@example.com called from +44 7700 900123.',
			'count'   => 3,
		);
	}

	public function test_partial_masks_contact_details_but_not_names(): void {
		$out = Redactor::apply( 'store-abilities/test', $this->result() );
		$this->assertSame( 'a***@e***.com', $out['order']['email'] );
		$this->assertSame( '***23', $out['order']['phone'] );
		$this->assertSame( '203.0.x.x', $out['order']['ip_address'] );
		$this->assertSame( 'Alice', $out['order']['first_name'] );
		$this->assertSame( 'E1 6AN', $out['order']['postcode'] );
		$this->assertStringNotContainsString( 'alice@example.com', $out['summary'] );
		$this->assertStringNotContainsString( '7700 900123', $out['summary'] );
		$this->assertSame( 3, $out['count'] );
	}

	public function test_strict_also_masks_names_and_postcodes(): void {
		Settings::update( array( 'redaction' => 'strict' ) );
		$out = Redactor::apply( 'store-abilities/test', $this->result() );
		$this->assertSame( 'Alice', $out['order']['first_name'] );
		$this->assertStringNotContainsString( 'Smith', $out['order']['last_name'] );
		$this->assertNotSame( 'E1 6AN', $out['order']['postcode'] );
	}

	public function test_off_returns_result_unchanged(): void {
		Settings::update( array( 'redaction' => 'off' ) );
		$this->assertSame( $this->result(), Redactor::apply( 'store-abilities/test', $this->result() ) );
	}

	public function test_logged_input_is_masked_even_when_off(): void {
		Settings::update( array( 'redaction' => 'off' ) );
		$logged = Redactor::for_log( array( 'email' => 'alice@example.com' ) );
		$this->assertSame( 'a***@e***.com', $logged['email'] );
	}
}
