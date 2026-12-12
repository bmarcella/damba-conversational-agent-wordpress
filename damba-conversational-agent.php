<?php
/**
 * Plugin Name:       Damba Conversational Agent
 * Plugin URI:        https://damba.io
 * Description:       Connect your site to Damba, pick a public dossier, tune your Damba AI agent from the WordPress admin and show its chat on your site.
 * Version:           0.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            NeuroBit Corp
 * Author URI:        https://damba.io
 * License:           Proprietary
 * Text Domain:       damba-conversational-agent
 * Domain Path:       /languages
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

define( 'DAMBA_CA_VERSION', '0.1.0' );
define( 'DAMBA_CA_DIR', plugin_dir_path( __FILE__ ) );
define( 'DAMBA_CA_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'url-tools', 'settings-map', 'routes', 'token-store', 'api-client', 'settings-sync', 'connect', 'admin-page', 'frontend' ) as $damba_ca_file ) {
	require_once DAMBA_CA_DIR . 'includes/class-' . $damba_ca_file . '.php';
}

/** Refuse activation on an unsupported PHP: a clear message beats a fatal error. */
function damba_ca_activate() {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die( esc_html__( 'Damba Conversational Agent needs PHP 7.4 or later with the sodium extension.', 'damba-conversational-agent' ) );
	}
	add_option( Damba_CA_Settings_Sync::OPTION_DISPLAY, Damba_CA_Settings_Map::default_display(), '', false );
}
register_activation_hook( __FILE__, 'damba_ca_activate' );

add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'damba-conversational-agent', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		Damba_CA_Connect::init();
		Damba_CA_Admin_Page::init();
		Damba_CA_Frontend::init();
	}
);
