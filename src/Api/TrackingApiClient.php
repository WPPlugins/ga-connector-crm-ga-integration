<?php
/**
 * Thin wrapper around wp_remote_* for the GA Connector tracking API.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Api;

use GA_Connector\Support\DebugLogger;
use GA_Connector\Support\Options;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the WordPress HTTP API for talking to the GA Connector
 * tracking service: account verification, the public JS asset, and event
 * (pageview/identify) submission, with optional debug logging.
 */
final class TrackingApiClient {


	private const TIMEOUT_VERIFY = 5;
	private const TIMEOUT_EVENT  = 3;
	private const TIMEOUT_JS     = 5;

	/**
	 * API key attached to authenticated requests.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Base URL (including the /api/v1 prefix) for outbound requests.
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * Whether debug mode (blocking requests + logging) is active.
	 *
	 * @var bool
	 */
	private bool $debug_mode;

	/**
	 * Resolves the API key, base URL, and debug flag, falling back to the
	 * stored plugin options when an argument is not provided.
	 *
	 * @param string|null $api_key    Explicit API key, or null to use the option.
	 * @param string|null $base_url   Explicit base URL, or null to use the option.
	 * @param bool|null   $debug_mode Explicit debug flag, or null to use the option.
	 */
	public function __construct( ?string $api_key = null, ?string $base_url = null, ?bool $debug_mode = null ) {
		$this->api_key    = (string) ( $api_key ?? Options::api_key() );
		$this->base_url   = '' !== (string) $base_url ? (string) $base_url : Options::api_base_url();
		$this->debug_mode = $debug_mode ?? Options::debug_mode();
	}

	/**
	 * The resolved base URL used for outbound requests.
	 */
	public function base(): string {
		return $this->base_url;
	}

