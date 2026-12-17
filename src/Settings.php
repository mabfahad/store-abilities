<?php
/**
 * Plugin settings.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the single `store_abilities_settings` option (not autoloaded).
 */
final class Settings {

	public const OPTION = 'store_abilities_settings';

	public const REDACTION_LEVELS = array( 'strict', 'partial', 'off' );

	/** Default calls per hour, per user and ability. */
	public const DEFAULT_READ_LIMIT  = 60;
	public const DEFAULT_WRITE_LIMIT = 5;

	/**
	 * Request-level cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'paused'                => false,
			'abilities'             => array(),
			'redaction'             => 'partial',
			'retention_days'        => 30,
			'approval_expiry_hours' => 24,
			'coupon'                => array(
				'max_percent'     => 20,
				'max_fixed'       => 50,
				'max_expiry_days' => 60,
				'max_usage_limit' => 500,
				'code_prefix'     => 'AI-',
			),
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored           = get_option( self::OPTION, array() );
			$stored           = is_array( $stored ) ? $stored : array();
			$defaults         = self::defaults();
			$merged           = array_merge( $defaults, $stored );
			$merged['coupon'] = array_merge( $defaults['coupon'], is_array( $stored['coupon'] ?? null ) ? $stored['coupon'] : array() );
			self::$cache      = $merged;
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		return self::all()[ $key ] ?? $fallback;
	}

	/**
	 * Saves a partial update after sanitizing it.
	 *
	 * @param array<string, mixed> $changes Changes.
	 * @return array<string, mixed> New settings.
	 */
	public static function update( array $changes ): array {
		$settings = self::sanitize( array_replace_recursive( self::all(), $changes ) );
		update_option( self::OPTION, $settings, false );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Clears the request cache (tests, option changes from elsewhere).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Per-ability configuration with defaults derived from the ability's annotations.
	 *
	 * Reads: on, 60 calls/hour, no approval. Writes: on, 5/hour, approval required.
	 * Destructive abilities: off by default.
	 *
	 * @param string               $name        Ability name.
	 * @param array<string, mixed> $annotations Ability annotations.
	 * @return array{enabled: bool, rate_limit: int, approval: bool}
	 */
	public static function ability( string $name, array $annotations = array() ): array {
		$readonly    = ! empty( $annotations['readonly'] );
		$destructive = ! $readonly && ( $annotations['destructive'] ?? true ) !== false;
		$defaults    = array(
			'enabled'    => ! $destructive,
			'rate_limit' => $readonly ? self::DEFAULT_READ_LIMIT : self::DEFAULT_WRITE_LIMIT,
			'approval'   => ! $readonly,
		);
		$stored      = self::get( 'abilities', array() )[ $name ] ?? array();
		$config      = array_merge( $defaults, is_array( $stored ) ? $stored : array() );

		// Writes always need approval: this cannot be switched off from settings.
		if ( ! $readonly ) {
			$config['approval'] = true;
		}
		return array(
			'enabled'    => (bool) $config['enabled'],
			'rate_limit' => max( 0, (int) $config['rate_limit'] ),
			'approval'   => (bool) $config['approval'],
		);
	}

	/**
	 * Sanitizes a full settings array.
	 *
	 * @param array<string, mixed> $s Settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $s ): array {
		$d   = self::defaults();
		$out = array(
			'paused'                => (bool) ( $s['paused'] ?? false ),
			'redaction'             => in_array( $s['redaction'] ?? '', self::REDACTION_LEVELS, true ) ? $s['redaction'] : $d['redaction'],
			'retention_days'        => max( 1, min( 365, (int) ( $s['retention_days'] ?? $d['retention_days'] ) ) ),
			'approval_expiry_hours' => max( 1, min( 168, (int) ( $s['approval_expiry_hours'] ?? $d['approval_expiry_hours'] ) ) ),
			'abilities'             => array(),
			'coupon'                => array(),
		);

		foreach ( (array) ( $s['abilities'] ?? array() ) as $name => $config ) {
			if ( ! is_string( $name ) || ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $name ) || ! is_array( $config ) ) {
				continue;
			}
			$clean = array();
			if ( array_key_exists( 'enabled', $config ) ) {
				$clean['enabled'] = (bool) $config['enabled'];
			}
			if ( array_key_exists( 'rate_limit', $config ) ) {
				$clean['rate_limit'] = max( 0, min( 10000, (int) $config['rate_limit'] ) );
			}
			if ( array_key_exists( 'approval', $config ) ) {
				$clean['approval'] = (bool) $config['approval'];
			}
			$out['abilities'][ $name ] = $clean;
		}

		$c             = (array) ( $s['coupon'] ?? array() );
		$out['coupon'] = array(
			'max_percent'     => max( 1, min( 100, (int) ( $c['max_percent'] ?? $d['coupon']['max_percent'] ) ) ),
			'max_fixed'       => max( 0, (float) ( $c['max_fixed'] ?? $d['coupon']['max_fixed'] ) ),
			'max_expiry_days' => max( 1, min( 365, (int) ( $c['max_expiry_days'] ?? $d['coupon']['max_expiry_days'] ) ) ),
			'max_usage_limit' => max( 1, min( 100000, (int) ( $c['max_usage_limit'] ?? $d['coupon']['max_usage_limit'] ) ) ),
			'code_prefix'     => strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $c['code_prefix'] ?? $d['coupon']['code_prefix'] ) ), 0, 12 ) ),
		);
		return $out;
	}
}
