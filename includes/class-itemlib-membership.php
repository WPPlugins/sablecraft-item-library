<?php
/**
 * WooCommerce Memberships integration.
 *
 * @package Sablecraft_Item_Library
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads plan limits for members. All calls are guarded so nothing fails if
 * WooCommerce Memberships is inactive.
 */
class Itemlib_Membership {

	/**
	 * Return the library plan settings for a user's first active membership
	 * that has library settings configured. Returns null if none found.
	 */
	public static function get_user_plan_settings( int $user_id ): ?array {
		if ( ! Itemlib_Plugin::is_memberships_active() ) {
			return null;
		}

		$memberships = (array) wc_memberships_get_user_active_memberships( $user_id );
		$settings    = Itemlib_Plugin::get_settings();

		foreach ( $memberships as $membership ) {
			$plan_id = $membership->get_plan_id();
			if ( isset( $settings['membership_plans'][ $plan_id ] ) ) {
				return $settings['membership_plans'][ $plan_id ];
			}
		}

		return null;
	}

	/**
	 * Return true if the user has any active membership with library settings.
	 */
	public static function user_has_library_access( int $user_id ): bool {
		return null !== self::get_user_plan_settings( $user_id );
	}

	/**
	 * Return all WC Memberships plans (requires plugin active).
	 *
	 * @return WC_Memberships_Membership_Plan[]
	 */
	public static function get_all_plans(): array {
		if ( ! Itemlib_Plugin::is_memberships_active() ) {
			return array();
		}
		$plans = wc_memberships()->get_plans_instance()->get_membership_plans();
		return is_array( $plans ) ? $plans : array();
	}

	/**
	 * Return the display name for a plan: short name if set, otherwise full plan name.
	 */
	public static function get_plan_display_name( int $plan_id ): string {
		$settings = Itemlib_Plugin::get_settings();
		$ps       = $settings['membership_plans'][ $plan_id ] ?? null;
		if ( $ps && ! empty( $ps['short_name'] ) ) {
			return $ps['short_name'];
		}
		foreach ( self::get_all_plans() as $plan ) {
			if ( (int) $plan->get_id() === $plan_id ) {
				return $plan->get_name();
			}
		}
		return '';
	}

	/**
	 * Default empty settings for a new plan configuration.
	 */
	public static function default_plan_settings(): array {
		return array(
			'short_name'         => '',
			'items_at_a_time'    => 1,
			'borrows_per_period' => 0,
			'period_days'        => 30,
			'selection_type'     => 'pick',
			'duration_days'      => 0,
			'free_returns'       => '',   // '' = unlimited, 0 = none, int = count per period
		);
	}
}
