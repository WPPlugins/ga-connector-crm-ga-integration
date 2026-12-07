<?php
/**
 * Excludes the tracker script and the inline bootstrap (__gacSettings) from
 * caching/optimization plugins that ignore the shared opt-out HTML attributes
 * and instead match on URL/content patterns. The same goes for tracker, the
 * cookie-based script (proxied at /tc/js), and its inline hidden-field block.
 *
 * - WP Rocket: ignores HTML attributes entirely (its `nowprocket` marker is a
 *   URL query parameter, not a tag attribute), so opting out requires its
 *   URL/content-based exclusion filters.
 * - WP-Optimize: ignores the data-* attributes for minify/combine/defer, so the
 *   tracker is excluded by path via `wp-optimize-minify-default-exclusions`.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Frontend;

use GA_Connector\Support\RestAddress;

defined( 'ABSPATH' ) || exit;

/**
 * Registers URL/content-based exclusions so caching/optimization plugins that
 * ignore HTML opt-out attributes still leave the tracker and inline bootstrap
 * untouched.
 */
final class CacheOptimization {


	/**
	 * Content tokens identifying the inline blocks emitted by ContextInjector
	 * (__gacSettings) and CookieTrackerScript (the hidden-field function).
	 * Delay JS matches these against the whole <script>...</script> tag, so a
	 * content substring is sufficient.
	 *
	 * @var array<int,string>
	 */
	private const INLINE_TOKENS = array(
		'__gacSettings',
		CookieTrackerScript::FIELDS_FUNCTION,
	);

	/**
	 * Registers the WP Rocket and WP-Optimize exclusion filters.
	 */
	public function register(): void {
		// WP Rocket.
		add_filter( 'rocket_delay_js_exclusions', array( $this, 'exclude_urls_and_inline' ) );
		add_filter( 'rocket_exclude_defer_js', array( $this, 'exclude_urls' ) );
		add_filter( 'rocket_exclude_js', array( $this, 'exclude_urls' ) );
		add_filter( 'rocket_minify_excluded_external_js', array( $this, 'exclude_external_host' ) );
		add_filter( 'rocket_excluded_inline_js_content', array( $this, 'exclude_inline' ) );

		// WP-Optimize.
		add_filter( 'wp-optimize-minify-default-exclusions', array( $this, 'exclude_from_wp_optimize' ) );
	}

	/**
	 * The URL fragments that identify the proxied script requests: track's
	 * and tracker's scripts, at every address the site registers (see
	 * RestAddress). Covers both pretty permalinks (/wp-json/ga_connector/js)
	 * and the plain-permalink REST form (?rest_route=/ga_connector/js).
	 *
	 * @return array<int,string>
	 */
	private function tracker_url_patterns(): array {
		$patterns = array();
		foreach ( $this->script_paths() as $path ) {
			$patterns[] = '/wp-json/' . $path;
			$patterns[] = 'rest_route=/' . $path;
		}
		return $patterns;
	}

	/**
	 * REST paths of the proxied scripts, track's and tracker's, at every
	 * registered address, e.g. "ga_connector/js" and "ga_connector/tc/js".
	 *
	 * @return array<int,string>
	 */
	private function script_paths(): array {
		$paths = array();
		foreach ( RestAddress::registrations() as $registration ) {
			if ( in_array( $registration['route'], array( RestAddress::TRACK_JS, RestAddress::TRACKER_JS ), true ) ) {
				$paths[] = $registration['namespace'] . $registration['path'];
			}
		}
		return $paths;
	}

	/**
	 * WP Rocket delay JS exclusions: keep both the external tracker and the
	 * inline bootstrap (__gacSettings) out of "delay JavaScript execution" (the
	 * feature that rewrites type to text/rocketlazyloadscript).
	 *
	 * @param mixed $exclusions Array of patterns matched against each script tag.
	 *
	 * @return array<int,string>
	 */
	public function exclude_urls_and_inline( $exclusions ): array {
		return array_merge(
			$this->normalize( $exclusions ),
			$this->tracker_url_patterns(),
			self::INLINE_TOKENS
		);
	}

	/**
	 * Exclude the tracker URL from WP Rocket defer JS and JS minify/combine.
	 *
	 * @param mixed $exclusions Array of URL fragments.
	 *
	 * @return array<int,string>
	 */
	public function exclude_urls( $exclusions ): array {
		return array_merge( $this->normalize( $exclusions ), $this->tracker_url_patterns() );
	}

	/**
	 * Exclude the site host from WP Rocket external JS combine, so the scripts
	 * served from /wp-json are never aggregated.
	 *
	 * @param mixed $exclusions Array of host fragments.
	 *
	 * @return array<int,string>
	 */
	public function exclude_external_host( $exclusions ): array {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		$exclusions = $this->normalize( $exclusions );

		if ( '' !== $host ) {
			foreach ( $this->script_paths() as $path ) {
				$exclusions[] = $host . '/wp-json/' . $path;
			}
		}

		return $exclusions;
	}

	/**
	 * Exclude the inline bootstrap (__gacSettings) and tracker's hidden-field
	 * block from WP Rocket inline JS combine.
	 *
	 * @param mixed $exclusions Array of inline content fragments.
	 *
	 * @return array<int,string>
	 */
	public function exclude_inline( $exclusions ): array {
		return array_merge( $this->normalize( $exclusions ), self::INLINE_TOKENS );
	}

	/**
	 * Exclude the script paths (track's /js and tracker's /tc/js) from
	 * WP-Optimize's JS minify/combine/defer.
	 *
	 * @param mixed $exclusions Array of path/URL fragments to exclude.
	 *
	 * @return array<int,string>
	 */
	public function exclude_from_wp_optimize( $exclusions ): array {
		$exclusions = $this->normalize( $exclusions );
		foreach ( $this->script_paths() as $path ) {
			$exclusions[] = '/wp-json/' . $path;
		}

		return $exclusions;
	}

	/**
	 * Coerces a filter value into a clean list array.
	 *
	 * @param mixed $exclusions Filter input that should be an array.
	 *
	 * @return array<int,string>
	 */
	private function normalize( $exclusions ): array {
		return is_array( $exclusions ) ? array_values( $exclusions ) : array();
	}
}
