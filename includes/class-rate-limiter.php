<?php
/**
 * Fixed-window limits by IP and for the whole site.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Counts submissions in transients. A window starts with its first submission and is never extended.
 */
final class Rate_Limiter {

	private const PREFIX        = 'agency_lead_bridge_rate_';
	private const IP_LIMIT      = 5;
	private const IP_WINDOW     = 10 * MINUTE_IN_SECONDS;
	private const GLOBAL_LIMIT  = 30;
	private const GLOBAL_WINDOW = HOUR_IN_SECONDS;

	/**
	 * Counts a visitor's submission, unless the IP or the site is over its limit.
	 *
	 * @return int Seconds to wait, or 0 when the submission is allowed.
	 */
	public static function consume_visitor(): int {
		/**
		 * Filters how many valid submissions an IP can make every 10 minutes.
		 *
		 * @param int $limit Limit. Default 5.
		 */
		$limit = (int) apply_filters( 'agency_lead_bridge_ip_limit', self::IP_LIMIT );
		$key   = self::ip_key();

		$wait = self::seconds_to_wait( $key, $limit, self::IP_WINDOW );
		if ( $wait > 0 ) {
			return $wait;
		}

		// The IP is counted last, so a visitor doesn't lose an attempt when the site limit is the one reached.
		$wait = self::consume_global();
		if ( 0 === $wait ) {
			self::hit( $key, self::IP_WINDOW );
		}
		return $wait;
	}

	/**
	 * Counts a submission against the site limit only.
	 *
	 * @return int Seconds to wait, or 0 when the submission is allowed.
	 */
	public static function consume_global(): int {
		/**
		 * Filters how many submissions the whole site accepts per hour.
		 *
		 * @param int $limit Limit. Default 30.
		 */
		$limit = (int) apply_filters( 'agency_lead_bridge_global_limit', self::GLOBAL_LIMIT );
		$key   = self::PREFIX . 'global';

		$wait = self::seconds_to_wait( $key, $limit, self::GLOBAL_WINDOW );
		if ( 0 === $wait ) {
			self::hit( $key, self::GLOBAL_WINDOW );
		}
		return $wait;
	}

	/**
	 * Returns the seconds left in a window that is full, or 0 when there is room.
	 *
	 * @param string $key    Transient name.
	 * @param int    $limit  Maximum count.
	 * @param int    $length Window length in seconds.
	 */
	private static function seconds_to_wait( string $key, int $limit, int $length ): int {
		$window = self::window( $key, $length );
		return $window['count'] >= $limit ? $window['reset_at'] - time() : 0;
	}

	/**
	 * Adds one to a window and keeps its original end.
	 *
	 * @param string $key    Transient name.
	 * @param int    $length Window length in seconds.
	 */
	private static function hit( string $key, int $length ): void {
		$window = self::window( $key, $length );
		++$window['count'];
		set_transient( $key, $window, max( 1, $window['reset_at'] - time() ) );
	}

	/**
	 * Returns the current window, or a new one when it is missing or has ended.
	 *
	 * @param string $key    Transient name.
	 * @param int    $length Window length in seconds.
	 * @return array{count: int, reset_at: int}
	 */
	private static function window( string $key, int $length ): array {
		$window = get_transient( $key );
		if ( is_array( $window ) && isset( $window['count'], $window['reset_at'] ) && $window['reset_at'] > time() ) {
			return $window;
		}
		return array(
			'count'    => 0,
			'reset_at' => time() + $length,
		);
	}

	/**
	 * Returns the transient name for the current IP. Only a keyed hash is stored, never the IP.
	 *
	 * X-Forwarded-For is not used because visitors can fake it.
	 */
	private static function ip_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return self::PREFIX . 'ip_' . hash_hmac( 'sha256', $ip, wp_salt() );
	}
}
