<?php
/**
 * Connection to Damba: consent redirect, return with code + state, server-side exchange, manual
 * token fallback, disconnect.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

class Damba_CA_Connect {

	const STATE_TTL = 600;

	public static function init() {
		add_action( 'admin_post_damba_ca_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_damba_ca_manual', array( __CLASS__, 'manual' ) );
		add_action( 'admin_post_damba_ca_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_return' ) );
	}

	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'damba' ), $args ), admin_url( 'admin.php' ) );
	}

	private static function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'damba-conversational-agent' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function state_key() {
		return 'damba_ca_state_' . get_current_user_id();
	}

	/** Button: remember a random state, then go to the Damba consent screen. */
	public static function start() {
		self::guard( 'damba_ca_connect' );
		$site = Damba_CA_Url_Tools::normalize_site_url( home_url() );
		$ret  = self::page_url();
		if ( '' === $site || ! Damba_CA_Url_Tools::is_valid_return_url( $ret, $site ) ) {
			wp_safe_redirect( self::page_url( array( 'damba_notice' => 'bad_site' ) ) );
			exit;
		}
		$state = wp_generate_password( 40, false, false );
		set_transient( self::state_key(), $state, self::STATE_TTL );
		// Off-site redirect to the configured Damba app: wp_redirect, not wp_safe_redirect.
		wp_redirect( Damba_CA_Url_Tools::consent_url( Damba_CA_Api_Client::app_url(), $site, $state, $ret ) ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/** Return from Damba: admin.php?page=damba&code=...&state=... */
	public static function maybe_handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification -- the state parameter plays the nonce role here.
		if ( ! isset( $_GET['page'] ) || 'damba' !== $_GET['page'] || ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code   = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$denied = isset( $_GET['error'] );
		// phpcs:enable
		$expected = get_transient( self::state_key() );
		delete_transient( self::state_key() ); // One use, whatever happens next.
		if ( ! is_string( $expected ) || ! Damba_CA_Url_Tools::is_valid_state( $state ) || ! hash_equals( $expected, $state ) ) {
			self::done( 'state' );
		}
		if ( $denied ) {
			self::done( 'denied' );
		}
		if ( ! Damba_CA_Url_Tools::is_valid_code( $code ) ) {
			self::done( 'code' );
		}
		$res = Damba_CA_Api_Client::request(
			'POST',
			'/integrations/connect/exchange',
			array( 'code' => $code, 'siteUrl' => Damba_CA_Url_Tools::normalize_site_url( home_url() ) ),
			array(),
			''
		);
		if ( is_wp_error( $res ) || ! is_array( $res['data'] ) ) {
			self::done( 'exchange' );
		}
		self::done( self::store_from_exchange( $res['data'] ) ? 'connected' : 'exchange' );
	}

	/** @param array $d token, projectId, scopes, expiresAt. */
	private static function store_from_exchange( array $d ) {
		if ( empty( $d['token'] ) || ! Damba_CA_Url_Tools::is_valid_token( $d['token'] ) || ! Damba_CA_Url_Tools::is_uuid( $d['projectId'] ?? null ) ) {
			return false;
		}
		Damba_CA_Token_Store::save(
			$d['token'],
			array(
				'project_id' => $d['projectId'],
				'scopes'     => array_values( array_filter( (array) ( $d['scopes'] ?? array() ), 'is_string' ) ),
				'expires_at' => isset( $d['expiresAt'] ) && is_string( $d['expiresAt'] ) ? $d['expiresAt'] : '',
			)
		);
		Damba_CA_Settings_Sync::sync(); // Best effort: cache the dossier, authorise this site's host.
		return true;
	}

	/** Fallback: the owner pastes a token created in Damba. It is verified with /integrations/whoami. */
	public static function manual() {
		self::guard( 'damba_ca_manual' );
		$token = isset( $_POST['damba_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['damba_token'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! Damba_CA_Url_Tools::is_valid_token( $token ) ) {
			self::done( 'token_format' );
		}
		$res = Damba_CA_Api_Client::request( 'GET', '/integrations/whoami', null, array(), $token );
		$d   = is_wp_error( $res ) ? null : $res['data'];
		// A pasted token must belong to this very site (whoami siteUrl = normalised home_url()).
		if ( ! is_array( $d ) || ! Damba_CA_Url_Tools::is_uuid( $d['projectId'] ?? null ) || ! Damba_CA_Url_Tools::same_site( $d['siteUrl'] ?? null, home_url() ) ) {
			self::done( 'token_refused' );
		}
		Damba_CA_Token_Store::save(
			$token,
			array(
				'project_id' => $d['projectId'],
				'scopes'     => array_values( array_filter( (array) ( $d['scopes'] ?? array() ), 'is_string' ) ),
				'expires_at' => '',
			)
		);
		Damba_CA_Settings_Sync::sync();
		self::done( 'connected' );
	}

	/** Forget the token here. Revoking it at Damba is done from the Damba app (Configuration, Embed). */
	public static function disconnect() {
		self::guard( 'damba_ca_disconnect' );
		Damba_CA_Token_Store::clear();
		self::done( 'disconnected' );
	}

	private static function done( $notice ) {
		wp_safe_redirect( self::page_url( array( 'damba_notice' => $notice ) ) );
		exit;
	}
}
