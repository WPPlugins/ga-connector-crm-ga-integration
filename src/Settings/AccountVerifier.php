<?php
/**
 * Verifies an API key by calling /account and checking the site domain
 * against the returned allowlist.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Settings;

use GA_Connector\Api\TrackingApiClient;
use GA_Connector\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies an API key by calling the /account endpoint and checking the site
 * domain against the account's allowed-domains list.
 */
final class AccountVerifier {


	public const STATUS_CONNECTED           = 'connected';
	public const STATUS_INVALID_KEY         = 'invalid_key';
	public const STATUS_DOMAIN_NOT_ALLOWED  = 'domain_not_allowed';
	public const STATUS_SUBSCRIPTION_LAPSED = 'subscription_lapsed';
	public const STATUS_NETWORK_ERROR       = 'network_error';
	public const STATUS_UNKNOWN             = 'unknown';

	/**
	 * Why the API recommends a tracking type. Smart tracking doesn't work
	 * with the account's CRM, or the account has none.
	 */
	public const REASON_CRM_UNSUPPORTED = 'crm_unsupported';

	/**
	 * The CRM works with smart tracking, and the tracking the account ran in
	 * the last 30 days decided the type.
	 */
	public const REASON_USAGE = 'usage';

	/**
	 * The CRM works with smart tracking, and the account has no recent
	 * tracking that counts, so smart tracking is recommended.
	 */
	public const REASON_CRM_SUPPORTED = 'crm_supported';

	private const RECOMMENDATION_REASONS = array(
		self::REASON_CRM_UNSUPPORTED,
		self::REASON_USAGE,
		self::REASON_CRM_SUPPORTED,
	);

	/**
	 * Whether a verification status is a definitive rejection that should
	 * disable tracking (as opposed to a transient error that should leave the
	 * current state unchanged).
	 *
	 * @param string $status Verification status constant.
	 */
	public static function is_definitive_failure( string $status ): bool {
		return in_array(
			$status,
			array( self::STATUS_INVALID_KEY, self::STATUS_SUBSCRIPTION_LAPSED, self::STATUS_DOMAIN_NOT_ALLOWED ),
			true
		);
	}

	/**
	 * Verifies the supplied API key against the configured site domain.
	 *
	 * @param string      $api_key  API key to verify.
	 * @param string|null $domain   Domain to check, or null to use the site host.
	 * @param string|null $base_url Optional API base URL override.
	 * @return array{
	 *     status: string,
	 *     account_id?: string,
	 *     account_name?: string,
	 *     account_email?: string,
	 *     allowed_domains?: array<int,string>,
	 *     crm?: string,
	 *     recommended_tracking_type?: string,
	 *     recommendation_reason?: string,
	 *     message: string
	 * }
	 */
	public function verify( string $api_key, ?string $domain = null, ?string $base_url = null ): array {
		$api_key = trim( $api_key );
		if ( '' === $api_key ) {
			return array(
				'status'  => self::STATUS_INVALID_KEY,
				'message' => __( 'Please enter an API key.', 'ga-connector-crm-ga-integration' ),
			);
		}

		$site_host = $this->normalize_host( $domain ?? $this->site_host() );
		if ( '' === $site_host ) {
			return array(
				'status'  => self::STATUS_UNKNOWN,
				'message' => __( 'Could not determine the site domain.', 'ga-connector-crm-ga-integration' ),
			);
		}

		$client   = new TrackingApiClient( $api_key, $base_url );
		$response = $client->get_account( $site_host );

		if ( 0 === $response['status'] ) {
			return array(
				'status'  => self::STATUS_NETWORK_ERROR,
				'message' => sprintf(
				/* translators: %s: low-level error message */
					__( 'Could not reach the GA Connector API: %s', 'ga-connector-crm-ga-integration' ),
					$response['error']
				),
			);
		}

		if ( 401 === $response['status'] ) {
			return array(
				'status'  => self::STATUS_INVALID_KEY,
				'message' => __( 'The API key is invalid. Double-check the value from your GA Connector dashboard.', 'ga-connector-crm-ga-integration' ),
			);
		}

		if ( 403 === $response['status'] ) {
			return array(
				'status'  => self::STATUS_SUBSCRIPTION_LAPSED,
				'message' => __( 'Your GA Connector subscription is not active. Please update billing and try again.', 'ga-connector-crm-ga-integration' ),
			);
		}

		if ( 200 !== $response['status'] || ! is_array( $response['body'] ) ) {
			return array(
				'status'  => self::STATUS_UNKNOWN,
				'message' => sprintf(
				/* translators: %d: HTTP status code */
					__( 'Unexpected response from the GA Connector API (HTTP %d).', 'ga-connector-crm-ga-integration' ),
					$response['status']
				),
			);
		}

		$body = $response['body'];

		$allowed_domains = array();
		if ( isset( $body['allowed_domains'] ) && is_array( $body['allowed_domains'] ) ) {
			foreach ( $body['allowed_domains'] as $entry ) {
				if ( is_string( $entry ) && '' !== $entry ) {
					$allowed_domains[] = $this->normalize_host( $entry );
				}
			}
		}

		if ( ! $this->host_is_allowed( $site_host, $allowed_domains ) ) {
			$registered = ! empty( $allowed_domains ) ? implode( ', ', $allowed_domains ) : '—';
			return array(
				'status'          => self::STATUS_DOMAIN_NOT_ALLOWED,
				'allowed_domains' => $allowed_domains,
				'message'         => sprintf(
				/* translators: 1: current site host, 2: comma-separated allowed domains. */
					__( 'This site\'s domain (%1$s) is not registered on your GA Connector account. Registered domains: %2$s', 'ga-connector-crm-ga-integration' ),
					$site_host,
					$registered
				),
			);
		}

		return array(
			'status'                    => self::STATUS_CONNECTED,
			'account_id'                => isset( $body['account_id'] ) ? (string) $body['account_id'] : '',
			'account_name'              => isset( $body['account_name'] ) ? (string) $body['account_name'] : '',
			'account_email'             => isset( $body['email'] ) ? (string) $body['email'] : '',
			'allowed_domains'           => $allowed_domains,
			'crm'                       => isset( $body['crm'] ) && is_string( $body['crm'] ) ? trim( $body['crm'] ) : '',
			'recommended_tracking_type' => $this->recommended_tracking_type( $body ),
			'recommendation_reason'     => $this->recommendation_reason( $body ),
			'message'                   => __( 'Connected.', 'ga-connector-crm-ga-integration' ),
		);
	}

