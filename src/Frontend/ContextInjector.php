<?php
/**
 * Inlines the window.__gacSettings bootstrap block on frontend page renders
 * using wp_add_inline_script. The proxied tracker <script> tag is enqueued
 * separately (see TrackerScript).
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Frontend;

use GA_Connector\Support\Options;
use GA_Connector\Support\ScriptAttributes;

defined( 'ABSPATH' ) || exit;

/**
 * Injects the inline window.__gacSettings bootstrap block on frontend page
 * loads via wp_add_inline_script.
 */
final class ContextInjector {


	/**
	 * Inline-only script handle carrying the bootstrap data. It is registered
	 * with a `false` src so WordPress prints only the attached inline script. A
	 * dedicated handle (independent of the tracker) keeps the settings injected
	 * in manual-injection mode, where the tracker script itself is not enqueued.
	 */
	public const HANDLE = 'ga_connector_context';

	/**
	 * Hooks the inline-bootstrap enqueue and inline-script attribute filter.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'wp_inline_script_attributes', array( $this, 'inline_attributes' ), 10, 2 );
	}

	/**
	 * Registers the inline-only handle and attaches window.__gacSettings when
	 * there is anything to expose. Nothing about the visitor is ever written
	 * into the page; the tracker reads URL/referrer/UA client-side instead.
	 */
	public function enqueue(): void {
		if ( ! Options::is_connected() ) {
			return;
		}

		$debug      = Options::debug_mode();
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

		$js = '';

		if ( $debug ) {
			$js .= "// [GA Connector] debug mode enabled.\n";
			$js .= '// [GA Connector] tracking type: ' . Options::tracking_type() . ".\n";
			$js .= Options::manual_injection()
			? "// [GA Connector] manual injection mode enabled; tracker script is not auto-injected.\n"
			: "// [GA Connector] auto injection mode enabled; tracker script is enqueued.\n";
		}

		// __gacSettings is read only by track's script. tracker never reads it.
		$settings = Options::uses_smart_tracking() ? $this->build_settings() : array();
		if ( array() !== $settings ) {
			$encoded_settings = wp_json_encode( $settings, $json_flags );
			if ( false !== $encoded_settings ) {
				$js .= 'window.__gacSettings = ' . $encoded_settings . ';' . "\n";
			}
		}

		if ( '' === $js ) {
			return;
		}

		$this->add_inline_script( $js );
	}

	/**
	 * Registers the inline-only bootstrap handle (a `false` src makes WordPress
	 * emit just the inline script, no external file) and attaches the given JS
	 * through the normal script pipeline instead of echoing it directly.
	 *
	 * @param string $js Inline JavaScript to attach.
	 */
	private function add_inline_script( string $js ): void {
		wp_register_script( self::HANDLE, false, array(), GA_CONNECTOR_VERSION, false );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, $js );
	}

	/**
	 * Re-asserts the cache/optimizer opt-out attributes on the inline bootstrap
	 * block so caching/optimization plugins do not move, combine, minify, defer,
	 * or strip it. Scoped by content so it only affects our own inline script,
	 * not every inline script on the page.
	 *
	 * @param array<string, string|bool> $attributes Inline <script> tag attributes.
	 * @param string                     $data       The inline script body.
	 *
	 * @return array<string, string|bool>
	 */
	public function inline_attributes( array $attributes, string $data ): array {
		if ( false === strpos( $data, '__gacSettings' ) ) {
			return $attributes;
		}

		return array_merge( $attributes, ScriptAttributes::optimizer_attributes() );
	}

	/**
	 * Front-end settings exposed to the tracker JS. Each property is only
	 * included when it has a meaningful value: internalDomains is omitted when
	 * empty, and the debug flag only appears when enabled. The result can be an
	 * empty array, in which case the block is not injected at all.
	 *
	 * @return array<string,mixed>
	 */
	private function build_settings(): array {
		$settings = array();

		$internal_domains = Options::internal_domains();
		if ( array() !== $internal_domains ) {
			$settings['internalDomains'] = $internal_domains;
		}

		if ( Options::debug_mode() ) {
			$settings['debug'] = true;
		}

		return $settings;
	}
}
