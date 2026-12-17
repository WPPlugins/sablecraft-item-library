<?php
/**
 * WooCommerce My Account endpoint.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the borrowing history tab to My Account.
 */
class Itemlib_My_Account {

	const ENDPOINT = 'library-checkouts';

	public function __construct() {
		add_action( 'init', array( $this, 'add_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_item' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render' ) );
		add_filter( 'woocommerce_get_query_vars', array( $this, 'register_query_var' ) );
	}

	public function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/** Register the query var so WC recognises it. */
	public function register_query_var( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public function add_menu_item( array $items ): array {
		if ( ! is_user_logged_in() ) {
			return $items;
		}
		if ( ! Itemlib_Membership::user_has_library_access( get_current_user_id() ) ) {
			return $items;
		}

		// Insert before logout.
		$logout = $items['customer-logout'] ?? null;
		unset( $items['customer-logout'] );

		$items[ self::ENDPOINT ] = Itemlib_Plugin::item_plural();

		if ( $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	public function render(): void {
		$itemlib_user_id  = get_current_user_id();
		$itemlib_checkout = Itemlib_Plugin::instance()->checkout;
		$itemlib_singular = Itemlib_Plugin::item_singular();
		$itemlib_plural   = Itemlib_Plugin::item_plural();
		include ITEMLIB_PLUGIN_DIR . 'public/views/my-account-checkouts.php';
	}

	/** Called on activation to register the endpoint and flush rewrite rules. */
	public static function activate(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		flush_rewrite_rules();
	}
}
