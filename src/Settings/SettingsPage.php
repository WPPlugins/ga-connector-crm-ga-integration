<?php
/**
 * Registers and renders the wp-admin "GA Connector" settings screen.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Settings;

use GA_Connector\Frontend\CookieTrackerScript;
use GA_Connector\Rest\JsProxyController;
use GA_Connector\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the settings menu, fields, and assets and renders the settings
 * page, including live API-key verification.
 */
final class SettingsPage {


	private const MENU_SLUG      = 'ga_connector';
	private const OPTION_GROUP   = 'ga_connector_settings_group';
	private const SETTINGS_FIELD = 'ga_connector_settings';
	private const CAPABILITY     = 'manage_options';

	/**
	 * Tallest the manual snippet box grows before it scrolls.
	 */
	private const SNIPPET_MAX_ROWS = 14;

	/*
	 * Where the page links to. Support picks the help-doc links (Darryl's
	 * picks on DEV-458, 17 Nov 2026), so they live here together and changing
	 * one is a one-line edit.
	 */
	private const DASHBOARD_URL      = 'https://app.gaconnector.com';
	private const DOC_SETUP          = 'https://gaconnector.com/docs/quick-start-guide-to-ga-connector/';
	private const DOC_HIDDEN_FIELDS  = 'https://gaconnector.com/docs/integrating-your-forms-with-ga-connector/';
	private const DOC_CONSENT_BANNER = 'https://gaconnector.com/docs/setting-up-gaconnector-with-consent-banners/';
	private const DOC_GTM            = 'https://gaconnector.com/docs/how-to-install-ga-connector-script-on-google-tag-manager-gtm/';

	/**
	 * The GA Connector logo mark (also the admin menu icon, in menu.css), as
	 * its two SVG paths on a 100x100 view box: the top piece, red in the
	 * brand colors, and the bottom piece.
	 */
	private const LOGO_TOP    = 'M41.59,21.48l-13.08,42.33c-1.82-1.34-3.47-2.9-4.92-4.63-2.25-2.51-4.31-5.19-6.81-7.48-.79-.72-.63-.88-1.53,0-1.32,1.37-2.51,2.87-3.54,4.48-1.27,1.87-2.48,3.79-3.9,5.55-.41.52-.86,1-1.34,1.54-.98-1.31-1.49-2.92-1.44-4.56-.11-6.57-1.16-13.06-1.58-19.6-.22-3.2-.5-6.36-.58-9.55-.26-4.47,1.09-8.89,3.81-12.45,2.77-3.55,6.94-5.73,11.43-6,4.08-.2,8.17-.18,12.25.06,2.93.07,5.86.25,8.78.44,6.61.41,13.2,1,19.77,1.76,2.87.35,5.74.64,8.58,1.17,8.93,1.76,15.85,8.86,17.38,17.84.11.51-.02,1.05-.34,1.46-2.5,3.34-5,6.7-7.45,10-.68.92-.7.93-1.67.29-1.36-.92-2.63-1.98-3.77-3.16-1.29-1.34-2.7-2.57-4.21-3.67-1.09-.77-1.12-.75-1.75.4-2.54,4.67-5.09,9.33-7.64,14-.19.34-.41.66-.72,1.17-5.87-10.19-9.94-21.15-15.45-31.39h-.28Z';
	private const LOGO_BOTTOM = 'M87.73,30.08c1.3-.51,2.64-.92,4-1.25,1.45-.43,2.91-.82,4.35-1.27.56-.18.83,0,.87.54.07.93.2,1.86.22,2.79v5.41c-.47-.05-.92-.23-1.3-.51-1.38-.7-2-.61-2.83.64-1.17,1.67-2.24,3.48-3.46,5.06-1.63,2.38-2.84,5.02-3.56,7.81-.61,2.42-.55,4.96.18,7.34.84,3.02,1.34,6.13,1.48,9.27.06,10.87-7.92,17.9-16.45,19.35-6.53,1.11-13.12,1.78-19.71,2.35-7.93.68-15.87,1.08-23.82,1.4-8.83.39-14.95-3.83-18.95-11.45-.69-1.34-1.25-2.75-1.68-4.19-.18-.45-.12-.97.18-1.36,2.88-4.05,5.73-8.1,8.62-12.17.1-.12.22-.22.34-.32,5.4,4.47,9.24,10.42,14.59,15.14l11.9-38.59h.27c4.61,9.7,9.21,19.41,13.92,29.33l10.89-20.39c1.28,1.15,2.5,2.23,3.7,3.32s2.58,2.31,3.84,3.5c.47.45.72.44,1.12-.11,4.46-5.96,8.94-11.9,13.43-17.81.37-.31.42-.87.11-1.24-.03-.04-.07-.08-.11-.11-.73-.79-1.37-1.58-2.14-2.48Z';

	/**
	 * Hooks the settings menu, registration, and asset enqueue into wp-admin.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the top-level admin menu page.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'GA Connector', 'ga-connector-crm-ga-integration' ),
			__( 'GA Connector', 'ga-connector-crm-ga-integration' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'',
			80
		);
	}

	/**
	 * Registers the settings option.
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::SETTINGS_FIELD,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);

		// All fields are rendered manually in render_page(): the settings card,
		// a collapsed Developer settings section, and the Plugin Development
		// Settings when GA_CONNECTOR_DEV_MODE is on. We don't use
		// add_settings_section()/add_settings_field()/do_settings_sections() so
		// the layout and ordering can match the product design exactly.
	}

	/**
	 * Enqueues the admin menu icon styles globally and the settings-page
	 * CSS/JS only on the plugin's own screen.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook ): void {
		// The admin menu icon must render on every admin page, not just our
		// settings screen, so its styles load unconditionally.
		$developer_mode = $this->developer_mode_enabled();
		wp_enqueue_style(
			'ga_connector_admin_menu',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/menu.css',
			array(),
			self::asset_version( 'assets/admin/menu.css', $developer_mode )
		);

		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style(
			'ga_connector_admin',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/admin.css',
			array( 'dashicons' ),
			self::asset_version( 'assets/admin/admin.css', $developer_mode )
		);
		wp_enqueue_script(
			'ga_connector_admin',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/admin.js',
			array(),
			self::asset_version( 'assets/admin/admin.js', $developer_mode ),
			true
		);
		wp_set_script_translations( 'ga_connector_admin', 'ga-connector-crm-ga-integration' );
	}

	/**
	 * The ?ver= for one of the plugin's own files. Normally the plugin
	 * version, so browsers keep a file until the next release changes it.
	 * With GA_CONNECTOR_DEV_MODE on it also carries a hash of the file's
	 * content, because test sites get new code at the same version: any
	 * change then reaches browsers on the next page load instead of after
	 * their cached copy expires.
	 *
	 * @param string $relative_path  The file, relative to the plugin folder, such as assets/admin/admin.css.
	 * @param bool   $developer_mode Whether GA_CONNECTOR_DEV_MODE is on.
	 */
	public static function asset_version( string $relative_path, bool $developer_mode ): string {
		if ( ! $developer_mode ) {
			return GA_CONNECTOR_VERSION;
		}
		$file = GA_CONNECTOR_PLUGIN_DIR . $relative_path;
		$hash = is_readable( $file ) ? md5_file( $file ) : false;
		return false === $hash ? GA_CONNECTOR_VERSION : GA_CONNECTOR_VERSION . '-' . substr( $hash, 0, 10 );
	}

