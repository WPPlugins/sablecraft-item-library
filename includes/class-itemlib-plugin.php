<?php
/**
 * Main plugin bootstrap and shared helpers.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Singleton that wires up all components.
 */
class Itemlib_Plugin {

	private static $instance = null;

	/** @var Itemlib_Post_Type */
	public $post_type;

	/** @var Itemlib_Checkout */
	public $checkout;

	/** @var Itemlib_Admin */
	public $admin;

	/** @var Itemlib_Reports */
	public $reports;

	/** @var Itemlib_Settings */
	public $settings;

	/** @var Itemlib_Frontend */
	public $frontend;

	/** @var Itemlib_Return */
	public $return_handler;

	/** @var Itemlib_My_Account */
	public $my_account;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Upgrade DB table if needed on every load.
		Itemlib_Database::maybe_upgrade();

		$this->post_type      = new Itemlib_Post_Type();
		$this->checkout       = new Itemlib_Checkout();
		$this->settings       = new Itemlib_Settings();
		$this->frontend       = new Itemlib_Frontend( $this->checkout );
		$this->return_handler = new Itemlib_Return( $this->checkout );
		$this->my_account     = new Itemlib_My_Account();

		if ( is_admin() ) {
			$this->admin   = new Itemlib_Admin( $this->checkout );
			$this->reports = new Itemlib_Reports();
		}

		// Flush rewrite rules once after an upgrade (after the CPT and endpoint are registered).
		add_action( 'init', array( 'Itemlib_Upgrade', 'maybe_flush_rewrite_rules' ), 99 );

