<?php
/**
 * Admin view: Library → Reports.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

$itemlib_reports  = Itemlib_Plugin::instance()->reports;
$itemlib_overdue  = $itemlib_reports->get_overdue();
$itemlib_long_out = $itemlib_reports->get_long_out();
$itemlib_expired  = $itemlib_reports->get_expired_membership_checkouts();
$itemlib_settings = Itemlib_Plugin::get_settings();
$itemlib_thresh   = ! empty( $itemlib_settings['long_out_thresholds'] ) ? array_map( 'intval', (array) $itemlib_settings['long_out_thresholds'] ) : array( 30, 60, 90 );
sort( $itemlib_thresh );
$itemlib_singular = Itemlib_Plugin::item_singular();
$itemlib_plural   = Itemlib_Plugin::item_plural();
?>
<div class="wrap itemlib-wrap">
	<h1><?php esc_html_e( 'Library Reports', 'sablecraft-item-library' ); ?></h1>

	<h2 id="itemlib-expired-memberships"><?php esc_html_e( 'Expired Membership Checkouts', 'sablecraft-item-library' ); ?></h2>
	<p class="description">
		<?php
		/* translators: %s: plural item name in lower case, e.g. "kits". */
		echo esc_html( sprintf( __( 'Active %s checkouts where the member\'s WooCommerce Membership has since expired.', 'sablecraft-item-library' ), strtolower( $itemlib_plural ) ) );
		?>
	</p>
	<?php if ( ! Itemlib_Plugin::is_memberships_active() ) : ?>
		<p><?php esc_html_e( 'WooCommerce Memberships is not active, so this report is unavailable.', 'sablecraft-item-library' ); ?></p>
	<?php elseif ( empty( $itemlib_expired ) ) : ?>
		<p><?php esc_html_e( 'No active checkouts with expired memberships.', 'sablecraft-item-library' ); ?></p>
	<?php else : ?>
		<?php Itemlib_Reports::render_checkout_table( $itemlib_expired, $itemlib_singular ); ?>
	<?php endif; ?>

	<h2 style="margin-top:2em"><?php esc_html_e( 'Overdue Items', 'sablecraft-item-library' ); ?></h2>
	<p class="description">
		<?php
		/* translators: %s: plural item name, e.g. "Kits". */
		echo esc_html( sprintf( __( '%s with a due date that has passed and have not been returned.', 'sablecraft-item-library' ), $itemlib_plural ) );
		?>
	</p>
	<?php if ( empty( $itemlib_overdue ) ) : ?>
		<p><?php esc_html_e( 'No overdue items.', 'sablecraft-item-library' ); ?></p>
	<?php else : ?>
		<?php Itemlib_Reports::render_checkout_table( $itemlib_overdue, $itemlib_singular ); ?>
	<?php endif; ?>

	<h2 style="margin-top:2em">
		<?php
		/* translators: %s: plural item name, e.g. "Kits". */
		echo esc_html( sprintf( __( '%s Long Out', 'sablecraft-item-library' ), $itemlib_plural ) );
		?>
	</h2>
	<p class="description">
		<?php
		/* translators: %s: plural item name, e.g. "Kits". */
		echo esc_html( sprintf( __( '%s currently with users, grouped by how long they have been out.', 'sablecraft-item-library' ), $itemlib_plural ) );
		?>
	</p>

	<?php
	$itemlib_any_long = false;
	foreach ( $itemlib_thresh as $itemlib_i => $itemlib_days ) :
		$itemlib_rows = $itemlib_long_out[ $itemlib_days ] ?? array();
		if ( empty( $itemlib_rows ) ) {
			continue;
		}
		$itemlib_any_long = true;
		$itemlib_next     = isset( $itemlib_thresh[ $itemlib_i + 1 ] ) ? ( $itemlib_thresh[ $itemlib_i + 1 ] - 1 ) : null;
		$itemlib_band     = $itemlib_next
			/* translators: 1: lower bound in days, 2: upper bound in days. */
			? sprintf( __( '%1$d – %2$d days', 'sablecraft-item-library' ), $itemlib_days, $itemlib_next )
			/* translators: %d: number of days. */
			: sprintf( __( '%d+ days', 'sablecraft-item-library' ), $itemlib_days );
		?>
		<h3><?php echo esc_html( $itemlib_band ); ?></h3>
		<?php Itemlib_Reports::render_checkout_table( $itemlib_rows, $itemlib_singular ); ?>
	<?php endforeach; ?>
	<?php if ( ! $itemlib_any_long ) : ?>
		<p>
			<?php
			/* translators: %s: plural item name in lower case, e.g. "kits". */
			echo esc_html( sprintf( __( 'No %s have been out longer than your configured thresholds.', 'sablecraft-item-library' ), strtolower( $itemlib_plural ) ) );
			?>
		</p>
	<?php endif; ?>
</div>
