<?php
/**
 * Uninstall Item Library.
 *
 * Data is removed ONLY when "Delete all Item Library data when the plugin is
 * deleted" (Settings → General) is ticked. Otherwise everything is left in place
 * so the plugin can be reinstalled without losing items or checkout history.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove all plugin data for the current site, if the site opted in.
 */
function itemlib_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'itemlib_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return; // Keep everything.
	}

	// Library items (wp_delete_post also removes their post meta).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall.
	$item_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'itemlib_item' ) );
	foreach ( $item_ids as $item_id ) {
		wp_delete_post( (int) $item_id, true );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall.
	// Any orphaned item meta.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_itemlib_' ) . '%' ) );

	// Per-user screen options WordPress stored for the item post type.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '%' . $wpdb->esc_like( 'itemlib_item' ) . '%' ) );

	// Checkouts table, plus a 1.x table kept by the migration (only if one was recorded).
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'itemlib_checkouts' ) );
	$legacy_table = get_option( 'itemlib_legacy_table_retained' );
	if ( is_string( $legacy_table ) && $wpdb->prefix . 'il_checkouts' === $legacy_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $legacy_table ) );
	}

	// Transients (cached counts and per-user admin notices).
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_itemlib_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_itemlib_' ) . '%'
		)
	);
	// phpcs:enable

	// Options.
	$options = array(
		'itemlib_settings',
		'itemlib_db_version',
		'itemlib_upgrade_lock',
		'itemlib_flush_rewrite_rules',
		'itemlib_migration_error',
		'itemlib_legacy_table_retained',
		'itemlib_install_error',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	wp_cache_flush();
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $itemlib_site_id ) {
		switch_to_blog( (int) $itemlib_site_id );
		itemlib_uninstall_site();
		restore_current_blog();
	}
} else {
	itemlib_uninstall_site();
}
