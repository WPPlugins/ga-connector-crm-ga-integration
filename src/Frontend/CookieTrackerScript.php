<?php
/**
 * Loads tracker, GA Connector's cookie-based script, when the tracking type
 * includes it, together with the code that copies its values into the hidden
 * fields of the site's forms. Like track, tracker is served through this
 * site's REST API (see CookieTrackerController), so the visitor's browser never
 * contacts gacjs.com.
 *
 * Not to be confused with TrackerScript, which loads track (the server-side
 * script).
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Frontend;

use GA_Connector\Rest\CookieTrackerController;
use GA_Connector\Support\Options;
use GA_Connector\Support\ScriptAttributes;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues tracker's script and its hidden-field code in automatic mode, and
 * builds the same pair as a copyable snippet for manual injection.
 */
final class CookieTrackerScript {


	public const HANDLE = 'ga_connector_tracker';

	/**
	 * Name of the global function that fills the hidden fields. Customers'
	 * own form code calls it by this name, so it must not change. It also
	 * identifies the inline block for caching/optimization plugins.
	 */
	public const FIELDS_FUNCTION = 'setGaconnectorHiddenFields';

	/**
	 * Hooks the script enqueue and the tag-attribute filters.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		// Priority 999999 so our attributes survive other plugins' script_loader_tag filters.
		add_filter( 'script_loader_tag', array( $this, 'filter_tag' ), 999999, 3 );
		add_filter( 'wp_inline_script_attributes', array( $this, 'inline_attributes' ), 10, 2 );
	}

	/**
	 * Enqueues tracker's script and the hidden-field code, unless tracking is
	 * off, the tracking type leaves cookie-based tracking out, or injection
	 * is manual.
	 */
	public function enqueue(): void {
		if ( ! Options::is_connected() || ! Options::uses_cookie_based_tracking() ) {
			return;
		}

		// Manual injection: the customer loads the snippet themselves (GTM / consent banner).
		if ( Options::manual_injection() ) {
			return;
		}

		// Loaded in the head and without async, exactly like the snippet in
		// GA Connector's setup guide: customers' own form code calls the
		// `gaconnector` global and the hidden-field function as soon as the
		// page runs, so both have to exist before any later script. A null
		// version keeps WordPress from adding ?ver=; tracker finds its own tag
		// by this URL to read ?debug=true.
		wp_enqueue_script(
			self::HANDLE,
			self::script_url(),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Proxied script versioned by GA Connector; see comment above.
			false
		);
		wp_add_inline_script( self::HANDLE, self::hidden_fields_js(), 'after' );
	}

	/**
	 * Adds the shared optimizer opt-out attributes to tracker's <script> tag,
	 * so caching and optimization plugins don't delay, defer, combine, or
	 * minify it. Unlike track's tag it gets no `async` (see enqueue()).
	 *
	 * @param string $tag    The full <script> tag markup.
	 * @param string $handle Script handle being filtered.
	 * @param string $src    Script source URL.
	 *
	 * @return string
	 */
	public function filter_tag( string $tag, string $handle, string $src ): string {
		unset( $src );

		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		// Only touch the external tag. With an inline "after" block, $tag also
		// holds that block's <script>, which gets its attributes from
		// inline_attributes() instead.
		return (string) preg_replace_callback(
			'/<script\s[^>]*\bsrc=[^>]*>/',
			static function ( array $matches ): string {
				// Idempotent: leave the tag alone if the attributes are already present.
				if ( false !== strpos( $matches[0], 'data-cfasync' ) ) {
					return $matches[0];
				}
				return (string) preg_replace( '/^<script\s/', '<script ' . ScriptAttributes::optimizer() . ' ', $matches[0] );
			},
			$tag,
			1
		);
	}

