<?php
/**
 * Date range helper.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Support;

use DateTimeImmutable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves named periods and explicit dates into ranges in the site's time zone.
 * Ranges are half-open: from <= t < to.
 */
final class Period {

	public const NAMES = array(
		'today',
		'yesterday',
		'last_7_days',
		'last_30_days',
		'this_week',
		'last_week',
		'this_month',
		'last_month',
		'this_year',
		'last_year',
	);

	/** Pattern for YYYY-MM-DD input. */
	public const DATE_PATTERN = '^\d{4}-\d{2}-\d{2}$';

	/**
	 * Start of range.
	 *
	 * @var DateTimeImmutable
	 */
	public DateTimeImmutable $from;

	/**
	 * End of range (exclusive).
	 *
	 * @var DateTimeImmutable
	 */
	public DateTimeImmutable $to;

	/**
	 * Label such as "last_week" or "custom".
	 *
	 * @var string
	 */
	public string $label;

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $from  Start.
	 * @param DateTimeImmutable $to    End (exclusive).
	 * @param string            $label Label.
	 */
	public function __construct( DateTimeImmutable $from, DateTimeImmutable $to, string $label ) {
		$this->from  = $from;
		$this->to    = $to;
		$this->label = $label;
	}

	/**
	 * Builds a period from ability input (`period`, or `from`/`to`).
	 *
	 * @param array<string, mixed> $input          Input.
	 * @param string               $default_period Period used when nothing is given.
	 * @return Period|WP_Error
	 */
	public static function from_input( array $input, string $default_period = 'last_7_days' ) {
		$tz = wp_timezone();

		if ( ! empty( $input['from'] ) || ! empty( $input['to'] ) ) {
			if ( empty( $input['from'] ) || empty( $input['to'] ) ) {
				return new WP_Error( 'store_abilities_invalid_range', 'Provide both "from" and "to" (YYYY-MM-DD), or use "period".' );
			}
			$from = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $input['from'], $tz );
			$to   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $input['to'], $tz );
			if ( ! $from || ! $to ) {
				return new WP_Error( 'store_abilities_invalid_range', 'Dates must use the YYYY-MM-DD format.' );
			}
			$to = $to->modify( '+1 day' ); // "to" is inclusive for the caller.
			if ( $to <= $from ) {
				return new WP_Error( 'store_abilities_invalid_range', '"to" must be on or after "from".' );
			}
			if ( $from->diff( $to )->days > 731 ) {
				return new WP_Error( 'store_abilities_invalid_range', 'The range can be at most two years.' );
			}
			return new self( $from, $to, 'custom' );
		}

		$name  = in_array( $input['period'] ?? '', self::NAMES, true ) ? (string) $input['period'] : $default_period;
		$today = new DateTimeImmutable( 'today', $tz );
		$week  = (int) get_option( 'start_of_week', 1 );
		$dow   = (int) $today->format( 'w' );
		$sow   = $today->modify( '-' . ( ( $dow - $week + 7 ) % 7 ) . ' days' );

		switch ( $name ) {
			case 'today':
				return new self( $today, $today->modify( '+1 day' ), $name );
			case 'yesterday':
				return new self( $today->modify( '-1 day' ), $today, $name );
			case 'last_30_days':
				return new self( $today->modify( '-29 days' ), $today->modify( '+1 day' ), $name );
			case 'this_week':
				return new self( $sow, $today->modify( '+1 day' ), $name );
			case 'last_week':
				return new self( $sow->modify( '-7 days' ), $sow, $name );
			case 'this_month':
				return new self( $today->modify( 'first day of this month' ), $today->modify( '+1 day' ), $name );
			case 'last_month':
				return new self( $today->modify( 'first day of last month' ), $today->modify( 'first day of this month' ), $name );
			case 'this_year':
				return new self( $today->setDate( (int) $today->format( 'Y' ), 1, 1 ), $today->modify( '+1 day' ), $name );
			case 'last_year':
				$y = (int) $today->format( 'Y' );
				return new self( $today->setDate( $y - 1, 1, 1 ), $today->setDate( $y, 1, 1 ), $name );
			case 'last_7_days':
			default:
				return new self( $today->modify( '-6 days' ), $today->modify( '+1 day' ), 'last_7_days' );
		}
	}

	/**
	 * The period of equal length right before this one.
	 */
	public function previous(): Period {
		$seconds = $this->to->getTimestamp() - $this->from->getTimestamp();
		// Whole calendar months compare with the whole month before, whatever its length.
		if ( 'last_month' === $this->label ) {
			return new self( $this->from->modify( 'first day of last month' ), $this->from, 'previous' );
		}
		return new self( $this->from->modify( "-{$seconds} seconds" ), $this->from, 'previous' );
	}

	/**
	 * Start as MySQL datetime (site time).
	 */
	public function from_sql(): string {
		return $this->from->format( 'Y-m-d H:i:s' );
	}

	/**
	 * End as MySQL datetime (site time, exclusive).
	 */
	public function to_sql(): string {
		return $this->to->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Range for output: inclusive dates.
	 *
	 * @return array{from: string, to: string, label: string}
	 */
	public function to_array(): array {
		return array(
			'from'  => $this->from->format( 'Y-m-d' ),
			'to'    => $this->to->modify( '-1 second' )->format( 'Y-m-d' ),
			'label' => $this->label,
		);
	}

	/**
	 * Schema for the range output object.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'from'  => array( 'type' => 'string' ),
				'to'    => array( 'type' => 'string' ),
				'label' => array( 'type' => 'string' ),
			),
		);
	}
}
