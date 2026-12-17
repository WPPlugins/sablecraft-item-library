<?php
/**
 * Front-end view: My Account → borrowing history endpoint.
 *
 * Variables available: $itemlib_user_id, $itemlib_checkout (Itemlib_Checkout), $itemlib_singular, $itemlib_plural
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

$itemlib_labels        = Itemlib_Checkout::status_labels();
$itemlib_active_stati  = Itemlib_Checkout::ACTIVE_STATUSES;
$itemlib_all_checkouts = $itemlib_checkout->get_user_checkouts( $itemlib_user_id );
$itemlib_date_fmt      = get_option( 'date_format' );

$itemlib_current_items = array_filter(
	$itemlib_all_checkouts,
	function ( $co ) use ( $itemlib_active_stati ) {
		return in_array( $co->status, $itemlib_active_stati, true );
	}
);
$itemlib_history_items = array_filter(
	$itemlib_all_checkouts,
	function ( $co ) use ( $itemlib_active_stati ) {
		return ! in_array( $co->status, $itemlib_active_stati, true );
	}
);
?>

<div class="itemlib-my-account">

	<h3>
		<?php
		/* translators: %s: plural item name, e.g. "Kits". */
		echo esc_html( sprintf( __( 'Current %s', 'sablecraft-item-library' ), $itemlib_plural ) );
		?>
	</h3>

	<?php if ( empty( $itemlib_current_items ) ) : ?>
		<p class="woocommerce-message woocommerce-message--info">
			<?php
			/* translators: %s: plural item name in lower case, e.g. "kits". */
			echo esc_html( sprintf( __( "You don't currently have any %s checked out.", 'sablecraft-item-library' ), strtolower( $itemlib_plural ) ) );
			?>
			<?php if ( function_exists( 'wc_get_page_permalink' ) ) : ?>
				<?php
				// Try to find the page with the library shortcode.
				$itemlib_library_pages = get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						's'           => '[' . Itemlib_Frontend::SHORTCODE,
						'numberposts' => 1,
					)
				);
				if ( $itemlib_library_pages ) :
					?>
					<a href="<?php echo esc_url( get_permalink( $itemlib_library_pages[0]->ID ) ); ?>" class="button">
						<?php
						/* translators: %s: plural item name, e.g. "Kits". */
						echo esc_html( sprintf( __( 'Browse %s', 'sablecraft-item-library' ), $itemlib_plural ) );
						?>
					</a>
				<?php endif; ?>
			<?php endif; ?>
		</p>
	<?php else : ?>
		<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive itemlib-account-table">
			<thead>
				<tr>
					<th><?php echo esc_html( $itemlib_singular ); ?></th>
					<th><?php esc_html_e( 'Status', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Requested', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Due back', 'sablecraft-item-library' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $itemlib_current_items as $itemlib_co ) :
				$itemlib_item    = $itemlib_co->item_id > 0 ? get_post( $itemlib_co->item_id ) : null;
				$itemlib_thumb   = $itemlib_item ? get_the_post_thumbnail( $itemlib_item->ID, array( 48, 48 ), array( 'class' => 'itemlib-co-thumb' ) ) : '';
				$itemlib_title   = $itemlib_item
					? $itemlib_item->post_title
					/* translators: %s: singular item name, e.g. "Kit". */
					: ( 'random' === $itemlib_co->selection_type ? sprintf( __( 'Mystery %s', 'sablecraft-item-library' ), $itemlib_singular ) : '—' );
				$itemlib_due_ts  = $itemlib_co->due_date ? strtotime( $itemlib_co->due_date ) : null;
				$itemlib_overdue = $itemlib_due_ts && $itemlib_due_ts < time();
				?>
				<tr>
					<td class="itemlib-co-item" data-title="<?php echo esc_attr( $itemlib_singular ); ?>">
						<?php echo Itemlib_Plugin::kses_image( (string) $itemlib_thumb ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with wp_kses(). ?>
						<span><?php echo esc_html( $itemlib_title ); ?></span>
					</td>
					<td data-title="<?php esc_attr_e( 'Status', 'sablecraft-item-library' ); ?>">
						<span class="itemlib-status itemlib-status--<?php echo esc_attr( $itemlib_co->status ); ?>">
							<?php echo esc_html( $itemlib_labels[ $itemlib_co->status ] ?? $itemlib_co->status ); ?>
						</span>
					</td>
					<td data-title="<?php esc_attr_e( 'Requested', 'sablecraft-item-library' ); ?>">
						<?php echo esc_html( date_i18n( $itemlib_date_fmt, strtotime( $itemlib_co->start_date ) ) ); ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Due back', 'sablecraft-item-library' ); ?>">
						<?php if ( $itemlib_due_ts ) : ?>
							<span class="<?php echo $itemlib_overdue ? 'itemlib-overdue' : ''; ?>">
								<?php echo esc_html( date_i18n( $itemlib_date_fmt, $itemlib_due_ts ) ); ?>
								<?php if ( $itemlib_overdue ) : ?>
									&mdash; <strong><?php esc_html_e( 'overdue', 'sablecraft-item-library' ); ?></strong>
								<?php endif; ?>
							</span>
						<?php else : ?>
							<em><?php esc_html_e( 'No rush', 'sablecraft-item-library' ); ?></em>
						<?php endif; ?>
					</td>
					<td data-title="">
						<?php if ( Itemlib_Checkout::STATUS_WITH_USER === $itemlib_co->status ) : ?>
							<button class="button itemlib-return-btn"
									data-checkout-id="<?php echo (int) $itemlib_co->id; ?>">
								<?php esc_html_e( 'Request Return Label', 'sablecraft-item-library' ); ?>
							</button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $itemlib_history_items ) ) : ?>
		<h3 style="margin-top: 2em;"><?php esc_html_e( 'Borrowing History', 'sablecraft-item-library' ); ?></h3>
		<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive itemlib-account-table">
			<thead>
				<tr>
					<th><?php echo esc_html( $itemlib_singular ); ?></th>
					<th><?php esc_html_e( 'Status', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Borrowed', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Returned', 'sablecraft-item-library' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $itemlib_history_items as $itemlib_co ) :
				$itemlib_item  = $itemlib_co->item_id > 0 ? get_post( $itemlib_co->item_id ) : null;
				$itemlib_title = $itemlib_item
					? $itemlib_item->post_title
					/* translators: %s: singular item name, e.g. "Kit". */
					: ( 'random' === $itemlib_co->selection_type ? sprintf( __( 'Mystery %s', 'sablecraft-item-library' ), $itemlib_singular ) : '—' );
				?>
				<tr>
					<td data-title="<?php echo esc_attr( $itemlib_singular ); ?>"><?php echo esc_html( $itemlib_title ); ?></td>
					<td data-title="<?php esc_attr_e( 'Status', 'sablecraft-item-library' ); ?>">
						<span class="itemlib-status itemlib-status--<?php echo esc_attr( $itemlib_co->status ); ?>">
							<?php echo esc_html( $itemlib_labels[ $itemlib_co->status ] ?? $itemlib_co->status ); ?>
						</span>
					</td>
					<td data-title="<?php esc_attr_e( 'Borrowed', 'sablecraft-item-library' ); ?>">
						<?php echo esc_html( date_i18n( $itemlib_date_fmt, strtotime( $itemlib_co->start_date ) ) ); ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Returned', 'sablecraft-item-library' ); ?>">
						<?php
						echo $itemlib_co->end_date
							? esc_html( date_i18n( $itemlib_date_fmt, strtotime( $itemlib_co->end_date ) ) )
							: '&mdash;';
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

</div>
