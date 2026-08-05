<?php
/**
 * Registers and renders the wp-admin "GA Connector" settings screen.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Settings;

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

		// All fields are rendered manually in render_page() as a single, always
		// visible settings card (plus a Developer Settings card gated by
		// GA_CONNECTOR_DEV_MODE). We don't use add_settings_section()/
		// add_settings_field()/do_settings_sections() so the layout and ordering
		// can match the product design exactly.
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
		wp_enqueue_style(
			'ga_connector_admin_menu',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/menu.css',
			array(),
			GA_CONNECTOR_VERSION
		);

		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style(
			'ga_connector_admin',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/admin.css',
			array( 'dashicons' ),
			GA_CONNECTOR_VERSION
		);
		wp_enqueue_script(
			'ga_connector_admin',
			GA_CONNECTOR_PLUGIN_URL . 'assets/admin/admin.js',
			array(),
			GA_CONNECTOR_VERSION,
			true
		);
		wp_set_script_translations( 'ga_connector_admin', 'ga-connector-crm-ga-integration' );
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

		// Verify the key against the just-submitted endpoint so the user gets
		// immediate save feedback. The connection result itself is fetched live
		// on render; only the tracking_blocked flag is persisted, so a
		// definitive rejection disables injection until the next good save.
		if ( '' === $api_key ) {
			$tracking_blocked = false;
		} else {
			$candidate_base = Options::MODE_CUSTOM === $submitted_mode && '' !== $custom_host
			? $custom_host . '/api/v1'
			: Options::mode_host( $submitted_mode ) . '/api/v1';

			$result = ( new AccountVerifier() )->verify( $api_key, null, $candidate_base );
			$this->add_verification_notice( $result );

			if ( AccountVerifier::STATUS_CONNECTED === $result['status'] ) {
				$tracking_blocked = false;
			} elseif ( AccountVerifier::is_definitive_failure( $result['status'] ) ) {
				$tracking_blocked = true;
			}
			// Transient errors (network/unknown): leave $tracking_blocked as-is.
		}

		$next['tracking_blocked'] = $tracking_blocked;

		return $next;
	}

	/**
	 * Emits an admin notice describing a verification result.
	 *
	 * @param array{status:string, message:string, account_name?:string, account_email?:string} $result Verification result.
	 */
	private function add_verification_notice( array $result ): void {
		if ( AccountVerifier::STATUS_CONNECTED === $result['status'] ) {
			add_settings_error(
				self::SETTINGS_FIELD,
				'ga_connector_connected',
				sprintf(
				/* translators: 1: account name, 2: owner email */
					esc_html__( 'Connected to %1$s (%2$s).', 'ga-connector-crm-ga-integration' ),
					esc_html( (string) ( $result['account_name'] ?? '' ) ),
					esc_html( (string) ( $result['account_email'] ?? '' ) )
				),
				'success'
			);
			return;
		}

		add_settings_error(
			self::SETTINGS_FIELD,
			'ga_connector_error_' . $result['status'],
			esc_html( (string) $result['message'] ),
			'error'
		);
	}

	/**
	 * Renders the API key input field.
	 */
	public function render_api_key_field(): void {
		$key     = Options::api_key();
		$value   = '' !== $key ? $this->mask( $key ) : '';
		$has_key = '' !== $key;
		echo '<span class="ga_connector_api_key_field">';
		printf(
			'<input type="password" autocomplete="off" spellcheck="false" name="%1$s[api_key]" id="ga_connector_api_key" value="%2$s" data-masked-value="%2$s" data-real-value="%3$s" class="regular-text" placeholder="%4$s" />',
			esc_attr( self::SETTINGS_FIELD ),
			esc_attr( $value ),
			esc_attr( $key ),
			esc_attr__( 'gac_api_...', 'ga-connector-crm-ga-integration' )
		);
		printf(
			'<button type="button" class="button button-secondary ga_connector_reveal_button" aria-controls="ga_connector_api_key" aria-pressed="false" data-target="#ga_connector_api_key" data-show-label="%1$s" data-hide-label="%2$s" title="%1$s"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="screen-reader-text ga_connector_reveal_label">%1$s</span></button>',
			esc_attr__( 'Show API key', 'ga-connector-crm-ga-integration' ),
			esc_attr__( 'Hide API key', 'ga-connector-crm-ga-integration' )
		);
		echo '</span>';
		echo '<p class="description">';
		if ( $has_key ) {
			esc_html_e( 'A key is saved. Leave this field as-is to keep the current key, or paste a new key to replace it.', 'ga-connector-crm-ga-integration' );
		} else {
			printf(
				/* translators: %s: link to the GA Connector dashboard. */
				esc_html__( 'Paste your API key from the %s.', 'ga-connector-crm-ga-integration' ),
				'<a href="https://app.gaconnector.com" target="_blank" rel="noopener noreferrer">' . esc_html__( 'GA Connector dashboard', 'ga-connector-crm-ga-integration' ) . '</a>'
			);
		}
		echo '</p>';
	}

	/**
	 * Renders the manual-injection toggle and the copyable script snippet.
	 */
	public function render_manual_injection_field(): void {
		$manual          = Options::manual_injection();
		$snippet         = JsProxyController::manual_script_tag();
		$snippet_classes = 'ga_connector_manual_snippet' . ( $manual ? ' is-visible' : '' );
		printf(
			'<label class="ga_connector_manual_label"><input type="checkbox" name="%1$s[manual_injection]" value="1" class="ga_connector_manual_toggle" %2$s /> <span class="ga_connector_manual_text"><strong>%3$s</strong><span class="description">%4$s</span></span></label>',
			esc_attr( self::SETTINGS_FIELD ),
			checked( $manual, true, false ),
			esc_html__( 'Manual injection', 'ga-connector-crm-ga-integration' ),
			esc_html__( 'Don\'t add the tracker automatically; load it through a tag manager or consent banner.', 'ga-connector-crm-ga-integration' )
		);
		?>
		<div class="<?php echo esc_attr( $snippet_classes ); ?>">
			<label for="ga_connector_manual_snippet" class="ga_connector_manual_snippet_label">
		<?php esc_html_e( 'Copy this tag into Google Tag Manager, your consent banner, or wherever you load tracking scripts:', 'ga-connector-crm-ga-integration' ); ?>
			</label>
			<div class="ga_connector_snippet_box">
				<div class="ga_connector_snippet_toolbar">
					<button type="button" class="button button-secondary ga_connector_copy_button" data-copy-target="#ga_connector_manual_snippet" data-copy-label="<?php esc_attr_e( 'Copy', 'ga-connector-crm-ga-integration' ); ?>" data-copied-label="<?php esc_attr_e( 'Copied!', 'ga-connector-crm-ga-integration' ); ?>">
						<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
						<span class="ga_connector_copy_button_label"><?php esc_html_e( 'Copy', 'ga-connector-crm-ga-integration' ); ?></span>
					</button>
				</div>
				<textarea id="ga_connector_manual_snippet" class="ga_connector_snippet" readonly rows="1" spellcheck="false" wrap="off"><?php echo esc_textarea( $snippet ); ?></textarea>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the internal-domains textarea field.
	 */
	public function render_internal_domains_field(): void {
		$value       = implode( "\n", Options::internal_domains() );
		$placeholder = __( 'Add a domain and press Enter', 'ga-connector-crm-ga-integration' );
		printf(
			'<div class="ga_connector_domains" data-input-placeholder="%1$s" data-remove-label="%2$s">',
			esc_attr( $placeholder ),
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
		echo '<p class="description">' . esc_html__( 'One domain per line. List your other domains here so a visitor\'s tracking session continues when they move between them (for example from acme.com to acmestore.com).', 'ga-connector-crm-ga-integration' ) . '</p>';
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
		esc_html_e( 'Helps GA Connector staff diagnose issues with this site. Only turn this on when asked to.', 'ga-connector-crm-ga-integration' );
		echo '</p>';
	}

	/**
	 * Renders the main settings card: a single, always-visible table with the
	 * API key, tracking-script injection, internal domains, and debug mode.
	 */
	private function render_settings_card(): void {
		?>
		<div class="ga_connector_card">
			<table class="form-table ga_connector_form_table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'API key', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_api_key_field(); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Script injection', 'ga-connector-crm-ga-integration' ); ?></th>
						<td><?php $this->render_manual_injection_field(); ?></td>
					</tr>
					<tr>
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
	 * Renders the "Developer Settings" section (currently the API endpoint
	 * selector). Only shown when developer mode is enabled via GA_CONNECTOR_DEV_MODE.
	 *
	 * @param array<string,mixed> $options Current settings values.
	 */
	private function render_developer_settings_section( array $options ): void {
		if ( ! $this->developer_mode_enabled() ) {
			return;
		}

		$mode           = (string) $options['api_base_mode'];
		$custom         = (string) $options['api_base_custom'];
		$custom_classes = 'ga_connector_custom_url' . ( Options::MODE_CUSTOM === $mode ? ' is-visible' : '' );
		$dev_hint       = __( 'Developer settings are visible because GA_CONNECTOR_DEV_MODE is set to true in wp-config.php.', 'ga-connector-crm-ga-integration' );
		?>
		<div class="ga_connector_card ga_connector_dev_card">
			<h2 class="ga_connector_card_title">
		<?php esc_html_e( 'Developer Settings', 'ga-connector-crm-ga-integration' ); ?>
				<span class="ga_connector_tooltip">
					<span class="ga_connector_info dashicons dashicons-info-outline" tabindex="0" role="img" aria-label="<?php echo esc_attr( $dev_hint ); ?>"></span>
					<span class="ga_connector_tooltip_text" aria-hidden="true"><?php echo esc_html( $dev_hint ); ?></span>
				</span>
			</h2>
			<table class="form-table ga_connector_form_table" role="presentation">
				<tbody>
					<tr class="ga_connector_endpoint_row is-visible">
						<th scope="row"><?php esc_html_e( 'API endpoint', 'ga-connector-crm-ga-integration' ); ?></th>
						<td>
		<?php $this->render_api_endpoint_field( $mode, $custom, $custom_classes ); ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Whether developer-only settings (currently the API endpoint selector)
	 * should be shown. Enabled for local development via the GA_CONNECTOR_DEV_MODE
	 * constant.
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
	 * Renders the full settings page (status banner, warnings, and form).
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
		?>
		<div class="wrap ga_connector_wrap">
			<h1><?php esc_html_e( 'GA Connector', 'ga-connector-crm-ga-integration' ); ?></h1>

		<?php $this->render_status_banner( $options, $verification ); ?>

			<form action="options.php" method="post">
		<?php
		settings_fields( self::OPTION_GROUP );
		$this->render_settings_card();
		$this->render_developer_settings_section( $options );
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
	 * Renders the connection status banner above the settings form.
	 *
	 * @param array<string,mixed>      $options      Current settings values.
	 * @param array<string,mixed>|null $verification Live verification result, if any.
	 */
	private function render_status_banner( array $options, ?array $verification ): void {
		$api_key = (string) $options['api_key'];

		if ( '' === $api_key ) {
			echo '<div class="notice notice-info ga_connector_status"><p>' . esc_html__( 'Tracking is off. Enter your API key below to get started.', 'ga-connector-crm-ga-integration' ) . '</p></div>';
			return;
		}

		if ( null !== $verification && AccountVerifier::STATUS_CONNECTED === $verification['status'] ) {
			$name  = (string) ( $verification['account_name'] ?? '' );
			$email = (string) ( $verification['account_email'] ?? '' );
			echo '<div class="notice notice-success ga_connector_status"><p><strong>' . esc_html__( 'Tracking is on.', 'ga-connector-crm-ga-integration' ) . '</strong> ';
			printf(
			/* translators: 1: account name, 2: owner email */
				esc_html__( 'Connected to %1$s (%2$s).', 'ga-connector-crm-ga-integration' ),
				esc_html( $name ),
				esc_html( $email )
			);
			echo '</p></div>';
			return;
		}

		$status  = null !== $verification ? (string) $verification['status'] : '';
		$message = null !== $verification
		? (string) $verification['message']
		: __( 'Could not verify the API key right now.', 'ga-connector-crm-ga-integration' );

		// A transient verification error does not disable tracking: the frontend
		// keeps using the last known-good state. Reflect that here instead of
		// claiming tracking is off, so the banner matches what is injected.
		if ( ! AccountVerifier::is_definitive_failure( $status ) && Options::is_connected() ) {
			echo '<div class="notice notice-warning ga_connector_status"><p><strong>' . esc_html__( 'Tracking is on.', 'ga-connector-crm-ga-integration' ) . '</strong> ';
			echo esc_html__( 'We could not re-verify your API key just now, so tracking continues using the last successful check.', 'ga-connector-crm-ga-integration' ) . ' ';
			echo esc_html( $message );
			echo '</p></div>';
			return;
		}

		echo '<div class="notice notice-error ga_connector_status"><p><strong>' . esc_html__( 'Tracking is off.', 'ga-connector-crm-ga-integration' ) . '</strong> ';
		echo esc_html( $message );
		echo '</p></div>';
	}

	/**
	 * Masks an API key for display, keeping only the first and last 4 chars.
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
