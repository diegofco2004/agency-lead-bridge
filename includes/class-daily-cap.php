<?php
/**
 * Daily limit on live webhook calls.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Protects the monthly Make.com quota by counting live attempts per UTC day.
 */
final class Daily_Cap {

	private const OPTION = 'agency_lead_bridge_daily_usage';
	private const LIMIT  = 10;

	/**
	 * Returns the maximum number of live attempts per day.
	 */
	public static function limit(): int {
		/**
		 * Filters how many live attempts are allowed per UTC day.
		 *
		 * @param int $limit Limit. Default 10.
		 */
		return max( 0, (int) apply_filters( 'agency_lead_bridge_daily_live_cap', self::LIMIT ) );
	}

	/**
	 * Returns the live attempts made today.
	 */
	public static function used(): int {
		$usage = get_option( self::OPTION );
		return is_array( $usage ) && gmdate( 'Y-m-d' ) === ( $usage['date'] ?? '' ) ? (int) ( $usage['count'] ?? 0 ) : 0;
	}

	/**
	 * Counts a live attempt. Call it before the request, so failed attempts count too.
	 *
	 * @return bool False when the cap was already reached.
	 */
	public static function consume(): bool {
		$used = self::used();
		if ( $used >= self::limit() ) {
			return false;
		}

		update_option(
			self::OPTION,
			array(
				'date'  => gmdate( 'Y-m-d' ),
				'count' => $used + 1,
			),
			false
		);
		return true;
	}
}
