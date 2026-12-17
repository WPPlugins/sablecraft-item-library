<?php
/**
 * Admin view: Library → Settings.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

$itemlib_settings    = Itemlib_Plugin::get_settings();
$itemlib_plans       = Itemlib_Membership::get_all_plans();
$itemlib_plan_saved  = $itemlib_settings['membership_plans'] ?? array();
$itemlib_thresholds  = ! empty( $itemlib_settings['long_out_thresholds'] ) ? implode( ', ', $itemlib_settings['long_out_thresholds'] ) : '30, 60, 90';
$itemlib_active_tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only.
if ( ! in_array( $itemlib_active_tab, array( 'general', 'strings', 'emails' ), true ) ) {
	$itemlib_active_tab = 'general';
}
$itemlib_tab_url = function ( string $itemlib_tab ): string {
	return add_query_arg( array( 'page' => 'itemlib-settings', 'tab' => $itemlib_tab ), admin_url( 'admin.php' ) );
};
$itemlib_str_defaults = Itemlib_Plugin::string_defaults();
$itemlib_em_defaults  = Itemlib_Plugin::email_defaults();
$itemlib_saved_str    = $itemlib_settings['strings'] ?? array();
$itemlib_saved_em     = $itemlib_settings['emails']  ?? array();
?>
<div class="wrap itemlib-wrap">
	<h1><?php esc_html_e( 'Library Settings', 'sablecraft-item-library' ); ?></h1>

	<?php if ( isset( $_GET['updated'] ) && '1' === sanitize_key( wp_unslash( $_GET['updated'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only. ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'sablecraft-item-library' ); ?></p></div>
	<?php endif; ?>

	<nav class="nav-tab-wrapper" style="margin-bottom:0">
		<a href="<?php echo esc_url( $itemlib_tab_url( 'general' ) ); ?>" class="nav-tab<?php echo 'general' === $itemlib_active_tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'General', 'sablecraft-item-library' ); ?></a>
		<a href="<?php echo esc_url( $itemlib_tab_url( 'strings' ) ); ?>" class="nav-tab<?php echo 'strings' === $itemlib_active_tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Frontend Text', 'sablecraft-item-library' ); ?></a>
		<a href="<?php echo esc_url( $itemlib_tab_url( 'emails' ) ); ?>"  class="nav-tab<?php echo 'emails'  === $itemlib_active_tab ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Emails', 'sablecraft-item-library' ); ?></a>
	</nav>

	<div style="background:#fff;border:1px solid #c3c4c7;border-top:none;padding:1.5em 2em 1em">

	<form method="post" action="<?php echo esc_url( add_query_arg( array( 'page' => 'itemlib-settings', 'tab' => $itemlib_active_tab ), admin_url( 'admin.php' ) ) ); ?>">
		<?php wp_nonce_field( 'itemlib_save_settings', 'itemlib_settings_nonce' ); ?>

		<?php /* ==================== TAB 1: GENERAL ==================== */ ?>
		<div id="itemlib-tab-general"<?php echo 'general' !== $itemlib_active_tab ? ' style="display:none"' : ''; ?>>

		<h2><?php esc_html_e( 'General', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="item_singular"><?php esc_html_e( 'Item Name (singular)', 'sablecraft-item-library' ); ?></label></th>
				<td><input type="text" id="item_singular" name="item_singular" value="<?php echo esc_attr( $itemlib_settings['item_singular'] ?? 'Item' ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'e.g. Kit', 'sablecraft-item-library' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="item_plural"><?php esc_html_e( 'Item Name (plural)', 'sablecraft-item-library' ); ?></label></th>
				<td><input type="text" id="item_plural" name="item_plural" value="<?php echo esc_attr( $itemlib_settings['item_plural'] ?? 'Items' ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'e.g. Kits', 'sablecraft-item-library' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="admin_email"><?php esc_html_e( 'Admin Notification Email', 'sablecraft-item-library' ); ?></label></th>
				<td><input type="email" id="admin_email" name="admin_email" value="<?php echo esc_attr( $itemlib_settings['admin_email'] ?? '' ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'Leave blank to use the site admin email.', 'sablecraft-item-library' ); ?></p></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Guest / Non-Member Browse', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable guest browse', 'sablecraft-item-library' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="guest_browse_enabled" value="1" <?php checked( ! empty( $itemlib_settings['guest_browse_enabled'] ) ); ?>>
						<?php
						/* translators: %s: plural item name in lower case, e.g. "kits". */
						echo esc_html( sprintf( __( 'Show available %s to visitors who are not logged in (read-only, no request buttons)', 'sablecraft-item-library' ), strtolower( Itemlib_Plugin::item_plural() ) ) );
						?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="guest_browse_header"><?php esc_html_e( 'Guest browse header', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<input type="text" id="guest_browse_header" name="guest_browse_header"
						value="<?php echo esc_attr( $itemlib_settings['guest_browse_header'] ?? '' ); ?>"
						class="large-text"
						placeholder="<?php esc_attr_e( "Here's the [items] available to members", 'sablecraft-item-library' ); ?>">
					<p class="description"><?php esc_html_e( 'Use [items] to insert the plural item name. Leave blank to show no header.', 'sablecraft-item-library' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Report Thresholds', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="long_out_thresholds"><?php esc_html_e( 'Long-out bands (days)', 'sablecraft-item-library' ); ?></label></th>
				<td><input type="text" id="long_out_thresholds" name="long_out_thresholds" value="<?php echo esc_attr( $itemlib_thresholds ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'Comma-separated day counts for the long-out report, e.g. 30, 60, 90', 'sablecraft-item-library' ); ?></p></td>
			</tr>
		</table>

		<?php if ( function_exists( 'wc_get_products' ) ) : ?>
		<h2><?php esc_html_e( 'Returns', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="return_shipping_product_id"><?php esc_html_e( 'Return shipping product', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<?php
					$itemlib_saved_product_id = (int) ( $itemlib_settings['return_shipping_product_id'] ?? 0 );
					$itemlib_saved_product    = $itemlib_saved_product_id > 0 ? wc_get_product( $itemlib_saved_product_id ) : null;
					?>
					<div style="max-width:420px">
						<select id="return_shipping_product_id" name="return_shipping_product_id">
							<option value=""></option>
							<?php if ( $itemlib_saved_product ) : ?>
								<?php $itemlib_saved_price = html_entity_decode( wp_strip_all_tags( wc_price( $itemlib_saved_product->get_price() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); ?>
								<option value="<?php echo (int) $itemlib_saved_product_id; ?>" selected>
									<?php echo esc_html( $itemlib_saved_product->get_name() . ' (' . $itemlib_saved_price . ')' ); ?>
								</option>
							<?php endif; ?>
						</select>
					</div>
					<p class="description"><?php esc_html_e( 'When a paid return is requested, a WooCommerce order containing this product will be automatically created for the member to pay.', 'sablecraft-item-library' ); ?></p>
				</td>
			</tr>
		</table>
		<?php else : ?>
		<input type="hidden" name="return_shipping_product_id" value="0">
		<?php endif; ?>

		<h2><?php esc_html_e( 'Membership Plan Settings', 'sablecraft-item-library' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Enable a plan to allow its members to use the library. Leave unchecked to exclude a plan.', 'sablecraft-item-library' ); ?></p>

		<?php if ( empty( $itemlib_plans ) ) : ?>
			<p><?php esc_html_e( 'No WooCommerce Membership plans found. Please create plans first.', 'sablecraft-item-library' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed itemlib-plan-table">
				<thead>
					<tr>
						<th style="width:30px"><?php esc_html_e( 'On', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Short name', 'sablecraft-item-library' ); ?><br><small style="font-weight:400"><?php esc_html_e( 'Shown to guests on restricted items', 'sablecraft-item-library' ); ?></small></th>
						<th><?php esc_html_e( 'Selection', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Items at a time', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Borrows per period (0=unlimited)', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Period (days)', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Duration (days, 0=unlimited)', 'sablecraft-item-library' ); ?></th>
						<th><?php esc_html_e( 'Free returns per period', 'sablecraft-item-library' ); ?><br><small style="font-weight:400"><?php esc_html_e( 'blank = unlimited', 'sablecraft-item-library' ); ?></small></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $itemlib_plans as $itemlib_plan ) :
					$itemlib_pid = $itemlib_plan->get_id();
					$itemlib_ps  = $itemlib_plan_saved[ $itemlib_pid ] ?? Itemlib_Membership::default_plan_settings();
					$itemlib_on  = isset( $itemlib_plan_saved[ $itemlib_pid ] );
					$itemlib_fr  = $itemlib_ps['free_returns'] ?? '';
				?>
					<tr>
						<td><input type="checkbox" name="plan[<?php echo (int) $itemlib_pid; ?>][enabled]" value="1" <?php checked( $itemlib_on ); ?>></td>
						<td><strong><?php echo esc_html( $itemlib_plan->get_name() ); ?></strong></td>
						<td><input type="text" name="plan[<?php echo (int) $itemlib_pid; ?>][short_name]" value="<?php echo esc_attr( $itemlib_ps['short_name'] ?? '' ); ?>" placeholder="<?php echo esc_attr( $itemlib_plan->get_name() ); ?>" style="width:120px"></td>
						<td>
							<select name="plan[<?php echo (int) $itemlib_pid; ?>][selection_type]">
								<option value="pick" <?php selected( $itemlib_ps['selection_type'], 'pick' ); ?>><?php esc_html_e( 'Pick (member chooses)', 'sablecraft-item-library' ); ?></option>
								<option value="random" <?php selected( $itemlib_ps['selection_type'], 'random' ); ?>><?php esc_html_e( 'Mystery (admin chooses)', 'sablecraft-item-library' ); ?></option>
							</select>
						</td>
						<td><input type="number" name="plan[<?php echo (int) $itemlib_pid; ?>][items_at_a_time]" value="<?php echo (int) $itemlib_ps['items_at_a_time']; ?>" min="1" max="99" style="width:60px"></td>
						<td><input type="number" name="plan[<?php echo (int) $itemlib_pid; ?>][borrows_per_period]" value="<?php echo (int) $itemlib_ps['borrows_per_period']; ?>" min="0" max="999" style="width:60px"></td>
						<td><input type="number" name="plan[<?php echo (int) $itemlib_pid; ?>][period_days]" value="<?php echo (int) $itemlib_ps['period_days']; ?>" min="1" max="365" style="width:60px"></td>
						<td><input type="number" name="plan[<?php echo (int) $itemlib_pid; ?>][duration_days]" value="<?php echo (int) $itemlib_ps['duration_days']; ?>" min="0" max="999" style="width:60px"></td>
						<td><input type="number" name="plan[<?php echo (int) $itemlib_pid; ?>][free_returns]" value="<?php echo esc_attr( (string) $itemlib_fr ); ?>" min="0" max="999" style="width:60px" placeholder="∞"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2 style="margin-top:2em"><?php esc_html_e( 'Uninstall', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Delete data on uninstall', 'sablecraft-item-library' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $itemlib_settings['delete_data_on_uninstall'] ) ); ?>>
						<?php esc_html_e( 'Delete all Item Library data when the plugin is deleted', 'sablecraft-item-library' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'When ticked, deleting the plugin from the Plugins screen permanently removes all library items, checkout history and settings. Leave unticked to keep your data (recommended). Deactivating the plugin never deletes anything.', 'sablecraft-item-library' ); ?></p>
				</td>
			</tr>
		</table>

		</div><!-- #itemlib-tab-general -->

		<?php /* ==================== TAB 2: FRONTEND TEXT ==================== */ ?>
		<div id="itemlib-tab-strings"<?php echo 'strings' !== $itemlib_active_tab ? ' style="display:none"' : ''; ?>>

		<p class="description" style="margin:1em 0"><?php esc_html_e( 'Customise every user-facing string. Leave blank to use the default. Available tokens: {item}, {items}, {item_lower}, {items_lower}.', 'sablecraft-item-library' ); ?></p>

		<?php
		$itemlib_string_groups = array(
			__( 'Browse Section', 'sablecraft-item-library' ) => array(
				'browse_title_pick'    => __( 'Browse section title (pick plans)', 'sablecraft-item-library' ),
				'browse_title_mystery' => __( 'Mystery section title', 'sablecraft-item-library' ),
				'mystery_subtext'      => __( 'Mystery section subtext', 'sablecraft-item-library' ),
				'mystery_button'       => __( 'Mystery request button', 'sablecraft-item-library' ),
				'request_button'       => __( 'Request button text', 'sablecraft-item-library' ),
			),
			__( 'Item Card Labels', 'sablecraft-item-library' ) => array(
				'overlay_checked_out'  => __( '"Checked out" overlay label', 'sablecraft-item-library' ),
				'overlay_back_soon'    => __( '"Back soon" overlay label', 'sablecraft-item-library' ),
				'read_more'            => __( 'Read more link', 'sablecraft-item-library' ),
				'members_only'         => __( '"Members only" label (unrestricted)', 'sablecraft-item-library' ),
			),
			__( 'Empty States & Access Messages', 'sablecraft-item-library' ) => array(
				'no_items_guest'       => __( 'No items available (guests)', 'sablecraft-item-library' ),
				'no_items_member'      => __( 'No items available (members)', 'sablecraft-item-library' ),
				'not_logged_in'        => __( 'Not logged in message (use {login} for the login link)', 'sablecraft-item-library' ),
				'no_membership'        => __( 'No active membership message', 'sablecraft-item-library' ),
			),
			__( 'My Checkouts Section', 'sablecraft-item-library' ) => array(
				'my_checkouts_title'   => __( 'Section title', 'sablecraft-item-library' ),
				'my_checkouts_empty'   => __( 'Nothing checked out message', 'sablecraft-item-library' ),
				'my_checkouts_history' => __( 'History link text', 'sablecraft-item-library' ),
				'due_unlimited'        => __( 'No due date label', 'sablecraft-item-library' ),
				'overdue_label'        => __( 'Overdue badge', 'sablecraft-item-library' ),
				'return_button'        => __( 'Request return label button', 'sablecraft-item-library' ),
			),
			__( 'Success & Limit Messages', 'sablecraft-item-library' ) => array(
				'success_pick'         => __( 'Checkout success (pick)', 'sablecraft-item-library' ),
				'success_mystery'      => __( 'Checkout success (mystery)', 'sablecraft-item-library' ),
				'limit_active'         => __( 'Simultaneous limit reached', 'sablecraft-item-library' ),
				'limit_period'         => __( 'Period borrow limit reached', 'sablecraft-item-library' ),
			),
			__( 'Loading & Button States (JS)', 'sablecraft-item-library' ) => array(
				'loading_items'        => __( 'Page loading spinner text', 'sablecraft-item-library' ),
				'loading'              => __( '"Loading" text', 'sablecraft-item-library' ),
				'requesting'           => __( '"Requesting…" button state', 'sablecraft-item-library' ),
				'requested'            => __( '"Requested!" button state', 'sablecraft-item-library' ),
				'returning'            => __( '"Requesting…" return button state', 'sablecraft-item-library' ),
				'js_error'             => __( 'Generic JS error message', 'sablecraft-item-library' ),
			),
		);
		foreach ( $itemlib_string_groups as $itemlib_group_label => $itemlib_fields ) :
		?>
		<h2><?php echo esc_html( $itemlib_group_label ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $itemlib_fields as $itemlib_key => $itemlib_label ) :
				$itemlib_current_val = $itemlib_saved_str[ $itemlib_key ] ?? '';
				$itemlib_default_val = $itemlib_str_defaults[ $itemlib_key ] ?? '';
			?>
			<tr>
				<th scope="row"><label for="str_<?php echo esc_attr( $itemlib_key ); ?>"><?php echo esc_html( $itemlib_label ); ?></label></th>
				<td>
					<input type="text" id="str_<?php echo esc_attr( $itemlib_key ); ?>"
						name="strings[<?php echo esc_attr( $itemlib_key ); ?>]"
						value="<?php echo esc_attr( $itemlib_current_val ); ?>"
						class="large-text"
						placeholder="<?php echo esc_attr( $itemlib_default_val ); ?>">
					<p class="description">
						<?php
						/* translators: %s: default text for this field. */
						echo esc_html( sprintf( __( 'Default: %s', 'sablecraft-item-library' ), $itemlib_default_val ) );
						?>
					</p>
				</td>
			</tr>
			<?php endforeach; ?>
		</table>
		<?php endforeach; ?>

		</div><!-- #itemlib-tab-strings -->

		<?php /* ==================== TAB 3: EMAILS ==================== */ ?>
		<div id="itemlib-tab-emails"<?php echo 'emails' !== $itemlib_active_tab ? ' style="display:none"' : ''; ?>>

		<h2><?php esc_html_e( 'Email Logo', 'sablecraft-item-library' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="email_logo_url"><?php esc_html_e( 'Logo URL', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<input type="url" id="email_logo_url" name="email_logo_url"
						value="<?php echo esc_attr( $itemlib_settings['email_logo_url'] ?? '' ); ?>"
						class="large-text"
						placeholder="https://…">
					<p class="description"><?php esc_html_e( 'Full URL to the logo image shown at the top of all emails, linked to your store. Leave blank to auto-detect your site\'s custom logo.', 'sablecraft-item-library' ); ?></p>
				</td>
			</tr>
		</table>

		<?php
		$itemlib_email_sections = array(
			'new_checkout_pick' => array(
				'label'  => __( 'Admin — New Checkout Request (Pick)', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {user_email}, {admin_url}',
			),
			'new_checkout_mystery' => array(
				'label'  => __( 'Admin — New Mystery Checkout Request', 'sablecraft-item-library' ),
				'tokens' => '{user_name}, {user_email}, {admin_url}, {suggestions} (auto-generated list)',
			),
			'shipped_user' => array(
				'label'  => __( 'User — Item Shipped', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {site_name}, {notes} (auto-inserted if present)',
			),
			'return_admin_free' => array(
				'label'  => __( 'Admin — Return Requested (free label)', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {user_email}, {admin_url}',
			),
			'return_admin_paid' => array(
				'label'  => __( 'Admin — Return Requested (paid label)', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {user_email}, {admin_url}, {order_link} (auto-generated)',
			),
			'return_user_free' => array(
				'label'  => __( 'User — Return Request Received (free label)', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {site_name}',
			),
			'return_user_paid' => array(
				'label'  => __( 'User — Return Shipping Payment Required', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {site_name}, {period_days}, {payment_info} (auto-generated pay link)',
			),
			'return_user_no_payment' => array(
				'label'  => __( 'User — Return Request Received (paid, no order created)', 'sablecraft-item-library' ),
				'tokens' => '{item_title}, {user_name}, {site_name}, {period_days}',
			),
		);
		foreach ( $itemlib_email_sections as $itemlib_email_key => $itemlib_info ) :
			$itemlib_saved_subject = $itemlib_saved_em[ $itemlib_email_key ]['subject'] ?? '';
			$itemlib_saved_body    = $itemlib_saved_em[ $itemlib_email_key ]['body']    ?? '';
			$itemlib_def_subject   = $itemlib_em_defaults[ $itemlib_email_key ]['subject'] ?? '';
			$itemlib_def_body      = $itemlib_em_defaults[ $itemlib_email_key ]['body']    ?? '';
		?>
		<h2 style="margin-top:2em;border-top:1px solid #e0e0e0;padding-top:1.5em"><?php echo esc_html( $itemlib_info['label'] ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="em_<?php echo esc_attr( $itemlib_email_key ); ?>_subject"><?php esc_html_e( 'Subject', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<input type="text" id="em_<?php echo esc_attr( $itemlib_email_key ); ?>_subject"
						name="emails[<?php echo esc_attr( $itemlib_email_key ); ?>][subject]"
						value="<?php echo esc_attr( $itemlib_saved_subject ); ?>"
						class="large-text"
						placeholder="<?php echo esc_attr( $itemlib_def_subject ); ?>">
					<p class="description">
						<?php
						/* translators: %s: comma-separated list of {tokens}. */
						echo esc_html( sprintf( __( 'Tokens: %s', 'sablecraft-item-library' ), '{item}, {items}, ' . $itemlib_info['tokens'] ) );
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="em_<?php echo esc_attr( $itemlib_email_key ); ?>_body"><?php esc_html_e( 'Body (HTML)', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<textarea id="em_<?php echo esc_attr( $itemlib_email_key ); ?>_body"
						name="emails[<?php echo esc_attr( $itemlib_email_key ); ?>][body]"
						rows="8"
						class="large-text code"><?php echo esc_textarea( $itemlib_saved_body ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'HTML. Leave blank to use the default. Tokens:', 'sablecraft-item-library' ); ?>
						<code><?php echo esc_html( '{item}, {items}, {item_lower}, {items_lower}, ' . $itemlib_info['tokens'] ); ?></code>
					</p>
					<details style="margin-top:6px">
						<summary style="cursor:pointer;color:#0073aa;font-size:.85rem"><?php esc_html_e( 'Show default template', 'sablecraft-item-library' ); ?></summary>
						<pre style="margin:6px 0 0;padding:10px;background:#f6f7f7;border:1px solid #ddd;font-size:.8rem;white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html( $itemlib_def_body ); ?></pre>
					</details>
				</td>
			</tr>
		</table>
		<?php endforeach; ?>

		<h2 style="margin-top:2em;border-top:1px solid #e0e0e0;padding-top:1.5em"><?php esc_html_e( 'Send Test Email', 'sablecraft-item-library' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Sends a test copy of the selected email type using fictional placeholder data, so you can preview your templates without touching real checkouts.', 'sablecraft-item-library' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="itemlib_test_email_type"><?php esc_html_e( 'Email type', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<select id="itemlib_test_email_type" style="min-width:320px">
						<option value="new_checkout_pick"><?php esc_html_e( 'Admin — New Checkout Request (Pick)', 'sablecraft-item-library' ); ?></option>
						<option value="new_checkout_mystery"><?php esc_html_e( 'Admin — New Mystery Checkout Request', 'sablecraft-item-library' ); ?></option>
						<option value="shipped_user"><?php esc_html_e( 'User — Item Shipped', 'sablecraft-item-library' ); ?></option>
						<option value="return_admin_free"><?php esc_html_e( 'Admin — Return Requested (free label)', 'sablecraft-item-library' ); ?></option>
						<option value="return_admin_paid"><?php esc_html_e( 'Admin — Return Requested (paid label)', 'sablecraft-item-library' ); ?></option>
						<option value="return_user_free"><?php esc_html_e( 'User — Return Request Received (free label)', 'sablecraft-item-library' ); ?></option>
						<option value="return_user_paid"><?php esc_html_e( 'User — Return Shipping Payment Required', 'sablecraft-item-library' ); ?></option>
						<option value="return_user_no_payment"><?php esc_html_e( 'User — Return Request Received (paid, no order)', 'sablecraft-item-library' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="itemlib_test_email_to"><?php esc_html_e( 'Send to', 'sablecraft-item-library' ); ?></label></th>
				<td>
					<input type="email" id="itemlib_test_email_to" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" class="regular-text">
				</td>
			</tr>
		</table>
		<p>
			<button type="button" id="itemlib_test_email_btn" class="button button-secondary"><?php esc_html_e( 'Send Test Email', 'sablecraft-item-library' ); ?></button>
			<span id="itemlib_test_email_status" style="margin-left:12px;font-weight:500"></span>
		</p>

		</div><!-- #itemlib-tab-emails -->

		<p class="submit" style="border-top:1px solid #e0e0e0;margin-top:1.5em;padding-top:1em">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'sablecraft-item-library' ); ?></button>
		</p>
	</form>
	</div><!-- panel -->
</div><!-- .wrap -->
