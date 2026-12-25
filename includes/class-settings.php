<?php
/**
 * Plugin settings: defaults, reading, sanitizing and the effective webhook URL.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the single settings option.
 */
final class Settings {

	public const OPTION           = 'agency_lead_bridge_settings';
	public const WEBHOOK_CONSTANT = 'AGENCY_LEAD_BRIDGE_WEBHOOK_URL';
	public const SERVICE_ROWS     = 6;
	public const MAX_NAME_LENGTH  = 80;

	private const DEFAULT_BUSINESS_NAME = 'Peak Sports Rehab';

	/**
	 * Creates the default settings. add_option() never overwrites an existing value.
	 */
	public static function install_defaults(): void {
		// Not autoloaded: the option can hold the webhook URL and most pages don't need it.
		add_option( self::OPTION, self::defaults(), '', false );
	}

	/**
	 * Returns the default settings.
	 *
	 * @return array{webhook_url: string, business_name: string, services: list<array{name: string, min: int, max: int}>}
	 */
	public static function defaults(): array {
		return array(
			'webhook_url'   => '',
			'business_name' => self::DEFAULT_BUSINESS_NAME,
			'services'      => self::pad_rows(
				array(
					array(
						'name' => 'Sports Injury Rehab',
						'min'  => 140,
						'max'  => 220,
					),
					array(
						'name' => 'Mobility Assessment',
						'min'  => 95,
						'max'  => 150,
					),
					array(
						'name' => 'Post-Op Therapy',
						'min'  => 130,
						'max'  => 210,
					),
					array(
						'name' => 'Recovery Session',
						'min'  => 70,
						'max'  => 120,
					),
				)
			),
		);
	}

	/**
	 * Returns the stored settings, with defaults for anything missing.
	 *
	 * @return array{webhook_url: string, business_name: string, services: list<array{name: string, min: int, max: int}>}
	 */
	public static function get(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$name = $stored['business_name'] ?? '';
		$url  = $stored['webhook_url'] ?? '';
		$rows = $stored['services'] ?? null;

		return array(
			'webhook_url'   => is_string( $url ) ? $url : '',
			'business_name' => is_string( $name ) && '' !== $name ? $name : $defaults['business_name'],
			'services'      => is_array( $rows ) ? self::pad_rows( $rows ) : $defaults['services'],
		);
	}

	/**
	 * Returns where the webhook setting comes from. A defined constant always wins, even when empty.
	 *
	 * @return string "constant", "option" or "none".
	 */
	public static function webhook_source(): string {
		if ( defined( self::WEBHOOK_CONSTANT ) ) {
			return 'constant';
		}
		return '' !== self::get()['webhook_url'] ? 'option' : 'none';
	}

	/**
	 * Returns the webhook URL in use, or an empty string in simulated mode.
	 */
	public static function webhook_url(): string {
		if ( defined( self::WEBHOOK_CONSTANT ) ) {
			$value = constant( self::WEBHOOK_CONSTANT );
			return is_string( $value ) ? trim( $value ) : '';
		}
		return self::get()['webhook_url'];
	}

