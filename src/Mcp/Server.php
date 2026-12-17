<?php
/**
 * Optional dedicated MCP server for Store Abilities.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Mcp;

use StoreAbilities\Abilities\Registry;
use StoreAbilities\Governance\Gate;

defined( 'ABSPATH' ) || exit;

/**
 * When the WordPress MCP Adapter is active, registers a `store-abilities` server at
 * `/wp-json/store-abilities/mcp` that lists our abilities directly as MCP tools. Agents then
 * skip the discover / get-info round trips of the adapter's default server.
 *
 * Written against MCP Adapter 0.7.x (`McpAdapter::create_server()`); the transport, error
 * handler and observability classes can be swapped with the filter below if a later adapter
 * version renames them.
 */
final class Server {

	public const ID        = 'store-abilities';
	public const NAMESPACE = 'store-abilities';
	public const ROUTE     = 'mcp';

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_action( 'mcp_adapter_init', array( self::class, 'register' ) );
	}

	/**
	 * Public URL of the dedicated server.
	 */
	public static function url(): string {
		return rest_url( self::NAMESPACE . '/' . self::ROUTE );
	}

	/**
	 * Creates the server on the adapter.
	 *
	 * @param object $adapter \WP\MCP\Core\McpAdapter instance.
	 */
	public static function register( $adapter ): void {
		/**
		 * Filters whether to register the dedicated Store Abilities MCP server.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'store_abilities_mcp_server_enabled', true ) || ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) ) {
			return;
		}

		/**
		 * Filters the MCP Adapter classes used by the dedicated server.
		 *
		 * @param array{transports: string[], error_handler: string, observability: string} $classes Class names.
		 */
		$classes    = (array) apply_filters(
			'store_abilities_mcp_server_classes',
			array(
				'transports'    => array( 'WP\\MCP\\Transport\\HttpTransport' ),
				'error_handler' => 'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler',
				'observability' => 'WP\\MCP\\Infrastructure\\Observability\\NullMcpObservabilityHandler',
			)
		);
		$transports = array_values( array_filter( (array) $classes['transports'], 'class_exists' ) );
		if ( ! $transports ) {
			return;
		}

		$result = $adapter->create_server(
			self::ID,
			self::NAMESPACE,
			self::ROUTE,
			__( 'Store Abilities', 'store-abilities' ),
			__( 'WooCommerce store diagnostics, reports and guarded actions. Every call is permission-checked, rate-limited, logged and redacted; writes wait for the store owner\'s approval.', 'store-abilities' ),
			STORE_ABILITIES_VERSION,
			$transports,
			class_exists( (string) $classes['error_handler'] ) ? (string) $classes['error_handler'] : null,
			class_exists( (string) $classes['observability'] ) ? (string) $classes['observability'] : null,
			self::tools(),
			array(),
			array(),
			array( self::class, 'transport_permission' )
		);

		if ( is_wp_error( $result ) && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'Could not create the Store Abilities MCP server: ' . $result->get_error_message(), array( 'source' => 'store-abilities' ) );
		}
	}

	/**
	 * Ability names exposed as tools.
	 *
	 * @return string[]
	 */
	public static function tools(): array {
		/**
		 * Filters the abilities listed as tools on the dedicated MCP server.
		 *
		 * @param string[] $names Ability names.
		 */
		return array_values( (array) apply_filters( 'store_abilities_mcp_server_tools', array_keys( Registry::abilities() ) ) );
	}

	/**
	 * Only users who may use store abilities can open the transport.
	 */
	public static function transport_permission(): bool {
		return is_user_logged_in() && Gate::user_may_use();
	}
}
