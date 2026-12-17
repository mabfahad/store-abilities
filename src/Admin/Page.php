<?php
/**
 * WooCommerce > AI Abilities admin page.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Admin;

use StoreAbilities\Governance\ApprovalQueue;
use StoreAbilities\Rest\Controller;
use StoreAbilities\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the menu item and loads the React app.
 */
final class Page {

	public const SLUG = 'store-abilities';

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STORE_ABILITIES_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Adds the submenu under WooCommerce, with a pending-approvals badge.
	 */
	public static function menu(): void {
		$pending = ApprovalQueue::count_pending();
		$title   = __( 'AI Abilities', 'store-abilities' );
		if ( $pending ) {
			$title .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $pending );
		}
		self::$hook = (string) add_submenu_page(
			'woocommerce',
			__( 'AI Abilities', 'store-abilities' ),
			$title,
			'manage_woocommerce',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Page container. The React app renders into it.
	 */
	public static function render(): void {
		echo '<div class="wrap"><div id="store-abilities-root"></div></div>';
	}

	/**
	 * Loads the built app on our page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( $hook !== self::$hook ) {
			return;
		}
		$asset_file = STORE_ABILITIES_DIR . 'build/index.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Store Abilities: the admin app is not built. Run "npm install && npm run build" in the plugin folder.', 'store-abilities' ) . '</p></div>';
				}
			);
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script( 'store-abilities-admin', STORE_ABILITIES_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'store-abilities-admin', 'store-abilities', STORE_ABILITIES_DIR . 'languages' );
		if ( is_readable( STORE_ABILITIES_DIR . 'build/style-index.css' ) ) {
			wp_enqueue_style( 'store-abilities-admin', STORE_ABILITIES_URL . 'build/style-index.css', array( 'wp-components' ), $asset['version'] );
		}
		wp_add_inline_script(
			'store-abilities-admin',
			'window.storeAbilities = ' . wp_json_encode(
				array(
					'namespace'  => Controller::NAMESPACE,
					'currency'   => get_woocommerce_currency(),
					'paused'     => (bool) Settings::get( 'paused' ),
					'pending'    => ApprovalQueue::count_pending(),
					'siteName'   => get_bloginfo( 'name' ),
					'usersUrl'   => admin_url( 'users.php' ),
					'logsUrl'    => admin_url( 'admin.php?page=wc-status&tab=logs' ),
					'abilities'  => self::managed_ability_names(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Names of managed abilities, for filters.
	 *
	 * @return string[]
	 */
	private static function managed_ability_names(): array {
		$names = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( \StoreAbilities\Governance\Gate::manages( $ability->get_name() ) ) {
				$names[] = $ability->get_name();
			}
		}
		sort( $names );
		return $names;
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ), esc_html__( 'Settings', 'store-abilities' ) )
		);
		return $links;
	}
}
