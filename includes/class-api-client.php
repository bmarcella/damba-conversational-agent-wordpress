<?php
/**
 * Damba API client over wp_remote_*. The token is read from the store at call time and only ever
 * leaves in the Authorization header.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

class Damba_CA_Api_Client {

	public static function base_url() {
		return defined( 'DAMBA_API_URL' ) ? (string) DAMBA_API_URL : 'https://dambaapp-production.up.railway.app';
	}

	public static function app_url() {
		return defined( 'DAMBA_APP_URL' ) ? (string) DAMBA_APP_URL : 'https://app.damba.io';
	}

	/**
	 * @param string      $method GET, POST.
	 * @param string      $path   API path.
	 * @param array|null  $body   JSON body.
	 * @param array       $query  Query string values.
	 * @param string|null $token  Explicit token (connection test); default = stored token.
	 * @return array{status:int,data:mixed}|WP_Error
	 */
	public static function request( $method, $path, $body = null, array $query = array(), $token = null ) {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'DambaConversationalAgent/' . DAMBA_CA_VERSION . '; ' . home_url(),
		);
		$token = null === $token ? Damba_CA_Token_Store::token() : $token;
		if ( $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => 20,
			'redirection' => 0, // Never follow a redirect with the Authorization header.
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( Damba_CA_Url_Tools::api_url( self::base_url(), $path, $query ), $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'damba_unreachable', __( 'Damba could not be reached. Check your connection and try again.', 'damba-conversational-agent' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$raw    = wp_remote_retrieve_body( $res );
		$data   = '' === $raw ? null : json_decode( $raw, true );
		if ( $status >= 400 ) {
			$message = is_array( $data ) && isset( $data['message'] ) ? self::message_text( $data['message'] ) : '';
			if ( 401 === $status ) {
				$message = __( 'Damba refused this action. The connection may have been revoked or expired: reconnect from the Damba tab.', 'damba-conversational-agent' );
			} elseif ( 403 === $status ) {
				$message = __( 'This connection is not allowed to do this action.', 'damba-conversational-agent' );
			}
			if ( '' === $message ) {
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'Damba answered with an error (%d).', 'damba-conversational-agent' ), $status );
			}
			return new WP_Error( 'damba_http_' . $status, $message, array( 'status' => $status ) );
		}
		return array( 'status' => $status, 'data' => $data );
	}

	private static function message_text( $m ) {
		$m = is_array( $m ) ? implode( ' ', array_filter( array_map( 'strval', array_slice( $m, 0, 3 ) ) ) ) : (string) $m;
		return substr( wp_strip_all_tags( $m ), 0, 300 );
	}
}
