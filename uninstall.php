<?php
/**
 * Fired when the plugin is uninstalled via the WordPress dashboard.
 *
 * Removes ALL plugin data from the database so there is no leftover data
 * after the user deletes the plugin.
 *
 * @package QuickSMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove saved settings.
delete_option( 'quick_smtp_settings' );

// Remove any short-lived transients.
delete_transient( 'quick_smtp_last_error' );
delete_transient( 'quick_smtp_test_result' );

// Multisite: remove settings from every sub-site.
if ( is_multisite() ) {
	$quick_smtp_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $quick_smtp_sites as $quick_smtp_site_id ) {
		switch_to_blog( $quick_smtp_site_id );
		delete_option( 'quick_smtp_settings' );
		delete_transient( 'quick_smtp_last_error' );
		delete_transient( 'quick_smtp_test_result' );
		restore_current_blog();
	}
}
