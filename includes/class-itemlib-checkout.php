<?php
/**
 * Checkout (loan) records.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates, queries and transitions checkout rows.
 */
class Itemlib_Checkout {

	/** Status constants. */
	const STATUS_NEW_REQUEST      = 'new_request';
	const STATUS_SHIPPED          = 'shipped';
	const STATUS_WITH_USER        = 'with_user';
	const STATUS_RETURN_REQUESTED = 'return_requested';
	const STATUS_AWAITING_RETURN  = 'awaiting_return';
	const STATUS_RETURNED         = 'returned';
	const STATUS_COMPLETED        = 'completed';

	/** Statuses that mean an item is currently "out". */
	const ACTIVE_STATUSES = array(
		self::STATUS_NEW_REQUEST,
		self::STATUS_SHIPPED,
		self::STATUS_WITH_USER,
		self::STATUS_RETURN_REQUESTED,
		self::STATUS_AWAITING_RETURN,
	);

	public static function status_labels(): array {
		return array(
			self::STATUS_NEW_REQUEST      => __( 'New Request', 'sablecraft-item-library' ),
			self::STATUS_SHIPPED          => __( 'Shipped', 'sablecraft-item-library' ),
			self::STATUS_WITH_USER        => __( 'With User', 'sablecraft-item-library' ),
			self::STATUS_RETURN_REQUESTED => __( 'Return Requested', 'sablecraft-item-library' ),
			self::STATUS_AWAITING_RETURN  => __( 'Awaiting Return', 'sablecraft-item-library' ),
			self::STATUS_RETURNED         => __( 'Returned', 'sablecraft-item-library' ),
			self::STATUS_COMPLETED        => __( 'Completed', 'sablecraft-item-library' ),
		);
	}

	/** Ordered chain of statuses — used to derive allowed forward transitions. */
	const STATUS_CHAIN = array(
		self::STATUS_NEW_REQUEST,
		self::STATUS_SHIPPED,
		self::STATUS_WITH_USER,
		self::STATUS_RETURN_REQUESTED,
		self::STATUS_AWAITING_RETURN,
		self::STATUS_RETURNED,
		self::STATUS_COMPLETED,
	);

	/** Valid transitions: current status => all statuses that come after it in the chain. */
	public static function allowed_transitions(): array {
		$transitions = array();
		$chain       = self::STATUS_CHAIN;
		foreach ( $chain as $i => $status ) {
			$transitions[ $status ] = array_slice( $chain, $i + 1 );
		}
		return $transitions;
	}

