<?php
/**
 * Admin view: Library → Help.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

$itemlib_settings_url  = admin_url( 'admin.php?page=itemlib-settings' );
$itemlib_checkouts_url = admin_url( 'admin.php?page=itemlib-checkouts' );
$itemlib_items_url     = admin_url( 'edit.php?post_type=' . Itemlib_Post_Type::POST_TYPE );
$itemlib_reports_url   = admin_url( 'admin.php?page=itemlib-reports' );

$itemlib_allowed = array(
	'a'      => array( 'href' => array() ),
	'code'   => array(),
	'strong' => array(),
	'em'     => array(),
);

$itemlib_statuses = array(
	Itemlib_Checkout::STATUS_NEW_REQUEST      => __( 'The member has asked to borrow an item (or a mystery item). Nothing has been sent yet. For mystery requests, assign an item from the Checkouts screen.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_SHIPPED          => __( 'You have posted the item. The member is emailed automatically when you move a checkout to this status.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_WITH_USER        => __( 'The item has arrived. The member can now press “Request Return Label”.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_RETURN_REQUESTED => __( 'The member has asked to send the item back. You and the member are emailed; for a paid return a WooCommerce order may have been created for them to pay.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_AWAITING_RETURN  => __( 'You have sent the return label and are waiting for the parcel.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_RETURNED         => __( 'The item is back with you but has not been checked yet.', 'sablecraft-item-library' ),
	Itemlib_Checkout::STATUS_COMPLETED        => __( 'The item has been checked and is available to borrow again. The checkout moves to the member’s history.', 'sablecraft-item-library' ),
);

$itemlib_tokens = array(
	'{item}'         => __( 'Singular item name from Settings → General (e.g. “Kit”).', 'sablecraft-item-library' ),
	'{items}'        => __( 'Plural item name (e.g. “Kits”).', 'sablecraft-item-library' ),
	'{item_lower}'   => __( 'Singular item name in lower case.', 'sablecraft-item-library' ),
	'{items_lower}'  => __( 'Plural item name in lower case.', 'sablecraft-item-library' ),
	'{item_title}'   => __( 'Title of the borrowed item.', 'sablecraft-item-library' ),
	'{user_name}'    => __( 'Member’s display name.', 'sablecraft-item-library' ),
	'{user_email}'   => __( 'Member’s email address (admin emails).', 'sablecraft-item-library' ),
	'{admin_url}'    => __( 'Link to the checkout in the admin (admin emails).', 'sablecraft-item-library' ),
	'{site_name}'    => __( 'Your site title.', 'sablecraft-item-library' ),
	'{notes}'        => __( 'The note you entered when marking an item as shipped (shipped email).', 'sablecraft-item-library' ),
	'{suggestions}'  => __( 'Auto-generated list of items that have been out least recently (mystery request email).', 'sablecraft-item-library' ),
	'{order_link}'   => __( 'Link to the WooCommerce order created for a paid return (admin paid-return email).', 'sablecraft-item-library' ),
	'{payment_info}' => __( 'Payment link for the paid return order (member paid-return email).', 'sablecraft-item-library' ),
	'{period_days}'  => __( 'Length of the membership plan’s borrowing period in days.', 'sablecraft-item-library' ),
);

$itemlib_faq = Itemlib_Admin::help_faq();
?>
<div class="wrap itemlib-wrap itemlib-help">
	<h1><?php esc_html_e( 'Item Library Help', 'sablecraft-item-library' ); ?></h1>

	<p class="itemlib-help-intro">
		<?php esc_html_e( 'Item Library lets members of your WooCommerce shop borrow items (kits, books, games, tools…) from a library you manage. How many items each member can borrow, and how often, is set per WooCommerce Memberships plan.', 'sablecraft-item-library' ); ?>
	</p>

	<nav class="itemlib-help-toc">
		<a href="#itemlib-help-start"><?php esc_html_e( 'Getting started', 'sablecraft-item-library' ); ?></a> |
		<a href="#itemlib-help-flow"><?php esc_html_e( 'Checkout status flow', 'sablecraft-item-library' ); ?></a> |
		<a href="#itemlib-help-settings"><?php esc_html_e( 'Settings explained', 'sablecraft-item-library' ); ?></a> |
		<a href="#itemlib-help-emails"><?php esc_html_e( 'Email templates & tokens', 'sablecraft-item-library' ); ?></a> |
		<a href="#itemlib-help-faq"><?php esc_html_e( 'FAQ', 'sablecraft-item-library' ); ?></a>
	</nav>

	<h2 id="itemlib-help-start"><?php esc_html_e( 'Getting started', 'sablecraft-item-library' ); ?></h2>
	<ol class="itemlib-help-steps">
		<li>
			<strong><?php esc_html_e( 'Install the requirements.', 'sablecraft-item-library' ); ?></strong>
			<?php esc_html_e( 'WooCommerce and WooCommerce Memberships must both be active, and you need at least one membership plan.', 'sablecraft-item-library' ); ?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Name your items.', 'sablecraft-item-library' ); ?></strong>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: URL of the Settings page. */
					__( 'In <a href="%s">Library → Settings → General</a>, set the singular and plural item name (for example “Kit” / “Kits”). These names are used everywhere on the front end and in emails.', 'sablecraft-item-library' ),
					esc_url( $itemlib_settings_url )
				),
				$itemlib_allowed
			);
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Set plan limits.', 'sablecraft-item-library' ); ?></strong>
			<?php esc_html_e( 'In the Membership Plan Settings table on the same page, tick “On” for each plan whose members may borrow, then set: selection (Pick = member chooses, Mystery = you choose), items at a time, borrows per period, period length in days, loan duration in days (0 = no due date) and free return labels per period (blank = unlimited). Save the settings.', 'sablecraft-item-library' ); ?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Create items.', 'sablecraft-item-library' ); ?></strong>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: URL of the items list. */
					__( 'Open <a href="%s">the items list in the Library menu</a> and click Add New. Give each item a title, description, excerpt and featured image. In the sidebar you can add a tracking/barcode ID, override the loan duration for this item, and restrict it to particular membership plans. Publish the item to make it available.', 'sablecraft-item-library' ),
					esc_url( $itemlib_items_url )
				),
				$itemlib_allowed
			);
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Add the shortcode.', 'sablecraft-item-library' ); ?></strong>
			<?php
			echo wp_kses(
				__( 'Create a page (for example “Library”) and add the shortcode <code>[sablecraft_item_library]</code>. It shows the item grid (or the mystery request button) and the member’s “My Items” list. The content is loaded with AJAX, so it works with page caching.', 'sablecraft-item-library' ),
				$itemlib_allowed
			);
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'How members borrow.', 'sablecraft-item-library' ); ?></strong>
			<?php esc_html_e( 'A logged-in member with an enabled plan presses “Request This Item” (or “Request a Mystery Item”). A checkout is created with the status New Request and you receive an email. Items that are out are hidden from other members until they are completed.', 'sablecraft-item-library' ); ?>
		</li>
		<li>
			<strong><?php esc_html_e( 'How members return.', 'sablecraft-item-library' ); ?></strong>
			<?php esc_html_e( 'Once a checkout is “With User”, the member sees a “Request Return Label” button in My Items and on the My Account → Items tab. You are emailed so you can send them a label.', 'sablecraft-item-library' ); ?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Manage checkouts.', 'sablecraft-item-library' ); ?></strong>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: URL of the Checkouts page, 2: URL of the Reports page. */
					__( 'Use <a href="%1$s">Library → Checkouts</a> to move each checkout through the statuses below, add private admin notes, filter, search and export to CSV. <a href="%2$s">Library → Reports</a> lists overdue items, items that have been out a long time and members whose membership has expired.', 'sablecraft-item-library' ),
					esc_url( $itemlib_checkouts_url ),
					esc_url( $itemlib_reports_url )
				),
				$itemlib_allowed
			);
			?>
		</li>
	</ol>

	<h2 id="itemlib-help-flow"><?php esc_html_e( 'Checkout status flow', 'sablecraft-item-library' ); ?></h2>
	<p>
		<code>new_request → shipped → with_user → return_requested → awaiting_return → returned → completed</code>
	</p>
	<p class="description"><?php esc_html_e( 'A checkout can only move forwards, but you may skip steps (for example straight from Shipped to Completed).', 'sablecraft-item-library' ); ?></p>
	<table class="widefat striped itemlib-help-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Status', 'sablecraft-item-library' ); ?></th>
				<th><?php esc_html_e( 'Meaning', 'sablecraft-item-library' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php
		$itemlib_labels = Itemlib_Checkout::status_labels();
		foreach ( $itemlib_statuses as $itemlib_status => $itemlib_desc ) :
			?>
			<tr>
				<td><span class="itemlib-status itemlib-status--<?php echo esc_attr( $itemlib_status ); ?>"><?php echo esc_html( $itemlib_labels[ $itemlib_status ] ); ?></span></td>
				<td><?php echo esc_html( $itemlib_desc ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2 id="itemlib-help-settings"><?php esc_html_e( 'Settings explained', 'sablecraft-item-library' ); ?></h2>
	<h3><?php esc_html_e( 'General tab', 'sablecraft-item-library' ); ?></h3>
	<ul class="itemlib-help-list">
		<li><strong><?php esc_html_e( 'Item name (singular / plural)', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'what your items are called on the site and in emails.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Admin notification email', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'where new-request and return-request emails go. Blank uses the site admin email.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Guest browse', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'lets logged-out visitors see the catalogue (read-only) with an optional header. Use [items] in the header for the plural item name.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Long-out bands', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'comma-separated day counts used to group items on the Reports page, e.g. 30, 60, 90.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Return shipping product', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'a WooCommerce product added to an automatically created order when a member has used up their free return labels.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Membership plan settings', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'which plans can borrow and their limits. “Short name” is shown to guests on items restricted to that plan.', 'sablecraft-item-library' ); ?></li>
		<li><strong><?php esc_html_e( 'Delete data on uninstall', 'sablecraft-item-library' ); ?></strong> — <?php esc_html_e( 'off by default. When on, deleting the plugin removes all items, checkouts and settings.', 'sablecraft-item-library' ); ?></li>
	</ul>
	<h3><?php esc_html_e( 'Frontend Text tab', 'sablecraft-item-library' ); ?></h3>
	<p><?php esc_html_e( 'Every message, heading and button label members see can be changed. Leave a field blank to use the default shown underneath it. You can use {item}, {items}, {item_lower} and {items_lower} in any field, and {login} in the “not logged in” message for the login link.', 'sablecraft-item-library' ); ?></p>
	<h3><?php esc_html_e( 'Emails tab', 'sablecraft-item-library' ); ?></h3>
	<p><?php esc_html_e( 'Set a logo for the top of every email (blank auto-detects your site logo), edit the subject and HTML body of all eight emails, and send yourself a test copy filled with made-up data.', 'sablecraft-item-library' ); ?></p>

	<h2 id="itemlib-help-emails"><?php esc_html_e( 'Email templates & tokens', 'sablecraft-item-library' ); ?></h2>
	<p><?php esc_html_e( 'The plugin sends these emails:', 'sablecraft-item-library' ); ?></p>
	<ul class="itemlib-help-list">
		<li><?php esc_html_e( 'Admin — new checkout request (pick) and new mystery request.', 'sablecraft-item-library' ); ?></li>
		<li><?php esc_html_e( 'Member — item shipped.', 'sablecraft-item-library' ); ?></li>
		<li><?php esc_html_e( 'Admin — return requested (free label / paid label).', 'sablecraft-item-library' ); ?></li>
		<li><?php esc_html_e( 'Member — return request received (free label / payment required / paid, no order created).', 'sablecraft-item-library' ); ?></li>
	</ul>
	<p><?php esc_html_e( 'Tokens are replaced when the email is sent. Not every token is available in every email — the Emails tab lists the tokens for each one.', 'sablecraft-item-library' ); ?></p>
	<table class="widefat striped itemlib-help-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Token', 'sablecraft-item-library' ); ?></th>
				<th><?php esc_html_e( 'Replaced with', 'sablecraft-item-library' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $itemlib_tokens as $itemlib_token => $itemlib_desc ) : ?>
			<tr>
				<td><code><?php echo esc_html( $itemlib_token ); ?></code></td>
				<td><?php echo esc_html( $itemlib_desc ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2 id="itemlib-help-faq"><?php esc_html_e( 'Frequently asked questions', 'sablecraft-item-library' ); ?></h2>
	<div class="itemlib-help-faq">
		<?php foreach ( $itemlib_faq as $itemlib_qa ) : ?>
			<details>
				<summary><?php echo esc_html( $itemlib_qa['q'] ); ?></summary>
				<p><?php echo esc_html( $itemlib_qa['a'] ); ?></p>
			</details>
		<?php endforeach; ?>
	</div>
</div>
