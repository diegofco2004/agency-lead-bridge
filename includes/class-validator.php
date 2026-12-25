<?php
/**
 * Validates and sanitizes lead input.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted input into a clean lead or a list of errors by field.
 */
final class Validator {

	public const LIMITS = array(
		'name'    => 80,
		'email'   => 120,
		'phone'   => 30,
		'zipCode' => 10,
		'message' => 1000,
	);

	/**
	 * Returns the error message for each field. The form uses the same messages.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return array(
			'name'        => __( 'Enter your name, using 2 to 80 characters.', 'agency-lead-bridge' ),
			'email'       => __( 'Enter a valid email address, like name@example.com.', 'agency-lead-bridge' ),
			'phone'       => __( 'Enter a 10-digit US phone number.', 'agency-lead-bridge' ),
			'zipCode'     => __( 'Enter a 5-digit US ZIP code.', 'agency-lead-bridge' ),
			'serviceType' => __( 'Choose a service.', 'agency-lead-bridge' ),
			'urgency'     => __( 'Choose how soon you need an appointment.', 'agency-lead-bridge' ),
			'message'     => __( 'Keep your message to 1,000 characters or fewer.', 'agency-lead-bridge' ),
		);
	}

	/**
	 * Validates a lead. Only known fields are returned, so a client-sent id, source, createdAt,
	 * homeSize or estimatedRange is dropped.
	 *
	 * @param array<mixed> $input Untrusted input.
	 * @return array{lead: array<string, string|null>, errors: array<string, string>}
	 */
	public static function validate( array $input ): array {
		$raw = array();
		foreach ( array_keys( self::messages() ) as $field ) {
			$value         = $input[ $field ] ?? '';
			$raw[ $field ] = is_string( $value ) || is_int( $value ) ? trim( (string) $value ) : '';
		}

		$name    = self::plain_text( sanitize_text_field( $raw['name'] ) );
		$email   = strtolower( $raw['email'] );
		$phone   = self::normalize_phone( $raw['phone'] );
		$message = self::plain_text( sanitize_textarea_field( $raw['message'] ) );

		$valid = array(
			'name'        => mb_strlen( $name ) >= 2 && mb_strlen( $raw['name'] ) <= self::LIMITS['name'],
			'email'       => strlen( $email ) <= self::LIMITS['email'] && false !== is_email( $email ) && sanitize_email( $email ) === $email,
			'phone'       => null !== $phone,
			'zipCode'     => 1 === preg_match( '/^\d{5}(-\d{4})?$/D', $raw['zipCode'] ),
			'serviceType' => isset( Services::all()[ $raw['serviceType'] ] ),
			'urgency'     => isset( Services::urgencies()[ $raw['urgency'] ] ),
			// A message that isn't text is an error, not an empty message.
			'message'     => mb_strlen( $raw['message'] ) <= self::LIMITS['message'] && ! is_array( $input['message'] ?? null ),
		);

		return array(
			'lead'   => array(
				'name'        => $name,
				'email'       => $email,
				'phone'       => $phone,
				'zipCode'     => $raw['zipCode'],
				'serviceType' => $raw['serviceType'],
				'urgency'     => $raw['urgency'],
				'message'     => '' !== $message ? $message : null,
			),
			'errors' => array_diff_key( self::messages(), array_filter( $valid ) ),
		);
	}

	/**
	 * Returns a US number as (303) 555-0142, or null if it isn't valid.
	 *
	 * @param string $value Phone number as typed.
	 */
	private static function normalize_phone( string $value ): ?string {
		if ( strlen( $value ) > self::LIMITS['phone'] || 1 !== preg_match( '/^[\d\s().+-]+$/D', $value ) ) {
			return null;
		}

		$digits = (string) preg_replace( '/\D/', '', $value );
		$digits = (string) preg_replace( '/^1(?=\d{10}$)/D', '', $digits );
		if ( 1 !== preg_match( '/^([2-9]\d{2})([2-9]\d{2})(\d{4})$/D', $digits, $match ) ) {
			return null;
		}
		return sprintf( '(%s) %s-%s', $match[1], $match[2], $match[3] );
	}

	/**
	 * Restores a lone "<", which WordPress sanitizing turns into an HTML entity. The payload is plain
	 * text ("pain level < 5"), and every output escapes it again.
	 *
	 * @param string $text Sanitized text.
	 */
	private static function plain_text( string $text ): string {
		return str_replace( '&lt;', '<', $text );
	}
}
