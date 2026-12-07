<?php
/**
 * Server-side client for tracker, GA Connector's cookie-based tracking
 * service on gacjs.com.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Api;

use GA_Connector\Support\DebugLogger;
use GA_Connector\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches tracker's client script (/js) and server script (/sjs) for the
 * site's proxy endpoints. tracker takes no API key: it finds the account by
 * the page's domain, so the key is never sent here.
 */
final class CookieTrackerClient {


	private const TIMEOUT = 5;

	/**
	 * Origin of the tracker service, with no trailing slash.
	 *
	 * @var string
	 */
	private string $origin;

	/**
	 * Builds a client for the given origin, or the configured one.
	 *
	 * @param string|null $origin Tracker origin; defaults to Options::tracker_origin().
	 */
	public function __construct( ?string $origin = null ) {
		$this->origin = null !== $origin && '' !== $origin ? $origin : Options::tracker_origin();
	}

	/**
	 * The origin this client calls.
	 */
	public function origin(): string {
		return $this->origin;
	}

	/**
	 * GET /js: tracker's client script. Sends no visitor data.
	 *
	 * @return array{status:int, body:string, error:string}
	 */
	public function get_js(): array {
		return $this->get( 'tracker js', $this->origin . '/js', array(), 'GA_Connector-WP/' . GA_CONNECTOR_VERSION );
	}

	/**
	 * GET /sjs: tracker's server script, which works out the visitor's
	 * traffic source and returns it as a `gaconnector.track(...)` call.
	 *
	 * The tracker service reads the page URL and referrer from the query, refuses
	 * the request when the Referer header is missing, and takes the visitor's IP
	 * from X-Forwarded-For and the device from User-Agent. Without these it
	 * would see the site's server instead of the visitor.
	 *
	 * @param string $page_url   Page the visitor is on.
	 * @param string $referrer   Page the visitor came from, or ''.
	 * @param string $ip         Visitor's IP address.
	 * @param string $user_agent Visitor's user agent.
	 *
	 * @return array{status:int, body:string, error:string}
	 */
	public function get_sjs( string $page_url, string $referrer, string $ip, string $user_agent ): array {
		$url = $this->origin . '/sjs?page_url=' . rawurlencode( $page_url ) . '&referer=' . rawurlencode( $referrer );

		$headers = array(
			'Referer'         => $page_url,
			'X-Forwarded-For' => $ip,
		);

		return $this->get( 'tracker sjs', $url, $headers, $user_agent );
	}

	/**
	 * Sends a GET request and returns its status and body.
	 *
	 * @param string               $label      Label for the debug log.
	 * @param string               $url        Request URL.
	 * @param array<string,string> $headers    Request headers.
	 * @param string               $user_agent User-Agent to send.
	 *
	 * @return array{status:int, body:string, error:string}
	 */
	private function get( string $label, string $url, array $headers, string $user_agent ): array {
		if ( DebugLogger::enabled() ) {
			DebugLogger::log(
				'request ' . $label,
				array(
					'method'     => 'GET',
					'url'        => $url,
					'headers'    => $headers,
					'user-agent' => $user_agent,
				)
			);
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => $headers,
				'user-agent'  => $user_agent,
			)
		);

		if ( is_wp_error( $response ) ) {
			if ( DebugLogger::enabled() ) {
				DebugLogger::log( 'response ' . $label, array( 'error' => $response->get_error_message() ) );
			}
			return array(
				'status' => 0,
				'body'   => '',
				'error'  => $response->get_error_message(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );

		if ( DebugLogger::enabled() ) {
			DebugLogger::log(
				'response ' . $label,
				array(
					'status' => $status,
					'body'   => $body,
				)
			);
		}

		return array(
			'status' => $status,
			'body'   => $body,
			'error'  => '',
		);
	}
}
