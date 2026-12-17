<?php
/**
 * Upgrade routine: migrates data stored by Item Library 1.x (the "il_" prefix)
 * to the 2.x identifiers (the "itemlib_" prefix) and bumps the schema version.
 *
 * WHAT IS MIGRATED (in this order, see migrate_legacy_data()):
 *  1. Option  il_settings            -> itemlib_settings   (copied only if the new option does
 *                                                            not exist; old option deleted once
 *                                                            the new one is confirmed).
 *  2. Table   {prefix}il_checkouts   -> {prefix}itemlib_checkouts (RENAME TABLE if the old table
 *                                                            exists and the new one does not. If
 *                                                            RENAME is not permitted, the table is
 *                                                            copied with CREATE TABLE ... LIKE +
 *                                                            INSERT ... SELECT and the old table is
 *                                                            left untouched).
 *  3. Posts   post_type il_item      -> itemlib_item       (wp_posts.post_type) and nav-menu items
 *                                                            whose _menu_item_object is il_item.
 *  4. Post meta keys                 _il_tracking_id       -> _itemlib_tracking_id
 *                                    _il_restricted_plans  -> _itemlib_restricted_plans
 *                                    _il_duration_days     -> _itemlib_duration_days
 *  5. User meta keys (WordPress screen options for the item post type):
 *                                    closedpostboxes_il_item, metaboxhidden_il_item,
 *                                    meta-box-order_il_item, screen_layout_il_item,
 *                                    manageedit-il_itemcolumnshidden, edit_il_item_per_page
 *                                    -> same keys with itemlib_item.
 *  6. Transient il_expired_member_count is deleted (it is a 2-minute cache and is rebuilt).
 *  7. Option il_db_version is deleted after itemlib_db_version (= 4) has been written.
 *  8. Rewrite rules are flushed once, on the next "init".
 *
 * Page content is not changed: pages using the 1.x shortcode must be edited to use
 * [sablecraft_item_library].
 *
 * The plugin stores no order meta, membership-plan meta or other user meta, so no
 * wc_orders_meta / HPOS migration is needed. Rows are renamed in place with UPDATE,
 * which is atomic per statement, so no data is deleted before the new copy exists.
 * Every step checks for the old data first, so the routine is idempotent.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-off upgrade / migration runner.
 */
class Itemlib_Upgrade {

	const LOCK_OPTION           = 'itemlib_upgrade_lock';
	const FLUSH_OPTION          = 'itemlib_flush_rewrite_rules';
	const ERROR_OPTION          = 'itemlib_migration_error';
	const INSTALL_ERROR_OPTION  = 'itemlib_install_error';
	const LEGACY_TABLE_OPTION   = 'itemlib_legacy_table_retained';
	const LEGACY_SETTINGS       = 'il_settings';
	const LEGACY_DB_VERSION     = 'il_db_version';
	const LEGACY_TABLE_SUFFIX   = 'il_checkouts';
	const LEGACY_POST_TYPE      = 'il_item';
	const LEGACY_TRANSIENTS     = array( 'il_expired_member_count' );
	const LEGACY_POST_META_KEYS = array(
		'_il_tracking_id'      => '_itemlib_tracking_id',
		'_il_restricted_plans' => '_itemlib_restricted_plans',
		'_il_duration_days'    => '_itemlib_duration_days',
	);
	const LEGACY_USER_META_KEYS = array(
		'closedpostboxes_il_item'         => 'closedpostboxes_itemlib_item',
		'metaboxhidden_il_item'           => 'metaboxhidden_itemlib_item',
		'meta-box-order_il_item'          => 'meta-box-order_itemlib_item',
		'screen_layout_il_item'           => 'screen_layout_itemlib_item',
		'manageedit-il_itemcolumnshidden' => 'manageedit-itemlib_itemcolumnshidden',
		'edit_il_item_per_page'           => 'edit_itemlib_item_per_page',
	);

	/**
	 * Run the upgrade only when the stored schema version is older than this release.
	 * Called on every plugins_loaded; returns immediately once upgraded.
	 */
	public static function maybe_run(): void {
		if ( (int) get_option( Itemlib_Database::DB_VERSION_OPTION, 0 ) >= ITEMLIB_DB_VERSION ) {
			return;
		}
		self::run();
	}

