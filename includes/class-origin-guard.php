<?php
/**
 * Checks that a request comes from this site.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Compares the Origin header, or Referer when there is no Origin, with the site's own address.
 */
final class Origin_Guard {

	/**
	 * Tells whether the request comes from an allowed origin.
	 *
	 * @param \WP_REST_Request $request Current request.
	 */
	public static function allows( \WP_REST_Request $request ): bool {
		$sender = $request->get_header( 'origin' ) ?? $request->get_header( 'referer' );
		$sender = self::authority( $sender );
		if ( null === $sender ) {
			return false;
		}

		/**
		 * Filters the origins that may submit the form.
		 *
		 * @param string[] $origins Full URLs. Only the host and port are compared.
		 */
		$allowed = apply_filters( 'agency_lead_bridge_allowed_origins', array( home_url(), site_url() ) );

		return in_array( $sender, array_map( array( self::class, 'authority' ), (array) $allowed ), true );
	}

	/**
	 * Returns "host" or "host:port", or null when the URL is not valid.
	 *
	 * Ports 80 and 443 count as the default one. The scheme is ignored because a host such as Pantheon
	 * ends HTTPS at the proxy, where WordPress may still see its own address as http.
	 *
	 * @param mixed $url URL or origin.
	 */
	private static function authority( mixed $url ): ?string {
		$parts = is_string( $url ) ? wp_parse_url( trim( $url ) ) : false;
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		$port = $parts['port'] ?? 80;
		return strtolower( $parts['host'] ) . ( in_array( $port, array( 80, 443 ), true ) ? '' : ':' . $port );
	}
}
