<?php
/**
 * Admin reports.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Overdue, long-out and expired-membership reports.
 */
class Itemlib_Reports {

	const EXPIRED_COUNT_TRANSIENT = 'itemlib_expired_member_count';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 15 );
		// Clear the expired-member count cache whenever membership or checkout state changes.
		add_action( 'woocommerce_memberships_user_membership_status_changed', array( $this, 'clear_expired_count_cache' ) );
		add_action( 'itemlib_checkout_status_changed', array( $this, 'clear_expired_count_cache' ) );
	}

	public function clear_expired_count_cache(): void {
		delete_transient( self::EXPIRED_COUNT_TRANSIENT );
	}

	public function register_menu(): void {
		add_submenu_page(
			'itemlib-library',
			__( 'Library Reports', 'sablecraft-item-library' ),
			__( 'Reports', 'sablecraft-item-library' ),
			'manage_woocommerce',
			'itemlib-reports',
			array( $this, 'render' )
		);
	}

	public function render(): void {
		include ITEMLIB_PLUGIN_DIR . 'admin/views/reports.php';
	}

	/**
	 * Return checkouts that are still active but the member's WC Membership has expired.
	 * Results are keyed by checkout row; also returns a map of user_id => last-ended membership date.
	 */
	public function get_expired_membership_checkouts(): array {
		if ( ! function_exists( 'wc_memberships_get_user_active_memberships' ) ) {
			return array();
		}

		global $wpdb;
		$terminal = array( Itemlib_Checkout::STATUS_RETURNED, Itemlib_Checkout::STATUS_COMPLETED );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$checkouts = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status NOT IN (%s, %s) ORDER BY start_date ASC',
				Itemlib_Database::get_table_name(),
				$terminal[0],
				$terminal[1]
			)
		) ?: array();

		if ( empty( $checkouts ) ) {
			return array();
		}

		$user_ids         = array_unique( array_map( 'intval', array_column( (array) $checkouts, 'user_id' ) ) );
		$expired_user_ids = array();
		foreach ( $user_ids as $uid ) {
			if ( empty( wc_memberships_get_user_active_memberships( $uid ) ) ) {
				$expired_user_ids[] = $uid;
			}
		}

		if ( empty( $expired_user_ids ) ) {
			return array();
		}

		return array_values( array_filter( $checkouts, function( $co ) use ( $expired_user_ids ) {
			return in_array( (int) $co->user_id, $expired_user_ids, true );
		} ) );
	}

	/** Cached count used for the admin alert banner (2-minute transient). */
	public function count_expired_membership_checkouts(): int {
		$cached = get_transient( self::EXPIRED_COUNT_TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count = count( $this->get_expired_membership_checkouts() );
		set_transient( self::EXPIRED_COUNT_TRANSIENT, $count, 2 * MINUTE_IN_SECONDS );
		return $count;
	}

	/** Return overdue checkouts (have a due_date that has passed). */
	public function get_overdue(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i
				WHERE due_date IS NOT NULL
				  AND due_date < %s
				  AND status NOT IN (%s, %s)
				ORDER BY due_date ASC',
				Itemlib_Database::get_table_name(),
				current_time( 'mysql', true ),
				Itemlib_Checkout::STATUS_RETURNED,
				Itemlib_Checkout::STATUS_COMPLETED
			)
		) ?: array();
	}

	/**
	 * Return checkouts currently with users, grouped into threshold bands.
	 * e.g. band 30 = 30–60 days, band 60 = 60–90 days, band 90 = 90+ days.
	 *
	 * @return array keyed by threshold (int days), value = array of checkout rows.
	 */
	public function get_long_out(): array {
		global $wpdb;
		$settings   = Itemlib_Plugin::get_settings();
		$thresholds = ! empty( $settings['long_out_thresholds'] ) ? (array) $settings['long_out_thresholds'] : array( 30, 60, 90 );
		sort( $thresholds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s ORDER BY start_date ASC',
				Itemlib_Database::get_table_name(),
				Itemlib_Checkout::STATUS_WITH_USER
			)
		) ?: array();

		$now    = time();
		$banded = array();
		foreach ( $thresholds as $days ) {
			$banded[ $days ] = array();
		}

		foreach ( $rows as $row ) {
			$days_out = (int) floor( ( $now - strtotime( $row->start_date ) ) / DAY_IN_SECONDS );
			// Find which band this falls into (highest threshold that is <= days_out).
			// Rows below all thresholds are ignored (not out long enough).
			foreach ( array_reverse( $thresholds ) as $t ) {
				if ( $days_out >= $t ) {
					$banded[ $t ][] = $row;
					break;
				}
			}
		}

		return $banded;
	}

	/**
	 * Output a table of checkout rows for the reports page.
	 *
	 * @param array  $rows     Checkout rows.
	 * @param string $singular Singular item name.
	 */
	public static function render_checkout_table( array $rows, string $singular ): void {
		$labels   = Itemlib_Checkout::status_labels();
		$date_fmt = get_option( 'date_format' );
		?>
		<table class="wp-list-table widefat fixed striped itemlib-checkouts-table" style="margin-bottom:1.5em">
			<thead>
				<tr>
					<th><?php esc_html_e( 'ID', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'User', 'sablecraft-item-library' ); ?></th>
					<th><?php echo esc_html( $singular ); ?></th>
					<th><?php esc_html_e( 'Status', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Start Date', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Due Date', 'sablecraft-item-library' ); ?></th>
					<th><?php esc_html_e( 'Days Out', 'sablecraft-item-library' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $rows as $co ) :
				$user = get_userdata( $co->user_id );
				$item = $co->item_id > 0 ? get_post( $co->item_id ) : null;
				$days = (int) floor( ( time() - strtotime( $co->start_date ) ) / DAY_IN_SECONDS );
				?>
				<tr>
					<td><?php echo (int) $co->id; ?></td>
					<td>
						<?php
						echo $user
							? esc_html( $user->display_name )
							/* translators: %d: user ID. */
							: esc_html( sprintf( __( 'User #%d', 'sablecraft-item-library' ), $co->user_id ) );
						?>
					</td>
					<td><?php echo $item ? esc_html( $item->post_title ) : '&mdash;'; ?></td>
					<td><span class="itemlib-status itemlib-status--<?php echo esc_attr( $co->status ); ?>"><?php echo esc_html( $labels[ $co->status ] ?? $co->status ); ?></span></td>
					<td><?php echo esc_html( date_i18n( $date_fmt, strtotime( $co->start_date ) ) ); ?></td>
					<td>
						<?php if ( $co->due_date ) : ?>
							<?php echo esc_html( date_i18n( $date_fmt, strtotime( $co->due_date ) ) ); ?>
						<?php else : ?>
							<em><?php esc_html_e( 'Unlimited', 'sablecraft-item-library' ); ?></em>
						<?php endif; ?>
					</td>
					<td><?php echo (int) $days; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
