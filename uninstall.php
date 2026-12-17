<?php
/**
 * Uninstall: removes what the plugin created when it is deleted from the Plugins screen.
 *
 * Removed: the audit log and approval tables, settings and version options, cached results and
 * rate-limit counters, scheduled jobs, the AI Agent role, and AI-drafted coupons still waiting
 * for approval (moved to the trash). The agent user's application passwords are revoked and
 * the user loses its role; the user itself is deleted only when it owns no content, so coupons
 * it drafted and the owner published stay in the store.
 *
 * Kept: published coupons, orders, and WooCommerce log files (the `store-abilities-mail`
 * source expires with WooCommerce's own log retention).
 *
 * @package StoreAbilities
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Scheduled jobs.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'store_abilities_daily_maintenance', array(), 'store-abilities' );
	as_unschedule_all_actions( 'store_abilities_expire_approvals', array(), 'store-abilities' );
}

// AI-drafted coupons that were never approved.
$store_abilities_drafts = get_posts(
	array(
		'post_type'   => 'shop_coupon',
		'post_status' => 'draft',
		'meta_key'    => '_store_abilities_draft', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'fields'      => 'ids',
		'numberposts' => -1,
	)
);
foreach ( $store_abilities_drafts as $store_abilities_id ) {
	wp_trash_post( $store_abilities_id );
}

// The agent user: revoke its passwords and role; delete it only if it owns nothing.
require_once ABSPATH . 'wp-admin/includes/user.php';
$store_abilities_agents = get_users(
	array(
		'meta_key' => '_store_abilities_agent', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'fields'   => 'ID',
	)
);
foreach ( $store_abilities_agents as $store_abilities_id ) {
	$store_abilities_id = (int) $store_abilities_id;
	if ( class_exists( 'WP_Application_Passwords' ) ) {
		WP_Application_Passwords::delete_all_application_passwords( $store_abilities_id );
	}
	$store_abilities_owns = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_status <> 'trash'", $store_abilities_id ) );
	if ( 0 === $store_abilities_owns ) {
		wp_delete_user( $store_abilities_id );
	} else {
		$store_abilities_user = get_userdata( $store_abilities_id );
		if ( $store_abilities_user ) {
			$store_abilities_user->set_role( '' );
		}
		delete_user_meta( $store_abilities_id, '_store_abilities_agent' );
	}
}

remove_role( 'sa_ai_agent' );
foreach ( wp_roles()->role_objects as $store_abilities_role ) {
	$store_abilities_role->remove_cap( 'sa_use_abilities' );
}

// Tables.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sa_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sa_approvals" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange

// Options.
delete_option( 'store_abilities_settings' );
delete_option( 'store_abilities_version' );
delete_option( 'store_abilities_db_version' );

// Transients: rate-limit counters and cached sales summaries.
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	WHERE option_name LIKE '\\_transient\\_sa\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_sa\\_rl\\_%'
	OR option_name LIKE '\\_transient\\_sa\\_sales\\_%' OR option_name LIKE '\\_transient\\_timeout\\_sa\\_sales\\_%'"
);
wp_cache_flush();