	/**
	 * Adds the optimizer opt-out attributes to the inline hidden-field block.
	 * Scoped by content so other inline scripts are left alone.
	 *
	 * @param array<string, string|bool> $attributes Inline <script> tag attributes.
	 * @param string                     $data       The inline script body.
	 *
	 * @return array<string, string|bool>
	 */
	public function inline_attributes( array $attributes, string $data ): array {
		if ( false === strpos( $data, self::FIELDS_FUNCTION ) ) {
			return $attributes;
		}

		return array_merge( $attributes, ScriptAttributes::optimizer_attributes() );
	}

	/**
	 * The URL tracker's script loads from: the site's /tc/js proxy. With debug
	 * mode on, ?debug=true makes tracker log what it does to the browser
	 * console.
	 */
	public static function script_url(): string {
		$url = CookieTrackerController::script_url();
		if ( Options::debug_mode() ) {
			// Appended by hand: add_query_arg() re-encodes an existing
			// ?rest_route=/... (plain permalinks) to %2F..., and then neither
			// tracker's own lookup of its tag nor the caching-plugin exclusions
			// would match the URL.
			$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'debug=true';
		}
		return $url;
	}

	/**
	 * The snippet shown for manual injection: tracker's <script> tag followed
	 * by the hidden-field code, ready to paste into Google Tag Manager or a
	 * consent banner. Rendered escaped inside a <textarea> on the settings
	 * page; the plugin never prints it into the site's pages itself.
	 *
	 * The URL never carries ?debug=true: a pasted snippet outlives the debug
	 * setting, so it would keep tracker logging after debug mode is off.
	 */
	public static function manual_snippet(): string {
		return sprintf(
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Manual-injection snippet string (GTM/consent), not a WP-enqueued asset.
			'<script src="%1$s" %2$s></script>' . "\n" . '<script>' . "\n" . '%3$s' . "\n" . '</script>',
			esc_url( CookieTrackerController::script_url() ),
			ScriptAttributes::optimizer(),
			self::hidden_fields_js()
		);
	}

	/**
	 * The code from GA Connector's cookie-based setup guide that copies
	 * tracker's values into hidden form fields, matched by name, id, or a
	 * `gaconnector_<field>` value. It runs once tracker has its values and
	 * then every second, so forms that appear later (pop-ups, multi-step
	 * forms) are filled too.
	 *
	 * Two changes from the guide's version: it does nothing while the
	 * `gaconnector` global is missing, for example when an ad blocker stopped
	 * tracker's script, instead of throwing; and it attaches the callback
	 * only when the global exists.
	 */
	public static function hidden_fields_js(): string {
		return <<<'JS'
function setGaconnectorHiddenFields() {
    if (typeof gaconnector === 'undefined') {
        return;
    }
    var gaFields = gaconnector.getCookieValues();
    for (var fieldName in gaFields) {
        var selectors = 'form input[name="' + fieldName + '"], form input#' + fieldName + ', form input#field_' + fieldName + ', form input[name="' + fieldName.toLowerCase() + '"], form input#' + fieldName.toLowerCase() + ', form input#field_' + fieldName.toLowerCase() + ', input[value="gaconnector_' + fieldName + '"],';
        selectors += 'form textarea[name="'+fieldName+'"], form textarea#'+fieldName+', form textarea#field_'+fieldName + ', form textarea[name="'+fieldName.toLowerCase()+'"], form textarea#'+fieldName.toLowerCase()+', form textarea#field_'+fieldName.toLowerCase()+', form textarea.'+fieldName+', form textarea[name="param['+fieldName+']"]'+", form textarea[id^='field_"+fieldName+"']";
        var inputs = document.querySelectorAll(selectors);
        if (inputs === null) {
            continue;
        } else if (typeof inputs.length === 'undefined') {
            inputs.value = gaFields[fieldName];
        } else {
            for (var i = 0; i < inputs.length; i++) {
                inputs[i].value = gaFields[fieldName];
            }
        }
    }
}

if (typeof gaconnector !== 'undefined') {
    gaconnector.setCallback(setGaconnectorHiddenFields);
}
setInterval(setGaconnectorHiddenFields, 1000);
JS;
	}
}
