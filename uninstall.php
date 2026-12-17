<?php
/**
 * Uninstall routine: removes everything the plugin created.
 *
 * @package StoreAbilities
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'store_abilities_version' );
