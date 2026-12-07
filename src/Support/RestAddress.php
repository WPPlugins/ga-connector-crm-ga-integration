<?php
/**
 * Where the plugin's REST routes live: a random address unique to the site,
 * plus the standard ga_connector addresses as a fallback.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the plugin's routes to REST addresses, and builds every URL the
 * plugin hands to browsers.
 *
 * Blocklists block some WordPress tracking plugins on every site by their
 * REST address, such as /wp-json/iawp/*. So each site gets its own random
 * address set: a random namespace plus a random path per route, such as
 * /wp-json/05grvh5820vd/k3x9m2pq. No rule written for every site can match
 * it. Browsers are only ever given the random addresses, and there is no
 * setting for it.
 *
 * The standard ga_connector routes stay registered as a fallback, so pages
 * in a page cache and snippets pasted into Google Tag Manager before the
 * plugin used random addresses keep working.
 */
final class RestAddress {

	// The plugin's routes, by role.
	public const TRACK_JS    = 'track_js';
	public const TRACKER_JS  = 'tracker_js';
	public const TRACKER_SJS = 'tracker_sjs';
	public const PAGEVIEW    = 'pageview';
	public const IDENTIFY    = 'identify';

	/**
	 * The option that stores the site's random address set. It sits outside
	 * the settings option because no form ever submits it.
	 */
	public const OPTION_KEY = 'ga_connector_rest_address';

	/**
	 * Each route's path under the standard ga_connector namespace.
	 */
	private const STANDARD_PATHS = array(
		self::TRACK_JS    => '/js',
		self::TRACKER_JS  => '/tc/js',
		self::TRACKER_SJS => '/tc/sjs',
		self::PAGEVIEW    => '/events/pageview',
		self::IDENTIFY    => '/events/identify',
	);

	private const ALPHABET          = 'abcdefghijklmnopqrstuvwxyz0123456789';
	private const NAMESPACE_LENGTH  = 12;
	private const NAMESPACE_PATTERN = '/^[a-z0-9]{12}$/';
	private const PATH_LENGTH       = 8;
	private const PATH_PATTERN      = '/^[a-z0-9]{8}$/';

	/**
	 * All routes, by role.
	 *
	 * @return array<int,string>
	 */
	public static function routes(): array {
		return array_keys( self::STANDARD_PATHS );
	}

	/**
	 * The absolute URL browsers should use for a route: its random address.
	 * rest_url() can be filtered to return a root- or scheme-relative URL,
	 * which breaks the scripts when they are loaded cross-origin (e.g. via
	 * Google Tag Manager or a consent banner), so any relative value is
	 * resolved against the site home URL.
	 *
	 * @param string $route One of the route constants.
	 */
	public static function url( string $route ): string {
		$set = self::current();

		$url = rest_url( $set['namespace'] . '/' . $set['paths'][ $route ] );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = \WP_Http::make_absolute_url( $url, home_url( '/' ) );
		}
		return $url;
	}

	/**
	 * Every namespace and path to register, with the route each serves: the
	 * standard ga_connector addresses as the fallback, then the site's random
	 * addresses.
	 *
	 * @return array<int, array{namespace:string, path:string, route:string}>
	 */
	public static function registrations(): array {
		$set   = self::current();
		$forms = array(
			array( GA_CONNECTOR_REST_NAMESPACE, self::STANDARD_PATHS ),
			array( $set['namespace'], self::random_paths( $set ) ),
		);

		$registrations = array();
		foreach ( $forms as list( $namespace, $paths ) ) {
			foreach ( $paths as $route => $path ) {
				$registrations[] = array(
					'namespace' => $namespace,
					'path'      => $path,
					'route'     => $route,
				);
			}
		}

		return $registrations;
	}

	/**
	 * The site's random address set, created and stored on first use.
	 *
	 * @return array{namespace:string, paths:array<string,string>}
	 */
	public static function current(): array {
		$set = self::sanitize( get_option( self::OPTION_KEY ) );
		if ( array() !== $set ) {
			return $set;
		}

		$set = self::generate();
		update_option( self::OPTION_KEY, $set, true );
		return $set;
	}

	/**
	 * A random address set for this site: a 12-character namespace and an
	 * 8-character path per route, all lowercase letters and digits, all
	 * different.
	 *
	 * The set is derived from the site's auth salt and blog ID rather than
	 * drawn at random. The first requests after an update can arrive
	 * together, before any set is stored, and each one generates a set. A
	 * random draw would give each a different set, and a page rendered with
	 * the set that lost would point at addresses that don't exist, for as
	 * long as a page cache keeps it. Derived sets all match. The set is
	 * stored on first use, so a later change of salts doesn't move it.
	 *
	 * @return array{namespace:string, paths:array<string,string>}
	 */
	public static function generate(): array {
		$seed = wp_salt( 'auth' ) . '|' . get_current_blog_id();

		$paths = array();
		foreach ( self::routes() as $route ) {
			$attempt = 0;
			do {
				$token = self::token( $seed, $route . '|' . $attempt, self::PATH_LENGTH );
				++$attempt;
			} while ( in_array( $token, $paths, true ) );
			$paths[ $route ] = $token;
		}

		return array(
			'namespace' => self::token( $seed, 'namespace', self::NAMESPACE_LENGTH ),
			'paths'     => $paths,
		);
	}

	/**
	 * The value if it is a well-formed address set, otherwise an empty array.
	 *
	 * @param mixed $value Stored set.
	 *
	 * @return array{namespace:string, paths:array<string,string>}|array{}
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) || ! isset( $value['namespace'], $value['paths'] ) || ! is_array( $value['paths'] ) ) {
			return array();
		}
		if ( ! is_string( $value['namespace'] ) || ! preg_match( self::NAMESPACE_PATTERN, $value['namespace'] ) ) {
			return array();
		}

		$paths = array();
		foreach ( self::routes() as $route ) {
			$token = $value['paths'][ $route ] ?? null;
			if ( ! is_string( $token ) || ! preg_match( self::PATH_PATTERN, $token ) || in_array( $token, $paths, true ) ) {
				return array();
			}
			$paths[ $route ] = $token;
		}

		return array(
			'namespace' => $value['namespace'],
			'paths'     => $paths,
		);
	}

	/**
	 * A set's random paths, by route, with their leading slash.
	 *
	 * @param array{namespace:string, paths:array<string,string>} $set Address set.
	 *
	 * @return array<string,string>
	 */
	private static function random_paths( array $set ): array {
		$paths = array();
		foreach ( self::routes() as $route ) {
			$paths[ $route ] = '/' . $set['paths'][ $route ];
		}
		return $paths;
	}

	/**
	 * Lowercase letters and digits derived from the seed and a label.
	 *
	 * @param string $seed   Secret the token is derived from.
	 * @param string $label  What the token is for, so each one differs.
	 * @param int    $length Number of characters, at most 32.
	 */
	private static function token( string $seed, string $label, int $length ): string {
		$bytes = hash_hmac( 'sha256', $label, $seed, true );
		$token = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$token .= self::ALPHABET[ ord( $bytes[ $i ] ) % strlen( self::ALPHABET ) ];
		}
		return $token;
	}
}
