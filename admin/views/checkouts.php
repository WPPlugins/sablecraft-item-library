<?php
/**
 * Admin view: Library → Checkouts.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
?>
<div class="wrap itemlib-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Checkouts', 'sablecraft-item-library' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( isset( $_GET['updated'] ) && '1' === sanitize_key( wp_unslash( $_GET['updated'] ) ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Checkout updated.', 'sablecraft-item-library' ); ?></p></div>
	<?php endif; ?>
	<?php // Errors are shown via admin_notices (Itemlib_Admin::show_expired_membership_notice). ?>

	<?php
	global $wpdb;
	$itemlib_checkout_obj  = Itemlib_Plugin::instance()->checkout;
	$itemlib_status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	$itemlib_search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$itemlib_item_filter   = isset( $_GET['item_id'] ) ? absint( wp_unslash( $_GET['item_id'] ) ) : 0;
	$itemlib_user_filter   = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;
	$itemlib_sort_val      = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'id_desc';
	$itemlib_per_page      = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : 20;
	$itemlib_per_page      = in_array( $itemlib_per_page, array( 10, 20, 50, 100 ), true ) ? $itemlib_per_page : 20;
	$itemlib_page          = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;

	// Parse combined sort value into orderby + order.
	$itemlib_sort_map = array(
		'id_desc'         => array( 'id',         'DESC' ),
		'id_asc'          => array( 'id',         'ASC'  ),
		'start_date_desc' => array( 'start_date', 'DESC' ),
		'start_date_asc'  => array( 'start_date', 'ASC'  ),
		'due_date_asc'    => array( 'due_date',   'ASC'  ),
		'due_date_desc'   => array( 'due_date',   'DESC' ),
		'status_asc'      => array( 'status',     'ASC'  ),
		'item_title_asc'  => array( 'item_title', 'ASC'  ),
		'user_name_asc'   => array( 'user_name',  'ASC'  ),
	);
	list( $itemlib_orderby, $itemlib_order ) = $itemlib_sort_map[ $itemlib_sort_val ] ?? array( 'id', 'DESC' );

	$itemlib_args = array(
		'per_page' => $itemlib_per_page,
		'page'     => $itemlib_page,
		'orderby'  => $itemlib_orderby,
		'order'    => $itemlib_order,
	);
	if ( $itemlib_status_filter ) {
		$itemlib_args['status'] = $itemlib_status_filter;
	}
	if ( $itemlib_item_filter ) {
		$itemlib_args['item_id'] = $itemlib_item_filter;
	}
	if ( $itemlib_user_filter ) {
		$itemlib_args['user_id'] = $itemlib_user_filter;
	}
	if ( $itemlib_search ) {
		$itemlib_args['search'] = $itemlib_search;
	}

	$itemlib_checkouts = $itemlib_checkout_obj->get_all( $itemlib_args );
	$itemlib_total     = $itemlib_checkout_obj->count_all( $itemlib_args );
	$itemlib_labels    = Itemlib_Checkout::status_labels();
	$itemlib_singular  = Itemlib_Plugin::item_singular();
	$itemlib_plural    = Itemlib_Plugin::item_plural();

	// Pre-fetch wc_user_membership post IDs for all users on this page (one query).
	$itemlib_membership_id_map = array();
	$itemlib_co_user_ids = array_unique( array_map( 'intval', array_column( (array) $itemlib_checkouts, 'user_id' ) ) );
	if ( ! empty( $itemlib_co_user_ids ) ) {
		$itemlib_phs = implode( ',', array_fill( 0, count( $itemlib_co_user_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholder list is generated.
		$itemlib_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_author, ID FROM {$wpdb->posts}
				 WHERE post_type = 'wc_user_membership' AND post_status != 'trash'
				 AND post_author IN ({$itemlib_phs})
				 ORDER BY ID DESC",
				$itemlib_co_user_ids
			)
		);
		// phpcs:enable
		foreach ( $itemlib_rows as $itemlib_row ) {
			// Keep highest ID (most recent membership) per user.
			if ( ! isset( $itemlib_membership_id_map[ (int) $itemlib_row->post_author ] ) ) {
				$itemlib_membership_id_map[ (int) $itemlib_row->post_author ] = (int) $itemlib_row->ID;
			}
		}
	}

	// Dropdown data for filters.
	$itemlib_all_items = get_posts( array(
		'post_type'      => Itemlib_Post_Type::POST_TYPE,
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
	$itemlib_checkout_users = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT DISTINCT u.ID, u.display_name, u.user_email
			 FROM {$wpdb->users} u
			 INNER JOIN %i c ON c.user_id = u.ID
			 ORDER BY u.display_name ASC",
			Itemlib_Database::get_table_name()
		)
	) ?: array();

	$itemlib_reset_url = add_query_arg( array_filter( array( 'page' => 'itemlib-checkouts', 'status' => $itemlib_status_filter ) ), admin_url( 'admin.php' ) );
	?>

	<form method="get" class="itemlib-filter-bar">
		<input type="hidden" name="page" value="itemlib-checkouts">
		<?php if ( $itemlib_status_filter ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $itemlib_status_filter ); ?>"><?php endif; ?>

		<input type="search" name="s" value="<?php echo esc_attr( $itemlib_search ); ?>"
			placeholder="<?php esc_attr_e( 'Search name, email, item, notes…', 'sablecraft-item-library' ); ?>"
			class="itemlib-filter-search">

		<select name="item_id" class="itemlib-filter-select">
			<option value=""><?php esc_html_e( 'All items', 'sablecraft-item-library' ); ?></option>
			<?php foreach ( $itemlib_all_items as $itemlib_it ) : ?>
				<option value="<?php echo (int) $itemlib_it->ID; ?>" <?php selected( $itemlib_item_filter, $itemlib_it->ID ); ?>><?php echo esc_html( $itemlib_it->post_title ); ?></option>
			<?php endforeach; ?>
		</select>

		<select name="user_id" class="itemlib-filter-select">
			<option value=""><?php esc_html_e( 'All users', 'sablecraft-item-library' ); ?></option>
			<?php foreach ( $itemlib_checkout_users as $itemlib_cu ) : ?>
				<option value="<?php echo (int) $itemlib_cu->ID; ?>" <?php selected( $itemlib_user_filter, $itemlib_cu->ID ); ?>><?php echo esc_html( $itemlib_cu->display_name . ' (' . $itemlib_cu->user_email . ')' ); ?></option>
			<?php endforeach; ?>
		</select>

		<select name="sort" class="itemlib-filter-select">
			<option value="id_desc"         <?php selected( $itemlib_sort_val, 'id_desc' ); ?>><?php esc_html_e( 'Newest first',      'sablecraft-item-library' ); ?></option>
			<option value="id_asc"          <?php selected( $itemlib_sort_val, 'id_asc' ); ?>><?php esc_html_e( 'Oldest first',       'sablecraft-item-library' ); ?></option>
			<option value="start_date_desc" <?php selected( $itemlib_sort_val, 'start_date_desc' ); ?>><?php esc_html_e( 'Start ↓',  'sablecraft-item-library' ); ?></option>
			<option value="start_date_asc"  <?php selected( $itemlib_sort_val, 'start_date_asc' ); ?>><?php esc_html_e( 'Start ↑',   'sablecraft-item-library' ); ?></option>
			<option value="due_date_asc"    <?php selected( $itemlib_sort_val, 'due_date_asc' ); ?>><?php esc_html_e( 'Due soonest',   'sablecraft-item-library' ); ?></option>
			<option value="due_date_desc"   <?php selected( $itemlib_sort_val, 'due_date_desc' ); ?>><?php esc_html_e( 'Due latest',   'sablecraft-item-library' ); ?></option>
			<option value="status_asc"      <?php selected( $itemlib_sort_val, 'status_asc' ); ?>><?php esc_html_e( 'Status A–Z',     'sablecraft-item-library' ); ?></option>
			<option value="item_title_asc"  <?php selected( $itemlib_sort_val, 'item_title_asc' ); ?>><?php esc_html_e( 'Item A–Z',   'sablecraft-item-library' ); ?></option>
			<option value="user_name_asc"   <?php selected( $itemlib_sort_val, 'user_name_asc' ); ?>><?php esc_html_e( 'User A–Z',    'sablecraft-item-library' ); ?></option>
		</select>

		<select name="per_page" class="itemlib-filter-select itemlib-filter-perpage">
			<?php foreach ( array( 10, 20, 50, 100 ) as $itemlib_pp ) : ?>
				<option value="<?php echo (int) $itemlib_pp; ?>" <?php selected( $itemlib_per_page, $itemlib_pp ); ?>>
					<?php
					/* translators: %d: number of rows per page. */
					echo esc_html( sprintf( __( '%d per page', 'sablecraft-item-library' ), $itemlib_pp ) );
					?>
				</option>
			<?php endforeach; ?>
		</select>

		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'sablecraft-item-library' ); ?></button>
		<a href="<?php echo esc_url( $itemlib_reset_url ); ?>" class="button"><?php esc_html_e( 'Reset', 'sablecraft-item-library' ); ?></a>

		<?php
		$itemlib_export_url = add_query_arg( array_filter( array(
			'page'       => 'itemlib-checkouts',
			'export_csv' => '1',
			'status'     => $itemlib_status_filter,
			's'          => $itemlib_search,
			'item_id'    => $itemlib_item_filter ?: null,
			'user_id'    => $itemlib_user_filter ?: null,
			'sort'       => $itemlib_sort_val,
			'_wpnonce'   => wp_create_nonce( 'itemlib_export_csv' ),
		) ), admin_url( 'admin.php' ) );
		?>
		<a href="<?php echo esc_url( $itemlib_export_url ); ?>" class="button" style="margin-left:8px"><?php esc_html_e( '↓ Export CSV', 'sablecraft-item-library' ); ?></a>
	</form>

	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=itemlib-checkouts' ) ); ?>"<?php echo ! $itemlib_status_filter ? ' class="current"' : ''; ?>><?php esc_html_e( 'All', 'sablecraft-item-library' ); ?></a> |</li>
		<?php
		$itemlib_last_key = array_key_last( $itemlib_labels );
		foreach ( $itemlib_labels as $itemlib_key => $itemlib_label ) :
			?>
			<li><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'itemlib-checkouts', 'status' => $itemlib_key ), admin_url( 'admin.php' ) ) ); ?>"<?php echo $itemlib_status_filter === $itemlib_key ? ' class="current"' : ''; ?>><?php echo esc_html( $itemlib_label ); ?></a> <?php echo $itemlib_key !== $itemlib_last_key ? '|' : ''; ?></li>
		<?php endforeach; ?>
	</ul>

	<table class="wp-list-table widefat fixed striped itemlib-checkouts-table">
		<thead>
			<tr>
				<th style="width:40px"><?php esc_html_e( 'ID', 'sablecraft-item-library' ); ?></th>
				<th><?php esc_html_e( 'User', 'sablecraft-item-library' ); ?></th>
				<th><?php echo esc_html( $itemlib_singular ); ?></th>
				<th style="width:60px"><?php esc_html_e( 'Type', 'sablecraft-item-library' ); ?></th>
				<th style="width:130px"><?php esc_html_e( 'Status', 'sablecraft-item-library' ); ?></th>
				<th style="width:100px"><?php esc_html_e( 'Start', 'sablecraft-item-library' ); ?></th>
				<th style="width:110px"><?php esc_html_e( 'Due', 'sablecraft-item-library' ); ?></th>
				<th><?php esc_html_e( 'Admin Notes', 'sablecraft-item-library' ); ?></th>
				<th style="width:260px"><?php esc_html_e( 'Actions', 'sablecraft-item-library' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $itemlib_checkouts ) ) : ?>
			<tr><td colspan="9"><?php esc_html_e( 'No checkouts found.', 'sablecraft-item-library' ); ?></td></tr>
		<?php else : ?>
			<?php foreach ( $itemlib_checkouts as $itemlib_co ) :
				$itemlib_user       = get_userdata( $itemlib_co->user_id );
				$itemlib_item       = $itemlib_co->item_id > 0 ? get_post( $itemlib_co->item_id ) : null;
				$itemlib_item_title = $itemlib_item ? $itemlib_item->post_title : ( 'random' === $itemlib_co->selection_type ? __( '— Mystery (unassigned) —', 'sablecraft-item-library' ) : '—' );
				$itemlib_transitions = Itemlib_Checkout::allowed_transitions()[ $itemlib_co->status ] ?? array();
				$itemlib_is_mystery_unassigned = ( 'random' === $itemlib_co->selection_type && 0 === (int) $itemlib_co->item_id );
				$itemlib_admin_notes = $itemlib_co->admin_notes ?? '';
				$itemlib_notes_preview = $itemlib_admin_notes ? ( mb_strlen( $itemlib_admin_notes ) > 50 ? mb_substr( $itemlib_admin_notes, 0, 50 ) . '…' : $itemlib_admin_notes ) : '';
			?>
			<tr>
				<td data-label="<?php esc_attr_e( 'ID', 'sablecraft-item-library' ); ?>"><?php echo (int) $itemlib_co->id; ?></td>
				<td data-label="<?php esc_attr_e( 'User', 'sablecraft-item-library' ); ?>">
					<?php if ( $itemlib_user ) :
						$itemlib_mid        = $itemlib_membership_id_map[ (int) $itemlib_co->user_id ] ?? 0;
						$itemlib_member_url = $itemlib_mid
							? admin_url( 'post.php?post=' . $itemlib_mid . '&action=edit' )
							: admin_url( 'user-edit.php?user=' . (int) $itemlib_co->user_id );
					?>
						<a href="<?php echo esc_url( $itemlib_member_url ); ?>" style="text-decoration:none;color:inherit">
							<strong><?php echo esc_html( $itemlib_user->display_name ); ?></strong><br>
							<small><?php echo esc_html( $itemlib_user->user_email ); ?></small>
						</a>
					<?php else : ?>
						<?php
						/* translators: %d: user ID. */
						echo esc_html( sprintf( __( 'User #%d', 'sablecraft-item-library' ), $itemlib_co->user_id ) );
						?>
					<?php endif; ?>
				</td>
				<td data-label="<?php echo esc_attr( $itemlib_singular ); ?>">
					<?php if ( $itemlib_item ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $itemlib_item->ID ) ); ?>" style="text-decoration:none;color:inherit;font-weight:500"><?php echo esc_html( $itemlib_item_title ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $itemlib_item_title ); ?>
					<?php endif; ?>
					<?php if ( $itemlib_is_mystery_unassigned ) : ?>
						<br><a href="#" class="itemlib-assign-item button button-small" data-checkout-id="<?php echo (int) $itemlib_co->id; ?>"><?php esc_html_e( 'Assign item', 'sablecraft-item-library' ); ?></a>
						<div class="itemlib-assign-panel" style="display:none;" data-checkout-id="<?php echo (int) $itemlib_co->id; ?>">
							<p><strong><?php esc_html_e( 'Suggestions (least recently out):', 'sablecraft-item-library' ); ?></strong></p>
							<ul class="itemlib-suggestions">
								<?php foreach ( $itemlib_checkout_obj->get_mystery_suggestions( 5 ) as $itemlib_s ) : ?>
									<li>
										<a href="#" class="itemlib-pick-suggestion" data-item-id="<?php echo (int) $itemlib_s->ID; ?>">
											<?php echo esc_html( $itemlib_s->post_title ); ?>
										</a>
										<small>(<?php echo $itemlib_s->last_returned ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $itemlib_s->last_returned ) ) ) : esc_html__( 'Never returned', 'sablecraft-item-library' ); ?>)</small>
									</li>
								<?php endforeach; ?>
							</ul>
							<p><?php esc_html_e( 'Or search:', 'sablecraft-item-library' ); ?>
								<input type="text" class="itemlib-item-search" placeholder="<?php esc_attr_e( 'Search by title…', 'sablecraft-item-library' ); ?>" />
							</p>
							<ul class="itemlib-search-results"></ul>
						</div>
					<?php endif; ?>
				</td>
				<td data-label="<?php esc_attr_e( 'Type', 'sablecraft-item-library' ); ?>"><?php echo 'random' === $itemlib_co->selection_type ? esc_html__( 'Mystery', 'sablecraft-item-library' ) : esc_html__( 'Pick', 'sablecraft-item-library' ); ?></td>
				<td data-label="<?php esc_attr_e( 'Status', 'sablecraft-item-library' ); ?>">
					<span class="itemlib-status itemlib-status--<?php echo esc_attr( $itemlib_co->status ); ?>"><?php echo esc_html( $itemlib_labels[ $itemlib_co->status ] ?? $itemlib_co->status ); ?></span>
				</td>
				<td data-label="<?php esc_attr_e( 'Start', 'sablecraft-item-library' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $itemlib_co->start_date ) ) ); ?></td>
				<td data-label="<?php esc_attr_e( 'Due', 'sablecraft-item-library' ); ?>">
					<?php if ( $itemlib_co->due_date ) : ?>
						<span style="white-space:nowrap"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $itemlib_co->due_date ) ) ); ?></span>
					<?php else : ?>
						<em><?php esc_html_e( 'Unlimited', 'sablecraft-item-library' ); ?></em>
					<?php endif; ?>
					<?php if ( $itemlib_co->date_returned ) : ?>
						<br><small style="white-space:nowrap"><?php echo esc_html__( 'Returned:', 'sablecraft-item-library' ) . ' ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $itemlib_co->date_returned ) ) ); ?></small>
					<?php endif; ?>
					<?php if ( $itemlib_co->date_completed ) : ?>
						<br><small style="white-space:nowrap"><?php echo esc_html__( 'Completed:', 'sablecraft-item-library' ) . ' ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $itemlib_co->date_completed ) ) ); ?></small>
					<?php endif; ?>
					<?php if ( $itemlib_co->return_order_id ) : ?>
						<br><small style="white-space:nowrap"><a href="<?php echo esc_url( Itemlib_Plugin::order_edit_url( (int) $itemlib_co->return_order_id ) ); ?>">
							<?php
							/* translators: %d: WooCommerce order number. */
							echo esc_html( sprintf( __( 'Order #%d', 'sablecraft-item-library' ), $itemlib_co->return_order_id ) );
							?>
						</a></small>
					<?php endif; ?>
				</td>
				<td data-label="<?php esc_attr_e( 'Notes', 'sablecraft-item-library' ); ?>">
					<a href="#"
					   class="itemlib-notes-edit"
					   data-checkout-id="<?php echo (int) $itemlib_co->id; ?>"
					   data-notes="<?php echo esc_attr( $itemlib_admin_notes ); ?>"
					   title="<?php esc_attr_e( 'Edit admin notes', 'sablecraft-item-library' ); ?>">
						<?php if ( $itemlib_notes_preview ) : ?>
							<?php echo esc_html( $itemlib_notes_preview ); ?>
						<?php else : ?>
							<span class="itemlib-notes-add">+ <?php esc_html_e( 'Add note', 'sablecraft-item-library' ); ?></span>
						<?php endif; ?>
					</a>
				</td>
				<td data-label="<?php esc_attr_e( 'Actions', 'sablecraft-item-library' ); ?>">
					<?php if ( ! empty( $itemlib_transitions ) ) : ?>
						<form method="post" action="" style="display:flex;align-items:center;gap:6px;white-space:nowrap">
							<?php wp_nonce_field( 'itemlib_update_checkout', 'itemlib_checkout_nonce' ); ?>
							<input type="hidden" name="checkout_id" value="<?php echo (int) $itemlib_co->id; ?>">
							<select name="new_status" style="margin:0;width:auto">
								<?php foreach ( $itemlib_transitions as $itemlib_t ) : ?>
									<option value="<?php echo esc_attr( $itemlib_t ); ?>"><?php echo esc_html( $itemlib_labels[ $itemlib_t ] ?? $itemlib_t ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( $itemlib_is_mystery_unassigned ) : ?>
								<input type="hidden" name="item_id" class="itemlib-selected-item-id" value="0">
							<?php endif; ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Update', 'sablecraft-item-library' ); ?></button>
						</form>
					<?php else : ?>
						<em><?php esc_html_e( 'Completed', 'sablecraft-item-library' ); ?></em>
					<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $itemlib_total > $itemlib_per_page ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				$itemlib_page_links = paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
						'total'     => (int) ceil( $itemlib_total / $itemlib_per_page ),
						'current'   => $itemlib_page,
					)
				);
				echo wp_kses_post( (string) $itemlib_page_links );
				?>
			</div>
		</div>
	<?php endif; ?>
</div>

<!-- Admin Notes Modal -->
<div id="itemlib-notes-modal" style="display:none;">
	<div class="itemlib-modal-overlay">
		<div class="itemlib-modal-box">
			<h2><?php esc_html_e( 'Admin Notes', 'sablecraft-item-library' ); ?></h2>
			<p class="description"><?php esc_html_e( 'These notes are only visible to admin users.', 'sablecraft-item-library' ); ?></p>
			<textarea id="itemlib-notes-textarea" rows="8" class="widefat"></textarea>
			<div class="itemlib-modal-actions">
				<button id="itemlib-notes-save" class="button button-primary"><?php esc_html_e( 'Save Notes', 'sablecraft-item-library' ); ?></button>
				<button id="itemlib-notes-cancel" class="button"><?php esc_html_e( 'Cancel', 'sablecraft-item-library' ); ?></button>
			</div>
		</div>
	</div>
</div>
<?php
// phpcs:enable WordPress.Security.NonceVerification.Recommended
