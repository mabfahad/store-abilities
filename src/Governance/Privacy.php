<?php
/**
 * WordPress personal data exporter and eraser for the audit log.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Governance;

use StoreAbilities\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Audit rows are personal data of the user who made the call (user ID and IP hash).
 * Approvals keep who requested and decided them.
 */
final class Privacy {

	private const PAGE_SIZE = 100;

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['store-abilities'] = array(
			'exporter_friendly_name' => __( 'Store Abilities activity log', 'store-abilities' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['store-abilities'] = array(
			'eraser_friendly_name' => __( 'Store Abilities activity log', 'store-abilities' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports audit rows for the user with this email.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		global $wpdb;
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, ability, status, input_json, result_summary, client_info FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", $user->ID, self::PAGE_SIZE, ( max( 1, $page ) - 1 ) * self::PAGE_SIZE ) );
		$data  = array();
		foreach ( (array) $rows as $row ) {
			$data[] = array(
				'group_id'    => 'store-abilities-activity',
				'group_label' => __( 'AI ability calls', 'store-abilities' ),
				'item_id'     => 'store-abilities-call-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Time (UTC)', 'store-abilities' ),
						'value' => $row->created_at,
					),
					array(
						'name'  => __( 'Ability', 'store-abilities' ),
						'value' => $row->ability,
					),
					array(
						'name'  => __( 'Status', 'store-abilities' ),
						'value' => $row->status,
					),
					array(
						'name'  => __( 'Input', 'store-abilities' ),
						'value' => (string) $row->input_json,
					),
					array(
						'name'  => __( 'Result', 'store-abilities' ),
						'value' => (string) $row->result_summary,
					),
					array(
						'name'  => __( 'Client', 'store-abilities' ),
						'value' => $row->client_info,
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( (array) $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Deletes the user's audit rows and unlinks them from approvals.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused; each call deletes a batch).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		global $wpdb;
		unset( $page );
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$audit     = Installer::audit_table();
		$approvals = Installer::approvals_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
		$removed = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$audit} WHERE user_id = %d LIMIT %d", $user->ID, self::PAGE_SIZE * 10 ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$approvals} SET requested_by = 0 WHERE requested_by = %d", $user->ID ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$approvals} SET decided_by = 0 WHERE decided_by = %d", $user->ID ) );
		// phpcs:enable
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE_SIZE * 10,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Store Abilities for WooCommerce', 'store-abilities' ),
			wp_kses_post(
				'<p>' . __( 'When the store owner connects an AI assistant, each request it makes is logged: the time, the user account, what was asked (with personal data masked), the result and a one-way hash of the IP address. Customer emails, phone numbers and addresses are masked before they leave the site. Logs are deleted automatically after a retention period set by the store owner (30 days by default).', 'store-abilities' ) . '</p>'
			)
		);
	}
}
