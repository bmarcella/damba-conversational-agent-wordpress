<?php
/**
 * Integration token storage: encrypted (libsodium secretbox, key derived from a WordPress salt) in
 * wp_options. The token is never displayed, logged or sent to the browser.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || defined( 'DAMBA_CA_TESTS' ) || exit;

class Damba_CA_Token_Store {

	const OPTION_TOKEN = 'damba_ca_token';
	const OPTION_CONN  = 'damba_ca_conn';

	/**
	 * Best-effort wipe of a key from memory. Without the native sodium extension WordPress falls back to
	 * sodium_compat, which cannot wipe memory and throws: encryption itself still works, so we carry on.
	 */
	private static function wipe( &$secret ) {
		try {
			sodium_memzero( $secret );
		} catch ( \Throwable $e ) {
			$secret = '';
		}
	}

	/** Pure: encrypt with a key derived from $secret. Returns base64(nonce . cipher). */
	public static function encrypt( $plain, $secret ) {
		$key    = sodium_crypto_generichash( (string) $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( (string) $plain, $nonce, $key );
		self::wipe( $key );
		return base64_encode( $nonce . $cipher );
	}

	/** Pure: returns the clear text, or null when the blob is damaged or the key differs. */
	public static function decrypt( $blob, $secret ) {
		$raw = base64_decode( (string) $blob, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$key   = sodium_crypto_generichash( (string) $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);
		self::wipe( $key );
		return false === $plain ? null : $plain;
	}

	/** @param array $conn project_id, scopes, expires_at. */
	public static function save( $token, array $conn ) {
		update_option( self::OPTION_TOKEN, self::encrypt( $token, wp_salt( 'auth' ) ), false );
		$conn['connected_at'] = time();
		update_option( self::OPTION_CONN, $conn, false );
	}

	public static function token() {
		$blob = get_option( self::OPTION_TOKEN, '' );
		return is_string( $blob ) && '' !== $blob ? self::decrypt( $blob, wp_salt( 'auth' ) ) : null;
	}

	/** Connection facts without the secret, or null when not connected. */
	public static function connection() {
		$c = get_option( self::OPTION_CONN, array() );
		return is_array( $c ) && ! empty( $c['project_id'] ) && '' !== (string) get_option( self::OPTION_TOKEN, '' ) ? $c : null;
	}

	public static function clear() {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_CONN );
		delete_option( 'damba_ca_dossier' );
	}
}
