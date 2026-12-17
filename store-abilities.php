<?php
/**
 * Plugin Name:          Store Abilities for WooCommerce
 * Plugin URI:           https://github.com/mabfahad/store-abilities
 * Description:          Store diagnostics, insights and AI-agent guardrails for WooCommerce, exposed through the WordPress Abilities API and MCP.
 * Version:              0.1.0
 * Requires at least:    6.9
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               Md Abdullah Al Fahad
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          store-abilities
 * Domain Path:          /languages
 * WC requires at least: 9.0
 * WC tested up to:      10.9
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'STORE_ABILITIES_VERSION', '0.1.0' );
define( 'STORE_ABILITIES_FILE', __FILE__ );
define( 'STORE_ABILITIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'STORE_ABILITIES_URL', plugin_dir_url( __FILE__ ) );

// Composer autoloader when available, otherwise a minimal PSR-4 fallback so a
// plain checkout still runs without `composer install`.
if ( is_readable( STORE_ABILITIES_DIR . 'vendor/autoload.php' ) ) {
	require_once STORE_ABILITIES_DIR . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = 'StoreAbilities\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$file = STORE_ABILITIES_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

// Declare HPOS (custom order tables) compatibility.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \StoreAbilities\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \StoreAbilities\Plugin::class, 'deactivate' ) );

\StoreAbilities\Plugin::instance()->boot();
