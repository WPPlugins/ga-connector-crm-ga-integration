<?php
/**
 * Uninstall handler. Removes all plugin options.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/*
 * Wrapped in an immediately-invoked closure so the cleanup variables stay
 * function-local and never enter the global scope, which keeps them clear of
 * WordPress.NamingConventions.PrefixAllGlobals.
 */
( static function (): void {
	// The settings, and the site's random REST address set.
	$option_keys = array( 'ga_connector_settings', 'ga_connector_rest_address' );

	$delete = static function () use ( $option_keys ): void {
		foreach ( $option_keys as $option_key ) {
			delete_option( $option_key );
		}
	};

	if ( is_multisite() ) {
		$sites = get_sites( array( 'fields' => 'ids' ) );
		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			$delete();
			restore_current_blog();
		}
		return;
	}

	$delete();
} )();
