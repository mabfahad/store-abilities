<?php
/**
 * Diagnosis rule contract.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * A rule looks at the evidence for one order and returns a likely cause, or null.
 *
 * Add your own with the `store_abilities_diagnosis_rules` filter.
 */
interface Rule {

	/**
	 * Stable cause ID, e.g. `webhook_blocked`.
	 */
	public function id(): string;

	/**
	 * Evaluates the rule.
	 *
	 * @param Context $context Evidence for the order.
	 * @return Cause|null
	 */
	public function evaluate( Context $context ): ?Cause;
}