	/**
	 * GET /api/v1/account?domain=<host>
	 *
	 * @param string $domain Site domain to verify.
	 * @return array{status:int, body:array<string,mixed>|null, error:string} Result envelope.
	 */
	public function get_account( string $domain ): array {
		$url     = add_query_arg( array( 'domain' => rawurlencode( $domain ) ), $this->base_url . '/account' );
		$headers = array_merge( $this->common_headers(), $this->auth_headers(), $this->debug_headers() );

		$this->log_request( 'account', 'GET', $url, $headers, null );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT_VERIFY,
				'redirection' => 2,
				'headers'     => $headers,
				'user-agent'  => $this->user_agent(),
			)
		);

		$this->log_response( 'account', $response );

		return $this->normalize_json_response( $response );
	}

	/**
	 * GET /api/v1/js — public, no auth.
	 *
	 * @return array{status:int, body:string, content_type:string, error:string}
	 */
	public function get_js(): array {
		$url     = $this->base_url . '/js';
		$headers = array_merge( $this->common_headers(), $this->debug_headers() );

		$this->log_request( 'js', 'GET', $url, $headers, null );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT_JS,
				'redirection' => 2,
				'headers'     => $headers,
				'user-agent'  => $this->user_agent(),
			)
		);

		$this->log_response( 'js', $response );

		if ( is_wp_error( $response ) ) {
			return array(
				'status'       => 0,
				'body'         => '',
				'content_type' => '',
				'error'        => $response->get_error_message(),
			);
		}

		return array(
			'status'       => (int) wp_remote_retrieve_response_code( $response ),
			'body'         => (string) wp_remote_retrieve_body( $response ),
			'content_type' => (string) wp_remote_retrieve_header( $response, 'content-type' ),
			'error'        => '',
		);
	}

	/**
	 * POST /api/v1/events/pageview.
	 *
	 * Fire-and-forget by default; in debug mode the request is blocking and
	 * the upstream response is captured so it can be proxied to the caller.
	 *
	 * @param array<string,mixed> $body Request payload.
	 *
	 * @return array{status:int, body:array<string,mixed>|null, error:string, proxied:bool}
	 */
	public function post_pageview( array $body ): array {
		return $this->post_event( '/events/pageview', $body );
	}

	/**
	 * POST /api/v1/events/identify.
	 *
	 * Fire-and-forget by default; in debug mode the request is blocking and
	 * the upstream response is captured so it can be proxied to the caller.
	 *
	 * @param array<string,mixed> $body Request payload.
	 *
	 * @return array{status:int, body:array<string,mixed>|null, error:string, proxied:bool}
	 */
	public function post_identify( array $body ): array {
		return $this->post_event( '/events/identify', $body );
	}

	/**
	 * Sends a POST event to the given path and normalizes the result.
	 *
	 * @param string              $path Endpoint path (e.g. /events/pageview).
	 * @param array<string,mixed> $body Request payload.
	 *
	 * @return array{status:int, body:array<string,mixed>|null, error:string, proxied:bool}
	 */
	private function post_event( string $path, array $body ): array {
		if ( '' === $this->api_key ) {
			return array(
				'status'  => 0,
				'body'    => null,
				'error'   => 'missing api key',
				'proxied' => false,
			);
		}

		$encoded = wp_json_encode( $body );
		if ( false === $encoded ) {
			return array(
				'status'  => 0,
				'body'    => null,
				'error'   => 'failed to encode request body',
				'proxied' => false,
			);
		}

		$label   = ltrim( $path, '/' );
		$url     = $this->base_url . $path;
		$headers = array_merge(
			$this->common_headers(),
			$this->auth_headers(),
			$this->debug_headers(),
			array( 'Content-Type' => 'application/json' )
		);

		$this->log_request( $label, 'POST', $url, $headers, $encoded );

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => self::TIMEOUT_EVENT,
				'blocking'    => $this->debug_mode,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $encoded,
				'user-agent'  => $this->user_agent(),
			)
		);

		$this->log_response( $label, $response );

		// Outside debug mode the request is non-blocking, so there is no
		// response to proxy — signal fire-and-forget to the caller.
		if ( ! $this->debug_mode ) {
			return array(
				'status'  => 0,
				'body'    => null,
				'error'   => '',
				'proxied' => false,
			);
		}

		return $this->normalize_json_response( $response ) + array( 'proxied' => true );
	}

	/**
	 * Authorization headers for authenticated requests (empty without a key).
	 *
	 * @return array<string,string>
	 */
	private function auth_headers(): array {
		if ( '' === $this->api_key ) {
			return array();
		}
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Accept'        => 'application/json',
		);
	}

	/**
	 * In debug mode, flag the request and add standard cache-invalidation
	 * headers so intermediaries (CDNs, proxies) are forced to serve a fresh
	 * response instead of a cached one.
	 *
	 * @return array<string,string>
	 */
	private function debug_headers(): array {
		if ( ! $this->debug_mode ) {
			return array();
		}

		return array(
			'gac-debug'     => 'true',
			'Cache-Control' => 'no-cache, no-store, must-revalidate',
			'Pragma'        => 'no-cache',
		);
	}

	/**
	 * Headers sent on every request, regardless of auth or debug state.
	 *
	 * @return array<string,string>
	 */
	private function common_headers(): array {
		return array(
			'gac-origin' => untrailingslashit( home_url( '/' ) ),
		);
	}

	/**
	 * The User-Agent string sent with outbound requests.
	 */
	private function user_agent(): string {
		return 'GA_Connector-WP/' . GA_CONNECTOR_VERSION . '; ' . home_url( '/' );
	}

	/**
	 * Logs an outbound request when debug mode is on. The Authorization header
	 * is redacted so the API key never lands in the log.
	 *
	 * @param string               $label   Short request label.
	 * @param string               $method  HTTP method.
	 * @param string               $url     Request URL.
	 * @param array<string,string> $headers Outgoing request headers.
	 * @param string|null          $body    Request body, if any.
	 */
	private function log_request( string $label, string $method, string $url, array $headers, ?string $body ): void {
		if ( ! DebugLogger::enabled() ) {
			return;
		}

		$context = array(
			'method'  => $method,
			'url'     => $url,
			'headers' => $this->redact_headers( $headers ),
		);

		if ( null !== $body ) {
			$context['body'] = $body;
		}

		DebugLogger::log( 'request ' . $label, $context );
	}

	/**
	 * Logs the response (or transport error) for an outbound request when
	 * debug mode is on.
	 *
	 * @param string         $label    Short request label.
	 * @param array|WP_Error $response wp_remote_* response.
	 */
	private function log_response( string $label, $response ): void {
		if ( ! DebugLogger::enabled() ) {
			return;
		}

		if ( is_wp_error( $response ) ) {
			DebugLogger::log(
				'response ' . $label,
				array( 'error' => $response->get_error_message() )
			);
			return;
		}

		DebugLogger::log(
			'response ' . $label,
			array(
				'status' => (int) wp_remote_retrieve_response_code( $response ),
				'body'   => (string) wp_remote_retrieve_body( $response ),
			)
		);
	}

	/**
	 * Returns a copy of the headers with the Authorization value masked.
	 *
	 * @param array<string,string> $headers Outgoing request headers.
	 *
	 * @return array<string,string>
	 */
	private function redact_headers( array $headers ): array {
		foreach ( array_keys( $headers ) as $name ) {
			if ( 'authorization' === strtolower( (string) $name ) ) {
				$headers[ $name ] = 'Bearer ***';
			}
		}
		return $headers;
	}

	/**
	 * Normalizes a wp_remote_* JSON response into a status/body/error envelope.
	 *
	 * @param array|WP_Error $response wp_remote_* response.
	 *
	 * @return array{status:int, body:array<string,mixed>|null, error:string}
	 */
	private function normalize_json_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'body'   => null,
				'error'  => $response->get_error_message(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$body   = null;

		if ( '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$body = $decoded;
			}
		}

		return array(
			'status' => $status,
			'body'   => $body,
			'error'  => '',
		);
	}
}