	/**
	 * Migrate legacy data (if any), then create/upgrade the table and store the
	 * new schema version. Safe to call repeatedly.
	 *
	 * @return bool True when everything is in place.
	 */
	public static function run(): bool {
		if ( ! self::acquire_lock() ) {
			return false;
		}

		$ok = self::migrate_legacy_data();

		if ( $ok ) {
			delete_option( self::ERROR_OPTION );

			if ( Itemlib_Database::install() ) {
				// The old version marker is removed only once the new one is confirmed.
				delete_option( self::LEGACY_DB_VERSION );
				delete_option( self::INSTALL_ERROR_OPTION );
				update_option( self::FLUSH_OPTION, 1, false );
			} else {
				// No schema version is stored, so the install is retried on the next load.
				update_option( self::INSTALL_ERROR_OPTION, 1, false );
				$ok = false;
			}
		} else {
			// Leave the schema version untouched so the migration is retried, and tell the admin.
			update_option( self::ERROR_OPTION, 1, false );
		}

		self::release_lock();
		return $ok;
	}

	/**
	 * Flush rewrite rules once after an upgrade. Hooked to "init" late, after the
	 * post type and My Account endpoint are registered.
	 */
	public static function maybe_flush_rewrite_rules(): void {
		if ( get_option( self::FLUSH_OPTION ) ) {
			delete_option( self::FLUSH_OPTION );
			flush_rewrite_rules();
		}
	}

	/**
	 * Perform steps 1–6 of the migration. See the file header for details.
	 *
	 * @return bool False if the settings or table could not be confirmed in their new location.
	 */
	private static function migrate_legacy_data(): bool {
		$settings_ok = self::migrate_settings();
		$table_ok    = self::migrate_table();

		self::migrate_post_type();
		self::migrate_post_meta();
		self::migrate_user_meta();

		foreach ( self::LEGACY_TRANSIENTS as $transient ) {
			delete_transient( $transient );
		}

		return $settings_ok && $table_ok;
	}

	/**
	 * Step 1: il_settings -> itemlib_settings.
	 */
	private static function migrate_settings(): bool {
		$old = get_option( self::LEGACY_SETTINGS, null );
		if ( null === $old ) {
			return true; // Nothing to migrate.
		}

		if ( false === get_option( Itemlib_Settings::OPTION_KEY, false ) ) {
			add_option( Itemlib_Settings::OPTION_KEY, $old, '', false );
		}

		if ( false !== get_option( Itemlib_Settings::OPTION_KEY, false ) ) {
			delete_option( self::LEGACY_SETTINGS );
			return true;
		}

		return false;
	}

	/**
	 * Step 2: {prefix}il_checkouts -> {prefix}itemlib_checkouts.
	 */
	private static function migrate_table(): bool {
		global $wpdb;

		$old = $wpdb->prefix . self::LEGACY_TABLE_SUFFIX;
		$new = Itemlib_Database::get_table_name();

		if ( ! self::table_exists( $old ) ) {
			return true; // Fresh install or already renamed.
		}

		if ( ! self::table_exists( $new ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
			$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) );

			if ( self::table_exists( $new ) && ! self::table_exists( $old ) ) {
				return true;
			}

			// RENAME not permitted by the database user: copy the structure instead.
			if ( ! self::table_exists( $new ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
				$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i LIKE %i', $new, $old ) );
			}
			if ( ! self::table_exists( $new ) ) {
				return false;
			}
		}

		// Both tables exist. Copy rows into the new table only if it is still empty.
		$old_count = self::row_count( $old );
		$new_count = self::row_count( $new );

		if ( 0 === $new_count && $old_count > 0 ) {
			if ( ! self::copy_rows( $old, $new ) ) {
				return false;
			}
			$new_count = self::row_count( $new );
		}

		if ( $new_count >= $old_count ) {
			// Copy confirmed. The old table is kept untouched; uninstall.php removes it
			// if the "delete all data" option is enabled.
			update_option( self::LEGACY_TABLE_OPTION, $old, false );
			return true;
		}

		return false;
	}

