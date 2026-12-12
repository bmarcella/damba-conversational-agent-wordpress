<?php
/**
 * Pure URL helpers: no WordPress call, unit-testable without WordPress.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || defined( 'DAMBA_CA_TESTS' ) || exit;

class Damba_CA_Url_Tools {

	/** Scopes requested at consent (contract: docs/WORDPRESS_PLUGIN_DESIGN.md section 3). */
	const SCOPES = array( 'dossier:read', 'dossier:write', 'visitors:read' );

	/**
	 * Site URL normalised to scheme://host[:port][/path] without trailing slash, or '' if unusable.
	 */
	public static function normalize_site_url( $url ) {
		$parts = self::parse( $url );
		if ( ! $parts ) {
			return '';
		}
		$out = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( isset( $parts['path'] ) ) {
			$out .= rtrim( $parts['path'], '/' );
		}
		return $out;
	}

	/** True when both URLs normalise to the same non-empty site address. */
	public static function same_site( $a, $b ) {
		$mine = self::normalize_site_url( $b );
		return '' !== $mine && is_string( $a ) && self::normalize_site_url( $a ) === $mine;
	}

	/** Lower-case host of a URL, or ''. */
	public static function host_of( $url ) {
		$parts = self::parse( $url );
		return $parts ? $parts['host'] : '';
	}

	public static function is_local_host( $host ) {
		$host = strtolower( (string) $host );
		return 'localhost' === $host || '127.0.0.1' === $host || '[::1]' === $host;
	}

	/**
	 * A return URL is acceptable when it belongs to the site (same scheme, host and port, no credentials),
	 * is https (http only for local hosts), and stays under the site path.
	 */
	public static function is_valid_return_url( $return, $site_url ) {
		$r = self::parse( $return );
		$s = self::parse( $site_url );
		if ( ! $r || ! $s ) {
			return false;
		}
		if ( 'https' !== $r['scheme'] && ! self::is_local_host( $r['host'] ) ) {
			return false;
		}
		if ( $r['scheme'] !== $s['scheme'] || $r['host'] !== $s['host'] ) {
			return false;
		}
		if ( ( $r['port'] ?? null ) !== ( $s['port'] ?? null ) ) {
			return false;
		}
		$base = rtrim( $s['path'] ?? '', '/' );
		$path = $r['path'] ?? '/';
		return '' === $base || $path === $base || 0 === strpos( $path, $base . '/' );
	}

	/** The Damba consent screen address (contract: /connect/wordpress?site&state&return). */
	public static function consent_url( $app_url, $site_url, $state, $return_url ) {
		$query  = http_build_query(
			array(
				'site'   => $site_url,
				'state'  => $state,
				'return' => $return_url,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		return rtrim( $app_url, '/' ) . '/connect/wordpress?' . $query;
	}

	/** API address: base + path (+ query without null or empty values). */
	public static function api_url( $base, $path, array $query = array() ) {
		$url   = rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
		$clean = array();
		foreach ( $query as $k => $v ) {
			if ( null !== $v && '' !== $v ) {
				$clean[ $k ] = $v;
			}
		}
		return $clean ? $url . '?' . http_build_query( $clean, '', '&', PHP_QUERY_RFC3986 ) : $url;
	}

	public static function is_valid_code( $code ) {
		return is_string( $code ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,200}$/D', $code );
	}

	public static function is_valid_state( $state ) {
		return is_string( $state ) && 1 === preg_match( '/^[A-Za-z0-9]{16,128}$/D', $state );
	}

	/** Pasted token: prefix then URL-safe characters. The server stays the judge of validity. */
	public static function is_valid_token( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^dmb_wp_[A-Za-z0-9_-]{20,120}$/D', $token );
	}

	public static function is_uuid( $v ) {
		return is_string( $v ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v );
	}

	/** @return array|null parsed parts with lower-case scheme and host, or null. */
	private static function parse( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) || preg_match( '/[\x00-\x20\x7f]/', trim( $url ) ) ) {
			return null;
		}
		$p = parse_url( trim( $url ) );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return null;
		}
		$p['scheme'] = strtolower( $p['scheme'] );
		if ( 'http' !== $p['scheme'] && 'https' !== $p['scheme'] ) {
			return null;
		}
		$p['host'] = strtolower( $p['host'] );
		return $p;
	}
}
