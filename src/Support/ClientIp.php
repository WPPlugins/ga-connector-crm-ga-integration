<?php
/**
 * Visitor IP resolution for pageview enrichment.
 *
 * Keep in sync with GaConnector\Tracking\Http\Request::clientIp() in
 * gaconnector/server-side-tracking (php-server-side-tracking).
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Best-effort public IP for the visitor, matching the tracking API's `ip`
 * field and the PHP library's Request::clientIp() algorithm.
 */
final class ClientIp {

	/**
	 * Proxy / CDN headers that carry the original client IP, in priority
	 * order. Each holds a single IP except `x-forwarded-for` (comma list,
	 * first entry wins) and `forwarded` (RFC 7239, first `for=` wins).
	 *
	 * @var list<string>
	 */
	private const IP_HEADERS = array(
		'cf-connecting-ip',
		'true-client-ip',
		'fastly-client-ip',
		'fly-client-ip',
		'x-envoy-external-address',
		'x-real-ip',
		'x-forwarded-for',
		'forwarded',
		'client-ip',
		'x-client-ip',
		'x-cluster-client-ip',
		'x-appengine-user-ip',
	);

	/**
	 * Public IP used when the request address is missing or non-routable
	 * (loopback / private / reserved), so the tracking API's GeoIP lookup
	 * has something to resolve. Matches the PHP library / tracking backend.
	 */
	private const DEFAULT_IP = '91.90.13.89';

	/**
	 * Resolve the visitor IP from $_SERVER (CDN headers, then REMOTE_ADDR).
	 */
	public static function resolve(): string {
		$from_headers = self::ip_from_headers();
		if ( null !== $from_headers ) {
			return $from_headers;
		}

		$remote_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$remote     = self::normalize_ip( $remote_raw );
		if ( null === $remote || ! self::is_public_ip( $remote ) ) {
			return self::DEFAULT_IP;
		}

		return $remote;
	}

	/**
	 * First valid IP found in the known proxy / CDN headers, or null when
	 * none is present.
	 */
	private static function ip_from_headers(): ?string {
		foreach ( self::IP_HEADERS as $header ) {
			$value = self::header_value( $header );
			if ( null === $value || '' === $value ) {
				continue;
			}

			if ( 'x-forwarded-for' === $header ) {
				$value = explode( ',', $value )[0];
			} elseif ( 'forwarded' === $header ) {
				$value = self::first_forwarded_for( $value );
			}

			$ip = self::normalize_ip( $value );
			if ( null !== $ip ) {
				return $ip;
			}
		}

		return null;
	}

	/**
	 * Read a header from $_SERVER (HTTP_* mapping).
	 */
	private static function header_value( string $header ): ?string {
		$server_key = 'HTTP_' . strtoupper( str_replace( '-', '_', $header ) );
		if ( ! isset( $_SERVER[ $server_key ] ) || '' === $_SERVER[ $server_key ] ) {
			return null;
		}

		return (string) wp_unslash( $_SERVER[ $server_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/**
	 * Extract the first `for=` value from an RFC 7239 `Forwarded` header.
	 */
	private static function first_forwarded_for( string $forwarded ): string {
		$first_element = explode( ',', $forwarded )[0];

		foreach ( explode( ';', $first_element ) as $pair ) {
			$pair = trim( $pair );
			if ( 0 === stripos( $pair, 'for=' ) ) {
				return substr( $pair, 4 );
			}
		}

		return '';
	}

	/**
	 * Trim, unwrap quotes / IPv6 brackets, strip any `:port` on an IPv4
	 * value, and validate. Returns the canonical IP or null when invalid.
	 */
	private static function normalize_ip( string $value ): ?string {
		$value = trim( $value );
		if ( strlen( $value ) >= 2 && '"' === $value[0] && '"' === substr( $value, -1 ) ) {
			$value = substr( $value, 1, -1 );
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}

		if ( '[' === $value[0] ) {
			$close = strpos( $value, ']' );
			if ( false !== $close ) {
				$value = substr( $value, 1, $close - 1 );
			}
		} elseif ( 1 === substr_count( $value, ':' ) ) {
			$value = explode( ':', $value )[0];
		}

		return false !== filter_var( $value, FILTER_VALIDATE_IP ) ? $value : null;
	}

	/**
	 * Whether the value is a valid, routable public IP (not private/reserved).
	 */
	private static function is_public_ip( string $ip ): bool {
		$ip = trim( $ip );
		if ( '' === $ip ) {
			return false;
		}

		if ( 0 === stripos( $ip, '::ffff:' ) ) {
			$mapped = substr( $ip, 7 );
			if ( false !== filter_var( $mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $mapped;
			}
		}

		return false !== filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
	}
}
