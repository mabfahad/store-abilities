<?php
/**
 * Creates and upgrades the plugin's database tables.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities;

defined( 'ABSPATH' ) || exit;

/**
 * Schema for `{prefix}sa_audit_log` and `{prefix}sa_approvals`.
 */
final class Installer {

	/** Bump when the schema changes. */
	public const DB_VERSION = '1';

	public const DB_VERSION_OPTION = 'store_abilities_db_version';

	/**
	 * Audit log table name.
	 */
	public static function audit_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sa_audit_log';
	}

	/**
	 * Approvals table name.
	 */
	public static function approvals_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sa_approvals';
	}

	/**
	 * Installs or upgrades when the stored schema version is behind.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
		// The role is stored in the database; restore it if something removed it.
		if ( ! get_role( Governance\AgentRole::ROLE ) ) {
			Governance\AgentRole::register();
		}
	}

	/**
	 * Creates the tables with dbDelta (safe to run repeatedly).
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$audit   = self::audit_table();
		$approve = self::approvals_table();

		dbDelta(
			"CREATE TABLE {$audit} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ability varchar(191) NOT NULL,
				source varchar(10) NOT NULL DEFAULT 'ours',
				status varchar(10) NOT NULL,
				input_json longtext NULL,
				result_summary text NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				client_info varchar(191) NOT NULL DEFAULT '',
				ip_hash char(64) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY ability_created (ability, created_at),
				KEY user_id (user_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$approve} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				ability varchar(191) NOT NULL,
				requested_by bigint(20) unsigned NOT NULL DEFAULT 0,
				payload_json longtext NULL,
				preview_json longtext NULL,
				object_type varchar(50) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(10) NOT NULL DEFAULT 'pending',
				decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
				decided_at datetime NULL,
				note text NULL,
				PRIMARY KEY  (id),
				KEY status_expires (status, expires_at),
				KEY created_at (created_at)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}
}
