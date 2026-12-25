<?php
/**
 * Removes the plugin's own options and transients, and nothing else.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function (): void {
	global $wpdb;

	delete_option( 'agency_lead_bridge_settings' );
	delete_option( 'agency_lead_bridge_log' );
	delete_option( 'agency_lead_bridge_daily_usage' );

	// Rate limit transients are keyed by a hash, so they have to be looked up by prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$transient_rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_agency_lead_bridge_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_agency_lead_bridge_' ) . '%'
		)
	);

	foreach ( $transient_rows as $option_name ) {
		delete_option( $option_name );
	}
} )();
