<?php
/**
 * Front-end view: library grid (pick plans / guests) or mystery request (random plans).
 *
 * Variables available (set by Itemlib_Frontend::render_library_html()):
 *   $itemlib_plan_settings  array|null
 *   $itemlib_singular       string
 *   $itemlib_plural         string
 *   $itemlib_can_request    true|string
 *   $itemlib_user_id        int   (0 = guest)
 *   $itemlib_user_plan_id   int   (0 = guest / no plan)
 *   $itemlib_checkout       Itemlib_Checkout
 *   $itemlib_guest_mode     bool
 *   $itemlib_guest_header   string  (plain text, guest-only)
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="itemlib-library">

<?php if ( ! $itemlib_guest_mode && $itemlib_plan_settings && 'random' === $itemlib_plan_settings['selection_type'] ) : ?>

	<div class="itemlib-mystery-section">
		<h2 class="itemlib-section-title"><?php echo esc_html( Itemlib_Plugin::get_string( 'browse_title_mystery' ) ); ?></h2>
		<p><?php echo esc_html( Itemlib_Plugin::get_string( 'mystery_subtext' ) ); ?></p>

		<?php if ( true !== $itemlib_can_request ) : ?>
			<p class="itemlib-notice itemlib-notice--warning"><?php echo esc_html( $itemlib_checkout->checkout_error_message( $itemlib_can_request ) ); ?></p>
		<?php else : ?>
			<button class="itemlib-request-mystery button itemlib-button" data-item-id="0">
				<?php echo esc_html( Itemlib_Plugin::get_string( 'mystery_button' ) ); ?>
			</button>
		<?php endif; ?>
	</div>

<?php else : ?>

	<div class="itemlib-browse-section">
		<?php if ( $itemlib_guest_mode && $itemlib_guest_header ) : ?>
			<h2 class="itemlib-section-title itemlib-guest-header"><?php echo esc_html( $itemlib_guest_header ); ?></h2>
		<?php elseif ( ! $itemlib_guest_mode ) : ?>
			<h2 class="itemlib-section-title"><?php echo esc_html( Itemlib_Plugin::get_string( 'browse_title_pick' ) ); ?></h2>
		<?php endif; ?>

		<?php if ( ! $itemlib_guest_mode && true !== $itemlib_can_request ) : ?>
			<p class="itemlib-notice itemlib-notice--warning"><?php echo esc_html( $itemlib_checkout->checkout_error_message( $itemlib_can_request ) ); ?></p>
		<?php endif; ?>

		<?php
		global $wpdb;
		$itemlib_active = Itemlib_Checkout::ACTIVE_STATUSES;
		$itemlib_ph     = implode( ',', array_fill( 0, count( $itemlib_active ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; placeholder list is generated.
		$itemlib_occupied_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT item_id, status FROM %i WHERE item_id > 0 AND status IN ({$itemlib_ph})",
				array_merge( array( Itemlib_Database::get_table_name() ), $itemlib_active )
			)
		) ?: array();
		// phpcs:enable

		$itemlib_occupied_ids        = array_map( 'intval', array_column( (array) $itemlib_occupied_rows, 'item_id' ) );
		$itemlib_occupied_status_map = array();
		foreach ( $itemlib_occupied_rows as $itemlib_row ) {
			$itemlib_occupied_status_map[ (int) $itemlib_row->item_id ] = $itemlib_row->status;
		}

		$itemlib_query_args = array(
			'post_type'      => Itemlib_Post_Type::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		// In guest mode show everything (checked-out items render greyed out).
		// For logged-in members, hide occupied items entirely.
		if ( ! $itemlib_guest_mode && ! empty( $itemlib_occupied_ids ) ) {
			$itemlib_query_args['post__not_in'] = $itemlib_occupied_ids; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small set of checked-out items.
		}
		$itemlib_items = get_posts( $itemlib_query_args );

		// Filter by plan restriction for logged-in members.
		if ( ! $itemlib_guest_mode && $itemlib_user_plan_id && ! empty( $itemlib_items ) ) {
			$itemlib_items = array_values(
				array_filter(
					$itemlib_items,
					function ( $item ) use ( $itemlib_user_plan_id ) {
						$restricted = get_post_meta( $item->ID, Itemlib_Post_Type::META_RESTRICTED_PLANS, true );
						if ( empty( $restricted ) ) {
							return true; // No restriction — available to all plans.
						}
						return in_array( (string) $itemlib_user_plan_id, array_map( 'strval', (array) $restricted ), true );
					}
				)
			);
		}
		?>

		<?php if ( empty( $itemlib_items ) ) : ?>
			<p class="itemlib-notice itemlib-notice--info">
				<?php if ( $itemlib_guest_mode ) : ?>
					<?php echo esc_html( Itemlib_Plugin::get_string( 'no_items_guest' ) ); ?>
				<?php else : ?>
					<?php echo esc_html( Itemlib_Plugin::get_string( 'no_items_member' ) ); ?>
				<?php endif; ?>
			</p>
		<?php else : ?>
			<div class="itemlib-items-grid">
				<?php
				foreach ( $itemlib_items as $itemlib_item ) :
					$itemlib_tracking_id    = get_post_meta( $itemlib_item->ID, Itemlib_Post_Type::META_TRACKING_ID, true );
					$itemlib_thumb          = get_the_post_thumbnail( $itemlib_item, 'medium', array( 'class' => 'itemlib-item-image' ) );
					$itemlib_is_checked_out = $itemlib_guest_mode && in_array( (int) $itemlib_item->ID, $itemlib_occupied_ids, true );
					$itemlib_co_status      = $itemlib_occupied_status_map[ (int) $itemlib_item->ID ] ?? '';
					$itemlib_back_soon      = in_array( $itemlib_co_status, array( Itemlib_Checkout::STATUS_RETURN_REQUESTED, Itemlib_Checkout::STATUS_AWAITING_RETURN, Itemlib_Checkout::STATUS_RETURNED ), true );
					$itemlib_overlay_label  = $itemlib_back_soon ? Itemlib_Plugin::get_string( 'overlay_back_soon' ) : Itemlib_Plugin::get_string( 'overlay_checked_out' );
					$itemlib_card_class     = $itemlib_is_checked_out ? ( $itemlib_back_soon ? ' itemlib-item-card--back-soon' : ' itemlib-item-card--checked-out' ) : '';
					?>
				<div class="itemlib-item-card<?php echo esc_attr( $itemlib_card_class ); ?>"><?php if ( $itemlib_is_checked_out ) : ?><div class="itemlib-checked-out-overlay"><span><?php echo esc_html( $itemlib_overlay_label ); ?></span></div><?php endif; ?>
					<?php if ( $itemlib_thumb ) : ?>
						<div class="itemlib-item-thumb"><?php echo Itemlib_Plugin::kses_image( $itemlib_thumb ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with wp_kses(). ?></div>
					<?php else : ?>
						<div class="itemlib-item-thumb itemlib-item-thumb--placeholder"></div>
					<?php endif; ?>
					<div class="itemlib-item-body">
						<h3 class="itemlib-item-title"><?php echo esc_html( $itemlib_item->post_title ); ?></h3>
						<?php if ( $itemlib_tracking_id ) : ?>
							<span class="itemlib-item-tracking"><?php echo esc_html( $itemlib_tracking_id ); ?></span>
						<?php endif; ?>
						<?php
						$itemlib_excerpt = $itemlib_item->post_excerpt
							? $itemlib_item->post_excerpt
							: ( $itemlib_item->post_content ? wp_trim_words( wp_strip_all_tags( $itemlib_item->post_content ), 25, '…' ) : '' );
						?>
						<?php if ( $itemlib_excerpt ) : ?>
							<p class="itemlib-item-excerpt"><?php echo esc_html( $itemlib_excerpt ); ?></p>
						<?php endif; ?>
						<?php if ( $itemlib_item->post_content ) : ?>
							<a href="#" class="itemlib-read-more" data-item-id="<?php echo (int) $itemlib_item->ID; ?>"><?php echo esc_html( Itemlib_Plugin::get_string( 'read_more' ) ); ?></a>
							<div id="itemlib-fullcontent-<?php echo (int) $itemlib_item->ID; ?>" class="itemlib-item-fullcontent" style="display:none">
								<h3><?php echo esc_html( $itemlib_item->post_title ); ?></h3>
								<?php echo wp_kses_post( wpautop( $itemlib_item->post_content ) ); ?>
							</div>
						<?php endif; ?>
						<?php if ( ! $itemlib_guest_mode && true === $itemlib_can_request ) : ?>
							<button class="itemlib-request-item itemlib-button button" data-item-id="<?php echo (int) $itemlib_item->ID; ?>">
								<?php echo esc_html( Itemlib_Plugin::get_string( 'request_button' ) ); ?>
							</button>
						<?php elseif ( $itemlib_guest_mode && ! $itemlib_is_checked_out ) : ?>
							<?php
							$itemlib_restricted_plans = get_post_meta( $itemlib_item->ID, Itemlib_Post_Type::META_RESTRICTED_PLANS, true );
							if ( ! empty( $itemlib_restricted_plans ) ) {
								$itemlib_names = array_filter(
									array_map(
										function ( $pid ) {
											return Itemlib_Membership::get_plan_display_name( (int) $pid );
										},
										(array) $itemlib_restricted_plans
									)
								);
								/* translators: %s: comma-separated membership plan names. */
								$itemlib_label = sprintf( __( '%s only', 'sablecraft-item-library' ), implode( ', ', $itemlib_names ) );
							} else {
								$itemlib_label = Itemlib_Plugin::get_string( 'members_only' );
							}
							?>
							<span class="itemlib-members-only"><?php echo esc_html( $itemlib_label ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

<?php endif; ?>

<?php if ( ! $itemlib_guest_mode ) : ?>
	<div class="itemlib-request-feedback" style="display:none;"></div>
<?php endif; ?>

<div id="itemlib-desc-modal" class="itemlib-desc-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="itemlib-desc-modal-title">
	<div class="itemlib-desc-modal-box">
		<button class="itemlib-desc-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sablecraft-item-library' ); ?>">&times;</button>
		<div id="itemlib-desc-modal-title" class="itemlib-desc-modal-content"></div>
	</div>
</div>