	/**
	 * Sanitize callback for the settings option.
	 *
	 * @param mixed $input Raw submitted input.
	 *
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$current = Options::all();

		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$submitted_key = isset( $input['api_key'] ) ? trim( (string) $input['api_key'] ) : '';

		// Empty/masked submissions retain the previously-stored key.
		if ( '' === $submitted_key || $this->is_masked( $submitted_key, $current['api_key'] ) ) {
			$api_key = (string) $current['api_key'];
		} else {
			$api_key = sanitize_text_field( $submitted_key );
		}

		$manual = ! empty( $input['manual_injection'] );
		$debug  = ! empty( $input['debug_mode'] );

		// A submission without a valid tracking type keeps the saved one, so a
		// partial save never switches a site to a different tracking product.
		// With none saved it stays empty: the first connect below fills it in.
		// A settings tab left open from a test build posts the old names.
		$tracking_type = Options::normalize_tracking_type( $input['tracking_type'] ?? '' );
		if ( '' === $tracking_type ) {
			$tracking_type = (string) Options::saved_tracking_type();
		}

		// Whether tracking ran before this save: a key was saved and the API
		// hadn't rejected it.
		$was_running = '' !== (string) $current['api_key'] && ! (bool) $current['tracking_blocked'];

		$submitted_mode = isset( $input['api_base_mode'] ) ? (string) $input['api_base_mode'] : Options::MODE_PRODUCTION;
		if ( ! Options::is_valid_mode( $submitted_mode ) ) {
			$submitted_mode = Options::MODE_PRODUCTION;
		}

		$raw_domains = $input['internal_domains'] ?? '';
		if ( is_array( $raw_domains ) ) {
			// WordPress re-runs this sanitize callback during the add_option()
			// pass on the very first save, feeding back the array produced by
			// the first pass. Flatten it to newline-separated text so parsing
			// stays idempotent instead of casting an array to the string "Array".
			$raw_domains = implode( "\n", array_map( 'strval', $raw_domains ) );
		}
		$internal_domains = Options::parse_domains( (string) $raw_domains );

		$submitted_custom = isset( $input['api_base_custom'] ) ? trim( (string) $input['api_base_custom'] ) : '';
		$custom_host      = Options::sanitize_host( $submitted_custom );

		if ( Options::MODE_CUSTOM === $submitted_mode && '' === $custom_host ) {
			add_settings_error(
				self::SETTINGS_FIELD,
				'ga_connector_invalid_custom_url',
				esc_html__( 'Custom API endpoint must start with http:// or https://.', 'ga-connector-crm-ga-integration' ),
				'error'
			);
			$submitted_mode = Options::MODE_PRODUCTION;
			$custom_host    = '';
		}

		// Preserve the prior blocked state so transient verification errors do
		// not flip tracking on or off.
		$tracking_blocked = (bool) $current['tracking_blocked'];

		$next = array(
			'api_key'          => $api_key,
			'manual_injection' => $manual,
			'debug_mode'       => $debug,
			'api_base_mode'    => $submitted_mode,
			'api_base_custom'  => $custom_host,
			'internal_domains' => $internal_domains,
		);

		// Verify the key against the just-submitted endpoint. The connection
		// result itself is fetched live on render and shown in the status
		// line; only the tracking_blocked flag is persisted, so a definitive
		// rejection disables injection until the next good save.
		if ( '' === $api_key ) {
			$tracking_blocked = false;
		} else {
			$candidate_base = Options::MODE_CUSTOM === $submitted_mode && '' !== $custom_host
			? $custom_host . '/api/v1'
			: Options::mode_host( $submitted_mode ) . '/api/v1';

			$result = ( new AccountVerifier() )->verify( $api_key, null, $candidate_base );

			if ( AccountVerifier::STATUS_CONNECTED === $result['status'] ) {
				$tracking_blocked = false;
				// The first connect, with no type picked (the choices are
				// disabled until then): start with the type the API
				// recommends for the account. A site that was already running
				// keeps smart tracking until an admin picks a type, so an
				// update or a tab left open from an older version never
				// switches what runs.
				if ( '' === $tracking_type && ! $was_running ) {
					$tracking_type = (string) ( $result['recommended_tracking_type'] ?? '' );
				}
			} elseif ( AccountVerifier::is_definitive_failure( $result['status'] ) ) {
				$tracking_blocked = true;
			}
			// Transient errors (network/unknown): leave $tracking_blocked as-is.
		}

		$next['tracking_blocked'] = $tracking_blocked;

		// Saved only once picked or recommended. Until then nothing counts as
		// picked, and the site runs smart tracking, as plugin versions before
		// the setting did (see Options::tracking_type()).
		if ( '' !== $tracking_type ) {
			$next['tracking_type'] = $tracking_type;
		}

		return $next;
	}

	/**
	 * Renders the API key row in Core settings. With no key saved, the input
	 * shows straight away. With a key saved, the row shows a short hint of it
	 * and a "Change API key" button that opens the input (a <details>; see
	 * admin.js for Cancel), which starts open when the saved key was
	 * rejected. The saved key is never written into the page, and an empty
	 * submission keeps it (see sanitize()). Under it, the CRM on the account
	 * the key belongs to, when the API names one.
	 *
	 * @param bool   $open Whether to show the input for a saved key straight away.
	 * @param string $crm  The CRM on the connected account, or '' when unknown.
	 */
	private function render_api_key_field( bool $open, string $crm ): void {
		$key   = Options::api_key();
		$guide = sprintf(
			/* translators: %s: link to the GA Connector dashboard. */
			esc_html__( 'Paste your API key from the %s. It\'s in step 1 of the setup for your CRM, on the WordPress tab.', 'ga-connector-crm-ga-integration' ),
			$this->external_link( self::DASHBOARD_URL, __( 'GA Connector dashboard', 'ga-connector-crm-ga-integration' ) )
		);

		if ( '' === $key ) {
			$this->render_api_key_input( __( 'gac_api_...', 'ga-connector-crm-ga-integration' ), __( 'Connect', 'ga-connector-crm-ga-integration' ), false, $guide );
			return;
		}

		printf( '<details class="ga_connector_key_change"%s>', $open ? ' open' : '' );
		printf(
			'<summary><code class="ga_connector_key_hint">%1$s</code> <span class="ga_connector_key_action button">%2$s</span></summary>',
			esc_html( $this->hint( $key ) ),
			esc_html__( 'Change API key', 'ga-connector-crm-ga-integration' )
		);
		echo '<div class="ga_connector_key_panel">';
		printf( '<label for="ga_connector_api_key" class="ga_connector_key_label">%s</label>', esc_html__( 'New API key', 'ga-connector-crm-ga-integration' ) );
		$this->render_api_key_input( __( 'Paste your new API key', 'ga-connector-crm-ga-integration' ), __( 'Save new key', 'ga-connector-crm-ga-integration' ), true, $guide );
		echo '</div></details>';

		// The CRM picked when the account was created. It doesn't say the CRM
		// is connected, so the line doesn't either.
		if ( '' !== $crm ) {
			printf(
				'<p class="description ga_connector_key_crm">%s</p>',
				sprintf(
					/* translators: %s: CRM name, such as Salesforce or Hubspot. */
					esc_html__( 'CRM on your GA Connector account: %s', 'ga-connector-crm-ga-integration' ),
					'<strong>' . esc_html( $crm ) . '</strong>'
				)
			);
		}
	}

