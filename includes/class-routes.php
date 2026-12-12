<?php
/**
 * Closed list of the API routes the admin screens may call (the integration token only opens these
 * /dossiers/mine/:projectId/* routes). Pure: turns a route key and params into a request description.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || defined( 'DAMBA_CA_TESTS' ) || exit;

class Damba_CA_Routes {

	/** key => array( method, path template, kind of params ). {p} = projectId, {id} = uuid param. */
	private static function table() {
		return array(
			'dossier_get'      => array( 'GET', '/dossiers/mine/{p}' ),
			'dossier_save'     => array( 'POST', '/dossiers/mine/{p}' ),
			'publish'          => array( 'POST', '/dossiers/mine/{p}/publish' ),
			'unpublish'        => array( 'POST', '/dossiers/mine/{p}/unpublish' ),
			'valet_validate'   => array( 'POST', '/dossiers/mine/{p}/valet/validate' ),
			'docs_list'        => array( 'GET', '/dossiers/mine/{p}/valet/documents' ),
			'docs_attach'      => array( 'POST', '/dossiers/mine/{p}/valet/documents/attach' ),
			'docs_retire'      => array( 'POST', '/dossiers/mine/{p}/valet/documents/retire' ),
			'docs_restore'     => array( 'POST', '/dossiers/mine/{p}/valet/documents/restore' ),
			'tools_list'       => array( 'GET', '/dossiers/mine/{p}/tools' ),
			'tools_set'        => array( 'POST', '/dossiers/mine/{p}/tools' ),
			'visitors_list'    => array( 'GET', '/dossiers/mine/{p}/visitors' ),
			'visitor_thread'   => array( 'GET', '/dossiers/mine/{p}/visitors/{id}/messages' ),
			'unanswered_list'  => array( 'GET', '/dossiers/mine/{p}/unanswered' ),
			'unanswered_status' => array( 'POST', '/dossiers/mine/{p}/unanswered/{id}/status' ),
			'usage'            => array( 'GET', '/dossiers/mine/{p}/usage' ),
		);
	}

	public static function keys() {
		return array_keys( self::table() );
	}

	/**
	 * @param string $key     route key.
	 * @param string $project project UUID of the token.
	 * @param array  $params  raw params from the browser (never trusted).
	 * @return array|null array( method, path, query, body ) or null when unknown or malformed.
	 */
	public static function resolve( $key, $project, array $params = array() ) {
		$table = self::table();
		if ( ! isset( $table[ $key ] ) || ! Damba_CA_Url_Tools::is_uuid( $project ) ) {
			return null;
		}
		list( $method, $path ) = $table[ $key ];
		$path = str_replace( '{p}', $project, $path );
		if ( false !== strpos( $path, '{id}' ) ) {
			if ( ! isset( $params['id'] ) || ! Damba_CA_Url_Tools::is_uuid( $params['id'] ) ) {
				return null;
			}
			$path = str_replace( '{id}', $params['id'], $path );
		}
		$query = array();
		$body  = null;
		switch ( $key ) {
			case 'dossier_save':
				$map = Damba_CA_Settings_Map::to_dto( $params['payload'] ?? array() );
				if ( $map['errors'] || ! $map['dto'] ) {
					return null;
				}
				$body = $map['dto'];
				break;
			case 'docs_attach':
				$name = self::name( $params['name'] ?? null );
				if ( null === $name || ! isset( $params['attached'] ) ) {
					return null;
				}
				$body = array( 'name' => $name, 'attached' => (bool) filter_var( $params['attached'], FILTER_VALIDATE_BOOLEAN ) );
				break;
			case 'docs_retire':
			case 'docs_restore':
				$name = self::name( $params['name'] ?? null );
				if ( null === $name ) {
					return null;
				}
				$body = array( 'name' => $name );
				break;
			case 'tools_set':
				$body = self::tool_body( $params );
				if ( null === $body ) {
					return null;
				}
				break;
			case 'unanswered_status':
				if ( ! isset( $params['status'] ) || ! in_array( $params['status'], array( 'new', 'handled', 'ignored' ), true ) ) {
					return null;
				}
				$body = array( 'status' => $params['status'] );
				break;
			case 'visitors_list':
			case 'unanswered_list':
				$query['limit']  = self::int( $params['limit'] ?? 50, 1, 100 );
				$query['offset'] = self::int( $params['offset'] ?? 0, 0, 100000 );
				if ( 'unanswered_list' === $key && isset( $params['status'] ) && in_array( $params['status'], array( 'new', 'handled', 'ignored' ), true ) ) {
					$query['status'] = $params['status'];
				}
				break;
			case 'usage':
				$query['days'] = self::int( $params['days'] ?? 30, 1, 365 );
				break;
		}
		return array( 'method' => $method, 'path' => $path, 'query' => $query, 'body' => $body );
	}

	private static function tool_body( array $p ) {
		$flow = self::name( $p['flow'] ?? null, 200 );
		if ( null === $flow || ! isset( $p['enabled'] ) ) {
			return null;
		}
		$body = array( 'flow' => $flow, 'enabled' => (bool) filter_var( $p['enabled'], FILTER_VALIDATE_BOOLEAN ) );
		if ( isset( $p['kind'] ) ) {
			if ( ! in_array( $p['kind'], array( 'action', 'unanswered' ), true ) ) {
				return null;
			}
			$body['kind'] = $p['kind'];
		}
		if ( isset( $p['description'] ) && is_scalar( $p['description'] ) ) {
			$body['description'] = mb_substr( (string) $p['description'], 0, 500, 'UTF-8' );
		}
		if ( isset( $p['params'] ) && is_array( $p['params'] ) ) {
			$list = array();
			foreach ( array_slice( $p['params'], 0, 20 ) as $it ) {
				if ( is_array( $it ) && isset( $it['name'] ) && is_string( $it['name'] ) && '' !== $it['name'] ) {
					$list[] = array(
						'name'        => mb_substr( $it['name'], 0, 40 ),
						'description' => isset( $it['description'] ) && is_scalar( $it['description'] ) ? mb_substr( (string) $it['description'], 0, 300 ) : '',
					);
				}
			}
			$body['params'] = $list;
		}
		return $body;
	}

	private static function name( $v, $max = 300 ) {
		return is_string( $v ) && '' !== trim( $v ) && mb_strlen( $v, 'UTF-8' ) <= $max ? $v : null;
	}

	private static function int( $v, $min, $max ) {
		return max( $min, min( $max, (int) $v ) );
	}
}
