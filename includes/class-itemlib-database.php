<?php
/**
 * Checkouts table schema.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the {prefix}itemlib_checkouts table.
 */
class Itemlib_Database {

	const DB_VERSION_OPTION = 'itemlib_db_version';

	/**
	 * Full table name including the site prefix.
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'itemlib_checkouts';
	}

	/**
	 * Whether the checkouts table exists.
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Create or update the table with dbDelta. The schema version is stored only
	 * once the table is confirmed to exist, so a failed install is retried on the
	 * next page load.
	 *
	 * @return bool True when the table exists.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::get_table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id                   bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id              bigint(20) UNSIGNED NOT NULL,
			item_id              bigint(20) UNSIGNED NOT NULL DEFAULT 0,
			membership_plan_id   bigint(20) UNSIGNED NOT NULL DEFAULT 0,
			status               varchar(50) NOT NULL DEFAULT 'new_request',
			selection_type       varchar(20) NOT NULL DEFAULT 'pick',
			start_date           datetime NOT NULL,
			due_date             datetime DEFAULT NULL,
			end_date             datetime DEFAULT NULL,
			date_returned        datetime DEFAULT NULL,
			date_completed       datetime DEFAULT NULL,
			return_requested_at  datetime DEFAULT NULL,
			return_order_id      bigint(20) UNSIGNED DEFAULT NULL,
			notes                text DEFAULT NULL,
			admin_notes          text DEFAULT NULL,
			created_at           datetime NOT NULL,
			updated_at           datetime NOT NULL,
			PRIMARY KEY (id),
			KEY user_id (user_id),
			KEY item_id (item_id),
			KEY status (status),
			KEY start_date (start_date),
			KEY due_date (due_date)
		) {$charset};";

		dbDelta( $sql );

		if ( ! self::table_exists() ) {
			return false;
		}

		update_option( self::DB_VERSION_OPTION, ITEMLIB_DB_VERSION, false );
		return true;
	}

	/**
	 * Run the upgrade routine (legacy data migration + schema) when the stored
	 * schema version is older than this release.
	 */
	public static function maybe_upgrade(): void {
		Itemlib_Upgrade::maybe_run();
	}

	/**
	 * Deactivation hook. Nothing is removed on deactivation — data is preserved.
	 */
	public static function deactivate(): void {
		// Intentionally empty.
	}
}
