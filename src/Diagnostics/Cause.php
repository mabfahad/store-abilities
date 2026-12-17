<?php
/**
 * A likely cause found by a rule.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Value object returned by rules.
 */
final class Cause {

	public const HIGH   = 'high';
	public const MEDIUM = 'medium';
	public const LOW    = 'low';

	/**
	 * Constructor.
	 *
	 * @param string   $id          Cause ID.
	 * @param string   $confidence  high|medium|low.
	 * @param string   $explanation Plain-language explanation for the store owner.
	 * @param string[] $evidence    Evidence refs or short facts.
	 * @param string[] $actions     Suggested next steps.
	 */
	public function __construct(
		public string $id,
		public string $confidence,
		public string $explanation,
		public array $evidence = array(),
		public array $actions = array()
	) {}

	/**
	 * Numeric weight for sorting.
	 */
	public function weight(): int {
		return array(
			self::HIGH   => 3,
			self::MEDIUM => 2,
			self::LOW    => 1,
		)[ $this->confidence ] ?? 0;
	}

	/**
	 * Output shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'confidence'  => $this->confidence,
			'explanation' => $this->explanation,
			'evidence'    => array_values( array_unique( array_map( 'strval', $this->evidence ) ) ),
		);
	}
}
