<?php
/**
 * Settings page.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers Library → Settings and saves the itemlib_settings option.
 */
class Itemlib_Settings {

	const OPTION_KEY = 'itemlib_settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
	}

	public function register_menu(): void {
		add_submenu_page(
			'itemlib-library',
			__( 'Library Settings', 'sablecraft-item-library' ),
			__( 'Settings', 'sablecraft-item-library' ),
			'manage_options',
			'itemlib-settings',
			array( $this, 'render' )
		);
	}

	/**
	 * Read a scalar text field from $_POST.
	 *
	 * @param string $key     Field name.
	 * @param string $default Default value.
	 */
	private static function post_text( string $key, string $default = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['itemlib_settings_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['itemlib_settings_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'itemlib_save_settings' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current = Itemlib_Plugin::get_settings();

		// General.
		$current['item_singular'] = self::post_text( 'item_singular', 'Item' );
		$current['item_plural']   = self::post_text( 'item_plural', 'Items' );
		$current['admin_email']   = sanitize_email( self::post_text( 'admin_email' ) );

		// Guest browse.
		$current['guest_browse_enabled'] = ! empty( $_POST['guest_browse_enabled'] );
		$current['guest_browse_header']  = self::post_text( 'guest_browse_header' );

		// Uninstall behaviour.
		$current['delete_data_on_uninstall'] = ! empty( $_POST['delete_data_on_uninstall'] );

		// Report thresholds.
		$raw        = self::post_text( 'long_out_thresholds', '30,60,90' );
		$thresholds = array_filter( array_map( 'intval', explode( ',', $raw ) ) );
		sort( $thresholds );
		$current['long_out_thresholds'] = array_values( $thresholds );

		// WooCommerce return shipping product.
		$current['return_shipping_product_id'] = absint( self::post_text( 'return_shipping_product_id', '0' ) );

		// Membership plan settings.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized individually below.
		$raw_plans = isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ? wp_unslash( $_POST['plan'] ) : array();
		$plan_data = array();
		foreach ( Itemlib_Membership::get_all_plans() as $plan ) {
			$pid = (int) $plan->get_id();
			$in  = isset( $raw_plans[ $pid ] ) && is_array( $raw_plans[ $pid ] ) ? $raw_plans[ $pid ] : array();
			if ( empty( $in['enabled'] ) ) {
				continue; // Plan not enabled for library.
			}
			$field = function ( string $name, string $default = '' ) use ( $in ): string {
				return isset( $in[ $name ] ) && is_scalar( $in[ $name ] ) ? sanitize_text_field( (string) $in[ $name ] ) : $default;
			};

			$fr_raw    = trim( $field( 'free_returns' ) );
			$selection = $field( 'selection_type', 'pick' );

			$plan_data[ $pid ] = array(
				'short_name'         => $field( 'short_name' ),
				'items_at_a_time'    => max( 1, (int) $field( 'items_at_a_time', '1' ) ),
				'borrows_per_period' => max( 0, (int) $field( 'borrows_per_period', '0' ) ),
				'period_days'        => max( 1, (int) $field( 'period_days', '30' ) ),
				'selection_type'     => in_array( $selection, array( 'pick', 'random' ), true ) ? $selection : 'pick',
				'duration_days'      => max( 0, (int) $field( 'duration_days', '0' ) ),
				'free_returns'       => '' === $fr_raw ? '' : max( 0, (int) $fr_raw ),
			);
		}
		$current['membership_plans'] = $plan_data;

		// Frontend strings.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized individually below.
		$raw_strings   = isset( $_POST['strings'] ) && is_array( $_POST['strings'] ) ? wp_unslash( $_POST['strings'] ) : array();
		$strings_saved = array();
		foreach ( array_keys( Itemlib_Plugin::string_defaults() ) as $key ) {
			$strings_saved[ $key ] = isset( $raw_strings[ $key ] ) && is_scalar( $raw_strings[ $key ] ) ? sanitize_text_field( (string) $raw_strings[ $key ] ) : '';
		}
		$current['strings'] = $strings_saved;

		// Email logo.
		$current['email_logo_url'] = isset( $_POST['email_logo_url'] ) && is_scalar( $_POST['email_logo_url'] ) ? esc_url_raw( wp_unslash( $_POST['email_logo_url'] ) ) : '';

		// Email templates.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized individually below.
		$raw_emails  = isset( $_POST['emails'] ) && is_array( $_POST['emails'] ) ? wp_unslash( $_POST['emails'] ) : array();
		$emails_data = array();
		foreach ( array_keys( Itemlib_Plugin::email_defaults() ) as $key ) {
			$subject = $raw_emails[ $key ]['subject'] ?? '';
			$body    = $raw_emails[ $key ]['body'] ?? '';

			$emails_data[ $key ] = array(
				'subject' => is_scalar( $subject ) ? sanitize_text_field( (string) $subject ) : '',
				'body'    => is_scalar( $body ) ? wp_kses_post( (string) $body ) : '',
			);
		}
		$current['emails'] = $emails_data;

		update_option( self::OPTION_KEY, $current, false );

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=itemlib-settings' );
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', $redirect ) );
		exit;
	}

	public function render(): void {
		include ITEMLIB_PLUGIN_DIR . 'admin/views/settings.php';
	}
}
