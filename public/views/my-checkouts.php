<?php
/**
 * Front-end view: "My Items" section below the library grid.
 *
 * Variables available: $itemlib_user_id, $itemlib_checkout, $itemlib_singular, $itemlib_plural
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

$itemlib_user_checkouts = array_values(
	array_filter(
		$itemlib_checkout->get_user_checkouts( $itemlib_user_id ),
		function ( $co ) {
			return Itemlib_Checkout::STATUS_COMPLETED !== $co->status;
		}
	)
);
$itemlib_labels       = Itemlib_Checkout::status_labels();
$itemlib_active_stati = Itemlib_Checkout::ACTIVE_STATUSES;
$itemlib_history_url  = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( Itemlib_My_Account::ENDPOINT ) : '';
$itemlib_date_fmt     = get_option( 'date_format' );
?>

<div class="itemlib-my-checkouts">
	<h2 class="itemlib-section-title"><?php echo esc_html( Itemlib_Plugin::get_string( 'my_checkouts_title' ) ); ?></h2>

	<?php if ( empty( $itemlib_user_checkouts ) ) : ?>
		<p class="itemlib-notice itemlib-notice--info">
			<?php echo esc_html( Itemlib_Plugin::get_string( 'my_checkouts_empty' ) ); ?>
		</p>
	<?php else : ?>
		<table class="itemlib-my-checkouts-table">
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
			foreach ( $itemlib_user_checkouts as $itemlib_co ) :
				$itemlib_item      = $itemlib_co->item_id > 0 ? get_post( $itemlib_co->item_id ) : null;
				$itemlib_title     = $itemlib_item
					? $itemlib_item->post_title
					/* translators: %s: singular item name, e.g. "Kit". */
					: ( 'random' === $itemlib_co->selection_type ? sprintf( __( 'Mystery %s (pending)', 'sablecraft-item-library' ), $itemlib_singular ) : '—' );
				$itemlib_is_active = in_array( $itemlib_co->status, $itemlib_active_stati, true );
				?>
				<tr class="itemlib-checkout-row<?php echo $itemlib_is_active ? ' itemlib-checkout-row--active' : ''; ?>">
					<td class="itemlib-checkout-item">
						<?php if ( $itemlib_item ) : ?>
							<?php
							$itemlib_thumb = get_the_post_thumbnail( $itemlib_item->ID, array( 40, 40 ), array( 'class' => 'itemlib-checkout-thumb' ) );
							if ( $itemlib_thumb ) {
								echo Itemlib_Plugin::kses_image( $itemlib_thumb ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with wp_kses().
							}
							?>
						<?php endif; ?>
						<span class="itemlib-checkout-title"><?php echo esc_html( $itemlib_title ); ?></span>
					</td>
					<td><span class="itemlib-status itemlib-status--<?php echo esc_attr( $itemlib_co->status ); ?>"><?php echo esc_html( $itemlib_labels[ $itemlib_co->status ] ?? $itemlib_co->status ); ?></span></td>
					<td><?php echo esc_html( date_i18n( $itemlib_date_fmt, strtotime( $itemlib_co->start_date ) ) ); ?></td>
					<td>
						<?php if ( $itemlib_co->due_date ) : ?>
							<?php
							$itemlib_due_ts  = strtotime( $itemlib_co->due_date );
							$itemlib_is_past = $itemlib_due_ts < time() && $itemlib_is_active;
							?>
							<span class="<?php echo $itemlib_is_past ? 'itemlib-overdue' : ''; ?>">
								<?php echo esc_html( date_i18n( $itemlib_date_fmt, $itemlib_due_ts ) ); ?>
								<?php if ( $itemlib_is_past ) : ?>
									<strong><?php echo esc_html( Itemlib_Plugin::get_string( 'overdue_label' ) ); ?></strong>
								<?php endif; ?>
							</span>
						<?php else : ?>
							<em><?php echo esc_html( Itemlib_Plugin::get_string( 'due_unlimited' ) ); ?></em>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( Itemlib_Checkout::STATUS_WITH_USER === $itemlib_co->status ) : ?>
							<button class="itemlib-button itemlib-return-btn"
									data-checkout-id="<?php echo (int) $itemlib_co->id; ?>">
								<?php echo esc_html( Itemlib_Plugin::get_string( 'return_button' ) ); ?>
							</button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( $itemlib_history_url ) : ?>
		<p class="itemlib-history-link"><a href="<?php echo esc_url( $itemlib_history_url ); ?>"><?php echo esc_html( Itemlib_Plugin::get_string( 'my_checkouts_history' ) ); ?> &rarr;</a></p>
	<?php endif; ?>
</div>
