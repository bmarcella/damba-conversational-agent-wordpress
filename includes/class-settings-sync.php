<?php
/**
 * Keeps the small local cache of the dossier (slug, account, status, colors) that the front end needs
 * without calling Damba on every page view, and adds the site host to the dossier embed list.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

class Damba_CA_Settings_Sync {

	const OPTION_DOSSIER = 'damba_ca_dossier';
	const OPTION_DISPLAY = 'damba_ca_display';

	public static function cached_dossier() {
		$d = get_option( self::OPTION_DOSSIER, array() );
		return is_array( $d ) ? $d : array();
	}

	public static function display() {
		$d = get_option( self::OPTION_DISPLAY, array() );
		return Damba_CA_Settings_Map::sanitize_display( is_array( $d ) ? $d : array() );
	}

	/** Store what the front end needs from a dossier answer (anything else is dropped). */
	public static function cache_dossier( $data ) {
		if ( ! is_array( $data ) || empty( $data['slug'] ) ) {
			return;
		}
		$keep = array();
		foreach ( array( 'slug', 'handle', 'status', 'title', 'bubbleColor', 'bubbleTextColor', 'lang' ) as $k ) {
			if ( isset( $data[ $k ] ) && is_string( $data[ $k ] ) ) {
				$keep[ $k ] = $data[ $k ];
			}
		}
		update_option( self::OPTION_DOSSIER, $keep, false );
	}

	/** Fetch the dossier, refresh the cache, and make sure this site may embed it. */
	public static function sync() {
		$conn = Damba_CA_Token_Store::connection();
		if ( ! $conn ) {
			return new WP_Error( 'damba_not_connected', __( 'Not connected to Damba.', 'damba-conversational-agent' ) );
		}
		$r = Damba_CA_Routes::resolve( 'dossier_get', $conn['project_id'] );
		$a = Damba_CA_Api_Client::request( $r['method'], $r['path'] );
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		self::cache_dossier( $a['data'] );
		if ( ! is_array( $a['data'] ) ) {
			return true;
		}
		$merge = Damba_CA_Settings_Map::merge_embed_domains(
			array_map( 'strval', (array) ( $a['data']['embedDomains'] ?? array() ) ),
			Damba_CA_Url_Tools::host_of( home_url() )
		);
		update_option( 'damba_ca_domains_full', $merge['full'] ? '1' : '', false );
		if ( $merge['changed'] ) {
			// The embed list is not a user-editable field of the screens: written here, on purpose.
			$res = Damba_CA_Api_Client::request( 'POST', '/dossiers/mine/' . $conn['project_id'], array( 'embedDomains' => $merge['domains'] ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return true;
	}
}
