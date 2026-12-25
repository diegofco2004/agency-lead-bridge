<?php
/**
 * Sends a lead to the webhook.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Makes one HTTPS request per lead, with no redirects and no retries.
 */
final class Webhook_Client {

	private const TIMEOUT_SECONDS = 8;

	/**
	 * Posts the payload as JSON. Any 2xx status is a success.
	 *
	 * @param string               $url     Webhook URL.
	 * @param array<string, mixed> $payload Lead payload.
	 * @return array{ok: bool, status: int|null, latency_ms: int, error: string|null}
	 */
	public static function send( string $url, array $payload ): array {
		if ( ! Settings::is_valid_webhook_url( $url ) ) {
			return self::result( null, 0, 'The configured webhook URL is not a valid HTTPS address.' );
		}

		$started  = hrtime( true );
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => self::TIMEOUT_SECONDS,
				'redirection' => 0,
				'user-agent'  => 'AgencyLeadBridge/' . VERSION,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			)
		);
		$latency  = (int) round( ( hrtime( true ) - $started ) / 1e6 );

		if ( is_wp_error( $response ) ) {
			return self::result( null, $latency, self::redact( $response->get_error_message(), $url ) );
		}

		// Make replies with plain text ("Accepted"), so only the status matters and the body is never parsed.
		$status = (int) wp_remote_retrieve_response_code( $response );
		$ok     = $status >= 200 && $status < 300;
		return self::result( $status, $latency, $ok ? null : 'The webhook answered with HTTP ' . $status . '.' );
	}

	/**
	 * Builds a delivery result. A null error means success.
	 *
	 * @param int|null    $status  HTTP status, if there was a response.
	 * @param int         $latency Duration in milliseconds.
	 * @param string|null $error   Error description.
	 * @return array{ok: bool, status: int|null, latency_ms: int, error: string|null}
	 */
	private static function result( ?int $status, int $latency, ?string $error ): array {
		return array(
			'ok'         => null === $error,
			'status'     => $status,
			'latency_ms' => $latency,
			'error'      => $error,
		);
	}

	/**
	 * Removes the webhook URL, its parts and any other URL from an error message.
	 *
	 * @param string $message Error message.
	 * @param string $url     Webhook URL.
	 */
	private static function redact( string $message, string $url ): string {
		$secrets = array_filter(
			array(
				$url,
				(string) wp_parse_url( $url, PHP_URL_HOST ),
				trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ),
				(string) wp_parse_url( $url, PHP_URL_QUERY ),
			)
		);

		$message = str_ireplace( $secrets, '[webhook]', $message );
		$message = (string) preg_replace( '#https?://\S+#i', '[url]', $message );
		$message = mb_substr( sanitize_text_field( $message ), 0, 300 );
		return '' !== $message ? $message : 'The webhook request failed.';
	}
}
