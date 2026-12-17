<?php
/**
 * Internal WooCommerce classes the plugin uses behind class_exists() guards. They are not part
 * of php-stubs/woocommerce-stubs; signatures match WooCommerce 9.x and 10.x.
 *
 * @package StoreAbilities
 */

namespace Automattic\WooCommerce\Internal\DataStores\Orders {
	/** Stub. */
	class DataSynchronizer {
		/** Stub. */
		public function data_sync_is_enabled(): bool {
			return false;
		}
		/**
		 * Stub.
		 *
		 * @param bool $use_cache Use cache.
		 */
		public function get_current_orders_pending_sync_count( $use_cache = false ): int {
			return 0;
		}
	}
}

namespace Automattic\WooCommerce\Internal\Features {
	/** Stub. */
	class FeaturesController {
		/**
		 * Stub.
		 *
		 * @param string $feature_id      Feature.
		 * @param bool   $active_only     Active plugins only.
		 * @param bool   $resolve_uncertain Resolve uncertain.
		 * @return array{compatible: string[], incompatible: string[], uncertain: string[]}
		 */
		public function get_compatible_plugins_for_feature( string $feature_id, bool $active_only = false, bool $resolve_uncertain = false ): array {
			return array( 'compatible' => array(), 'incompatible' => array(), 'uncertain' => array() );
		}
	}
}
