<?php
/**
 * Library item custom post type.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the itemlib_item post type, its meta boxes and admin columns.
 */
class Itemlib_Post_Type {

	const POST_TYPE             = 'itemlib_item';
	const META_TRACKING_ID      = '_itemlib_tracking_id';
	const META_RESTRICTED_PLANS = '_itemlib_restricted_plans';
	const META_DURATION_DAYS    = '_itemlib_duration_days';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ), 5 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'admin_column_content' ), 10, 2 );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_block_editor' ), 10, 2 );
	}

	/**
	 * Use the classic editor for library items.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        Post type.
	 */
	public function disable_block_editor( bool $use_block_editor, string $post_type ): bool {
		return self::POST_TYPE === $post_type ? false : $use_block_editor;
	}

	public function register(): void {
		$singular = Itemlib_Plugin::item_singular();
		$plural   = Itemlib_Plugin::item_plural();

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => array(
					'name'               => $plural,
					'singular_name'      => $singular,
					/* translators: %s: singular item name, e.g. "Kit". */
					'add_new'            => sprintf( __( 'Add New %s', 'sablecraft-item-library' ), $singular ),
					/* translators: %s: singular item name, e.g. "Kit". */
					'add_new_item'       => sprintf( __( 'Add New %s', 'sablecraft-item-library' ), $singular ),
					/* translators: %s: singular item name, e.g. "Kit". */
					'edit_item'          => sprintf( __( 'Edit %s', 'sablecraft-item-library' ), $singular ),
					/* translators: %s: singular item name, e.g. "Kit". */
					'new_item'           => sprintf( __( 'New %s', 'sablecraft-item-library' ), $singular ),
					/* translators: %s: singular item name, e.g. "Kit". */
					'view_item'          => sprintf( __( 'View %s', 'sablecraft-item-library' ), $singular ),
					/* translators: %s: plural item name, e.g. "Kits". */
					'search_items'       => sprintf( __( 'Search %s', 'sablecraft-item-library' ), $plural ),
					/* translators: %s: plural item name in lower case, e.g. "kits". */
					'not_found'          => sprintf( __( 'No %s found', 'sablecraft-item-library' ), strtolower( $plural ) ),
					/* translators: %s: plural item name in lower case, e.g. "kits". */
					'not_found_in_trash' => sprintf( __( 'No %s in trash', 'sablecraft-item-library' ), strtolower( $plural ) ),
					/* translators: %s: plural item name, e.g. "Kits". */
					'menu_name'          => sprintf( __( 'Library %s', 'sablecraft-item-library' ), $plural ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => 'itemlib-library',
				'show_in_rest'       => true,
				'supports'           => array( 'title', 'excerpt', 'editor', 'thumbnail' ),
				'rewrite'            => false,
				'capability_type'    => 'post',
				'has_archive'        => false,
			)
		);
	}

	public function add_meta_boxes(): void {
		add_meta_box(
			'itemlib_tracking_id',
			__( 'Tracking ID', 'sablecraft-item-library' ),
			array( $this, 'render_tracking_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);

		add_meta_box(
			'itemlib_restricted_plans',
			__( 'Membership Plan Restrictions', 'sablecraft-item-library' ),
			array( $this, 'render_restrictions_meta_box' ),
			self::POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Tracking ID + duration override meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_tracking_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'itemlib_save_tracking_id', 'itemlib_tracking_nonce' );

		$tracking = get_post_meta( $post->ID, self::META_TRACKING_ID, true );
		$duration = get_post_meta( $post->ID, self::META_DURATION_DAYS, true );
		?>
		<label for="itemlib_tracking_id"><?php esc_html_e( 'Tracking / Barcode ID', 'sablecraft-item-library' ); ?></label>
		<input type="text" id="itemlib_tracking_id" name="itemlib_tracking_id" value="<?php echo esc_attr( $tracking ); ?>" class="widefat" style="margin-top:4px" />

		<label for="itemlib_duration_days" style="display:block;margin-top:12px"><?php esc_html_e( 'Duration override (days)', 'sablecraft-item-library' ); ?></label>
		<input type="number" id="itemlib_duration_days" name="itemlib_duration_days" value="<?php echo esc_attr( $duration ); ?>" min="1" style="width:80px;margin-top:4px" />
		<p class="description"><?php esc_html_e( 'Leave blank to use the membership plan duration.', 'sablecraft-item-library' ); ?></p>
		<?php
	}

	/**
	 * Membership plan restrictions meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_restrictions_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'itemlib_save_restrictions', 'itemlib_restrictions_nonce' );

		$plans = Itemlib_Membership::get_all_plans();
		$saved = get_post_meta( $post->ID, self::META_RESTRICTED_PLANS, true );
		$saved = is_array( $saved ) ? array_map( 'strval', $saved ) : array();

		if ( empty( $plans ) ) {
			echo '<p>' . esc_html__( 'No membership plans found.', 'sablecraft-item-library' ) . '</p>';
			return;
		}

		echo '<p class="description" style="margin-bottom:8px">'
			. esc_html__( 'Restrict to specific plans. Leave all unchecked to allow any member to borrow this item.', 'sablecraft-item-library' )
			. '</p>';

		foreach ( $plans as $plan ) {
			$pid = (string) $plan->get_id();
			printf(
				'<label style="display:block;margin-bottom:4px"><input type="checkbox" name="itemlib_restricted_plans[]" value="%1$s" %2$s> %3$s</label>',
				esc_attr( $pid ),
				checked( in_array( $pid, $saved, true ), true, false ),
				esc_html( $plan->get_name() )
			);
		}
	}

	/**
	 * Save meta box values.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta( int $post_id ): void {
		$nonce = isset( $_POST['itemlib_tracking_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['itemlib_tracking_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'itemlib_save_tracking_id' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$tracking_id = isset( $_POST['itemlib_tracking_id'] ) ? sanitize_text_field( wp_unslash( $_POST['itemlib_tracking_id'] ) ) : '';
		update_post_meta( $post_id, self::META_TRACKING_ID, $tracking_id );

		$raw_duration = isset( $_POST['itemlib_duration_days'] ) ? sanitize_text_field( wp_unslash( $_POST['itemlib_duration_days'] ) ) : '';
		$duration     = '' !== $raw_duration ? max( 1, (int) $raw_duration ) : '';
		update_post_meta( $post_id, self::META_DURATION_DAYS, $duration );

		// Save plan restrictions (only if the restrictions nonce is present — same save_post_ action).
		$r_nonce = isset( $_POST['itemlib_restrictions_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['itemlib_restrictions_nonce'] ) ) : '';
		if ( $r_nonce && wp_verify_nonce( $r_nonce, 'itemlib_save_restrictions' ) ) {
			$raw_plans = isset( $_POST['itemlib_restricted_plans'] ) ? (array) wp_unslash( $_POST['itemlib_restricted_plans'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with absint below.
			$plan_ids  = array_filter( array_map( 'absint', $raw_plans ) ); // Remove zeros.
			update_post_meta( $post_id, self::META_RESTRICTED_PLANS, array_values( $plan_ids ) );
		}
	}

	/**
	 * Add custom columns to the items list.
	 *
	 * @param array $columns Existing columns.
	 */
	public function admin_columns( array $columns ): array {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['itemlib_tracking_id'] = __( 'Tracking ID', 'sablecraft-item-library' );
				$new['itemlib_status']      = __( 'Status', 'sablecraft-item-library' );
				$new['itemlib_holder']      = __( 'Checked out by', 'sablecraft-item-library' );
			}
		}
		return $new;
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function admin_column_content( string $column, int $post_id ): void {
		if ( 'itemlib_tracking_id' === $column ) {
			$val = get_post_meta( $post_id, self::META_TRACKING_ID, true );
			echo $val ? esc_html( $val ) : '&mdash;';
		}

		if ( 'itemlib_status' === $column || 'itemlib_holder' === $column ) {
			global $wpdb;
			$active       = Itemlib_Checkout::ACTIVE_STATUSES;
			$placeholders = implode( ',', array_fill( 0, count( $active ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT user_id, status FROM %i WHERE item_id = %d AND status IN ({$placeholders}) LIMIT 1",
					array_merge( array( Itemlib_Database::get_table_name(), $post_id ), $active )
				)
			);
			// phpcs:enable

			if ( 'itemlib_status' === $column ) {
				if ( $row ) {
					$labels = Itemlib_Checkout::status_labels();
					$label  = $labels[ $row->status ] ?? $row->status;
					$url    = admin_url( 'admin.php?page=itemlib-checkouts&item_id=' . $post_id );
					printf(
						'<a href="%1$s" style="text-decoration:none"><span class="itemlib-status itemlib-status--%2$s">%3$s</span></a>',
						esc_url( $url ),
						esc_attr( $row->status ),
						esc_html( $label )
					);
				} else {
					echo '<span class="itemlib-status itemlib-status--available">' . esc_html__( 'Available', 'sablecraft-item-library' ) . '</span>';
				}
			}

			if ( 'itemlib_holder' === $column ) {
				$user = $row ? get_userdata( $row->user_id ) : false;
				echo $user ? esc_html( $user->display_name ) : '&mdash;';
			}
		}
	}
}