		add_action( 'admin_notices', array( $this, 'dependency_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ITEMLIB_PLUGIN_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/** Whether WooCommerce is active. */
	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/** Whether WooCommerce Memberships is active. */
	public static function is_memberships_active(): bool {
		return function_exists( 'wc_memberships' ) && function_exists( 'wc_memberships_get_user_active_memberships' );
	}

	/**
	 * Admin notices for missing dependencies and a failed data migration.
	 * Shown on the Plugins screen and Library pages only (Guideline 11).
	 */
	public function dependency_notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		$on_page = ( $screen && 'plugins' === $screen->id )
			|| 0 === strpos( $page, 'itemlib-' )
			|| ( $screen && Itemlib_Post_Type::POST_TYPE === $screen->post_type );

		if ( ! $on_page ) {
			return;
		}

		if ( get_option( Itemlib_Upgrade::ERROR_OPTION ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Item Library:', 'sablecraft-item-library' ),
				esc_html__( 'Your existing library data could not be fully migrated to the new 2.0 format. Your old data has not been changed or deleted. The migration will be retried automatically; if this message persists, check that the database user can rename or create tables and contact support.', 'sablecraft-item-library' )
			);
		}

		if ( get_option( Itemlib_Upgrade::INSTALL_ERROR_OPTION ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Item Library:', 'sablecraft-item-library' ),
				esc_html__( 'The checkouts database table could not be created, so members cannot borrow items yet. This will be retried automatically; if this message persists, check that the database user can create tables.', 'sablecraft-item-library' )
			);
		}

		if ( ! self::is_woocommerce_active() ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Item Library:', 'sablecraft-item-library' ),
				esc_html__( 'WooCommerce is not active. Item Library needs WooCommerce and WooCommerce Memberships to let members borrow items.', 'sablecraft-item-library' )
			);
			return;
		}

		if ( ! self::is_memberships_active() ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Item Library:', 'sablecraft-item-library' ),
				esc_html__( 'WooCommerce Memberships is not active. Members cannot borrow items until it is installed and activated, and at least one membership plan is enabled under Library → Settings.', 'sablecraft-item-library' )
			);
		}
	}

	/**
	 * Add Settings and Help links to the plugin's row on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 */
	public function plugin_action_links( array $links ): array {
		$extra = array(
			'settings' => sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=itemlib-settings' ) ),
				esc_html__( 'Settings', 'sablecraft-item-library' )
			),
			'help'     => sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=itemlib-help' ) ),
				esc_html__( 'Help', 'sablecraft-item-library' )
			),
		);
		return array_merge( $extra, $links );
	}

	/**
	 * Admin edit URL for a WooCommerce order (works with and without HPOS).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function order_edit_url( int $order_id ): string {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'get_order_admin_edit_url' ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( $order_id );
		}
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return $order->get_edit_order_url();
			}
		}
		return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
	}

	/**
	 * Escape a core-generated <img> tag (e.g. from get_the_post_thumbnail()),
	 * keeping responsive-image attributes.
	 *
	 * @param string $html Image HTML.
	 */
	public static function kses_image( string $html ): string {
		$attrs = array_fill_keys(
			array( 'src', 'srcset', 'sizes', 'alt', 'class', 'width', 'height', 'loading', 'decoding', 'fetchpriority', 'title', 'style' ),
			true
		);
		return wp_kses( $html, array( 'img' => $attrs ) );
	}

	/** Convenience: get plugin settings option. */
	public static function get_settings(): array {
		$settings = get_option( Itemlib_Settings::OPTION_KEY, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Merge and save settings.
	 *
	 * @param array $new Settings to merge in.
	 */
	public static function update_settings( array $new ): void {
		$current = self::get_settings();
		update_option( Itemlib_Settings::OPTION_KEY, array_merge( $current, $new ), false );
	}

	/** Return configured singular item name. */
	public static function item_singular(): string {
		$s = self::get_settings();
		return ! empty( $s['item_singular'] ) ? $s['item_singular'] : __( 'Item', 'sablecraft-item-library' );
	}

	/** Return configured plural item name. */
	public static function item_plural(): string {
		$s = self::get_settings();
		return ! empty( $s['item_plural'] ) ? $s['item_plural'] : __( 'Items', 'sablecraft-item-library' );
	}

	/**
	 * Replace {item}, {items}, {item_lower}, {items_lower}, and any extra tokens in a template.
	 *
	 * @param string $template Raw string with {token} placeholders.
	 * @param array  $tokens   Additional key→value pairs (keys must include braces, e.g. '{login}').
	 */
	public static function apply_tokens( string $template, array $tokens = array() ): string {
		$singular = self::item_singular();
		$plural   = self::item_plural();
		$all      = array_merge( array(
			'{item}'        => $singular,
			'{items}'       => $plural,
			'{item_lower}'  => strtolower( $singular ),
			'{items_lower}' => strtolower( $plural ),
		), $tokens );
		return str_replace( array_keys( $all ), array_values( $all ), $template );
	}

	/**
	 * Default values for all customizable frontend strings (may contain tokens).
	 * Translators: keep the {tokens} in braces exactly as they are.
	 */
	public static function string_defaults(): array {
		return array(
			'browse_title_pick'    => __( 'Browse Available {items}', 'sablecraft-item-library' ),
			'browse_title_mystery' => __( 'Request a Mystery {item}', 'sablecraft-item-library' ),
			'mystery_subtext'      => __( "We'll hand-pick something great for you!", 'sablecraft-item-library' ),
			'mystery_button'       => __( 'Request a Mystery {item}', 'sablecraft-item-library' ),
			'request_button'       => __( 'Request This {item}', 'sablecraft-item-library' ),
			'no_items_guest'       => __( 'No {items_lower} are available right now. Check back soon!', 'sablecraft-item-library' ),
			'no_items_member'      => __( 'No {items_lower} are available for your membership right now. Please check back soon!', 'sablecraft-item-library' ),
			'read_more'            => __( 'Read more', 'sablecraft-item-library' ),
			'overlay_checked_out'  => __( 'Checked Out', 'sablecraft-item-library' ),
			'overlay_back_soon'    => __( 'Back soon', 'sablecraft-item-library' ),
			'members_only'         => __( 'Members only', 'sablecraft-item-library' ),
			'my_checkouts_title'   => __( 'My {items}', 'sablecraft-item-library' ),
			'my_checkouts_empty'   => __( 'You have no {items_lower} checked out at the moment.', 'sablecraft-item-library' ),
			'my_checkouts_history' => __( 'See full {item_lower} history', 'sablecraft-item-library' ),
			'due_unlimited'        => __( 'No rush', 'sablecraft-item-library' ),
			'overdue_label'        => __( '(overdue)', 'sablecraft-item-library' ),
			'return_button'        => __( 'Request Return Label', 'sablecraft-item-library' ),
			'not_logged_in'        => __( 'Please {login} to browse the library.', 'sablecraft-item-library' ),
			'no_membership'        => __( 'You need an active membership to borrow items from the library.', 'sablecraft-item-library' ),
			'success_pick'         => __( 'Your request has been submitted! We will ship your {item_lower} soon.', 'sablecraft-item-library' ),
			'success_mystery'      => __( 'Your mystery {item_lower} request has been submitted! We will be in touch shortly.', 'sablecraft-item-library' ),
			'limit_active'         => __( "You've now reached your simultaneous checkout limit.", 'sablecraft-item-library' ),
			'limit_period'         => __( "You've used all your borrows for this period.", 'sablecraft-item-library' ),
			'loading'              => __( 'Loading…', 'sablecraft-item-library' ),
			'requesting'           => __( 'Requesting…', 'sablecraft-item-library' ),
			'requested'            => __( 'Requested!', 'sablecraft-item-library' ),
			'returning'            => __( 'Requesting…', 'sablecraft-item-library' ),
			'js_error'             => __( 'An error occurred. Please try again.', 'sablecraft-item-library' ),
			'loading_items'        => __( 'Loading {items}…', 'sablecraft-item-library' ),
		);
	}

	/** Return a customizable frontend string with tokens applied, falling back to the built-in default. */
	public static function get_string( string $key, array $extra_tokens = array() ): string {
		$s      = self::get_settings();
		$custom = $s['strings'][ $key ] ?? '';
		$raw    = '' !== trim( $custom ) ? $custom : ( self::string_defaults()[ $key ] ?? '' );
		return self::apply_tokens( $raw, $extra_tokens );
	}

	/**
	 * Default email templates keyed by email slug → ['subject' => …, 'body' => …].
	 * Translators: keep the {tokens} in braces and the HTML tags exactly as they are.
	 */
	public static function email_defaults(): array {
		return array(
			'new_checkout_pick' => array(
				'subject' => __( 'New {item} Request: {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p><strong>{user_name}</strong> ({user_email}) has requested to borrow a {item}.</p>\n<p><strong>{item}:</strong> {item_title}</p>\n<p><a href=\"{admin_url}\">View / manage this request</a></p>", 'sablecraft-item-library' ),
			),
			'new_checkout_mystery' => array(
				'subject' => __( 'New Mystery {item} Request', 'sablecraft-item-library' ),
				'body'    => __( "<p><strong>{user_name}</strong> ({user_email}) has requested a mystery {item}.</p>\n{suggestions}\n<p><a href=\"{admin_url}\">View / manage this request</a></p>", 'sablecraft-item-library' ),
			),
			'shipped_user' => array(
				'subject' => __( 'Your {item} is on its way: {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p>Hi {user_name},</p>\n<p>Great news! Your {item} <strong>{item_title}</strong> has been shipped and is on its way to you.</p>\n{notes}\n<p>Please take good care of it and return it when you are done.</p>\n<p>Thanks,<br>{site_name}</p>", 'sablecraft-item-library' ),
			),
			'return_admin_free' => array(
				'subject' => __( 'Return Requested: {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p><strong>{user_name}</strong> ({user_email}) has requested to return <strong>{item_title}</strong>.</p>\n<p>This is a <strong>free return</strong>. Please arrange a return shipping label for the member.</p>\n<p><a href=\"{admin_url}\">View checkout</a></p>", 'sablecraft-item-library' ),
			),
			'return_admin_paid' => array(
				'subject' => __( 'Return Requested (Payment Required): {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p><strong>{user_name}</strong> ({user_email}) has requested to return <strong>{item_title}</strong>.</p>\n<p>This is a <strong>paid return</strong> — the member has used all their free return labels for this period.</p>\n{order_link}\n<p><a href=\"{admin_url}\">View checkout</a></p>", 'sablecraft-item-library' ),
			),
			'return_user_free' => array(
				'subject' => __( 'Return Request Received — {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p>Hi {user_name},</p>\n<p>We've received your request to return <strong>{item_title}</strong>. We'll be in touch shortly to send you a prepaid return label.</p>\n<p>Thanks,<br>{site_name}</p>", 'sablecraft-item-library' ),
			),
			'return_user_paid' => array(
				'subject' => __( 'Return Shipping Payment Required — {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p>Hi {user_name},</p>\n<p>We've received your request to return <strong>{item_title}</strong>.</p>\n<p>As you've used all your free return labels for this {period_days}-day period, return shipping requires a payment.</p>\n{payment_info}\n<p>Thanks,<br>{site_name}</p>", 'sablecraft-item-library' ),
			),
			'return_user_no_payment' => array(
				'subject' => __( 'Return Request Received — {item_title}', 'sablecraft-item-library' ),
				'body'    => __( "<p>Hi {user_name},</p>\n<p>We've received your request to return <strong>{item_title}</strong>.</p>\n<p>As you've used all your free return labels for this {period_days}-day period, there will be a charge for return shipping. We'll be in touch shortly to discuss the details and arrange collection.</p>\n<p>Thanks,<br>{site_name}</p>", 'sablecraft-item-library' ),
			),
		);
	}

	/** Return a customizable email subject or body, falling back to the built-in default. */
	public static function get_email_template( string $email_key, string $field ): string {
		$s      = self::get_settings();
		$custom = $s['emails'][ $email_key ][ $field ] ?? '';
		if ( '' !== trim( $custom ) ) {
			return $custom;
		}
		return self::email_defaults()[ $email_key ][ $field ] ?? '';
	}

	/** Build the logo block for HTML emails. Uses saved URL or auto-detects the site's custom logo. */
	public static function get_email_logo_html(): string {
		$s        = self::get_settings();
		$logo_url = trim( $s['email_logo_url'] ?? '' );

		if ( '' === $logo_url ) {
			// Standard WordPress custom logo (attachment ID → URL).
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id > 0 ) {
				$src = wp_get_attachment_image_url( $logo_id, 'medium' );
				if ( $src ) {
					$logo_url = $src;
				}
			}
		}

		if ( '' === $logo_url ) {
			// Flatsome and some other themes store the logo as a direct URL string.
			$theme_logo = get_theme_mod( 'logo' );
			if ( $theme_logo && is_string( $theme_logo ) ) {
				$logo_url = $theme_logo;
			}
		}

		if ( '' === $logo_url ) {
			// Last resort: WordPress site icon.
			$icon = get_site_icon_url( 200 );
			if ( $icon ) {
				$logo_url = $icon;
			}
		}

		if ( ! $logo_url ) {
			return '';
		}

		return '<div style="text-align:center;padding:20px 0 10px;">'
			. '<a href="' . esc_url( home_url() ) . '" style="display:inline-block;">'
			. '<img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( get_option( 'blogname' ) ) . '" style="max-width:200px;height:auto;display:block;margin:0 auto;">'
			. '</a>'
			. '</div>';
	}
}
