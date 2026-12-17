<?php
/**
 * The least-privilege AI Agent role and user.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * The agent connects as its own user with only three capabilities, never as an admin,
 * and can only sign in with an application password.
 */
final class AgentRole {

	public const ROLE      = 'sa_ai_agent';
	public const USER_META = '_store_abilities_agent';

	/**
	 * Capabilities granted to the role.
	 *
	 * @return array<string, bool>
	 */
	public static function capabilities(): array {
		return array(
			'read'                     => true,
			'view_woocommerce_reports' => true,
			Gate::CAPABILITY           => true,
		);
	}

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_filter( 'wp_authenticate_user', array( self::class, 'block_password_login' ), 20 );
		add_action( 'admin_init', array( self::class, 'keep_out_of_admin' ) );
	}

	/**
	 * Adds or refreshes the role.
	 */
	public static function register(): void {
		remove_role( self::ROLE );
		add_role( self::ROLE, __( 'AI Agent', 'store-abilities' ), self::capabilities() );
	}

	/**
	 * Removes the role.
	 */
	public static function unregister(): void {
		remove_role( self::ROLE );
	}

	/**
	 * Creates the agent user if needed and returns it.
	 *
	 * @param string $login Login name.
	 * @return WP_User|WP_Error
	 */
	public static function ensure_user( string $login = 'ai-agent' ) {
		if ( ! get_role( self::ROLE ) ) {
			self::register();
		}
		$existing = self::agent_user();
		if ( $existing ) {
			return $existing;
		}

		$login = sanitize_user( $login, true );
		if ( username_exists( $login ) ) {
			$login .= '-' . strtolower( wp_generate_password( 4, false ) );
		}
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 64, true, true ),
				'user_email'   => $login . '@agent.invalid',
				'display_name' => __( 'AI Agent', 'store-abilities' ),
				'role'         => self::ROLE,
				'description'  => sprintf( 'Created by Store Abilities for AI clients connecting to %s. It can only sign in with an application password.', $host ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		update_user_meta( $user_id, self::USER_META, 1 );
		return new WP_User( $user_id );
	}

	/**
	 * The agent user created by this plugin, if any.
	 */
	public static function agent_user(): ?WP_User {
		$users = get_users(
			array(
				'meta_key'   => self::USER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
			)
		);
		return $users ? $users[0] : null;
	}

	/**
	 * Whether a user is an agent.
	 *
	 * @param WP_User|int $user User.
	 */
	public static function is_agent( $user ): bool {
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		return $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true );
	}

	/**
	 * Agents cannot sign in with a username and password, only with an application password.
	 *
	 * @param WP_User|WP_Error $user User being authenticated by the login form.
	 * @return WP_User|WP_Error
	 */
	public static function block_password_login( $user ) {
		if ( $user instanceof WP_User && self::is_agent( $user ) ) {
			return new WP_Error( 'store_abilities_agent_login', __( 'The AI Agent account can only connect with an application password.', 'store-abilities' ) );
		}
		return $user;
	}

	/**
	 * Agents never get wp-admin screens.
	 */
	public static function keep_out_of_admin(): void {
		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		if ( self::is_agent( wp_get_current_user() ) ) {
			wp_die( esc_html__( 'The AI Agent account cannot use the dashboard.', 'store-abilities' ), 403 );
		}
	}
}
