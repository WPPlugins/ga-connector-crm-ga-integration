<?php
/**
 * Typed accessors for plugin options.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Typed accessors and helpers for reading and writing the plugin's stored
 * settings option, including API base-URL resolution and domain normalization.
 */
final class Options {


	public const OPTION_KEY = 'ga_connector_settings';

	public const MODE_PRODUCTION = 'production';
	public const MODE_STAGING    = 'staging';
	public const MODE_LOCAL      = 'local';
	public const MODE_CUSTOM     = 'custom';

	private const MODE_HOSTS = array(
		self::MODE_PRODUCTION => 'https://track.gaconnector.com',
		self::MODE_STAGING    => 'https://track-staging.gaconnector.com',
		self::MODE_LOCAL      => 'http://localhost:8080',
	);

	private const API_PATH = '/api/v1';

	/*
	 * Tracking types, named after the products customers see. GA Connector
	 * has two tracking products, and a site can run either one or both:
	 *
	 * - smart:        smart tracking, GA Connector's server-side script
	 *                 (track), proxied through this site's REST API with the
	 *                 API key attached on the server. The default, and the
	 *                 only behavior of plugin versions before the setting
	 *                 existed.
	 * - cookie_based: cookie-based tracking, GA Connector's cookie-based
	 *                 script (tracker), also proxied through this site's REST
	 *                 API, from gacjs.com. It stores the traffic source in
	 *                 first-party cookies and fills hidden fields in the
	 *                 site's forms.
	 */
	public const TRACKING_TYPE_SMART        = 'smart';
	public const TRACKING_TYPE_COOKIE_BASED = 'cookie_based';
	public const TRACKING_TYPE_BOTH         = 'both';

	/**
	 * Values that unreleased test builds (Nov 2026) saved before the types
	 * were named after the products, and the type each one means now.
	 */
	private const LEGACY_TRACKING_TYPES = array(
		'track'   => self::TRACKING_TYPE_SMART,
		'tracker' => self::TRACKING_TYPE_COOKIE_BASED,
	);

	/**
	 * Where the plugin fetches tracker from. Production sites always use
	 * gacjs.com. When the developer API endpoint points anywhere other than
	 * production, tracker comes from staging, so test sites never send traffic
	 * to production tracker.
	 */
	private const TRACKER_ORIGIN_PRODUCTION = 'https://gacjs.com';
	private const TRACKER_ORIGIN_STAGING    = 'https://staging.gacjs.com';

	/**
	 * Returns the full settings array, populated with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = self::stored();

		$defaults = array(
			'api_key'          => '',
			'manual_injection' => false,
			'debug_mode'       => false,
			'api_base_mode'    => self::MODE_PRODUCTION,
			'api_base_custom'  => '',
			'internal_domains' => array(),
			'tracking_blocked' => false,
			'tracking_type'    => self::TRACKING_TYPE_SMART,
		);

		return array_merge( $defaults, $stored );
	}

	/**
	 * The stored settings as saved, without defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Persists a partial settings update (merges into existing values).
	 * Merges over what is stored, not over the defaults, so a setting that
	 * was never saved stays unsaved: saved_tracking_type() relies on that.
	 *
	 * @param array<string, mixed> $partial Values to merge in.
	 */
	public static function update( array $partial ): void {
		update_option( self::OPTION_KEY, array_merge( self::stored(), $partial ), false );
	}

