<?php
/**
 * Masks personal data in ability output and logged input.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Settings;
use StoreAbilities\Support\Mask;
use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Walks a result and masks PII by key and by pattern.
 *
 * Only string values change, and they stay strings, so the result still matches the
 * ability's output schema. Levels:
 *
 * - `partial` (default): emails, phone numbers, street addresses and IP addresses are masked,
 *   by key and, for emails and "+" phone numbers, inside free text.
 * - `strict`: also customer names (first name and initial) and postcodes.
 * - `off`: nothing is masked (output only; logged input is always masked at least `partial`).
 */
final class Redactor {

	private const EMAIL_KEYS    = '/e-?mail/i';
	private const PHONE_KEYS    = '/phone|mobile|^tel$/i';
	private const ADDRESS_KEYS  = '/^(address(_\d)?|address_line_?\d?|street(_address)?|line\d)$/i';
	private const IP_KEYS       = '/(^ip$|ip_address|customer_ip|remote_addr)/i';
	private const NAME_KEYS     = '/^(first_name|last_name|customer_name|full_name|billing_name|shipping_name|display_name)$/i';
	private const POSTCODE_KEYS = '/postcode|zip/i';
	private const FREE_PHONE    = '/\+\d[\d\s().\-]{7,}\d/';

	/**
	 * Redacts an ability result at the configured level.
	 *
	 * @param string $ability Ability name (for the filter).
	 * @param mixed  $result  Result.
	 * @return mixed
	 */
	public static function apply( string $ability, $result ) {
		$level = (string) Settings::get( 'redaction', 'partial' );
		$out   = 'off' === $level ? $result : self::walk( $result, $level, '' );

		/**
		 * Filters a redacted ability result.
		 *
		 * @param mixed  $out     Redacted result.
		 * @param mixed  $result  Original result.
		 * @param string $ability Ability name.
		 * @param string $level   Redaction level.
		 */
		return apply_filters( 'store_abilities_redacted_result', $out, $result, $ability, $level );
	}

	/**
	 * Redacts input for the audit log: never below `partial`.
	 *
	 * @param mixed $input Input.
	 * @return mixed
	 */
	public static function for_log( $input ) {
		$level = 'strict' === Settings::get( 'redaction' ) ? 'strict' : 'partial';
		return self::walk( $input, $level, '' );
	}

	/**
	 * Recursive walk.
	 *
	 * @param mixed  $value Value.
	 * @param string $level Level.
	 * @param string $key   Key of this value in its parent.
	 * @return mixed
	 */
	public static function walk( $value, string $level, string $key ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ $k ] = self::walk( $v, $level, (string) $k );
			}
			return $out;
		}
		if ( $value instanceof stdClass ) {
			$out = new stdClass();
			foreach ( get_object_vars( $value ) as $k => $v ) {
				$out->{$k} = self::walk( $v, $level, (string) $k );
			}
			return $out;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		return self::mask_string( $value, $level, $key );
	}

	/**
	 * Masks one string by its key, then by pattern.
	 *
	 * @param string $value Value.
	 * @param string $level Level.
	 * @param string $key   Key.
	 */
	private static function mask_string( string $value, string $level, string $key ): string {
		$strict = 'strict' === $level;

		if ( $key && preg_match( self::EMAIL_KEYS, $key ) ) {
			return Mask::email( $value );
		}
		if ( $key && preg_match( self::PHONE_KEYS, $key ) ) {
			return Mask::phone( $value );
		}
		if ( $key && preg_match( self::ADDRESS_KEYS, $key ) ) {
			return Mask::text( $value );
		}
		if ( $key && preg_match( self::IP_KEYS, $key ) && filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return Mask::ip( $value );
		}
		if ( $strict && $key && preg_match( self::NAME_KEYS, $key ) ) {
			return self::short_name( $value, $key );
		}
		if ( $strict && $key && preg_match( self::POSTCODE_KEYS, $key ) ) {
			return Mask::text( $value );
		}

		// Free text (customer notes, log lines): emails and international phone numbers anywhere.
		// The phone pattern needs a leading "+" so dates, IDs and amounts are left alone.
		$value = Mask::emails_in( $value );
		return (string) preg_replace_callback( self::FREE_PHONE, static fn( $m ) => Mask::phone( $m[0] ), $value );
	}

	/**
	 * "Alice Smith" → "Alice S."; a last name alone → its initial.
	 *
	 * @param string $value Name.
	 * @param string $key   Key.
	 */
	private static function short_name( string $value, string $key ): string {
		$value = trim( $value );
		if ( 'last_name' === strtolower( $key ) ) {
			return mb_substr( $value, 0, 1 ) . '.';
		}
		$parts = preg_split( '/\s+/', $value ) ?: array( $value );
		if ( count( $parts ) < 2 ) {
			return $parts[0];
		}
		return $parts[0] . ' ' . mb_substr( (string) end( $parts ), 0, 1 ) . '.';
	}
}
