<?php
/**
 * Admin menu, Checkouts screen, Help page and admin AJAX endpoints.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin-side controller.
 */
class Itemlib_Admin {

	/**
	 * Admin page slugs used by 1.x, mapped to their 2.x equivalents.
	 * Old bookmarks and links in previously sent emails are redirected.
	 */
	const LEGACY_PAGE_SLUGS = array(
		'il-library'   => 'itemlib-checkouts',
		'il-checkouts' => 'itemlib-checkouts',
		'il-settings'  => 'itemlib-settings',
		'il-reports'   => 'itemlib-reports',
	);

	/**
	 * Checkout service.
	 *
	 * @var Itemlib_Checkout
	 */
	private $checkout;

	/**
	 * Constructor.
	 *
	 * @param Itemlib_Checkout $checkout Checkout service.
	 */
	public function __construct( Itemlib_Checkout $checkout ) {
		$this->checkout = $checkout;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'register_help_menu' ), 30 );
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_page_slugs' ) );
		// Priority 20 ensures WooCommerce has already registered selectWoo at priority 10.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_status_update' ) );
		add_action( 'admin_init', array( $this, 'handle_csv_export' ) );
		add_action( 'admin_notices', array( $this, 'show_expired_membership_notice' ) );
		add_action( 'wp_ajax_itemlib_admin_assign_item', array( $this, 'ajax_assign_item' ) );
		add_action( 'wp_ajax_itemlib_admin_search_items', array( $this, 'ajax_search_items' ) );
		add_action( 'wp_ajax_itemlib_admin_save_notes', array( $this, 'ajax_save_notes' ) );
		add_action( 'wp_ajax_itemlib_admin_search_products', array( $this, 'ajax_search_products' ) );
		add_action( 'wp_ajax_itemlib_send_test_email', array( $this, 'ajax_send_test_email' ) );
	}

	public function register_menu(): void {
		// Top-level menu placeholder.
		add_menu_page(
			__( 'Item Library', 'sablecraft-item-library' ),
			__( 'Library', 'sablecraft-item-library' ),
			'manage_woocommerce',
			'itemlib-library',
			array( $this, 'render_checkouts' ),
			'dashicons-archive',
			58
		);

		add_submenu_page(
			'itemlib-library',
			__( 'Checkouts', 'sablecraft-item-library' ),
			__( 'Checkouts', 'sablecraft-item-library' ),
			'manage_woocommerce',
			'itemlib-checkouts',
			array( $this, 'render_checkouts' )
		);

		// Remove duplicate top-level entry.
		remove_submenu_page( 'itemlib-library', 'itemlib-library' );
	}

	public function register_help_menu(): void {
		add_submenu_page(
			'itemlib-library',
			__( 'Item Library Help', 'sablecraft-item-library' ),
			__( 'Help', 'sablecraft-item-library' ),
			'manage_woocommerce',
			'itemlib-help',
			array( $this, 'render_help' )
		);
	}

	/**
	 * Redirect 1.x admin URLs (admin.php?page=il-…) to the renamed 2.x pages.
	 * Runs only when WordPress is about to show "Sorry, you are not allowed to access this page".
	 */
	public function redirect_legacy_page_slugs(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Redirect only; no data is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! isset( self::LEGACY_PAGE_SLUGS[ $page ] ) ) {
			return;
		}
		$args         = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		$args['page'] = self::LEGACY_PAGE_SLUGS[ $page ];
		// phpcs:enable
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Enqueue admin CSS/JS on Library pages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, 'itemlib-' ) ) {
			return;
		}
		wp_enqueue_style( 'itemlib-admin', ITEMLIB_PLUGIN_URL . 'admin/css/admin.css', array(), ITEMLIB_VERSION );
		$deps = array( 'jquery' );
		// Enqueue selectWoo (WC's Select2 fork) — load CSS directly by path to avoid
		// dependency on WC registering the handle before us.
		if ( function_exists( 'WC' ) && defined( 'WC_VERSION' ) ) {
			wp_enqueue_style( 'itemlib-select2', WC()->plugin_url() . '/assets/css/select2.css', array(), WC_VERSION );
			if ( wp_script_is( 'selectWoo', 'registered' ) ) {
				$deps[] = 'selectWoo';
			}
		}
		wp_enqueue_script( 'itemlib-admin', ITEMLIB_PLUGIN_URL . 'admin/js/admin.js', $deps, ITEMLIB_VERSION, true );
		wp_localize_script(
			'itemlib-admin',
			'itemlibAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'itemlib_admin_nonce' ),
				'strings' => array(
					'addNote'            => __( 'Add note', 'sablecraft-item-library' ),
					'noResults'          => __( 'No results', 'sablecraft-item-library' ),
					'productPlaceholder' => __( '— None (no automatic order created) —', 'sablecraft-item-library' ),
					'enterEmail'         => __( 'Please enter an email address.', 'sablecraft-item-library' ),
					'sending'            => __( 'Sending…', 'sablecraft-item-library' ),
					'sendTest'           => __( 'Send Test Email', 'sablecraft-item-library' ),
					'sendFailed'         => __( 'Failed to send.', 'sablecraft-item-library' ),
					'requestFailed'      => __( 'Request failed.', 'sablecraft-item-library' ),
				),
			)
		);
	}

	public function render_checkouts(): void {
		include ITEMLIB_PLUGIN_DIR . 'admin/views/checkouts.php';
	}

	public function render_help(): void {
		include ITEMLIB_PLUGIN_DIR . 'admin/views/help.php';
	}

	/**
	 * FAQ shown on the Help page (mirrored in readme.txt).
	 *
	 * @return array[] List of array( 'q' => question, 'a' => answer ).
	 */
	public static function help_faq(): array {
		return array(
			array(
				'q' => __( 'Does Item Library need WooCommerce Memberships?', 'sablecraft-item-library' ),
				'a' => __( 'Yes. WooCommerce Memberships (a paid extension sold on WooCommerce.com) decides who may borrow and with what limits. Without it the admin screens and guest browsing still work, but no one can request an item.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'Which members can borrow?', 'sablecraft-item-library' ),
				'a' => __( 'Only members with an active membership on a plan that is switched “On” in Settings → General → Membership Plan Settings. If a member has several plans, the first enabled one is used. You can also restrict individual items to specific plans from the item’s edit screen.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'How do return labels work?', 'sablecraft-item-library' ),
				'a' => __( 'When a checkout is “With User” the member can press “Request Return Label”. Each plan has a number of free return labels per period: blank means unlimited, 0 means every return is paid. If the return is free you are emailed to send a label. If it is paid and a return shipping product is set, a pending WooCommerce order for that product is created and the member is emailed a payment link; otherwise the member is told you will be in touch. The plugin does not buy or print postage labels itself.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'Can visitors browse without logging in?', 'sablecraft-item-library' ),
				'a' => __( 'Yes — tick “Enable guest browse” in Settings → General. Guests see the catalogue read-only, with items that are out shown as “Checked Out” or “Back soon”, and restricted items labelled with the plan’s short name. They cannot request anything.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'How do mystery requests work?', 'sablecraft-item-library' ),
				'a' => __( 'Set a plan’s selection to “Mystery”. Its members see a single “Request a Mystery Item” button instead of the grid. You pick the item on the Checkouts screen using “Assign item”, which suggests the items that have been out least recently.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'How are due dates worked out?', 'sablecraft-item-library' ),
				'a' => __( 'The loan duration comes from the item’s “Duration override” if set, otherwise from the plan’s duration. A duration of 0 means no due date (“No rush”). Overdue items are listed on the Reports page; the plugin never charges late fees.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'How do I change the wording on the front end?', 'sablecraft-item-library' ),
				'a' => __( 'Use Settings → Frontend Text. Every heading, button and message can be changed, and the {item}/{items} tokens insert your item name. Leave a field blank to keep the default. The plugin is also fully translatable with the text domain sablecraft-item-library.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'What happens when a membership expires?', 'sablecraft-item-library' ),
				'a' => __( 'Existing checkouts are kept, but the member can no longer request new items or request a return label from the site. A warning appears on all Library admin pages and the member is listed on Reports → Expired Membership Checkouts so you can arrange the return yourself.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'Does it work with page caching?', 'sablecraft-item-library' ),
				'a' => __( 'Yes. The shortcode outputs a small placeholder and the library is loaded with AJAX for the current visitor, so cached pages still show the right items and buttons.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'Where is my data stored?', 'sablecraft-item-library' ),
				'a' => __( 'Items are a custom post type (itemlib_item) with their tracking ID, plan restrictions and duration override stored as post meta. Checkouts are stored in the database table {prefix}itemlib_checkouts. Settings are stored in the option itemlib_settings. Paid return orders are ordinary WooCommerce orders. Nothing is sent to any external service.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'I am upgrading from version 1.x. Do I need to do anything?', 'sablecraft-item-library' ),
				'a' => __( 'Yes, one thing: edit your library page and change its shortcode to [sablecraft_item_library]. Version 2.0 renamed its internal identifiers and migrates your settings, items, item details and checkout history automatically the first time it loads. Take a database backup before updating, as you would for any major update. If you have custom code that used the old il_ names, update it to the new itemlib_ names.', 'sablecraft-item-library' ),
			),
			array(
				'q' => __( 'What happens when I uninstall the plugin?', 'sablecraft-item-library' ),
				'a' => __( 'Deactivating never removes anything. Deleting the plugin keeps all data unless you have ticked “Delete all Item Library data when the plugin is deleted” in Settings → General; then the items, checkout table, settings and caches are removed. WooCommerce orders are never deleted.', 'sablecraft-item-library' ),
			),
		);
	}

	/** Transient key holding the last status-update error for the current user. */
	public static function notice_transient_key(): string {
		return 'itemlib_checkout_notice_' . get_current_user_id();
	}

	public function handle_status_update(): void {
		if ( ! isset( $_POST['itemlib_checkout_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['itemlib_checkout_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'itemlib_update_checkout' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$checkout_id = isset( $_POST['checkout_id'] ) ? absint( wp_unslash( $_POST['checkout_id'] ) ) : 0;
		$new_status  = isset( $_POST['new_status'] ) ? sanitize_key( wp_unslash( $_POST['new_status'] ) ) : '';
		$notes       = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		$item_id     = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		if ( ! $checkout_id || ! $new_status ) {
			return;
		}

		$extra = array( 'notes' => $notes );
		if ( $item_id > 0 && Itemlib_Post_Type::POST_TYPE === get_post_type( $item_id ) ) {
			$extra['item_id'] = $item_id;
		}

		$result = $this->checkout->update_status( $checkout_id, $new_status, $extra );

		$failed = is_wp_error( $result ) || ! $result;
		if ( $failed ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'The checkout could not be updated.', 'sablecraft-item-library' );
			set_transient( self::notice_transient_key(), $message, MINUTE_IN_SECONDS );
		}

		$redirect = add_query_arg(
			array(
				'page'    => 'itemlib-checkouts',
				'updated' => $failed ? '0' : '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Neutralise spreadsheet formulas in CSV cells (CSV injection).
	 *
	 * @param mixed $value Cell value.
	 */
	private static function csv_cell( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/** Export current filtered checkouts as a CSV download. */
	public function handle_csv_export(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked with check_admin_referer() below.
		if ( ! isset( $_GET['export_csv'], $_GET['page'] ) || '1' !== sanitize_key( wp_unslash( $_GET['export_csv'] ) ) ) {
			return;
		}
		if ( 'itemlib-checkouts' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		// phpcs:enable
		check_admin_referer( 'itemlib_export_csv' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'sablecraft-item-library' ) );
		}

		$sort_map = array(
			'id_desc'         => array( 'id', 'DESC' ),
			'id_asc'          => array( 'id', 'ASC' ),
			'start_date_desc' => array( 'start_date', 'DESC' ),
			'start_date_asc'  => array( 'start_date', 'ASC' ),
			'due_date_asc'    => array( 'due_date', 'ASC' ),
			'due_date_desc'   => array( 'due_date', 'DESC' ),
			'status_asc'      => array( 'status', 'ASC' ),
			'item_title_asc'  => array( 'item_title', 'ASC' ),
			'user_name_asc'   => array( 'user_name', 'ASC' ),
		);
		$sort_val = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'id_desc';
		list( $orderby, $order ) = $sort_map[ $sort_val ] ?? array( 'id', 'DESC' );

		$args = array(
			'orderby'  => $orderby,
			'order'    => $order,
			'no_limit' => true,
		);
		$sf   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$s    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$iid  = isset( $_GET['item_id'] ) ? absint( wp_unslash( $_GET['item_id'] ) ) : 0;
		$uid  = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;
		if ( $sf ) {
			$args['status'] = $sf;
		}
		if ( $iid ) {
			$args['item_id'] = $iid;
		}
		if ( $uid ) {
			$args['user_id'] = $uid;
		}
		if ( $s ) {
			$args['search'] = $s;
		}

		$checkouts = $this->checkout->get_all( $args );
		$labels    = Itemlib_Checkout::status_labels();
		$date_fmt  = get_option( 'date_format' );
		$singular  = Itemlib_Plugin::item_singular();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="checkouts-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming CSV to php://output.
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.

		fputcsv(
			$out,
			array(
				__( 'ID', 'sablecraft-item-library' ),
				__( 'User', 'sablecraft-item-library' ),
				__( 'Email', 'sablecraft-item-library' ),
				$singular,
				__( 'Type', 'sablecraft-item-library' ),
				__( 'Status', 'sablecraft-item-library' ),
				__( 'Start', 'sablecraft-item-library' ),
				__( 'Due', 'sablecraft-item-library' ),
				__( 'Returned', 'sablecraft-item-library' ),
				__( 'Completed', 'sablecraft-item-library' ),
				__( 'Admin Notes', 'sablecraft-item-library' ),
			)
		);

		foreach ( $checkouts as $co ) {
			$user = get_userdata( $co->user_id );
			$item = $co->item_id > 0 ? get_post( $co->item_id ) : null;
			$row  = array(
				$co->id,
				/* translators: %d: user ID. */
				$user ? $user->display_name : sprintf( __( 'User #%d', 'sablecraft-item-library' ), $co->user_id ),
				$user ? $user->user_email : '',
				$item ? $item->post_title : ( 'random' === $co->selection_type ? __( 'Mystery (unassigned)', 'sablecraft-item-library' ) : '—' ),
				'random' === $co->selection_type ? __( 'Mystery', 'sablecraft-item-library' ) : __( 'Pick', 'sablecraft-item-library' ),
				$labels[ $co->status ] ?? $co->status,
				$co->start_date ? date_i18n( $date_fmt, strtotime( $co->start_date ) ) : '',
				$co->due_date ? date_i18n( $date_fmt, strtotime( $co->due_date ) ) : __( 'Unlimited', 'sablecraft-item-library' ),
				$co->date_returned ? date_i18n( $date_fmt, strtotime( $co->date_returned ) ) : '',
				$co->date_completed ? date_i18n( $date_fmt, strtotime( $co->date_completed ) ) : '',
				$co->admin_notes ?? '',
			);
			fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), $row ) );
		}

		fclose( $out );
		// phpcs:enable
		exit;
	}

	/** AJAX: assign an item to a mystery checkout. */
	public function ajax_assign_item(): void {
		check_ajax_referer( 'itemlib_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sablecraft-item-library' ) );
		}

		$checkout_id = isset( $_POST['checkout_id'] ) ? absint( wp_unslash( $_POST['checkout_id'] ) ) : 0;
		$item_id     = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		if ( ! $checkout_id || ! $item_id ) {
			wp_send_json_error( __( 'Missing parameters.', 'sablecraft-item-library' ) );
		}
		if ( Itemlib_Post_Type::POST_TYPE !== get_post_type( $item_id ) || ! $this->checkout->get( $checkout_id ) ) {
			wp_send_json_error( __( 'Invalid item or checkout.', 'sablecraft-item-library' ) );
		}

		// Update item_id on the checkout row, recalculating due_date if item has a duration override.
		global $wpdb;

		$update_data   = array(
			'item_id'    => $item_id,
			'updated_at' => current_time( 'mysql', true ),
		);
		$update_format = array( '%d', '%s' );

		$item_override = get_post_meta( $item_id, Itemlib_Post_Type::META_DURATION_DAYS, true );
		if ( '' !== $item_override && (int) $item_override > 0 ) {
			// Override exists — recalculate due_date from now (assignment = imminent shipping).
			$update_data['due_date'] = gmdate( 'Y-m-d H:i:s', strtotime( '+' . (int) $item_override . ' days' ) );
			$update_format[]         = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->update( Itemlib_Database::get_table_name(), $update_data, array( 'id' => $checkout_id ), $update_format, array( '%d' ) );

		wp_send_json_success(
			array(
				'item_title' => get_post( $item_id )->post_title,
			)
		);
	}

	/** AJAX: save admin-only notes on a checkout row. */
	public function ajax_save_notes(): void {
		check_ajax_referer( 'itemlib_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sablecraft-item-library' ) );
		}

		$checkout_id = isset( $_POST['checkout_id'] ) ? absint( wp_unslash( $_POST['checkout_id'] ) ) : 0;
		$notes       = isset( $_POST['admin_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['admin_notes'] ) ) : '';

		if ( ! $checkout_id ) {
			wp_send_json_error( __( 'Missing parameters.', 'sablecraft-item-library' ) );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->update(
			Itemlib_Database::get_table_name(),
			array(
				'admin_notes' => $notes,
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( 'id' => $checkout_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		wp_send_json_success( array( 'admin_notes' => $notes ) );
	}

	/** AJAX: search WooCommerce products by title (for return shipping product picker). */
	public function ajax_search_products(): void {
		check_ajax_referer( 'itemlib_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}

		if ( ! function_exists( 'wc_get_products' ) ) {
			wp_send_json_success( array() );
		}

		global $wpdb;
		$search = isset( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight title search.
		if ( '' === $search ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_type = %s AND post_status = %s
					 ORDER BY post_title ASC LIMIT 20",
					'product',
					'publish'
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_type = %s AND post_status = %s
					 AND post_title LIKE %s
					 ORDER BY post_title ASC LIMIT 20",
					'product',
					'publish',
					'%' . $wpdb->esc_like( $search ) . '%'
				)
			);
		}
		// phpcs:enable

		$products = empty( $ids ) ? array() : wc_get_products(
			array(
				'include' => array_map( 'intval', $ids ),
				'limit'   => count( $ids ),
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);

		$results = array_map(
			function ( $product ) {
				$price = html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return array(
					'id'   => $product->get_id(),
					'text' => $product->get_name() . ' (' . $price . ')',
				);
			},
			$products
		);

		wp_send_json_success( $results );
	}

	/** AJAX: send a test email with fictional data. */
	public function ajax_send_test_email(): void {
		check_ajax_referer( 'itemlib_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sablecraft-item-library' ) );
		}

		$email_key = isset( $_POST['email_key'] ) ? sanitize_key( wp_unslash( $_POST['email_key'] ) ) : '';
		$to        = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';

		if ( ! $email_key || ! is_email( $to ) ) {
			wp_send_json_error( __( 'Please enter a valid email address.', 'sablecraft-item-library' ) );
		}

		$sent = Itemlib_Email::send_test( $email_key, $to );

		if ( $sent ) {
			/* translators: %s: recipient email address. */
			wp_send_json_success( array( 'message' => sprintf( __( 'Test email sent to %s', 'sablecraft-item-library' ), $to ) ) );
		} else {
			wp_send_json_error( __( 'Unknown email type.', 'sablecraft-item-library' ) );
		}
	}

	/** Show a warning banner on all Library admin pages when members with expired memberships still have active checkouts. */
	public function show_expired_membership_notice(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen check only.
		if ( 0 !== strpos( $page, 'itemlib-' ) ) {
			return;
		}

		// Status-update error stored by handle_status_update().
		if ( 'itemlib-checkouts' === $page ) {
			$error = get_transient( self::notice_transient_key() );
			if ( $error ) {
				delete_transient( self::notice_transient_key() );
				printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $error ) );
			}
		}

		if ( ! Itemlib_Plugin::is_memberships_active() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$count = Itemlib_Plugin::instance()->reports->count_expired_membership_checkouts();
		if ( $count < 1 ) {
			return;
		}
		$url = add_query_arg( array( 'page' => 'itemlib-reports' ), admin_url( 'admin.php' ) ) . '#itemlib-expired-memberships';
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			wp_kses(
				sprintf(
					/* translators: 1: number of checkouts, 2: URL of the report. */
					_n(
						'<strong>Item Library:</strong> %1$d checkout belongs to a member whose membership has expired. <a href="%2$s">View report</a>.',
						'<strong>Item Library:</strong> %1$d checkouts belong to members whose memberships have expired. <a href="%2$s">View report</a>.',
						$count,
						'sablecraft-item-library'
					),
					$count,
					esc_url( $url )
				),
				array(
					'strong' => array(),
					'a'      => array( 'href' => array() ),
				)
			)
		);
	}

	/** AJAX: search available library items by title. */
	public function ajax_search_items(): void {
		check_ajax_referer( 'itemlib_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error();
		}

		$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';

		global $wpdb;
		$active       = Itemlib_Checkout::ACTIVE_STATUSES;
		$placeholders = implode( ',', array_fill( 0, count( $active ), '%s' ) );

		$args = array_merge(
			array( Itemlib_Post_Type::POST_TYPE, 'publish', '%' . $wpdb->esc_like( $search ) . '%', Itemlib_Database::get_table_name() ),
			$active
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title
				FROM {$wpdb->posts} p
				WHERE p.post_type = %s AND p.post_status = %s AND p.post_title LIKE %s
				  AND p.ID NOT IN (
					  SELECT DISTINCT item_id FROM %i
					  WHERE item_id > 0 AND status IN ({$placeholders})
				  )
				ORDER BY p.post_title ASC LIMIT 20",
				$args
			)
		) ?: array();
		// phpcs:enable

		wp_send_json_success(
			array_map(
				function ( $item ) {
					return array(
						'id'   => (int) $item->ID,
						'text' => $item->post_title,
					);
				},
				$items
			)
		);
	}
}
