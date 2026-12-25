<?php
/**
 * Short history of processed leads.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the latest leads in one option, with the full payload so a failed lead can be recovered.
 */
final class Lead_Log {

	private const OPTION      = 'agency_lead_bridge_log';
	private const MAX_ENTRIES = 15;

	/**
	 * Adds an entry and drops the oldest ones.
	 *
	 * @param array<string, mixed> $payload  Lead payload.
	 * @param array<string, mixed> $delivery Delivery result.
	 */
	public static function add( array $payload, array $delivery ): void {
		$entries = self::all();
		array_unshift(
			$entries,
			array(
				'recorded_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'mode'        => $delivery['mode'],
				'reason'      => $delivery['reason'],
				'status'      => $delivery['status'],
				'latency_ms'  => $delivery['latency_ms'],
				'error'       => $delivery['error'],
				'payload'     => $payload,
			)
		);
		update_option( self::OPTION, array_slice( $entries, 0, self::MAX_ENTRIES ), false );
	}

	/**
	 * Returns the entries, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function all(): array {
		$entries = get_option( self::OPTION );
		return is_array( $entries ) ? array_values( array_filter( $entries, 'is_array' ) ) : array();
	}

	/**
	 * Deletes every entry.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