	/**
	 * Check if a user can make a new checkout request.
	 *
	 * @return true|string  true on success, or an error key on failure.
	 */
	public function can_user_checkout( int $user_id ) {
		$plan_settings = Itemlib_Membership::get_user_plan_settings( $user_id );
		if ( ! $plan_settings ) {
			return 'no_membership';
		}

		// Simultaneous items limit.
		if ( $this->count_active_checkouts( $user_id ) >= (int) $plan_settings['items_at_a_time'] ) {
			return 'limit_active';
		}

		// Rolling-period borrows limit (0 = unlimited).
		if ( (int) $plan_settings['borrows_per_period'] > 0 ) {
			$since = gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) $plan_settings['period_days'] . ' days' ) );
			if ( $this->count_checkouts_since( $user_id, $since ) >= (int) $plan_settings['borrows_per_period'] ) {
				return 'limit_period';
			}
		}

		return true;
	}

	/**
	 * Create a new checkout record.
	 *
	 * @param int    $user_id
	 * @param int    $item_id  0 for mystery/random requests.
	 * @param int    $plan_id
	 * @param string $selection_type 'pick' or 'random'
	 * @return int|false  Inserted row ID or false on failure.
	 */
	public function create( int $user_id, int $item_id, int $plan_id, string $selection_type = 'pick' ) {
		global $wpdb;

		$plan_settings = Itemlib_Membership::get_user_plan_settings( $user_id );
		$due_date      = null;
		$duration      = 0;

		// Per-item override takes priority over plan setting.
		if ( $item_id > 0 ) {
			$item_override = get_post_meta( $item_id, Itemlib_Post_Type::META_DURATION_DAYS, true );
			if ( $item_override !== '' && (int) $item_override > 0 ) {
				$duration = (int) $item_override;
			}
		}

		// Fall back to plan duration.
		if ( ! $duration && $plan_settings && ! empty( $plan_settings['duration_days'] ) ) {
			$duration = (int) $plan_settings['duration_days'];
		}

		if ( $duration > 0 ) {
			$due_date = gmdate( 'Y-m-d H:i:s', strtotime( '+' . $duration . ' days' ) );
		}

		$now = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$result = $wpdb->insert(
			Itemlib_Database::get_table_name(),
			array(
				'user_id'            => $user_id,
				'item_id'            => $item_id,
				'membership_plan_id' => $plan_id,
				'status'             => self::STATUS_NEW_REQUEST,
				'selection_type'     => $selection_type,
				'start_date'         => $now,
				'due_date'           => $due_date,
				'end_date'           => null,
				'notes'              => null,
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $result ) {
			return false;
		}

		$checkout_id = (int) $wpdb->insert_id;

		do_action( 'itemlib_checkout_created', $checkout_id, $user_id, $item_id );

		return $checkout_id;
	}

	/**
	 * Update the status of a checkout. Returns WP_Error on invalid transition.
	 *
	 * @param int    $checkout_id
	 * @param string $new_status
	 * @param array  $extra  Optional extra fields to update (item_id, notes).
	 * @return bool|WP_Error
	 */
	public function update_status( int $checkout_id, string $new_status, array $extra = array() ) {
		global $wpdb;

		$table    = Itemlib_Database::get_table_name();
		$checkout = $this->get( $checkout_id );
		if ( ! $checkout ) {
			return new WP_Error( 'not_found', __( 'Checkout not found.', 'sablecraft-item-library' ) );
		}

		$transitions = self::allowed_transitions();
		if ( ! in_array( $new_status, $transitions[ $checkout->status ] ?? array(), true ) ) {
			return new WP_Error(
				'invalid_transition',
				sprintf(
					/* translators: 1: current checkout status, 2: requested checkout status. */
					__( 'Cannot move from %1$s to %2$s.', 'sablecraft-item-library' ),
					$checkout->status,
					$new_status
				)
			);
		}

		$data   = array( 'status' => $new_status, 'updated_at' => current_time( 'mysql', true ) );
		$format = array( '%s', '%s' );

		if ( ! empty( $extra['item_id'] ) ) {
			$data['item_id'] = (int) $extra['item_id'];
			$format[]        = '%d';
		}
		if ( isset( $extra['notes'] ) ) {
			$data['notes'] = sanitize_textarea_field( $extra['notes'] );
			$format[]      = '%s';
		}
		if ( ! empty( $extra['admin_notes'] ) ) {
			$existing              = trim( $checkout->admin_notes ?? '' );
			$appended              = sanitize_textarea_field( $extra['admin_notes'] );
			$data['admin_notes']   = $existing ? $existing . "\n" . $appended : $appended;
			$format[]              = '%s';
		}
		if ( ! empty( $extra['return_order_id'] ) ) {
			$data['return_order_id'] = (int) $extra['return_order_id'];
			$format[]                = '%d';
		}
		if ( self::STATUS_RETURN_REQUESTED === $new_status ) {
			$data['return_requested_at'] = current_time( 'mysql', true );
			$format[]                    = '%s';
		}
		if ( self::STATUS_RETURNED === $new_status ) {
			$data['date_returned'] = current_time( 'mysql', true );
			$format[]              = '%s';
		}
		if ( self::STATUS_COMPLETED === $new_status ) {
			$data['date_completed'] = current_time( 'mysql', true );
			$format[]               = '%s';
			$data['end_date']       = current_time( 'mysql', true );
			$format[]               = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$result = $wpdb->update( $table, $data, array( 'id' => $checkout_id ), $format, array( '%d' ) );

		if ( false !== $result ) {
			do_action( 'itemlib_checkout_status_changed', $checkout_id, $checkout->status, $new_status, $checkout );
		}

		return $result !== false;
	}

	/** Fetch a single checkout row as an object. */
	public function get( int $checkout_id ): ?object {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Itemlib_Database::get_table_name(), $checkout_id ) ) ?: null;
	}

	/** Count active (non-terminal) checkouts for a user. */
	public function count_active_checkouts( int $user_id ): int {
		global $wpdb;
		$active       = self::ACTIVE_STATUSES;
		$placeholders = implode( ',', array_fill( 0, count( $active ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE user_id = %d AND status IN ({$placeholders})",
				array_merge( array( Itemlib_Database::get_table_name(), $user_id ), $active )
			)
		);
		// phpcs:enable
	}

	/** Count checkouts created on or after $since for a user. */
	public function count_checkouts_since( int $user_id, string $since ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE user_id = %d AND start_date >= %s',
				Itemlib_Database::get_table_name(),
				$user_id,
				$since
			)
		);
	}

	/** Return all checkouts for a user, newest first. */
	public function get_user_checkouts( int $user_id, array $args = array() ): array {
		global $wpdb;
		$table  = Itemlib_Database::get_table_name();
		$status = ! empty( $args['status'] ) ? $args['status'] : null;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		if ( $status ) {
			$statuses     = array_map( 'strval', (array) $status );
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE user_id = %d AND status IN ({$placeholders}) ORDER BY start_date DESC",
					array_merge( array( $table, $user_id ), $statuses )
				)
			) ?: array();
		}

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY start_date DESC', $table, $user_id )
		) ?: array();
		// phpcs:enable
	}

	/**
	 * Return top-N items not currently checked out, ordered by how long since
	 * they were last returned (never-returned items appear first).
	 */
	public function get_mystery_suggestions( int $limit = 5 ): array {
		global $wpdb;
		$table        = Itemlib_Database::get_table_name();
		$active       = self::ACTIVE_STATUSES;
		$placeholders = implode( ',', array_fill( 0, count( $active ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, MAX(c.end_date) as last_returned
				FROM {$wpdb->posts} p
				LEFT JOIN %i c ON c.item_id = p.ID AND c.status = %s
				WHERE p.post_type = %s
				  AND p.post_status = 'publish'
				  AND p.ID NOT IN ( SELECT DISTINCT item_id FROM %i WHERE item_id > 0 AND status IN ({$placeholders}) )
				GROUP BY p.ID
				ORDER BY last_returned ASC, p.ID ASC
				LIMIT %d",
				array_merge(
					array( $table, self::STATUS_COMPLETED, Itemlib_Post_Type::POST_TYPE, $table ),
					$active,
					array( $limit )
				)
			)
		) ?: array();
		// phpcs:enable
	}

	/** Valid orderby columns — whitelisted to prevent SQL injection. */
	private static function get_orderby_map(): array {
		return array(
			'id'         => 'c.id',
			'start_date' => 'c.start_date',
			'due_date'   => 'c.due_date',
			'status'     => 'c.status',
			'item_title' => 'p.post_title',
			'user_name'  => 'u.display_name',
		);
	}

	private function build_query_parts( array $args ): array {
		global $wpdb;
		// Table name and post type are passed as placeholders; the base WHERE uses a
		// placeholder too so that every query built from these parts can be prepared.
		$where  = array( '1=%d' );
		$params = array( Itemlib_Database::get_table_name(), Itemlib_Post_Type::POST_TYPE, 1 );

		$from = "%i c
			LEFT JOIN {$wpdb->posts} p ON p.ID = c.item_id AND p.post_type = %s
			LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id";

		if ( ! empty( $args['status'] ) ) {
			$statuses     = array_map( 'strval', (array) $args['status'] );
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[]      = "c.status IN ({$placeholders})";
			$params       = array_merge( $params, $statuses );
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'c.user_id = %d';
			$params[] = (int) $args['user_id'];
		}
		if ( ! empty( $args['item_id'] ) ) {
			$where[]  = 'c.item_id = %d';
			$params[] = (int) $args['item_id'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[] = '(p.post_title LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR c.admin_notes LIKE %s)';
			$params  = array_merge( $params, array( $like, $like, $like, $like ) );
		}

		return array(
			'from'   => $from,
			'where'  => implode( ' AND ', $where ),
			'params' => $params,
		);
	}

	/**
	 * Return all checkouts, optionally filtered, for the admin list.
	 *
	 * @param array $args Filters: status, user_id, item_id, search, orderby, order, per_page, page, no_limit.
	 */
	public function get_all( array $args = array() ): array {
		global $wpdb;
		$parts  = $this->build_query_parts( $args );
		$map    = self::get_orderby_map();
		$ob_key = ! empty( $args['orderby'] ) && isset( $map[ $args['orderby'] ] ) ? $args['orderby'] : 'id';
		$ob_col = $map[ $ob_key ];
		$order  = ( ! empty( $args['order'] ) && 'ASC' === strtoupper( $args['order'] ) ) ? 'ASC' : 'DESC';

		// $ob_col and $order come from fixed whitelists above; all values are placeholders.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! empty( $args['no_limit'] ) ) {
			$sql = "SELECT c.* FROM {$parts['from']} WHERE {$parts['where']} ORDER BY {$ob_col} {$order}";
			return $wpdb->get_results( $wpdb->prepare( $sql, $parts['params'] ) ) ?: array();
		}

		$per_page = ! empty( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$page     = ! empty( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$offset   = ( $page - 1 ) * $per_page;
		$params   = array_merge( $parts['params'], array( $per_page, $offset ) );

		$sql = "SELECT c.* FROM {$parts['from']} WHERE {$parts['where']} ORDER BY {$ob_col} {$order} LIMIT %d OFFSET %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) ?: array();
		// phpcs:enable
	}

	/** Total count for pagination. */
	public function count_all( array $args = array() ): int {
		global $wpdb;
		$parts = $this->build_query_parts( $args );
		$sql   = "SELECT COUNT(*) FROM {$parts['from']} WHERE {$parts['where']}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Built from whitelisted parts and placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $parts['params'] ) );
	}

	/** Human-readable error message for can_user_checkout() return values. */
	public function checkout_error_message( string $error_key ): string {
		$singular = Itemlib_Plugin::item_singular();
		$plural   = Itemlib_Plugin::item_plural();
		$messages = array(
			'no_membership' => __( 'You need an active membership to borrow items.', 'sablecraft-item-library' ),
			'limit_active'  => sprintf(
				/* translators: %s: plural item name in lower case, e.g. "kits". */
				__( 'You have the maximum number of %s checked out.', 'sablecraft-item-library' ),
				strtolower( $plural )
			),
			'limit_period'  => sprintf(
				/* translators: %s: singular item name in lower case, e.g. "kit". */
				__( 'You have reached your borrow limit for this period. Please return a %s before requesting another.', 'sablecraft-item-library' ),
				strtolower( $singular )
			),
		);
		return $messages[ $error_key ] ?? __( 'Unable to process your request.', 'sablecraft-item-library' );
	}
}