	/**
	 * The tracking type the API recommends for the account (smart,
	 * cookie_based or both, the same names this plugin saves), or '' when
	 * the API sends none or one this plugin version doesn't know. The API
	 * decides from the account's CRM and the tracking it ran recently, so
	 * the plugin keeps no CRM list or usage rule of its own and both can
	 * change without a plugin update.
	 *
	 * @param array<string,mixed> $body Decoded /account response.
	 */
	private function recommended_tracking_type( array $body ): string {
		$value = $body['recommended_tracking_type'] ?? '';
		return is_string( $value ) && Options::is_valid_tracking_type( $value ) ? $value : '';
	}

	/**
	 * Why the API recommends that type (one of the REASON_* constants), or ''
	 * when it sends none or one this plugin version doesn't know.
	 *
	 * @param array<string,mixed> $body Decoded /account response.
	 */
	private function recommendation_reason( array $body ): string {
		$value = $body['recommendation_reason'] ?? '';
		return is_string( $value ) && in_array( $value, self::RECOMMENDATION_REASONS, true ) ? $value : '';
	}

	/**
	 * Whether the site host matches one of the account's allowed hosts.
	 *
	 * @param string            $host    Site host to check.
	 * @param array<int,string> $allowed Normalized allowed hosts.
	 */
	private function host_is_allowed( string $host, array $allowed ): bool {
		foreach ( $allowed as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}
			if ( strtolower( $candidate ) === strtolower( $host ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The normalized host of the current site.
	 */
	private function site_host(): string {
		$home = home_url( '/' );
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		return $this->normalize_host( $host );
	}

	/**
	 * Reduces a URL or host value to a bare, lowercased host name.
	 *
	 * @param string $host Raw host or URL.
	 */
	private function normalize_host( string $host ): string {
		$host = trim( $host );
		if ( '' === $host ) {
			return '';
		}
		// Strip scheme if a full URL was supplied.
		if ( false !== strpos( $host, '://' ) ) {
			$parsed = wp_parse_url( $host, PHP_URL_HOST );
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$host = $parsed;
			}
		}
		// Strip port and leading "www.".
		$host = preg_replace( '/:\d+$/', '', $host ) ?? $host;
		return strtolower( ltrim( $host ) );
	}
}
