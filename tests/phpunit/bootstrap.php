<?php
/**
 * PHPUnit bootstrap: the WordPress test suite with WooCommerce and Store Abilities loaded.
 *
 * Environment:
 * - WP_TESTS_DIR: the WordPress test library (wp-env sets it; otherwise vendor/wp-phpunit).
 * - WP_TESTS_CONFIG_FILE_PATH: wp-tests-config.php when not using wp-env.
 * - WC_PLUGIN_FILE: path to woocommerce.php (default: next to this plugin).
 *
 * @package StoreAbilities
 */

$root = dirname( __DIR__, 2 );
require_once $root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

$tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : $root . '/vendor/wp-phpunit/wp-phpunit';
if ( ! file_exists( $tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found in {$tests_dir}. Run composer install or set WP_TESTS_DIR.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit( 1 );
}

require_once $tests_dir . '/includes/functions.php';

$wc_file = getenv( 'WC_PLUGIN_FILE' );
if ( ! $wc_file ) {
	// wp-env may mount the downloaded plugin under a folder named after the zip.
	$candidates = array_merge( array( dirname( $root ) . '/woocommerce/woocommerce.php' ), (array) glob( dirname( $root ) . '/*/woocommerce.php' ) );
	$wc_file    = (string) current( array_filter( $candidates, 'is_readable' ) );
}
if ( ! $wc_file ) {
	fwrite( STDERR, 'WooCommerce not found next to the plugin. Set WC_PLUGIN_FILE.' . PHP_EOL ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit( 1 );
}

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $wc_file, $root ): void {
		define( 'WC_TAX_ROUNDING_MODE', 'auto' );
		define( 'WC_USE_TRANSACTIONS', false );
		require_once $wc_file;
		require_once $root . '/store-abilities.php';
	}
);

tests_add_filter(
	'setup_theme',
	static function (): void {
		// Create WooCommerce's tables and roles, then ours.
		WC_Install::install();
		if ( class_exists( 'Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer' ) ) {
			wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		}
		$GLOBALS['wp_roles'] = new WP_Roles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		StoreAbilities\Plugin::activate();
	}
);

require $tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/TestCase.php';
