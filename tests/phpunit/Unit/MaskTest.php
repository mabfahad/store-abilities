<?php
/**
 * Mask tests.
 *
 * @package StoreAbilities
 */

namespace StoreAbilities\Tests\Unit;

use StoreAbilities\Support\Mask;
use StoreAbilities\Tests\TestCase;

/**
 * @covers \StoreAbilities\Support\Mask
 */
class MaskTest extends TestCase {

	public function test_email_keeps_first_letters_and_tld(): void {
		$this->assertSame( 'a***@g***.com', Mask::email( 'alice@gmail.com' ) );
	}

	public function test_phone_keeps_last_two_digits(): void {
		$this->assertSame( '***78', Mask::phone( '+45 12 34 56 78' ) );
		$this->assertSame( '***', Mask::phone( '12' ) );
	}

	public function test_ipv4_and_ipv6(): void {
		$this->assertSame( '192.168.x.x', Mask::ip( '192.168.1.20' ) );
		$this->assertSame( '2001:db8:x:x', Mask::ip( '2001:db8::1' ) );
	}

	public function test_emails_inside_text(): void {
		$text = 'Contact bob@example.org or carol@shop.co.uk today.';
		$out  = Mask::emails_in( $text );
		$this->assertStringNotContainsString( 'bob@example.org', $out );
		$this->assertStringNotContainsString( 'carol@shop.co.uk', $out );
		$this->assertStringContainsString( 'Contact b***@', $out );
	}
}
