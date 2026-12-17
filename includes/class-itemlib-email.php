<?php
/**
 * Email notifications.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends the plugin's HTML emails.
 */
class Itemlib_Email {

	public static function send_new_checkout_admin( int $checkout_id, int $user_id, int $item_id, array $suggestions = array() ): void {
		$settings   = Itemlib_Plugin::get_settings();
		$to         = ! empty( $settings['admin_email'] ) ? $settings['admin_email'] : get_option( 'admin_email' );
		$singular   = Itemlib_Plugin::item_singular();
		$user       = get_userdata( $user_id );
		$user_name  = $user ? $user->display_name : __( 'Unknown user', 'sablecraft-item-library' );
		$user_email = $user ? $user->user_email : '';
		$admin_url  = admin_url( 'admin.php?page=itemlib-checkouts&action=edit&checkout_id=' . $checkout_id );

		if ( $item_id > 0 ) {
			$item  = get_post( $item_id );
			/* translators: 1: singular item name, 2: item ID. */
			$title = $item ? $item->post_title : sprintf( __( '%1$s #%2$d', 'sablecraft-item-library' ), $singular, $item_id );

			$tokens  = array(
				'{user_name}'  => esc_html( $user_name ),
				'{user_email}' => esc_html( $user_email ),
				'{item_title}' => esc_html( $title ),
				'{admin_url}'  => esc_url( $admin_url ),
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'new_checkout_pick', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'new_checkout_pick', 'body' ),    $tokens );
		} else {
			$suggestions_html = '';
			if ( ! empty( $suggestions ) ) {
				/* translators: %s: plural item name, e.g. "Kits". */
				$suggestions_html = '<p><strong>' . esc_html( sprintf( __( 'Suggested %s (fewest recent checkouts):', 'sablecraft-item-library' ), Itemlib_Plugin::item_plural() ) ) . '</strong></p><ul>';
				foreach ( $suggestions as $s ) {
					$last = ! empty( $s->last_returned )
						? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $s->last_returned ) ) )
						: esc_html__( 'Never returned', 'sablecraft-item-library' );
					$suggestions_html .= '<li>' . esc_html( $s->post_title ) . ' &mdash; ' . $last . '</li>';
				}
				$suggestions_html .= '</ul>';
			}

			$tokens  = array(
				'{user_name}'   => esc_html( $user_name ),
				'{user_email}'  => esc_html( $user_email ),
				'{suggestions}' => $suggestions_html,
				'{admin_url}'   => esc_url( $admin_url ),
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'new_checkout_mystery', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'new_checkout_mystery', 'body' ),    $tokens );
		}

		self::send( $to, $subject, $body );
	}

	public static function send_shipped_user( int $checkout_id, object $checkout ): void {
		$user = get_userdata( $checkout->user_id );
		if ( ! $user ) {
			return;
		}

		$singular  = Itemlib_Plugin::item_singular();
		$item      = $checkout->item_id > 0 ? get_post( $checkout->item_id ) : null;
		/* translators: %s: singular item name, e.g. "Kit". */
		$title     = $item ? $item->post_title : sprintf( __( 'Your %s', 'sablecraft-item-library' ), $singular );
		$notes_html = ! empty( $checkout->notes )
			? '<p>' . esc_html__( 'Notes from us:', 'sablecraft-item-library' ) . ' ' . esc_html( $checkout->notes ) . '</p>'
			: '';

		$tokens  = array(
			'{user_name}'  => esc_html( $user->display_name ),
			'{item_title}' => esc_html( $title ),
			'{site_name}'  => esc_html( get_option( 'blogname' ) ),
			'{notes}'      => $notes_html,
		);
		$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'shipped_user', 'subject' ), $tokens );
		$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'shipped_user', 'body' ),    $tokens );

		self::send( $user->user_email, $subject, $body );
	}

	public static function send_return_request_admin( int $checkout_id, int $user_id, string $item_title, bool $is_free, ?int $order_id ): void {
		$settings   = Itemlib_Plugin::get_settings();
		$to         = ! empty( $settings['admin_email'] ) ? $settings['admin_email'] : get_option( 'admin_email' );
		$user       = get_userdata( $user_id );
		$user_name  = $user ? $user->display_name : __( 'Unknown user', 'sablecraft-item-library' );
		$user_email = $user ? $user->user_email : '';
		$admin_url  = admin_url( 'admin.php?page=itemlib-checkouts&action=edit&checkout_id=' . $checkout_id );

		if ( $is_free ) {
			$tokens  = array(
				'{user_name}'  => esc_html( $user_name ),
				'{user_email}' => esc_html( $user_email ),
				'{item_title}' => esc_html( $item_title ),
				'{admin_url}'  => esc_url( $admin_url ),
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_admin_free', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_admin_free', 'body' ),    $tokens );
		} else {
			$order_link = '';
			if ( $order_id ) {
				$order_url  = Itemlib_Plugin::order_edit_url( $order_id );
				$order_link = '<p>' . sprintf(
					/* translators: 1: WooCommerce order number, 2: order edit URL. */
					__( 'A WooCommerce payment order has been created: <a href="%2$s">Order #%1$d</a>', 'sablecraft-item-library' ),
					$order_id,
					esc_url( $order_url )
				) . '</p>';
			} else {
				$order_link = '<p>' . esc_html__( 'Please contact the member to arrange payment before shipping a return label.', 'sablecraft-item-library' ) . '</p>'
					. '<p>' . esc_html__( 'Member email:', 'sablecraft-item-library' ) . ' <a href="mailto:' . esc_attr( $user_email ) . '">' . esc_html( $user_email ) . '</a></p>';
			}

			$tokens  = array(
				'{user_name}'  => esc_html( $user_name ),
				'{user_email}' => esc_html( $user_email ),
				'{item_title}' => esc_html( $item_title ),
				'{admin_url}'  => esc_url( $admin_url ),
				'{order_link}' => $order_link,
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_admin_paid', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_admin_paid', 'body' ),    $tokens );
		}

		self::send( $to, $subject, $body );
	}

	public static function send_return_request_user(
		int $checkout_id,
		object $checkout,
		string $item_title,
		bool $is_free,
		?int $order_id,
		int $returns_used,
		int $period_days,
		$free_limit
	): void {
		$user = get_userdata( $checkout->user_id );
		if ( ! $user ) {
			return;
		}

		$site_name = esc_html( get_option( 'blogname' ) );

		if ( $is_free ) {
			$tokens  = array(
				'{user_name}'  => esc_html( $user->display_name ),
				'{item_title}' => esc_html( $item_title ),
				'{site_name}'  => $site_name,
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_free', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_free', 'body' ),    $tokens );
		} elseif ( $order_id ) {
			$order        = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			$pay_url      = $order ? $order->get_checkout_payment_url() : '';
			$payment_info = $pay_url
				? '<p>' . sprintf(
					/* translators: 1: WooCommerce order number, 2: payment URL. */
					__( 'Please complete your payment for return shipping: <a href="%2$s">Pay for Order #%1$d</a>', 'sablecraft-item-library' ),
					$order_id,
					esc_url( $pay_url )
				) . '</p>'
				: '<p>' . sprintf(
					/* translators: %d: WooCommerce order number. */
					__( 'Your return shipping order reference is: <strong>#%d</strong>. Please complete payment to receive your label.', 'sablecraft-item-library' ),
					$order_id
				) . '</p>';

			$tokens  = array(
				'{user_name}'    => esc_html( $user->display_name ),
				'{item_title}'   => esc_html( $item_title ),
				'{site_name}'    => $site_name,
				'{period_days}'  => (string) $period_days,
				'{payment_info}' => $payment_info,
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_paid', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_paid', 'body' ),    $tokens );
		} else {
			$tokens  = array(
				'{user_name}'   => esc_html( $user->display_name ),
				'{item_title}'  => esc_html( $item_title ),
				'{site_name}'   => $site_name,
				'{period_days}' => (string) $period_days,
			);
			$subject = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_no_payment', 'subject' ), $tokens );
			$body    = Itemlib_Plugin::apply_tokens( Itemlib_Plugin::get_email_template( 'return_user_no_payment', 'body' ),    $tokens );
		}

		self::send( $user->user_email, $subject, $body );
	}

	/** Send a test email for the given email key using fictional data. Returns false for unknown keys. */
	public static function send_test( string $email_key, string $to ): bool {
		$singular  = Itemlib_Plugin::item_singular();
		$plural    = Itemlib_Plugin::item_plural();
		$site_name = esc_html( get_option( 'blogname' ) );
		$admin_url = admin_url( 'admin.php?page=itemlib-checkouts' );
		$fake_name = __( 'Testy McTestface', 'sablecraft-item-library' );
		/* translators: %s: singular item name, e.g. "Kit". */
		$fake_item = sprintf( __( 'The Amazing Test %s #42', 'sablecraft-item-library' ), $singular );

		$subject_tpl = __( '[TEST]', 'sablecraft-item-library' ) . ' ' . Itemlib_Plugin::get_email_template( $email_key, 'subject' );
		$body_tpl    = Itemlib_Plugin::get_email_template( $email_key, 'body' );

		switch ( $email_key ) {
			case 'new_checkout_pick':
				$tokens = array(
					'{user_name}'  => esc_html( $fake_name ),
					'{user_email}' => esc_html( $to ),
					'{item_title}' => esc_html( $fake_item ),
					'{admin_url}'  => esc_url( $admin_url ),
				);
				break;

			case 'new_checkout_mystery':
				/* translators: %s: plural item name, e.g. "Kits". */
				$suggestions_html = '<p><strong>' . esc_html( sprintf( __( 'Suggested %s (fewest recent checkouts):', 'sablecraft-item-library' ), $plural ) ) . '</strong></p>'
					. '<ul>'
					/* translators: %s: singular item name, e.g. "Kit". */
					. '<li>' . esc_html( sprintf( __( 'Totally Real %s Alpha', 'sablecraft-item-library' ), $singular ) ) . ' &mdash; 3 Jan 2025</li>'
					/* translators: %s: singular item name, e.g. "Kit". */
					. '<li>' . esc_html( sprintf( __( 'Definitely Exists %s Beta', 'sablecraft-item-library' ), $singular ) ) . ' &mdash; ' . esc_html__( 'Never returned', 'sablecraft-item-library' ) . '</li>'
					/* translators: %s: singular item name, e.g. "Kit". */
					. '<li>' . esc_html( sprintf( __( 'Fictional %s Gamma', 'sablecraft-item-library' ), $singular ) ) . ' &mdash; 15 Feb 2025</li>'
					. '</ul>';
				$tokens = array(
					'{user_name}'   => esc_html( $fake_name ),
					'{user_email}'  => esc_html( $to ),
					'{suggestions}' => $suggestions_html,
					'{admin_url}'   => esc_url( $admin_url ),
				);
				break;

			case 'shipped_user':
				$tokens = array(
					'{user_name}'  => esc_html( $fake_name ),
					'{item_title}' => esc_html( $fake_item ),
					'{site_name}'  => $site_name,
					'{notes}'      => '<p>' . esc_html__( 'Notes from us:', 'sablecraft-item-library' ) . ' ' . esc_html__( 'Handle with extreme care — it is very precious and completely fictional.', 'sablecraft-item-library' ) . '</p>',
				);
				break;

			case 'return_admin_free':
				$tokens = array(
					'{user_name}'  => esc_html( $fake_name ),
					'{user_email}' => esc_html( $to ),
					'{item_title}' => esc_html( $fake_item ),
					'{admin_url}'  => esc_url( $admin_url ),
				);
				break;

			case 'return_admin_paid':
				$tokens = array(
					'{user_name}'  => esc_html( $fake_name ),
					'{user_email}' => esc_html( $to ),
					'{item_title}' => esc_html( $fake_item ),
					'{admin_url}'  => esc_url( $admin_url ),
					'{order_link}' => '<p>' . sprintf(
						/* translators: %s: link to a fake order. */
						esc_html__( 'A WooCommerce payment order has been created: %s (fake test order)', 'sablecraft-item-library' ),
						'<a href="#">' . esc_html__( 'Order #9999', 'sablecraft-item-library' ) . '</a>'
					) . '</p>',
				);
				break;

			case 'return_user_free':
				$tokens = array(
					'{user_name}'  => esc_html( $fake_name ),
					'{item_title}' => esc_html( $fake_item ),
					'{site_name}'  => $site_name,
				);
				break;

			case 'return_user_paid':
				$tokens = array(
					'{user_name}'    => esc_html( $fake_name ),
					'{item_title}'   => esc_html( $fake_item ),
					'{site_name}'    => $site_name,
					'{period_days}'  => '30',
					'{payment_info}' => '<p>' . sprintf(
						/* translators: %s: link to a fake payment page. */
						esc_html__( 'Please complete your payment for return shipping: %s (fake test link)', 'sablecraft-item-library' ),
						'<a href="#">' . esc_html__( 'Pay for Order #9999', 'sablecraft-item-library' ) . '</a>'
					) . '</p>',
				);
				break;

			case 'return_user_no_payment':
				$tokens = array(
					'{user_name}'   => esc_html( $fake_name ),
					'{item_title}'  => esc_html( $fake_item ),
					'{site_name}'   => $site_name,
					'{period_days}' => '30',
				);
				break;

			default:
				return false;
		}

		$subject     = Itemlib_Plugin::apply_tokens( $subject_tpl, $tokens );
		$body        = Itemlib_Plugin::apply_tokens( $body_tpl, $tokens );
		$test_banner = '<div style="background:#fff3cd;border:2px dashed #ffa000;padding:12px 16px;margin-bottom:20px;border-radius:4px;font-size:.9rem;">'
			. '<strong>' . esc_html__( 'This is a test email', 'sablecraft-item-library' ) . '</strong> — ' . esc_html__( 'sent from Library Settings. All names, items, and details are completely fictional.', 'sablecraft-item-library' )
			. '</div>';

		self::send( $to, $subject, $test_banner . $body );
		return true;
	}

	private static function send( string $to, string $subject, string $body ): void {
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ) );
		wp_mail(
			$to,
			'[' . wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) . '] ' . wp_specialchars_decode( $subject, ENT_QUOTES ),
			self::wrap( $body )
		);
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'html_content_type' ) );
	}

	public static function html_content_type(): string {
		return 'text/html';
	}

	/**
	 * Wrap an email body in a minimal HTML document with the logo.
	 *
	 * @param string $body Email body HTML.
	 */
	private static function wrap( string $body ): string {
		$logo = Itemlib_Plugin::get_email_logo_html();
		return '<!DOCTYPE html><html><body style="font-family:sans-serif;color:#333;max-width:600px;margin:0 auto;">'
			. $logo
			. $body
			. '</body></html>';
	}

	/**
	 * Hooked to itemlib_checkout_created: notify the admin of a new request.
	 *
	 * @param int $checkout_id Checkout ID.
	 * @param int $user_id     Member user ID.
	 * @param int $item_id     Item ID (0 for mystery requests).
	 */
	public static function on_checkout_created( int $checkout_id, int $user_id, int $item_id ): void {
		$checkout    = Itemlib_Plugin::instance()->checkout;
		$suggestions = ( 0 === $item_id ) ? $checkout->get_mystery_suggestions( 3 ) : array();
		self::send_new_checkout_admin( $checkout_id, $user_id, $item_id, $suggestions );
	}

	/**
	 * Hooked to itemlib_checkout_status_changed: email the member when shipped.
	 *
	 * @param int    $checkout_id Checkout ID.
	 * @param string $old_status  Previous status.
	 * @param string $new_status  New status.
	 * @param object $checkout    Checkout row before the change.
	 */
	public static function on_status_changed( int $checkout_id, string $old_status, string $new_status, object $checkout ): void {
		if ( Itemlib_Checkout::STATUS_SHIPPED === $new_status ) {
			$fresh = Itemlib_Plugin::instance()->checkout->get( $checkout_id );
			self::send_shipped_user( $checkout_id, $fresh ?? $checkout );
		}
	}
}

// Hook emails to checkout events.
add_action( 'itemlib_checkout_created', array( 'Itemlib_Email', 'on_checkout_created' ), 10, 3 );
add_action( 'itemlib_checkout_status_changed', array( 'Itemlib_Email', 'on_status_changed' ), 10, 4 );
