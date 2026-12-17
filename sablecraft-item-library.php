<?php
/**
 * Plugin Name:          Sablecraft Item Library
 * Description:          Run a lending library from your WooCommerce shop, with borrowing limits for each WooCommerce Memberships plan.
 * Version:              2.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Sablecraft
 * Author URI:           https://sablecraft.co.uk
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          sablecraft-item-library
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

define( 'ITEMLIB_VERSION', '2.0.0' );
define( 'ITEMLIB_PLUGIN_FILE', __FILE__ );
define( 'ITEMLIB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ITEMLIB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ITEMLIB_DB_VERSION', 4 );

require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-database.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-upgrade.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-post-type.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-membership.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-email.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-checkout.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-settings.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-admin.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-reports.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-frontend.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-return.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-my-account.php';
require_once ITEMLIB_PLUGIN_DIR . 'includes/class-itemlib-plugin.php';

/**
 * Activation: migrate data from 1.x (if present), create/upgrade the table and
 * register the My Account endpoint.
 */
function itemlib_activate() {
	Itemlib_Upgrade::run();
	Itemlib_My_Account::activate();
}
register_activation_hook( __FILE__, 'itemlib_activate' );
register_deactivation_hook( __FILE__, array( 'Itemlib_Database', 'deactivate' ) );

/**
 * Declare compatibility with WooCommerce features.
 *
 * The plugin creates WooCommerce orders (paid return labels) only through the
 * WooCommerce CRUD API, so it is compatible with High-Performance Order Storage.
 * It does not change the cart or checkout, so it is compatible with the
 * Cart and Checkout blocks.
 */
function itemlib_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'itemlib_declare_wc_compatibility' );

add_action( 'plugins_loaded', array( 'Itemlib_Plugin', 'instance' ) );
