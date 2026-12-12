<?php
/**
 * Removes everything the plugin stored. The token is only forgotten here: revoke it at Damba too
 * (Configuration, Embed) if the site is being retired.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'damba_ca_token', 'damba_ca_conn', 'damba_ca_dossier', 'damba_ca_display', 'damba_ca_domains_full' ) as $damba_ca_option ) {
	delete_option( $damba_ca_option );
}

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_damba\_ca\_state\_%' OR option_name LIKE '\_transient\_timeout\_damba\_ca\_state\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
