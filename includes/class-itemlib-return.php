<?php
/**
 * Return label requests.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles members' "Request Return Label" button and paid return orders.
 */
class Itemlib_Return {

	/** @var Itemlib_Checkout */
	private $checkout;

	public function __construct( Itemlib_Checkout $checkout ) {
		$this->checkout = $checkout;
		add_action( 'wp_ajax_itemlib_request_return_label', array( $this, 'ajax_request_return' ) );
	}

	/** Count return requests made by a user within the last $period_days days. */
	public function count_returns_in_period( int $user_id, int $period_days ): int {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $period_days . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE user_id = %d AND return_requested_at >= %s',
				Itemlib_Database::get_table_name(),
				$user_id,
				$since
			)
		);
	}

	/** Returns true if the next return label is free for this user under the given plan. */
	public function is_free_return( int $user_id, array $plan_settings ): bool {
		$free_returns = $plan_settings['free_returns'] ?? '';
		if ( '' === (string) $free_returns ) {
			return true; // Unlimited free returns.
		}
		$free_returns = (int) $free_returns;
		if ( $free_returns === 0 ) {
			return false; // No free returns on this plan.
		}
		$period_days = max( 1, (int) ( $plan_settings['period_days'] ?? 30 ) );
		$used        = $this->count_returns_in_period( $user_id, $period_days );
		return $used < $free_returns;
	}

	/** AJAX handler for the "Request Return Label" button. */
	public function ajax_request_return(): void {
		check_ajax_referer( 'itemlib_request_checkout', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'sablecraft-item-library' ) ) );
		}

		$user_id     = get_current_user_id();
		$checkout_id = isset( $_POST['checkout_id'] ) ? absint( wp_unslash( $_POST['checkout_id'] ) ) : 0;

		if ( ! $checkout_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'sablecraft-item-library' ) ) );
		}

		$co = $this->checkout->get( $checkout_id );
		if ( ! $co || (int) $co->user_id !== $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Checkout not found.', 'sablecraft-item-library' ) ) );
		}

		if ( Itemlib_Checkout::STATUS_WITH_USER !== $co->status ) {
			wp_send_json_error( array( 'message' => __( 'This item is not currently eligible for a return request.', 'sablecraft-item-library' ) ) );
		}

		$plan_settings = Itemlib_Membership::get_user_plan_settings( $user_id );
		if ( ! $plan_settings ) {
			wp_send_json_error( array( 'message' => __( 'No active membership found.', 'sablecraft-item-library' ) ) );
		}

		$is_free    = $this->is_free_return( $user_id, $plan_settings );
		$singular   = Itemlib_Plugin::item_singular();
		$item       = $co->item_id > 0 ? get_post( $co->item_id ) : null;
		/* translators: %s: singular item name, e.g. "Kit". */
		$item_title = $item ? $item->post_title : sprintf( __( 'Your %s', 'sablecraft-item-library' ), $singular );
		$period_days = max( 1, (int) ( $plan_settings['period_days'] ?? 30 ) );
		$free_limit  = $plan_settings['free_returns'] ?? '';

		$note_text = $is_free ? __( 'Free return', 'sablecraft-item-library' ) : __( 'Paid return', 'sablecraft-item-library' );
		$order_id  = null;

		if ( ! $is_free ) {
			$settings            = Itemlib_Plugin::get_settings();
			$shipping_product_id = (int) ( $settings['return_shipping_product_id'] ?? 0 );
			if ( function_exists( 'wc_create_order' ) && $shipping_product_id > 0 ) {
				$order_id = $this->create_return_order( $user_id, $shipping_product_id, $checkout_id );
				if ( $order_id ) {
					/* translators: %d: WooCommerce order number. */
					$note_text = sprintf( __( 'Paid return — Order #%d', 'sablecraft-item-library' ), $order_id );
				}
			}
		}

		$this->checkout->update_status(
			$checkout_id,
			Itemlib_Checkout::STATUS_RETURN_REQUESTED,
			array(
				'admin_notes'     => $note_text,
				'return_order_id' => $order_id,
			)
		);

		$used_after = $this->count_returns_in_period( $user_id, $period_days );
		Itemlib_Email::send_return_request_admin( $checkout_id, $user_id, $item_title, $is_free, $order_id );
		Itemlib_Email::send_return_request_user( $checkout_id, $co, $item_title, $is_free, $order_id, $used_after, $period_days, $free_limit );

		if ( $is_free ) {
			$message = __( 'Return requested! We\'ll be in touch shortly to arrange collection.', 'sablecraft-item-library' );
		} elseif ( $order_id ) {
			$message = __( 'Return requested. As this is a paid return, please check your email for a payment link.', 'sablecraft-item-library' );
		} else {
			$message = __( 'Return requested. We\'ll be in touch shortly to arrange the return and any applicable charges.', 'sablecraft-item-library' );
		}

		wp_send_json_success( array( 'message' => $message ) );
	}

	/** Create a WooCommerce order for a paid return label. Returns order ID or null on failure. */
	private function create_return_order( int $user_id, int $product_id, int $checkout_id ): ?int {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		$order = wc_create_order( array( 'customer_id' => $user_id ) );
		if ( is_wp_error( $order ) ) {
			return null;
		}

		$order->add_product( $product, 1 );

		$user    = get_userdata( $user_id );
		$address = array(
			'first_name' => get_user_meta( $user_id, 'billing_first_name', true ) ?: ( $user ? $user->first_name : '' ),
			'last_name'  => get_user_meta( $user_id, 'billing_last_name', true ) ?: ( $user ? $user->last_name : '' ),
			'email'      => $user ? $user->user_email : '',
			'phone'      => get_user_meta( $user_id, 'billing_phone', true ),
			'address_1'  => get_user_meta( $user_id, 'billing_address_1', true ),
			'address_2'  => get_user_meta( $user_id, 'billing_address_2', true ),
			'city'       => get_user_meta( $user_id, 'billing_city', true ),
			'state'      => get_user_meta( $user_id, 'billing_state', true ),
			'postcode'   => get_user_meta( $user_id, 'billing_postcode', true ),
			'country'    => get_user_meta( $user_id, 'billing_country', true ),
		);
		$order->set_address( $address, 'billing' );

		/* translators: %d: library checkout ID. */
		$order->add_order_note( sprintf( __( 'Return shipping label for library checkout #%d.', 'sablecraft-item-library' ), $checkout_id ) );
		$order->calculate_totals();
		$order->set_status( 'pending', '', true );
		$order->save();

		return $order->get_id();
	}
}