	/**
	 * Step 3: post_type il_item -> itemlib_item, plus nav-menu items that point at it.
	 */
	private static function migrate_post_type(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration; caches are cleaned below.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", self::LEGACY_POST_TYPE )
		);
		if ( $post_ids ) {
			$wpdb->update(
				$wpdb->posts,
				array( 'post_type' => Itemlib_Post_Type::POST_TYPE ),
				array( 'post_type' => self::LEGACY_POST_TYPE ),
				array( '%s' ),
				array( '%s' )
			);
			foreach ( $post_ids as $post_id ) {
				clean_post_cache( (int) $post_id );
			}
		}

		$menu_item_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
				'_menu_item_object',
				self::LEGACY_POST_TYPE
			)
		);
		if ( $menu_item_ids ) {
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_value' => Itemlib_Post_Type::POST_TYPE ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				array(
					'meta_key'   => '_menu_item_object', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => self::LEGACY_POST_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				),
				array( '%s' ),
				array( '%s', '%s' )
			);
			foreach ( $menu_item_ids as $menu_item_id ) {
				wp_cache_delete( (int) $menu_item_id, 'post_meta' );
			}
		}
		// phpcs:enable
	}

	/**
	 * Step 4: rename the item post meta keys.
	 */
	private static function migrate_post_meta(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off migration; caches are cleaned below.
		foreach ( self::LEGACY_POST_META_KEYS as $old_key => $new_key ) {
			$post_ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key )
			);
			if ( ! $post_ids ) {
				continue;
			}
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_key' => $new_key ),
				array( 'meta_key' => $old_key ),
				array( '%s' ),
				array( '%s' )
			);
			foreach ( $post_ids as $post_id ) {
				wp_cache_delete( (int) $post_id, 'post_meta' );
			}
		}
		// phpcs:enable
	}

	/**
	 * Step 5: rename the per-user screen options WordPress stores for the post type.
	 */
	private static function migrate_user_meta(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off migration; caches are cleaned below.
		foreach ( self::LEGACY_USER_META_KEYS as $old_key => $new_key ) {
			$user_ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $old_key )
			);
			if ( ! $user_ids ) {
				continue;
			}
			$wpdb->update(
				$wpdb->usermeta,
				array( 'meta_key' => $new_key ),
				array( 'meta_key' => $old_key ),
				array( '%s' ),
				array( '%s' )
			);
			foreach ( $user_ids as $user_id ) {
				wp_cache_delete( (int) $user_id, 'user_meta' );
			}
		}
		// phpcs:enable
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table Full table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}

	/**
	 * Number of rows in a table.
	 *
	 * @param string $table Full table name.
	 */
	private static function row_count( string $table ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Copy all rows from $from into $to using the columns both tables share.
	 *
	 * @param string $from Source table.
	 * @param string $to   Destination table.
	 */
	private static function copy_rows( string $from, string $to ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
		$from_cols = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $from ) );
		$to_cols   = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $to ) );
		$columns   = array_values(
			array_filter(
				array_intersect( $from_cols, $to_cols ),
				function ( $col ) {
					return (bool) preg_match( '/^[A-Za-z0-9_]+$/', $col );
				}
			)
		);

		if ( ! in_array( 'id', $columns, true ) ) {
			return false;
		}

		// Column names come from the table schema and are validated above.
		$column_sql = '`' . implode( '`, `', $columns ) . '`';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Validated column list.
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$column_sql}) SELECT {$column_sql} FROM %i", $to, $from ) );
		// phpcs:enable

		return false !== $result;
	}

	/**
	 * Simple option-based lock so two simultaneous requests don't migrate at once.
	 */
	private static function acquire_lock(): bool {
		$now = time();
		if ( add_option( self::LOCK_OPTION, $now, '', false ) ) {
			return true;
		}
		$locked_at = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $locked_at && ( $now - $locked_at ) < 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		update_option( self::LOCK_OPTION, $now, false );
		return true;
	}

	/**
	 * Release the migration lock.
	 */
	private static function release_lock(): void {
		delete_option( self::LOCK_OPTION );
	}
}
