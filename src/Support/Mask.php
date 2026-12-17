<?php
/**
 * PII masking primitives.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Masks personal data while keeping enough shape to be recognisable.
 */
final class Mask {

	/** Email pattern used for detection in free text. */
	public const EMAIL_PATTERN = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

	/**
	 * `alice@gmail.com` → `a***@g***.com`.
	 *
	 * @param string $email Email address.
	 */
	public static function email( string $email ): string {
		$at = strrpos( $email, '@' );
		if ( false === $at ) {
			return self::text( $email );
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$dot    = strrpos( $domain, '.' );
		$tld    = false === $dot ? '' : substr( $domain, $dot );
		$host   = false === $dot ? $domain : substr( $domain, 0, $dot );
		return self::first( $local ) . '***@' . self::first( $host ) . '***' . $tld;
	}

	/**
	 * Keeps the last two digits: `+45 12 34 56 78` → `***78`.
	 *
	 * @param string $phone Phone number.
	 */
	public static function phone( string $phone ): string {
		$digits = preg_replace( '/\D/', '', $phone ) ?? '';
		return strlen( $digits ) < 4 ? '***' : '***' . substr( $digits, -2 );
	}

	/**
	 * Generic masking: first character, then stars.
	 *
	 * @param string $value Value.
	 */
	public static function text( string $value ): string {
		return '' === $value ? '' : self::first( $value ) . '***';
	}

	/**
	 * IPv4 → `192.168.x.x`; IPv6 → first two groups.
	 *
	 * @param string $ip IP address.
	 */
	public static function ip( string $ip ): string {
		if ( str_contains( $ip, ':' ) ) {
			$parts = explode( ':', $ip );
			return $parts[0] . ':' . ( $parts[1] ?? '' ) . ':x:x';
		}
		$parts = explode( '.', $ip );
		return count( $parts ) === 4 ? $parts[0] . '.' . $parts[1] . '.x.x' : 'x.x.x.x';
	}

	/**
	 * Masks every email address found in free text.
	 *
	 * @param string $text Text.
	 */
	public static function emails_in( string $text ): string {
		return (string) preg_replace_callback( self::EMAIL_PATTERN, static fn( $m ) => self::email( $m[0] ), $text );
	}

	/**
	 * First character, multibyte-safe.
	 *
	 * @param string $value Value.
	 */
	private static function first( string $value ): string {
		return '' === $value ? '' : mb_substr( $value, 0, 1 );
	}
}
