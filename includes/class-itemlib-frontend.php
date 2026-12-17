<?php
/**
 * Front end: [sablecraft_item_library] shortcode and member AJAX endpoints.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the library grid / My Items and handles checkout requests.
 */
class Itemlib_Frontend {

	/** Shortcode that renders the library. */
	const SHORTCODE = 'sablecraft_item_library';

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

		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Render the library content — available to guests and members.
		// No nonce required: read-only, user context resolved from the login cookie.
		add_action( 'wp_ajax_itemlib_render_library', array( $this, 'ajax_render_library' ) );
		add_action( 'wp_ajax_nopriv_itemlib_render_library', array( $this, 'ajax_render_library' ) );

		// Sensitive write/read actions — nonce required, logged-in only.
		add_action( 'wp_ajax_itemlib_request_checkout', array( $this, 'ajax_request_checkout' ) );
		add_action( 'wp_ajax_itemlib_get_my_checkouts', array( $this, 'ajax_get_my_checkouts' ) );
	}

	public function enqueue_assets(): void {
		if ( ! is_singular() ) {
			return;
		}
		global $post;

		$on_shortcode_page = $post && has_shortcode( $post->post_content, self::SHORTCODE );
		$on_my_account_page = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( Itemlib_My_Account::ENDPOINT );

		if ( ! $on_shortcode_page && ! $on_my_account_page ) {
			return;
		}

		wp_enqueue_style( 'itemlib-public', ITEMLIB_PLUGIN_URL . 'public/css/public.css', array(), ITEMLIB_VERSION );
		wp_enqueue_script( 'itemlib-public', ITEMLIB_PLUGIN_URL . 'public/js/public.js', array( 'jquery' ), ITEMLIB_VERSION, true );

		$labels = Itemlib_Checkout::status_labels();
		$data   = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'itemSingular' => Itemlib_Plugin::item_singular(),
			'itemPlural'   => Itemlib_Plugin::item_plural(),
			'strings'      => array(
				'loading'         => Itemlib_Plugin::get_string( 'loading' ),
				'requesting'      => Itemlib_Plugin::get_string( 'requesting' ),
				'requested'       => Itemlib_Plugin::get_string( 'requested' ),
				'returning'       => Itemlib_Plugin::get_string( 'returning' ),
				'error'           => Itemlib_Plugin::get_string( 'js_error' ),
				'returnRequested' => $labels[ Itemlib_Checkout::STATUS_RETURN_REQUESTED ],
			),
		);

		// My Account is behind a login wall and not cached — safe to embed a static nonce.
		if ( $on_my_account_page && ! $on_shortcode_page ) {
			$data['staticNonce'] = wp_create_nonce( 'itemlib_request_checkout' );
		}

		wp_localize_script( 'itemlib-public', 'itemlibPublic', $data );
	}

	/**
	 * Shortcode callback: outputs only a cacheable placeholder div.
	 * Actual content is injected by JS via ajax_render_library().
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 */
	public function render_shortcode( $atts ): string {
		return '<div class="itemlib-library-root" aria-live="polite">'
			. '<div class="itemlib-spinner-wrap">'
			. '<span class="itemlib-spinner" aria-hidden="true"></span>'
			. '<span class="itemlib-spinner-label">'
			. esc_html( Itemlib_Plugin::get_string( 'loading_items' ) )
			. '</span>'
			. '</div>'
			. '</div>';
	}

	/**
	 * AJAX (logged-in and guests): render the full library HTML and return it with a fresh nonce.
	 * Read-only: it changes nothing, so no nonce is required (the page itself may be cached).
	 */
	public function ajax_render_library(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only endpoint; URL is only used as a login redirect and validated below.
		$page_url = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
		$page_url = $page_url ? wp_validate_redirect( $page_url, '' ) : '';

		wp_send_json_success(
			array(
				'html'  => $this->render_library_html( $page_url ),
				'nonce' => wp_create_nonce( 'itemlib_request_checkout' ),
			)
		);
	}

	/**
	 * Build and return the full library HTML for the current user.
	 *
	 * @param string $page_url Page the shortcode is on (used for the login link).
	 */
	private function render_library_html( string $page_url = '' ): string {
		$settings         = Itemlib_Plugin::get_settings();
		$itemlib_singular = Itemlib_Plugin::item_singular();
		$itemlib_plural   = Itemlib_Plugin::item_plural();
		$itemlib_checkout = $this->checkout;

		if ( ! is_user_logged_in() ) {
			if ( ! empty( $settings['guest_browse_enabled'] ) ) {
				$raw_header = ! empty( $settings['guest_browse_header'] )
					? $settings['guest_browse_header']
					: __( "Here's the [items] available to members", 'sablecraft-item-library' );

				// Plain text; escaped in the view.
				$itemlib_guest_header  = str_replace( '[items]', strtolower( $itemlib_plural ), $raw_header );
				$itemlib_plan_settings = null;
				$itemlib_user_id       = 0;
				$itemlib_can_request   = 'no_membership';
				$itemlib_guest_mode    = true;
				$itemlib_user_plan_id  = 0;

				ob_start();
				include ITEMLIB_PLUGIN_DIR . 'public/views/browse-items.php';
				return (string) ob_get_clean();
			}

			$login_url  = wp_login_url( $page_url ? $page_url : home_url( '/' ) );
			$login_link = '<a href="' . esc_url( $login_url ) . '">' . esc_html__( 'log in', 'sablecraft-item-library' ) . '</a>';
			$message    = Itemlib_Plugin::get_string(
				'not_logged_in',
				array(
					'{login}'     => $login_link,
					'{login_url}' => esc_url( $login_url ),
				)
			);
			return '<p class="itemlib-notice itemlib-notice--info">' . wp_kses( $message, array( 'a' => array( 'href' => array() ) ) ) . '</p>';
		}

		$itemlib_user_id       = get_current_user_id();
		$itemlib_plan_settings = Itemlib_Membership::get_user_plan_settings( $itemlib_user_id );

		if ( ! $itemlib_plan_settings ) {
			return '<p class="itemlib-notice itemlib-notice--info">' . esc_html( Itemlib_Plugin::get_string( 'no_membership' ) ) . '</p>';
		}

		$itemlib_user_plan_id = $this->resolve_user_plan_id( $itemlib_user_id );
		$itemlib_can_request  = $itemlib_checkout->can_user_checkout( $itemlib_user_id );
		$itemlib_guest_mode   = false;
		$itemlib_guest_header = '';

		ob_start();
		include ITEMLIB_PLUGIN_DIR . 'public/views/browse-items.php';
		include ITEMLIB_PLUGIN_DIR . 'public/views/my-checkouts.php';
		return (string) ob_get_clean();
	}

	/**
	 * ID of the user's first active membership plan that is enabled for the library.
	 *
	 * @param int $user_id User ID.
	 */
	private function resolve_user_plan_id( int $user_id ): int {
		if ( ! Itemlib_Plugin::is_memberships_active() ) {
			return 0;
		}
		$plan_map = Itemlib_Plugin::get_settings()['membership_plans'] ?? array();
		foreach ( wc_memberships_get_user_active_memberships( $user_id ) as $membership ) {
			if ( isset( $plan_map[ $membership->get_plan_id() ] ) ) {
				return (int) $membership->get_plan_id();
			}
		}
		return 0;
	}

	/** AJAX handler for checkout requests from the frontend. */
	public function ajax_request_checkout(): void {
		check_ajax_referer( 'itemlib_request_checkout', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'sablecraft-item-library' ) ) );
		}

		$user_id = get_current_user_id();
		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		$plan_settings = Itemlib_Membership::get_user_plan_settings( $user_id );
		if ( ! $plan_settings ) {
			wp_send_json_error( array( 'message' => __( 'No active membership.', 'sablecraft-item-library' ) ) );
		}

		$plan_id_resolved = $this->resolve_user_plan_id( $user_id );

		$selection_type = $plan_settings['selection_type'];
		if ( 'pick' === $selection_type ) {
			if ( ! $item_id ) {
				wp_send_json_error( array( 'message' => __( 'No item selected.', 'sablecraft-item-library' ) ) );
			}
			$item = get_post( $item_id );
			if ( ! $item || Itemlib_Post_Type::POST_TYPE !== $item->post_type || 'publish' !== $item->post_status ) {
				wp_send_json_error( array( 'message' => __( 'Invalid item.', 'sablecraft-item-library' ) ) );
			}
			if ( $plan_id_resolved ) {
				$restricted = get_post_meta( $item_id, Itemlib_Post_Type::META_RESTRICTED_PLANS, true );
				if ( ! empty( $restricted ) && ! in_array( (string) $plan_id_resolved, array_map( 'strval', (array) $restricted ), true ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: singular item name in lower case, e.g. "kit". */
								__( 'This %s is not available for your membership plan.', 'sablecraft-item-library' ),
								strtolower( Itemlib_Plugin::item_singular() )
							),
						)
					);
				}
			}
			if ( ! $this->is_item_available( $item_id ) ) {
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: singular item name in lower case, e.g. "kit". */
							__( 'This %s has just been reserved by someone else. Please choose another.', 'sablecraft-item-library' ),
							strtolower( Itemlib_Plugin::item_singular() )
						),
					)
				);
			}
		} else {
			$item_id = 0;
		}

		$can = $this->checkout->can_user_checkout( $user_id );
		if ( true !== $can ) {
			wp_send_json_error( array( 'message' => $this->checkout->checkout_error_message( $can ) ) );
		}

		$checkout_id = $this->checkout->create( $user_id, $item_id, $plan_id_resolved, $selection_type );
		if ( ! $checkout_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not create checkout. Please try again.', 'sablecraft-item-library' ) ) );
		}

		$can_check        = $this->checkout->can_user_checkout( $user_id );
		$can_request_more = true === $can_check;

		$limit_reached_messages = array(
			'limit_active' => Itemlib_Plugin::get_string( 'limit_active' ),
			'limit_period' => Itemlib_Plugin::get_string( 'limit_period' ),
		);

		wp_send_json_success(
			array(
				'message'          => 'random' === $selection_type
					? Itemlib_Plugin::get_string( 'success_mystery' )
					: Itemlib_Plugin::get_string( 'success_pick' ),
				'checkout_id'      => $checkout_id,
				'can_request_more' => $can_request_more,
				'limit_message'    => $can_request_more ? '' : ( $limit_reached_messages[ $can_check ] ?? '' ),
			)
		);
	}

	/** AJAX: return the rendered My Checkouts section HTML. */
	public function ajax_get_my_checkouts(): void {
		check_ajax_referer( 'itemlib_request_checkout', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error();
		}

		$itemlib_user_id  = get_current_user_id();
		$itemlib_checkout = $this->checkout;
		$itemlib_singular = Itemlib_Plugin::item_singular();
		$itemlib_plural   = Itemlib_Plugin::item_plural();

		ob_start();
		include ITEMLIB_PLUGIN_DIR . 'public/views/my-checkouts.php';
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * Whether an item has no active checkout.
	 *
	 * @param int $item_id Item ID.
	 */
	private function is_item_available( int $item_id ): bool {
		global $wpdb;
		$active = Itemlib_Checkout::ACTIVE_STATUSES;
		$ph     = implode( ',', array_fill( 0, count( $active ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE item_id = %d AND status IN ({$ph})",
				array_merge( array( Itemlib_Database::get_table_name(), $item_id ), $active )
			)
		);
		// phpcs:enable
		return 0 === $count;
	}
}