	/**
	 * A link that opens in a new tab, with that said for screen readers.
	 * Returns escaped HTML.
	 *
	 * @param string $url  Link target.
	 * @param string $text Link text, not yet escaped.
	 */
	private function external_link( string $url, string $text ): string {
		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( $url ),
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'ga-connector-crm-ga-integration' )
		);
	}

	/**
	 * Renders the API key input, its show/hide button, the button that saves
	 * it, and the help text.
	 *
	 * @param string $placeholder Input placeholder.
	 * @param string $save_label  Label of the button that saves the key.
	 * @param bool   $cancel      Whether to add a Cancel button (see admin.js).
	 * @param string $guide       Help text, already escaped.
	 */
	private function render_api_key_input( string $placeholder, string $save_label, bool $cancel, string $guide ): void {
		echo '<div class="ga_connector_key_editor"><span class="ga_connector_api_key_field">';
		printf(
			'<input type="password" autocomplete="off" spellcheck="false" name="%1$s[api_key]" id="ga_connector_api_key" value="" class="regular-text" placeholder="%2$s" />',
			esc_attr( self::SETTINGS_FIELD ),
			esc_attr( $placeholder )
		);
		printf(
			'<button type="button" class="button button-secondary ga_connector_reveal_button" aria-controls="ga_connector_api_key" aria-pressed="false" data-target="#ga_connector_api_key" data-show-label="%1$s" data-hide-label="%2$s" title="%1$s"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="screen-reader-text ga_connector_reveal_label">%1$s</span></button>',
			esc_attr__( 'Show API key', 'ga-connector-crm-ga-integration' ),
			esc_attr__( 'Hide API key', 'ga-connector-crm-ga-integration' )
		);
		echo '</span><span class="ga_connector_key_actions">';
		printf( '<button type="submit" class="button button-primary">%s</button>', esc_html( $save_label ) );
		if ( $cancel ) {
			printf( '<button type="button" class="button-link ga_connector_key_cancel">%s</button>', esc_html__( 'Cancel', 'ga-connector-crm-ga-integration' ) );
		}
		echo '</span></div>';
		echo '<p class="description">' . $guide . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html__() and external_link() in render_api_key_field().
	}

	/**
	 * Renders the tracking type choice (smart, cookie_based, or both). Cookie-based
	 * tracking needs hidden fields in the site's forms, so a note about them
	 * sits right under the option that brings it in, Cookie-based tracking or
	 * Both, and shows while that option is picked (see admin.js).
	 *
	 * Which type suits the site depends on the account's CRM and the tracking
	 * it ran recently, which the API weighs when the key is checked. So until
	 * the plugin first connects the choices are disabled and none is picked:
	 * the first Connect picks the recommended one (see sanitize()). The
	 * "Recommended" badge marks that type, whichever it is. When smart
	 * tracking doesn't work with the account's CRM, cookie-based tracking is
	 * the only type that reaches it: Cookie-based tracking comes first, and
	 * Smart tracking and Both, which runs smart tracking too, are faded with
	 * an "Unsupported" badge. Each has a warning under it that shows while it
	 * is picked: on a site updated from a version that only had smart
	 * tracking (an update never switches what runs), or when an admin picks it.
	 *
	 * @param string $recommended The type the API recommends for the account, or '' when unknown.
	 * @param string $crm         The CRM on the connected account, or '' when unknown.
	 * @param string $reason      Why the API recommends it (AccountVerifier::REASON_*), or '' when unknown.
	 */
	public function render_tracking_type_field( string $recommended = '', string $crm = '', string $reason = '' ): void {
		$pending = null === Options::saved_tracking_type() && ! Options::is_connected();
		$current = $pending ? '' : Options::tracking_type();
		$choices = array(
			Options::TRACKING_TYPE_SMART        => array(
				'label'       => __( 'Smart tracking', 'ga-connector-crm-ga-integration' ),
				'description' => __( 'Sends visits through your own site to GA Connector. Lead sources reach your CRM automatically, with no changes to your forms. Works with Salesforce, Zoho CRM, Pipedrive, and Close.', 'ga-connector-crm-ga-integration' ),
			),
			Options::TRACKING_TYPE_COOKIE_BASED => array(
				'label'       => __( 'Cookie-based tracking', 'ga-connector-crm-ga-integration' ),
				'description' => __( 'Saves each visitor\'s traffic source in cookies and fills it into hidden fields in your forms, so it reaches your CRM when a form is submitted. Some forms, such as Calendly, only work this way.', 'ga-connector-crm-ga-integration' ),
			),
			Options::TRACKING_TYPE_BOTH         => array(
				'label'       => __( 'Both', 'ga-connector-crm-ga-integration' ),
				'description' => __( 'Runs smart and cookie-based tracking together. Choose this if some of your forms, such as Calendly, need cookie-based tracking.', 'ga-connector-crm-ga-integration' ),
			),
		);

		$guide = $this->external_link( self::DOC_HIDDEN_FIELDS, __( 'forms integration guide', 'ga-connector-crm-ga-integration' ) );
		$notes = array(
			Options::TRACKING_TYPE_COOKIE_BASED => sprintf(
				/* translators: %s: link to the forms integration guide. */
				esc_html__( 'Cookie-based tracking needs hidden fields in your forms. Add them to each form you want to track, as shown in the %s.', 'ga-connector-crm-ga-integration' ),
				$guide
			),
			Options::TRACKING_TYPE_BOTH         => sprintf(
				/* translators: %s: link to the forms integration guide. */
				esc_html__( 'Both includes cookie-based tracking, so it needs hidden fields in your forms. Add them to each form you want to track, as shown in the %s.', 'ga-connector-crm-ga-integration' ),
				$guide
			),
		);

		if ( $pending ) {
			printf(
				'<p class="description ga_connector_tracking_type_pending">%s</p>',
				esc_html__( 'Connect your API key first. The plugin then picks the tracking type that suits your GA Connector account, and you can change it here.', 'ga-connector-crm-ga-integration' )
			);
		}

		$unsupported = array();
		if ( AccountVerifier::REASON_CRM_UNSUPPORTED === $reason ) {
			$unsupported = array( Options::TRACKING_TYPE_SMART, Options::TRACKING_TYPE_BOTH );
			$choices     = array_merge( array( Options::TRACKING_TYPE_COOKIE_BASED => $choices[ Options::TRACKING_TYPE_COOKIE_BASED ] ), $choices );
		}

		echo '<fieldset class="ga_connector_tracking_type"' . ( $pending ? ' disabled' : '' ) . '>';
		printf(
			'<legend class="screen-reader-text">%s</legend>',
			esc_html__( 'Tracking type', 'ga-connector-crm-ga-integration' )
		);
		foreach ( $choices as $value => $choice ) {
			$is_unsupported = in_array( $value, $unsupported, true );
			$badges         = '';
			if ( '' !== $recommended && $recommended === $value ) {
				$badges .= ' <span class="ga_connector_badge">' . esc_html__( 'Recommended', 'ga-connector-crm-ga-integration' ) . '</span>';
			}
			if ( $is_unsupported ) {
				$badges .= ' <span class="ga_connector_badge ga_connector_badge_unsupported">' . esc_html__( 'Unsupported', 'ga-connector-crm-ga-integration' ) . '</span>';
			}
			printf(
				'<label class="ga_connector_tracking_type_option%7$s"><input type="radio" name="%1$s[tracking_type]" value="%2$s" class="ga_connector_tracking_type_radio" %3$s /> <span class="ga_connector_tracking_type_text"><strong>%4$s</strong>%5$s<span class="description">%6$s</span></span></label>',
				esc_attr( self::SETTINGS_FIELD ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $choice['label'] ),
				$badges, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_html__().
				esc_html( $choice['description'] ),
				$is_unsupported ? ' is-unsupported' : ''
			);
			if ( $is_unsupported ) {
				$this->render_tracking_type_mismatch( $crm, $value, $current === $value );
			}
			if ( isset( $notes[ $value ] ) ) {
				printf(
					'<div class="ga_connector_tracking_notes notice notice-info inline" data-ga-connector-types="%1$s"%2$s><p>%3$s</p><p>%4$s</p></div>',
					esc_attr( $value ),
					$current === $value ? '' : ' hidden',
					$notes[ $value ], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_html__() and external_link().
					esc_html__( 'If you added GA Connector\'s cookie-based script to your site by hand, remove it, so it doesn\'t run twice.', 'ga-connector-crm-ga-integration' )
				);
			}
		}
		echo '</fieldset>';

		if ( '' !== $recommended && AccountVerifier::REASON_USAGE === $reason ) {
			printf(
				'<p class="description ga_connector_tracking_type_reason">%s</p>',
				esc_html__( 'Recommended from the tracking your GA Connector account ran in the last 30 days.', 'ga-connector-crm-ga-integration' )
			);
		}
	}

	/**
	 * The warning under an option that runs smart tracking (Smart tracking or
	 * Both) for an account whose CRM smart tracking doesn't work with. It
	 * shows while that option is picked and hides when another is (see
	 * admin.js).
	 *
	 * @param string $crm     The CRM on the connected account, or '' when unknown.
	 * @param string $type    The option it sits under: Options::TRACKING_TYPE_SMART or _BOTH.
	 * @param bool   $visible Whether that option is picked when the page loads.
	 */
	private function render_tracking_type_mismatch( string $crm, string $type, bool $visible ): void {
		$both = Options::TRACKING_TYPE_BOTH === $type;
		if ( '' !== $crm && $both ) {
			$message = sprintf(
				/* translators: %s: CRM name, such as Hubspot. */
				esc_html__( 'Smart tracking doesn\'t work with %s, the CRM on your GA Connector account, so Both adds nothing to Cookie-based tracking. Choose Cookie-based tracking and save.', 'ga-connector-crm-ga-integration' ),
				'<strong>' . esc_html( $crm ) . '</strong>'
			);
		} elseif ( '' !== $crm ) {
			$message = sprintf(
				/* translators: %s: CRM name, such as Hubspot. */
				esc_html__( 'Smart tracking doesn\'t work with %s, the CRM on your GA Connector account. Choose Cookie-based tracking and save, so lead sources reach your CRM.', 'ga-connector-crm-ga-integration' ),
				'<strong>' . esc_html( $crm ) . '</strong>'
			);
		} elseif ( $both ) {
			$message = esc_html__( 'Smart tracking works only with Salesforce, Zoho CRM, Pipedrive, and Close. With another CRM, Both adds nothing to Cookie-based tracking. Choose Cookie-based tracking and save.', 'ga-connector-crm-ga-integration' );
		} else {
			$message = esc_html__( 'Smart tracking works only with Salesforce, Zoho CRM, Pipedrive, and Close. If you use another CRM, choose Cookie-based tracking and save, so lead sources reach it.', 'ga-connector-crm-ga-integration' );
		}
		printf(
			'<div class="ga_connector_tracking_mismatch notice notice-warning inline" data-ga-connector-types="%1$s"%2$s><p>%3$s</p></div>',
			esc_attr( $type ),
			$visible ? '' : ' hidden',
			$message // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_html__() and esc_html().
		);
	}

	/**
	 * The manual-injection snippet for each tracking type, keyed by type.
	 *
	 * @return array<string,string>
	 */
	private function manual_snippets(): array {
		$smart        = JsProxyController::manual_script_tag();
		$cookie_based = CookieTrackerScript::manual_snippet();
		return array(
			Options::TRACKING_TYPE_SMART        => $smart,
			Options::TRACKING_TYPE_COOKIE_BASED => $cookie_based,
			Options::TRACKING_TYPE_BOTH         => $smart . "\n" . $cookie_based,
		);
	}

	/**
	 * Renders the consent banner and Google Tag Manager setup (stored as
	 * manual_injection): a toggle that stops the plugin adding its scripts to
	 * pages, and the copyable snippet to load them with instead. Every
	 * tracking type's snippet is embedded in data attributes so the snippet
	 * follows the tracking type choice before the form is saved.
	 */
	public function render_manual_injection_field(): void {
		$manual          = Options::manual_injection();
		$snippets        = $this->manual_snippets();
		$snippet         = $snippets[ Options::tracking_type() ];
		$snippet_classes = 'ga_connector_manual_snippet' . ( $manual ? ' is-visible' : '' );
		printf(
			'<label class="ga_connector_manual_label"><input type="checkbox" name="%1$s[manual_injection]" value="1" class="ga_connector_manual_toggle" %2$s /> <span class="ga_connector_manual_text"><strong>%3$s</strong><span class="description">%4$s</span></span></label>',
			esc_attr( self::SETTINGS_FIELD ),
			checked( $manual, true, false ),
			esc_html__( 'Load tracking through my consent banner or Google Tag Manager', 'ga-connector-crm-ga-integration' ),
			esc_html__( 'Turn this on if your consent banner or Google Tag Manager decides when tracking scripts run. GA Connector then stops adding its scripts to your pages, and you add the code below to your consent banner or tag manager instead.', 'ga-connector-crm-ga-integration' )
		);
		$guides = sprintf(
			/* translators: 1: link to the consent banner guide, 2: link to the Google Tag Manager guide. */
			esc_html__( 'Setup guides: %1$s, %2$s.', 'ga-connector-crm-ga-integration' ),
			$this->external_link( self::DOC_CONSENT_BANNER, __( 'consent banners', 'ga-connector-crm-ga-integration' ) ),
			$this->external_link( self::DOC_GTM, __( 'Google Tag Manager', 'ga-connector-crm-ga-integration' ) )
		);
		echo '<p class="description ga_connector_manual_guides">' . $guides . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html__() and external_link().
		?>
		<div class="<?php echo esc_attr( $snippet_classes ); ?>">
			<label for="ga_connector_manual_snippet" class="ga_connector_manual_snippet_label">
		<?php esc_html_e( 'Copy this code into Google Tag Manager, your consent banner, or wherever you load tracking scripts:', 'ga-connector-crm-ga-integration' ); ?>
			</label>
			<div class="ga_connector_snippet_box">
				<div class="ga_connector_snippet_toolbar">
					<button type="button" class="button button-secondary ga_connector_copy_button" data-copy-target="#ga_connector_manual_snippet" data-copy-label="<?php esc_attr_e( 'Copy', 'ga-connector-crm-ga-integration' ); ?>" data-copied-label="<?php esc_attr_e( 'Copied!', 'ga-connector-crm-ga-integration' ); ?>">
						<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
						<span class="ga_connector_copy_button_label"><?php esc_html_e( 'Copy', 'ga-connector-crm-ga-integration' ); ?></span>
					</button>
				</div>
				<?php
				printf(
					'<textarea id="ga_connector_manual_snippet" class="ga_connector_snippet" readonly rows="%1$d" spellcheck="false" wrap="off" data-max-rows="%2$d" data-snippet-smart="%3$s" data-snippet-cookie_based="%4$s" data-snippet-both="%5$s">%6$s</textarea>',
					(int) self::snippet_rows( $snippet ),
					(int) self::SNIPPET_MAX_ROWS,
					esc_attr( $snippets[ Options::TRACKING_TYPE_SMART ] ),
					esc_attr( $snippets[ Options::TRACKING_TYPE_COOKIE_BASED ] ),
					esc_attr( $snippets[ Options::TRACKING_TYPE_BOTH ] ),
					esc_textarea( $snippet )
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Height of the manual snippet box: one row per line, up to
	 * SNIPPET_MAX_ROWS.
	 *
	 * @param string $snippet Snippet shown in the box.
	 */
	private static function snippet_rows( string $snippet ): int {
		return min( self::SNIPPET_MAX_ROWS, substr_count( $snippet, "\n" ) + 1 );
	}

	/**
	 * Renders the internal-domains textarea field.
	 */
	public function render_internal_domains_field(): void {
		$value       = implode( "\n", Options::internal_domains() );
		$placeholder = __( 'Add a domain and press Enter', 'ga-connector-crm-ga-integration' );
		printf(
			'<div class="ga_connector_domains" data-input-placeholder="%1$s" data-input-label="%2$s" data-remove-label="%3$s">',
			esc_attr( $placeholder ),
			esc_attr__( 'Internal domains', 'ga-connector-crm-ga-integration' ),
			/* translators: %s: domain name being removed. */
			esc_attr__( 'Remove %s', 'ga-connector-crm-ga-integration' )
		);
		printf(
			'<textarea name="%1$s[internal_domains]" id="ga_connector_internal_domains" class="large-text ga_connector_domains_source" rows="1" spellcheck="false" placeholder="%2$s">%3$s</textarea>',
			esc_attr( self::SETTINGS_FIELD ),
			esc_attr( $placeholder ),
			esc_textarea( $value )
		);
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'List your other domains so a visitor\'s tracking session continues when they move between them (for example from acme.com to acmestore.com).', 'ga-connector-crm-ga-integration' ) . '</p>';
	}

	/**
	 * Renders the debug-mode toggle.
	 */
	public function render_debug_mode_field(): void {
		$debug = Options::debug_mode();
		printf(
			'<label><input type="checkbox" name="%s[debug_mode]" value="1" %s /> %s</label>',
			esc_attr( self::SETTINGS_FIELD ),
			checked( $debug, true, false ),
			esc_html__( 'Enable debug mode', 'ga-connector-crm-ga-integration' )
		);
		echo '<p class="description">';
		esc_html_e( 'Prints logs to your browser\'s console, and your plugin settings in the page source, to help GA Connector support find problems. Turn it off when you\'re done.', 'ga-connector-crm-ga-integration' );
		echo '</p>';
	}

	/**
	 * Renders Core settings, always shown: the API key and the tracking type.
	 *
	 * @param bool                     $open_key     Whether to show the input for a saved key straight away.
	 * @param array<string,mixed>|null $verification Live verification result, if any.
	 */
	private function render_core_settings_card( bool $open_key, ?array $verification ): void {
		// What the API says about the account's CRM and the type to use. Only
		// a connected key gets an answer; otherwise all stay empty and the
		// page shows no CRM, no badge and no notice.
		$crm         = '';
		$recommended = '';
		$reason      = '';
		if ( null !== $verification && AccountVerifier::STATUS_CONNECTED === $verification['status'] ) {
			$crm         = (string) ( $verification['crm'] ?? '' );
			$recommended = (string) ( $verification['recommended_tracking_type'] ?? '' );
			$reason      = (string) ( $verification['recommendation_reason'] ?? '' );
		}

		$key_label = esc_html__( 'API key', 'ga-connector-crm-ga-integration' );
		if ( '' === Options::api_key() ) {
			// With no key saved the input is in the row, so the heading labels it.
			$key_label = '<label for="ga_connector_api_key">' . $key_label . '</label>';
		}
		?>
		<div class="ga_connector_card">
			<h2 class="ga_connector_card_heading"><?php esc_html_e( 'Core settings', 'ga-connector-crm-ga-integration' ); ?></h2>
			<table class="form-table ga_connector_form_table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php echo $key_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_html__(). ?></th>
						<td><?php $this->render_api_key_field( $open_key, $crm ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tracking type', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_tracking_type_field( $recommended, $crm, $reason ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders Advanced settings, an open section: the consent banner and GTM
	 * setup, internal domains and debug mode. Internal domains only apply to
	 * smart tracking, so that row is hidden while the tracking type is
	 * cookie_based.
	 */
	private function render_advanced_settings_card(): void {
		?>
		<div class="ga_connector_card">
			<h2 class="ga_connector_card_heading"><?php esc_html_e( 'Advanced settings', 'ga-connector-crm-ga-integration' ); ?></h2>
			<table class="form-table ga_connector_form_table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Consent banner and GTM', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_manual_injection_field(); ?></td>
					</tr>
					<tr data-ga-connector-types="<?php echo esc_attr( Options::TRACKING_TYPE_SMART . ' ' . Options::TRACKING_TYPE_BOTH ); ?>"<?php echo Options::uses_smart_tracking() ? '' : ' hidden'; ?>>
						<th scope="row"><?php esc_html_e( 'Internal domains', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_internal_domains_field(); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Debug mode', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_debug_mode_field(); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders the Plugin Development Settings, for people working on the
	 * plugin itself: currently the API endpoint selector. Collapsed, and only
	 * rendered when GA_CONNECTOR_DEV_MODE is on.
	 *
	 * @param array<string,mixed> $options Current settings values.
	 */
	private function render_plugin_development_section( array $options ): void {
		if ( ! $this->developer_mode_enabled() ) {
			return;
		}

		$mode           = (string) $options['api_base_mode'];
		$custom         = (string) $options['api_base_custom'];
		$custom_classes = 'ga_connector_custom_url' . ( Options::MODE_CUSTOM === $mode ? ' is-visible' : '' );
		?>
		<details class="ga_connector_card ga_connector_plugin_dev_card">
			<summary class="ga_connector_card_title"><?php esc_html_e( 'Plugin Development Settings', 'ga-connector-crm-ga-integration' ); ?></summary>
			<p class="description"><?php esc_html_e( 'Shown because GA_CONNECTOR_DEV_MODE is set to true in wp-config.php.', 'ga-connector-crm-ga-integration' ); ?></p>
			<table class="form-table ga_connector_form_table" role="presentation">
				<tbody>
					<tr class="ga_connector_endpoint_row is-visible">
						<th scope="row"><?php esc_html_e( 'API endpoint', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_api_endpoint_field( $mode, $custom, $custom_classes ); ?></td>
					</tr>
				</tbody>
			</table>
		</details>
		<?php
	}

	/**
	 * Whether the Plugin Development Settings should be shown. Enabled for
	 * local development via the GA_CONNECTOR_DEV_MODE constant.
	 */
	private function developer_mode_enabled(): bool {
		return defined( 'GA_CONNECTOR_DEV_MODE' ) && GA_CONNECTOR_DEV_MODE;
	}

	/**
	 * Renders the developer API-endpoint selector (mode radios + custom URL).
	 *
	 * @param string $mode           Currently selected mode.
	 * @param string $custom         Current custom URL value.
	 * @param string $custom_classes CSS classes toggling the custom-URL box.
	 */
	private function render_api_endpoint_field( string $mode, string $custom, string $custom_classes ): void {
		$choices = array(
			Options::MODE_PRODUCTION => __( 'Production', 'ga-connector-crm-ga-integration' ),
			Options::MODE_STAGING    => __( 'Staging', 'ga-connector-crm-ga-integration' ),
			Options::MODE_LOCAL      => __( 'Local', 'ga-connector-crm-ga-integration' ),
			Options::MODE_CUSTOM     => __( 'Custom', 'ga-connector-crm-ga-integration' ),
		);
		echo '<fieldset class="ga_connector_endpoint_fieldset">';
		foreach ( $choices as $value => $label ) {
			$host = Options::MODE_CUSTOM === $value ? '' : Options::mode_host( $value );
			printf(
				'<label class="ga_connector_endpoint_option"><input type="radio" name="%1$s[api_base_mode]" value="%2$s" %3$s /> <strong>%4$s</strong>%5$s</label><br />',
				esc_attr( self::SETTINGS_FIELD ),
				esc_attr( $value ),
				checked( $mode, $value, false ),
				esc_html( $label ),
				'' !== $host ? ' <code>' . esc_html( $host ) . '</code>' : ''
			);
		}
		printf(
			'<div class="%1$s"><label for="ga_connector_api_base_custom">%2$s</label><br /><input type="url" name="%3$s[api_base_custom]" id="ga_connector_api_base_custom" value="%4$s" class="regular-text code" placeholder="https://example.test" /></div>',
			esc_attr( $custom_classes ),
			esc_html__( 'Custom URL', 'ga-connector-crm-ga-integration' ),
			esc_attr( self::SETTINGS_FIELD ),
			esc_attr( $custom )
		);
		echo '<p class="description">';
		esc_html_e( 'For GA Connector staff use. Changing this re-verifies the API key against the new endpoint.', 'ga-connector-crm-ga-integration' );
		echo '</p>';
		echo '</fieldset>';
	}

	/**
	 * Renders the full settings page: save notices, the status card, Core
	 * settings, Advanced settings, and the staff-only Plugin Development
	 * Settings.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$options      = Options::all();
		$verification = $this->fetch_live_verification( $options );

		// Keep the persisted tracking_blocked flag in sync with the live check so
		// the banner and the frontend always agree, even if the key was revoked
		// (or re-enabled) externally without re-saving. Transient errors are left
		// untouched so a flaky API call never silently disables tracking.
		$this->reconcile_tracking_block( $options, $verification );
		$options = Options::all();
		$status  = $this->status( $options, $verification );
		?>
		<div class="wrap ga_connector_wrap">
			<h1><?php esc_html_e( 'GA Connector', 'ga-connector-crm-ga-integration' ); ?></h1>
		<?php
		// "Settings saved." and save errors. Core prints these only on
		// Settings submenu pages, so a top-level page calls it itself.
		settings_errors();
		?>
			<form action="options.php" method="post">
		<?php
		settings_fields( self::OPTION_GROUP );
		$this->render_status_card( $status );
		$this->render_core_settings_card( $status['open_key'], $verification );
		$this->render_advanced_settings_card();
		$this->render_plugin_development_section( $options );
		submit_button( __( 'Save changes', 'ga-connector-crm-ga-integration' ) );
		?>
			</form>
		</div>
		<?php
	}

	/**
	 * Calls the API to verify the saved key against the saved endpoint.
	 * Returns null when there is no key to verify; otherwise returns the
	 * AccountVerifier result. The result is never persisted to wp_options.
	 *
	 * @param array<string,mixed> $options Current settings values.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetch_live_verification( array $options ): ?array {
		$api_key = (string) $options['api_key'];
		if ( '' === $api_key ) {
			return null;
		}
		return ( new AccountVerifier() )->verify( $api_key );
	}

	/**
	 * Reconciles the persisted tracking_blocked flag with a live verification
	 * result so injection (gated on Options::is_connected()) and the settings
	 * banner stay consistent without requiring an explicit save:
	 * connected clears the block, a definitive failure sets it, and transient
	 * errors leave the current state unchanged.
	 *
	 * @param array<string,mixed>      $options      Current settings values.
	 * @param array<string,mixed>|null $verification Live verification result, if any.
	 */
	private function reconcile_tracking_block( array $options, ?array $verification ): void {
		if ( '' === (string) $options['api_key'] || null === $verification ) {
			return;
		}

		$status  = (string) $verification['status'];
		$blocked = (bool) $options['tracking_blocked'];

		if ( AccountVerifier::STATUS_CONNECTED === $status ) {
			if ( $blocked ) {
				Options::update( array( 'tracking_blocked' => false ) );
			}
		} elseif ( AccountVerifier::is_definitive_failure( $status ) ) {
			if ( ! $blocked ) {
				Options::update( array( 'tracking_blocked' => true ) );
			}
		}
		// Transient errors (network/unknown): leave the flag as-is.
	}

	/**
	 * Renders the status card at the top of the form, in the brand colors:
	 * the logo, the plugin version, links to the setup guide and the
	 * dashboard, and one status line.
	 *
	 * @param array{tone:string, icon:string, message:string, open_key:bool} $status What status() worked out.
	 */
	private function render_status_card( array $status ): void {
		?>
		<div class="ga_connector_card ga_connector_status_card is-<?php echo esc_attr( $status['tone'] ); ?>">
			<?php $this->render_logo( 'ga_connector_status_watermark' ); ?>
			<div class="ga_connector_status_brand">
				<span class="ga_connector_status_name">
					<?php $this->render_logo( 'ga_connector_status_logo' ); ?><?php esc_html_e( 'GA Connector', 'ga-connector-crm-ga-integration' ); ?>
					<span class="ga_connector_status_version">
					<?php
					/* translators: %s: plugin version number, such as 0.9.0. */
					echo esc_html( sprintf( __( 'v%s', 'ga-connector-crm-ga-integration' ), GA_CONNECTOR_VERSION ) );
					?>
					</span>
				</span>
				<span class="ga_connector_status_links">
					<a class="ga_connector_status_button is-secondary" href="<?php echo esc_url( self::DOC_SETUP ); ?>" target="_blank" rel="noopener noreferrer"><span><?php esc_html_e( 'Setup guide', 'ga-connector-crm-ga-integration' ); ?></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ga-connector-crm-ga-integration' ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
					<a class="ga_connector_status_button is-primary" href="<?php echo esc_url( self::DASHBOARD_URL ); ?>" target="_blank" rel="noopener noreferrer"><span><?php esc_html_e( 'Open dashboard', 'ga-connector-crm-ga-integration' ); ?></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ga-connector-crm-ga-integration' ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
				</span>
			</div>
			<p class="ga_connector_status_line">
				<span class="ga_connector_status_icon dashicons dashicons-<?php echo esc_attr( $status['icon'] ); ?>" aria-hidden="true"></span>
				<span class="ga_connector_status_message"><?php echo wp_kses_post( $status['message'] ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Prints the GA Connector logo mark as inline SVG. It is decoration, so
	 * screen readers skip it.
	 *
	 * @param string $class_name Class for the <svg>, which sizes and colors it.
	 */
	private function render_logo( string $class_name ): void {
		printf(
			'<svg class="%1$s" viewBox="0 0 100 100" aria-hidden="true" focusable="false"><path class="ga_connector_logo_top" d="%2$s"/><path class="ga_connector_logo_bottom" d="%3$s"/></svg>',
			esc_attr( $class_name ),
			esc_attr( self::LOGO_TOP ),
			esc_attr( self::LOGO_BOTTOM )
		);
	}

	/**
	 * Works out the status line. It says whether the plugin is set up, not
	 * whether tracking works end to end: the check covers the API key and
	 * the site's domain, but not the CRM connection or the forms, so a
	 * set-up plugin points on to the dashboard to continue setup.
	 *
	 * @param array<string,mixed>      $options      Current settings values.
	 * @param array<string,mixed>|null $verification Live verification result, if any.
	 *
	 * @return array{tone:string, icon:string, message:string, open_key:bool} The message is escaped HTML.
	 */
	private function status( array $options, ?array $verification ): array {
		if ( '' === (string) $options['api_key'] ) {
			return array(
				'tone'     => 'setup',
				'icon'     => 'admin-network',
				'message'  => esc_html__( 'Add your API key below to finish setting up the plugin.', 'ga-connector-crm-ga-integration' ),
				'open_key' => true,
			);
		}

		$result = null !== $verification ? (string) $verification['status'] : '';

		// In the consent banner and GTM setup, nothing loads until the
		// customer's snippet does, so a set-up plugin says so.
		$scripts = Options::manual_injection()
			? ' ' . esc_html__( 'Scripts load only through your consent banner or GTM snippet.', 'ga-connector-crm-ga-integration' )
			: '';

		if ( AccountVerifier::STATUS_CONNECTED === $result ) {
			// The account's name and its owner's email, so the customer can
			// see they pasted the key of the right account.
			$name  = (string) ( $verification['account_name'] ?? '' );
			$email = (string) ( $verification['account_email'] ?? '' );
			if ( '' !== $name && '' !== $email ) {
				$account = sprintf(
					/* translators: 1: GA Connector account name, 2: the account owner's email. */
					esc_html__( '%1$s (%2$s)', 'ga-connector-crm-ga-integration' ),
					'<strong>' . esc_html( $name ) . '</strong>',
					esc_html( $email )
				);
			} else {
				$account = '<strong>' . esc_html( '' !== $name ? $name : $email ) . '</strong>';
			}
			return array(
				'tone'     => 'success',
				'icon'     => 'yes-alt',
				'message'  => sprintf(
					/* translators: 1: GA Connector account, such as "Acme Inc (owner@acme.com)", 2: link to the dashboard reading "Continue setup in your GA Connector dashboard". */
					esc_html__( 'The plugin is set up and connected to %1$s. %2$s.', 'ga-connector-crm-ga-integration' ),
					$account,
					$this->external_link( self::DASHBOARD_URL, __( 'Continue setup in your GA Connector dashboard', 'ga-connector-crm-ga-integration' ) )
				) . $scripts,
				'open_key' => false,
			);
		}

		// A transient verification error does not disable tracking: the
		// frontend keeps using the last known-good state, and so does the line.
		if ( ! AccountVerifier::is_definitive_failure( $result ) && Options::is_connected() ) {
			return array(
				'tone'     => 'warning',
				'icon'     => 'warning',
				'message'  => esc_html__( 'The plugin is set up. We couldn\'t re-check your API key just now, so it keeps running on the last successful check.', 'ga-connector-crm-ga-integration' ) . $scripts,
				'open_key' => false,
			);
		}

		$reason = null !== $verification
			? (string) $verification['message']
			: __( 'Could not verify the API key right now.', 'ga-connector-crm-ga-integration' );

		return array(
			'tone'     => 'error',
			'icon'     => 'dismiss',
			'message'  => sprintf(
				/* translators: 1: why the plugin isn't working, a full sentence, 2: link to the GA Connector dashboard. */
				esc_html__( 'The plugin isn\'t working. %1$s Change the API key below, or check your account in the %2$s.', 'ga-connector-crm-ga-integration' ),
				esc_html( $reason ),
				$this->external_link( self::DASHBOARD_URL, __( 'GA Connector dashboard', 'ga-connector-crm-ga-integration' ) )
			),
			'open_key' => AccountVerifier::is_definitive_failure( $result ),
		);
	}

	/**
	 * A short hint of a saved API key for the API key row: its first and
	 * last four characters, such as "gac_••••a1b2".
	 *
	 * @param string $key Saved API key.
	 */
	private function hint( string $key ): string {
		if ( strlen( $key ) <= 12 ) {
			return '••••' . substr( $key, -2 );
		}
		return substr( $key, 0, 4 ) . '••••' . substr( $key, -4 );
	}

	/**
	 * The masked key that plugin versions up to 0.9 pre-filled the API key
	 * input with: the first and last 4 characters, bullets between. A
	 * settings tab opened before an update can still submit it.
	 *
	 * @param string $value API key to mask.
	 */
	private function mask( string $value ): string {
		$length = strlen( $value );
		if ( $length <= 8 ) {
			return str_repeat( '•', $length );
		}
		return substr( $value, 0, 4 ) . str_repeat( '•', max( 4, $length - 8 ) ) . substr( $value, -4 );
	}

	/**
	 * Whether a submitted value is just the masked form of the current key.
	 *
	 * @param string $submitted Submitted field value.
	 * @param string $current   Currently stored API key.
	 */
	private function is_masked( string $submitted, string $current ): bool {
		if ( '' === $current ) {
			return false;
		}
		return $submitted === $this->mask( $current );
	}
}
