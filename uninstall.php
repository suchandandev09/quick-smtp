<?php
/**
 * Fired when the plugin is uninstalled via the WordPress dashboard.
 *
 * Removes ALL plugin data from the database so there is no leftover data
 * after the user deletes the plugin.
 *
 * @package SwiftMailSMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove saved settings.
delete_option( 'swiftmail_smtp_settings' );

// Remove any short-lived transients.
delete_transient( 'swiftmail_smtp_last_error' );
delete_transient( 'swiftmail_smtp_test_result' );

// Multisite: remove settings from every sub-site.
if ( is_multisite() ) {
	$sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $sites as $site_id ) {
		switch_to_blog( $site_id );
		delete_option( 'swiftmail_smtp_settings' );
		delete_transient( 'swiftmail_smtp_last_error' );
		delete_transient( 'swiftmail_smtp_test_result' );
		restore_current_blog();
	}
}