	/**
	 * Tells whether a webhook URL is a plain HTTPS address.
	 *
	 * @param string $url URL to check.
	 */
	public static function is_valid_webhook_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& 'https' === strtolower( $parts['scheme'] ?? '' )
			&& '' !== ( $parts['host'] ?? '' )
			&& ! isset( $parts['user'] )
			&& esc_url_raw( $url, array( 'https' ) ) === $url;
	}

	/**
	 * Returns a version of the webhook URL that is safe to display: its host and last four characters.
	 */
	public static function masked_webhook_url(): string {
		$url = self::webhook_url();
		if ( '' === $url ) {
			return '';
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$tail = strlen( $path ) >= 16 ? substr( $path, -4 ) : '';

		return ( is_string( $host ) ? $host : '' ) . '/••••••••' . $tail;
	}

	/**
	 * Sanitizes the submitted settings. Invalid values keep what was stored before.
	 *
	 * WordPress can run this twice on the same save, so its own output has to pass unchanged.
	 *
	 * @param mixed $input Raw settings from the form.
	 * @return array{webhook_url: string, business_name: string, services: list<array{name: string, min: int, max: int}>}
	 */
	public static function sanitize( mixed $input ): array {
		$current = self::get();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		$name = is_string( $input['business_name'] ?? null ) ? sanitize_text_field( $input['business_name'] ) : '';

		return array(
			'webhook_url'   => self::sanitize_webhook_url( $input, $current['webhook_url'] ),
			'business_name' => '' !== $name ? mb_substr( $name, 0, self::MAX_NAME_LENGTH ) : self::DEFAULT_BUSINESS_NAME,
			'services'      => self::sanitize_rows( $input['services'] ?? null, $current['services'] ),
		);
	}

	/**
	 * Applies the webhook field: empty keeps the stored URL and the checkbox removes it.
	 *
	 * @param array<mixed> $input   Raw settings.
	 * @param string       $current Stored URL.
	 */
	private static function sanitize_webhook_url( array $input, string $current ): string {
		if ( defined( self::WEBHOOK_CONSTANT ) ) {
			return $current;
		}
		if ( ! empty( $input['remove_webhook'] ) ) {
			return '';
		}

		$url = is_string( $input['webhook_url'] ?? null ) ? trim( $input['webhook_url'] ) : '';
		if ( '' === $url ) {
			return $current;
		}
		if ( ! self::is_valid_webhook_url( $url ) ) {
			// The rejected value is not repeated here because it may still contain a secret.
			add_settings_error(
				self::OPTION,
				'invalid_webhook',
				__( 'The webhook URL was not changed. Enter a full address that starts with https://.', 'agency-lead-bridge' )
			);
			return $current;
		}
		return $url;
	}

	/**
	 * Sanitizes the six service rows.
	 *
	 * @param mixed                                              $rows    Raw rows.
	 * @param list<array{name: string, min: int, max: int}> $current Stored rows.
	 * @return list<array{name: string, min: int, max: int}>
	 */
	private static function sanitize_rows( mixed $rows, array $current ): array {
		if ( ! is_array( $rows ) ) {
			return $current;
		}

		$clean = array();
		for ( $i = 0; $i < self::SERVICE_ROWS; $i++ ) {
			$row  = is_array( $rows[ $i ] ?? null ) ? $rows[ $i ] : array();
			$name = is_string( $row['name'] ?? null ) ? sanitize_text_field( $row['name'] ) : '';
			$name = mb_substr( $name, 0, self::MAX_NAME_LENGTH );
			if ( '' === $name ) {
				$clean[] = self::empty_row();
				continue;
			}

			$min = self::parse_price( $row['min'] ?? null );
			$max = self::parse_price( $row['max'] ?? null );
			if ( null === $min || null === $max || $min > $max ) {
				add_settings_error(
					self::OPTION,
					'invalid_service_' . $i,
					sprintf(
						/* translators: 1: row number, 2: service name. */
						__( 'Service %1$d (%2$s) was not changed. Use whole dollar amounts, with a minimum that is not higher than the maximum.', 'agency-lead-bridge' ),
						$i + 1,
						$name
					)
				);
				$clean[] = $current[ $i ];
				continue;
			}

			$clean[] = array(
				'name' => $name,
				'min'  => $min,
				'max'  => $max,
			);
		}
		return $clean;
	}

	/**
	 * Parses a whole dollar amount, or returns null when it isn't one.
	 *
	 * @param mixed $value Raw amount.
	 */
	private static function parse_price( mixed $value ): ?int {
		$text = is_string( $value ) || is_int( $value ) ? trim( (string) $value ) : '';
		return 1 === preg_match( '/^\d{1,6}$/D', $text ) ? (int) $text : null;
	}

	/**
	 * Returns exactly six well-formed rows.
	 *
	 * @param array<mixed> $rows Stored rows.
	 * @return list<array{name: string, min: int, max: int}>
	 */
	private static function pad_rows( array $rows ): array {
		$padded = array();
		for ( $i = 0; $i < self::SERVICE_ROWS; $i++ ) {
			$row      = is_array( $rows[ $i ] ?? null ) ? $rows[ $i ] : array();
			$padded[] = array(
				'name' => is_string( $row['name'] ?? null ) ? $row['name'] : '',
				'min'  => self::parse_price( $row['min'] ?? null ) ?? 0,
				'max'  => self::parse_price( $row['max'] ?? null ) ?? 0,
			);
		}
		return $padded;
	}

	/**
	 * Returns an unused service row.
	 *
	 * @return array{name: string, min: int, max: int}
	 */
	private static function empty_row(): array {
		return array(
			'name' => '',
			'min'  => 0,
			'max'  => 0,
		);
	}
}
