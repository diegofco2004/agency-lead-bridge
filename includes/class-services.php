<?php
/**
 * The services and urgency levels a visitor can choose.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Provides options keyed by the slug that is sent in the lead, such as "post_op_therapy".
 */
final class Services {

	/**
	 * Returns the available services.
	 *
	 * @return array<string, array{label: string, min: int, max: int}>
	 */
	public static function all(): array {
		$services = array();
		foreach ( Settings::get()['services'] as $index => $row ) {
			if ( '' === $row['name'] ) {
				continue;
			}

			$base = self::slug( $row['name'] );
			$base = '' !== $base ? $base : 'service_' . ( $index + 1 );
			$slug = $base;
			for ( $n = 2; isset( $services[ $slug ] ); $n++ ) {
				$slug = $base . '_' . $n;
			}

			$services[ $slug ] = array(
				'label' => $row['name'],
				'min'   => $row['min'],
				'max'   => $row['max'],
			);
		}

		/**
		 * Filters the available services.
		 *
		 * @param array<string, array{label: string, min: int, max: int}> $services Services keyed by slug.
		 */
		$filtered = apply_filters( 'agency_lead_bridge_services', $services );

		return is_array( $filtered ) ? self::keep_valid( $filtered ) : $services;
	}

	/**
	 * Returns the urgency levels. Multipliers are whole percentages (115 means 1.15) so that PHP and
	 * JavaScript round to exactly the same amount.
	 *
	 * @return array<string, array{label: string, percent: int}>
	 */
	public static function urgencies(): array {
		return array(
			'flexible'   => array(
				'label'   => __( 'Flexible', 'agency-lead-bridge' ),
				'percent' => 100,
			),
			'this_week'  => array(
				'label'   => __( 'This Week', 'agency-lead-bridge' ),
				'percent' => 100,
			),
			'acute_pain' => array(
				'label'   => __( 'Acute Pain / Urgent', 'agency-lead-bridge' ),
				'percent' => 115,
			),
		);
	}

	/**
	 * Drops anything malformed that a filter may have added.
	 *
	 * @param array<mixed> $services Filtered services.
	 * @return array<string, array{label: string, min: int, max: int}>
	 */
	private static function keep_valid( array $services ): array {
		$valid = array();
		foreach ( $services as $key => $service ) {
			$slug = self::slug( (string) $key );
			if ( '' === $slug || ! is_array( $service ) || ! is_string( $service['label'] ?? null ) ) {
				continue;
			}
			if ( ! is_numeric( $service['min'] ?? null ) || ! is_numeric( $service['max'] ?? null ) ) {
				continue;
			}

			$min = (int) $service['min'];
			$max = (int) $service['max'];
			if ( '' === $service['label'] || $min < 0 || $min > $max ) {
				continue;
			}

			$valid[ $slug ] = array(
				'label' => $service['label'],
				'min'   => $min,
				'max'   => $max,
			);
		}
		return $valid;
	}

	/**
	 * Converts a name to a lowercase slug with underscores.
	 *
	 * @param string $name Service name.
	 */
	private static function slug( string $name ): string {
		$slug = preg_replace( '/[^a-z0-9]+/', '_', strtolower( remove_accents( $name ) ) );
		return trim( (string) $slug, '_' );
	}
}
