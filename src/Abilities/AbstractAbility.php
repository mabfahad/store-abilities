<?php
/**
 * Base class for every Store Abilities ability.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Abilities;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the registration boilerplate so each ability only describes itself and runs.
 *
 * Design rules (see docs/abilities.md):
 * - answer-shaped output: every response starts with a one-line `summary` string;
 * - strict schemas: `additionalProperties: false`, integer IDs, enums for fixed values;
 * - lists capped at 100 items;
 * - text written by customers or third parties goes in an `untrusted` field.
 */
abstract class AbstractAbility {

	/** Namespace shared by all our abilities. */
	public const NAMESPACE = 'store-abilities';

	/** Hard cap for any list an ability returns. */
	public const MAX_LIMIT = 100;

	/**
	 * Short name, without namespace, e.g. `stock-low`.
	 */
	abstract public function slug(): string;

	/**
	 * Human-readable label.
	 */
	abstract public function label(): string;

	/**
	 * Description the model reads to choose the tool. Say when NOT to use it.
	 */
	abstract public function description(): string;

	/**
	 * JSON Schema for the input.
	 *
	 * @return array<string, mixed>
	 */
	abstract public function input_schema(): array;

	/**
	 * JSON Schema for the output.
	 *
	 * @return array<string, mixed>
	 */
	abstract public function output_schema(): array;

	/**
	 * Runs the ability.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	abstract public function run( array $input );

	/**
	 * Full ability name, e.g. `store-abilities/stock-low`.
	 */
	public function name(): string {
		return self::NAMESPACE . '/' . $this->slug();
	}

	/**
	 * Ability category slug.
	 */
	public function category(): string {
		return Registry::CATEGORY_INSIGHTS;
	}

	/**
	 * Whether this ability changes data.
	 */
	public function is_write(): bool {
		return false;
	}

	/**
	 * Behaviour annotations. Read abilities are readonly + idempotent.
	 *
	 * @return array<string, bool>
	 */
	public function annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * Capability the current user needs. Governance adds its own checks on top.
	 */
	public function capability(): string {
		return 'view_woocommerce_reports';
	}

	/**
	 * Permission callback.
	 *
	 * @param mixed $input Ability input (unused by default).
	 */
	public function permission( $input = null ): bool {
		unset( $input );
		return current_user_can( $this->capability() );
	}

	/**
	 * Execute callback: normalises input, then calls run().
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( $input = null ) {
		return $this->run( is_array( $input ) ? $input : array() );
	}

	/**
	 * Arguments for wp_register_ability().
	 *
	 * @return array<string, mixed>
	 */
	public function registration_args(): array {
		$input_schema = $this->input_schema();
		// Core only applies a top-level default when the caller sends no input at all.
		// Without it, a call with no arguments fails validation against an object schema.
		if ( 'object' === ( $input_schema['type'] ?? '' ) && ! array_key_exists( 'default', $input_schema ) ) {
			$input_schema['default'] = array();
		}

		return array(
			'label'               => $this->label(),
			'description'         => $this->description(),
			'category'            => $this->category(),
			'input_schema'        => $input_schema,
			'output_schema'       => $this->output_schema(),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( $this, 'permission' ),
			'meta'                => array(
				'public'       => true,
				'show_in_rest' => true,
				'annotations'  => $this->annotations(),
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
			),
		);
	}

	/**
	 * Registers the ability with WordPress.
	 */
	public function register(): void {
		wp_register_ability( $this->name(), $this->registration_args() );
	}

	/**
	 * Wraps an object schema with the shared `summary` field and strictness.
	 *
	 * @param array<string, mixed> $properties Properties besides `summary`.
	 * @param string[]             $required   Required keys besides `summary`.
	 * @return array<string, mixed>
	 */
	protected function result_schema( array $properties, array $required = array() ): array {
		return array(
			'type'       => 'object',
			'properties' => array_merge(
				array(
					'summary' => array(
						'type'        => 'string',
						'description' => 'One-line answer. Read this first.',
					),
				),
				$properties
			),
			'required'   => array_merge( array( 'summary' ), $required ),
		);
	}

	/**
	 * Standard `limit` input property.
	 *
	 * @param int $fallback Default limit.
	 * @return array<string, mixed>
	 */
	protected function limit_property( int $fallback = 25 ): array {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => self::MAX_LIMIT,
			'default'     => $fallback,
			'description' => 'Maximum number of items to return (1-100).',
		);
	}

	/**
	 * Reads an integer limit from input, clamped to 1..MAX_LIMIT.
	 *
	 * @param array<string, mixed> $input   Input.
	 * @param int                  $fallback Default when missing.
	 */
	protected function limit( array $input, int $fallback = 25 ): int {
		$limit = isset( $input['limit'] ) ? (int) $input['limit'] : $fallback;
		return max( 1, min( self::MAX_LIMIT, $limit ) );
	}
}
