<?php
/**
 * Calculates the self-pay estimate.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * The definitive price calculation. assets/js/form.js repeats it only to show a preview.
 */
final class Estimator {

	/**
	 * Returns the estimate in USD, or null when the service or urgency is unknown.
	 *
	 * @param string $service_type Service slug.
	 * @param string $urgency      Urgency slug.
	 * @return array{min: int, max: int}|null
	 */
	public static function estimate( string $service_type, string $urgency ): ?array {
		$service = Services::all()[ $service_type ] ?? null;
		$level   = Services::urgencies()[ $urgency ] ?? null;
		if ( null === $service || null === $level ) {
			return null;
		}

		return array(
			'min' => self::adjust( $service['min'], $level['percent'] ),
			'max' => self::adjust( $service['max'], $level['percent'] ),
		);
	}

	/**
	 * Applies a percentage and rounds to the nearest $5, using integers only.
	 *
	 * @param int $amount  Base amount in USD.
	 * @param int $percent Multiplier as a percentage.
	 */
	private static function adjust( int $amount, int $percent ): int {
		return intdiv( $amount * $percent + 250, 500 ) * 5;
	}
}
