<?php
/**
 * Main plugin class.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's components into WordPress.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Returns the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks. Safe to call more than once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ), 5 );
	}

	/**
	 * Runs once all plugins are loaded: checks requirements, then starts components.
	 */
	public function on_plugins_loaded(): void {
		$missing = self::missing_requirements();
		if ( $missing ) {
			add_action(
				'admin_notices',
				static function () use ( $missing ): void {
					printf(
						'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
						esc_html__( 'Store Abilities for WooCommerce is inactive.', 'store-abilities' ),
						esc_html( implode( ' ', $missing ) )
					);
				}
			);
			return;
		}

		Installer::maybe_upgrade();
		Governance\Guard::init();
		Governance\AgentRole::init();
		Governance\Maintenance::init();
		Governance\Privacy::init();
		Governance\ApprovalQueue::init();
		Abilities\Registry::init();
		Abilities\CouponCreate::init();
		Rest\Controller::init();
		Mcp\Server::init();
		Cli\SeedCommand::register();
		if ( is_admin() ) {
			Admin\Page::init();
		}
		Diagnostics\MailFailureRecorder::init();

		/**
		 * Fires when Store Abilities has loaded and its requirements are met.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'store_abilities_loaded', $this );
	}

	/**
	 * Lists unmet requirements as human-readable messages.
	 *
	 * @return string[]
	 */
	public static function missing_requirements(): array {
		$missing = array();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$missing[] = __( 'It needs the WordPress Abilities API (WordPress 6.9 or later).', 'store-abilities' );
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			$missing[] = __( 'It needs WooCommerce to be active.', 'store-abilities' );
		}
		return $missing;
	}

	/**
	 * Loads translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'store-abilities', false, dirname( plugin_basename( STORE_ABILITIES_FILE ) ) . '/languages' );
	}

	/**
	 * Activation hook.
	 */
	public static function activate(): void {
		Installer::install();
		Governance\AgentRole::register();
		update_option( 'store_abilities_version', STORE_ABILITIES_VERSION, false );
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate(): void {
		Governance\Maintenance::unschedule();
		Governance\ApprovalQueue::unschedule();
	}
}