	/**
	 * The stored API key, or an empty string when none is set.
	 */
	public static function api_key(): string {
		$value = self::all()['api_key'];
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Whether the plugin should attempt tracking: an API key must be present
	 * and the last save must not have hit a definitive verification failure
	 * (see the tracking_blocked flag, set in SettingsPage::sanitize()).
	 */
	public static function is_connected(): bool {
		if ( '' === self::api_key() ) {
			return false;
		}
		// A definitive verification failure on the last save disables tracking
		// until a later successful save clears the flag.
		return ! (bool) self::all()['tracking_blocked'];
	}

	/**
	 * Whether manual (developer-controlled) injection mode is enabled.
	 */
	public static function manual_injection(): bool {
		return (bool) self::all()['manual_injection'];
	}

	/**
	 * The configured tracking type, falling back to smart when unset or
	 * invalid so installs that predate the setting keep their behavior.
	 */
	public static function tracking_type(): string {
		$value = self::normalize_tracking_type( self::all()['tracking_type'] );
		return '' !== $value ? $value : self::TRACKING_TYPE_SMART;
	}

	/**
	 * The tracking type an admin saved, or null when none is saved yet. That
	 * is a new install until its first successful connect, and a site
	 * updated from 0.9.x until its first save. Both still run smart tracking
	 * (see tracking_type()); the settings page uses this to tell a saved
	 * choice from that fallback.
	 */
	public static function saved_tracking_type(): ?string {
		$value = self::normalize_tracking_type( self::stored()['tracking_type'] ?? null );
		return '' !== $value ? $value : null;
	}

	/**
	 * A tracking type as stored or submitted, with the values of unreleased
	 * test builds read as the types they mean now; '' when it isn't one.
	 *
	 * @param mixed $value Stored or submitted value.
	 */
	public static function normalize_tracking_type( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = self::LEGACY_TRACKING_TYPES[ $value ] ?? $value;
		return self::is_valid_tracking_type( $value ) ? $value : '';
	}

	/**
	 * Whether the site runs smart tracking: the server-side script (track),
	 * proxied through this site.
	 */
	public static function uses_smart_tracking(): bool {
		return self::TRACKING_TYPE_COOKIE_BASED !== self::tracking_type();
	}

	/**
	 * Whether the site runs cookie-based tracking: the cookie-based script
	 * (tracker) from gacjs.com.
	 */
	public static function uses_cookie_based_tracking(): bool {
		return self::TRACKING_TYPE_SMART !== self::tracking_type();
	}

	/**
	 * The list of valid tracking types.
	 *
	 * @return array<int,string>
	 */
	public static function allowed_tracking_types(): array {
		return array(
			self::TRACKING_TYPE_SMART,
			self::TRACKING_TYPE_COOKIE_BASED,
			self::TRACKING_TYPE_BOTH,
		);
	}

	/**
	 * Whether the given value is a recognized tracking type.
	 *
	 * @param string $type Tracking type identifier.
	 */
	public static function is_valid_tracking_type( string $type ): bool {
		return in_array( $type, self::allowed_tracking_types(), true );
	}

	/**
	 * The origin the plugin fetches tracker's /js and /sjs from, with no
	 * trailing slash: gacjs.com in production, and staging.gacjs.com whenever
	 * the developer API endpoint is set to anything other than production.
	 * Only the site's server calls it; browsers never do.
	 */
	public static function tracker_origin(): string {
		return self::MODE_PRODUCTION === self::api_base_mode()
			? self::TRACKER_ORIGIN_PRODUCTION
			: self::TRACKER_ORIGIN_STAGING;
	}

	/**
	 * Whether debug logging is enabled.
	 */
	public static function debug_mode(): bool {
		return (bool) self::all()['debug_mode'];
	}

	/**
	 * Other domains owned by the site operator, used for cross-domain session
	 * continuity: the tracker keeps the same session as a visitor moves between
	 * these domains (e.g. domain1.com -> domain2.com). Stored (and returned) as
	 * a normalized, de-duplicated list of host names.
	 *
	 * @return array<int,string>
	 */
	public static function internal_domains(): array {
		$value = self::all()['internal_domains'];
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'strval', $value ) ) );
	}

	/**
	 * The configured API base mode, falling back to production when invalid.
	 */
	public static function api_base_mode(): string {
		$value = (string) self::all()['api_base_mode'];
		return self::is_valid_mode( $value ) ? $value : self::MODE_PRODUCTION;
	}

	/**
	 * The custom API base URL configured for the "custom" mode.
	 */
	public static function api_base_custom(): string {
		$value = self::all()['api_base_custom'];
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Resolves the base URL the outbound HTTP client should use, including the
	 * /api/v1 path prefix.
	 */
	public static function api_base_url(): string {
		$mode = self::api_base_mode();

		if ( self::MODE_CUSTOM === $mode ) {
			$host = self::sanitize_host( self::api_base_custom() );
			if ( '' === $host ) {
				$host = self::MODE_HOSTS[ self::MODE_PRODUCTION ];
			}
			return $host . self::API_PATH;
		}

		$host = self::MODE_HOSTS[ $mode ] ?? self::MODE_HOSTS[ self::MODE_PRODUCTION ];
		return $host . self::API_PATH;
	}

	/**
	 * The list of valid API base modes.
	 *
	 * @return array<int,string>
	 */
	public static function allowed_modes(): array {
		return array(
			self::MODE_PRODUCTION,
			self::MODE_STAGING,
			self::MODE_LOCAL,
			self::MODE_CUSTOM,
		);
	}

	/**
	 * The base host for a built-in mode, or an empty string when unknown.
	 *
	 * @param string $mode Mode identifier.
	 */
	public static function mode_host( string $mode ): string {
		return self::MODE_HOSTS[ $mode ] ?? '';
	}

	/**
	 * Whether the given value is a recognized API base mode.
	 *
	 * @param string $mode Mode identifier.
	 */
	public static function is_valid_mode( string $mode ): bool {
		return in_array( $mode, self::allowed_modes(), true );
	}

	/**
	 * Returns a normalized scheme+host (no trailing slash, no path) or empty
	 * string when the value is unusable.
	 *
	 * @param string $value Raw URL/host value.
	 */
	public static function sanitize_host( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $value ) ) {
			return '';
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}
		$host = strtolower( (string) $parts['host'] );
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return $scheme . '://' . $host . $port;
	}

	/**
	 * Normalizes a single domain entry to a bare host name. Accepts values with
	 * or without a scheme/path, lowercases, drops a leading "www." and any port,
	 * and returns '' when the value is unusable.
	 *
	 * @param string $value Raw domain value.
	 */
	public static function normalize_domain( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		if ( false !== strpos( $value, '://' ) ) {
			$host = (string) wp_parse_url( $value, PHP_URL_HOST );
		} else {
			// Strip any path/query/fragment and keep the host portion.
			$host = (string) preg_replace( '~[/?#].*$~', '', $value );
		}

		$host = strtolower( trim( $host ) );

		// Drop a port if one slipped through (e.g. "example.com:8080").
		$host = (string) preg_replace( '#:\d+$#', '', $host );

		// Drop a leading "www." so internal-domain matching is forgiving.
		$host = (string) preg_replace( '#^www\.#', '', $host );

		return $host;
	}

	/**
	 * Parses a textarea value (one domain per line) into a normalized,
	 * de-duplicated list of host names.
	 *
	 * @param string $textarea Newline-separated domain list.
	 * @return array<int,string>
	 */
	public static function parse_domains( string $textarea ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $textarea );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$domains = array();
		foreach ( $lines as $line ) {
			$domain = self::normalize_domain( (string) $line );
			if ( '' !== $domain ) {
				$domains[] = $domain;
			}
		}

		return array_values( array_unique( $domains ) );
	}
}
