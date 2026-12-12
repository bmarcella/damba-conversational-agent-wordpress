<?php
/**
 * Pure mapping between the WordPress screens and the Damba dossier settings (DossierSettingsDto),
 * plus the display options kept on the WordPress side. No WordPress call.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || defined( 'DAMBA_CA_TESTS' ) || exit;

class Damba_CA_Settings_Map {

	const ICONS = array( 'chat', 'message', 'question', 'sparkle', 'valet', 'none' );

	/**
	 * Field => spec. Types: s (string: max, multiline), b, i (min, max), enum, lines (count, len), url (max, https only), color, slug, formslug.
	 * Same bounds as DossierSettingsDto; the server stays the final judge.
	 */
	private static function fields() {
		return array(
			'title'                 => array( 's', 120, false ),
			'description'           => array( 's', 2000, true ),
			'objective'             => array( 's', 1000, true ),
			'slug'                  => array( 'slug' ),
			'lang'                  => array( 'enum', array( 'fr', 'en' ) ),
			'welcomeMessage'        => array( 's', 1000, true ),
			'suggestedQuestions'    => array( 'lines', 6, 140 ),
			'recordsPolicy'         => array( 'enum', array( 'none', 'aggregates', 'read' ) ),
			'requireOtp'            => array( 'b' ),
			'noForms'               => array( 'b' ),
			'hideSources'           => array( 'b' ),
			'allowVoice'            => array( 'b' ),
			'allowImages'           => array( 'b' ),
			'allowStream'           => array( 'b' ),
			'notifyOnVisitor'       => array( 'b' ),
			'privacyUrl'            => array( 'url', 500, true ),
			'returnUrl'             => array( 'url', 500, false ),
			'dailyBudget'           => array( 'i', 0, 5000000 ),
			'maxMessagesPerVisitor' => array( 'i', 0, 10000 ),
			'maxMessagesPerDay'     => array( 'i', 0, 100000 ),
			'maxReplyTokens'        => array( 'i', 0, 100000 ),
			'longReplyParts'        => array( 'i', 0, 100 ),
			'valetPrompt'           => array( 's', 4000, true ),
			'valetPlugs'            => array( 'b' ),
			'valetCrossLanguage'    => array( 'b' ),
			'valetWordRepair'       => array( 'b' ),
			'valetStructureCheck'   => array( 'b' ),
			'bubbleColor'           => array( 'color' ),
			'bubbleTextColor'       => array( 'color' ),
			'unansweredForm'        => array( 'formslug' ),
		);
	}

	/**
	 * Dossier settings payload from raw input. Unknown keys are dropped; an invalid value is reported
	 * and left out (never silently coerced). Only keys present in the input are returned (partial upsert).
	 *
	 * @return array{dto: array, errors: array}
	 */
	public static function to_dto( array $in ) {
		$dto    = array();
		$errors = array();
		foreach ( self::fields() as $key => $spec ) {
			if ( ! array_key_exists( $key, $in ) ) {
				continue;
			}
			// An empty number or slug is "not set": omitted, never sent as 0 or as an invalid empty value.
			if ( in_array( $spec[0], array( 'i', 'slug' ), true ) && ( null === $in[ $key ] || ( is_string( $in[ $key ] ) && '' === trim( $in[ $key ] ) ) ) ) {
				continue;
			}
			$ok = self::coerce( $spec, $in[ $key ], $value );
			if ( $ok ) {
				$dto[ $key ] = $value;
			} else {
				$errors[] = $key;
			}
		}
		return array( 'dto' => $dto, 'errors' => $errors );
	}

	private static function coerce( array $spec, $v, &$out ) {
		switch ( $spec[0] ) {
			case 's':
				if ( ! is_scalar( $v ) ) {
					return false;
				}
				$s = self::clean( (string) $v, $spec[2] );
				if ( self::len( $s ) > $spec[1] ) {
					return false;
				}
				$out = $s;
				return true;
			case 'b':
				$b = is_bool( $v ) ? $v : filter_var( $v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				if ( null === $b ) {
					return false;
				}
				$out = $b;
				return true;
			case 'i':
				if ( is_string( $v ) ) {
					$v = trim( $v );
				}
				if ( ( ! is_int( $v ) && ! ( is_string( $v ) && 1 === preg_match( '/^\d{1,9}$/', $v ) ) ) ) {
					return false;
				}
				$n = (int) $v;
				if ( $n < $spec[1] || $n > $spec[2] ) {
					return false;
				}
				$out = $n;
				return true;
			case 'enum':
				if ( ! is_string( $v ) || ! in_array( $v, $spec[1], true ) ) {
					return false;
				}
				$out = $v;
				return true;
			case 'lines':
				$items = is_array( $v ) ? $v : preg_split( '/\r\n|\r|\n/', (string) $v );
				$seen  = array();
				$list  = array();
				foreach ( $items as $item ) {
					if ( ! is_scalar( $item ) ) {
						return false;
					}
					$q = self::clean( (string) $item, false );
					$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
					if ( '' === $q || self::len( $q ) > $spec[2] || isset( $seen[ $k ] ) ) {
						continue;
					}
					$seen[ $k ] = true;
					$list[]     = $q;
				}
				$out = array_slice( $list, 0, $spec[1] );
				return true;
			case 'url':
				$s = is_scalar( $v ) ? trim( (string) $v ) : null;
				if ( null === $s || self::len( $s ) > $spec[1] ) {
					return false;
				}
				$re = $spec[2] ? '/^$|^https:\/\/\S+$/' : '/^$|^https?:\/\/\S+$/i';
				if ( ! preg_match( $re, $s ) ) {
					return false;
				}
				$out = $s;
				return true;
			case 'color':
				if ( ! is_string( $v ) || ! preg_match( '/^(#[0-9a-f]{3}([0-9a-f]{3})?)?$/i', $v ) ) {
					return false;
				}
				$out = $v;
				return true;
			case 'slug':
				if ( ! is_string( $v ) || ! preg_match( '/^[a-z0-9-]{3,40}$/', $v ) ) {
					return false;
				}
				$out = $v;
				return true;
			case 'formslug':
				if ( ! is_string( $v ) || ! preg_match( '/^$|^[A-Za-z0-9][A-Za-z0-9_.-]{0,119}$/', $v ) ) {
					return false;
				}
				$out = $v;
				return true;
		}
		return false;
	}

	/**
	 * Allowed-domains list with the site host added, never overwriting. An empty list means "everyone
	 * may embed": it is left empty, adding the host would restrict the dossier to this site alone.
	 */
	public static function merge_embed_domains( array $existing, $host ) {
		$host = strtolower( trim( (string) $host ) );
		if ( '' === $host || ! $existing ) {
			return array( 'domains' => array_values( $existing ), 'changed' => false, 'full' => false );
		}
		foreach ( $existing as $d ) {
			$d = strtolower( trim( (string) $d ) );
			// A wildcard *.x.tld covers sub-domains of x.tld only (not x.tld itself).
			if ( $d === $host || ( 0 === strpos( $d, '*.' ) && strlen( $host ) > strlen( $d ) - 1 && substr( $host, 1 - strlen( $d ) ) === substr( $d, 1 ) ) ) {
				return array( 'domains' => array_values( $existing ), 'changed' => false, 'full' => false );
			}
		}
		if ( count( $existing ) >= 30 ) {
			return array( 'domains' => array_values( $existing ), 'changed' => false, 'full' => true );
		}
		$existing[] = $host;
		return array( 'domains' => array_values( $existing ), 'changed' => true, 'full' => false );
	}

	/** Display options kept in WordPress (never sent to Damba). */
	public static function default_display() {
		return array(
			'enabled' => true,
			'mode'    => 'bubble',
			'icon'    => 'valet',
			'label'   => '',
			'scope'   => 'all',
			'page_ids' => array(),
		);
	}

	public static function sanitize_display( array $in ) {
		$d = self::default_display();
		if ( array_key_exists( 'enabled', $in ) ) {
			$d['enabled'] = (bool) filter_var( $in['enabled'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $in['mode'] ) && in_array( $in['mode'], array( 'bubble', 'inline' ), true ) ) {
			$d['mode'] = $in['mode'];
		}
		if ( isset( $in['icon'] ) && in_array( $in['icon'], self::ICONS, true ) ) {
			$d['icon'] = $in['icon'];
		}
		if ( isset( $in['label'] ) && is_scalar( $in['label'] ) ) {
			$d['label'] = self::clean( mb_substr( (string) $in['label'], 0, 40 ), false );
		}
		if ( isset( $in['scope'] ) && in_array( $in['scope'], array( 'all', 'only', 'except' ), true ) ) {
			$d['scope'] = $in['scope'];
		}
		$ids = $in['page_ids'] ?? array();
		if ( is_string( $ids ) ) {
			$ids = preg_split( '/[\s,;]+/', $ids );
		}
		$d['page_ids'] = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ), function ( $n ) {
			return $n > 0;
		} ) ) );
		return $d;
	}

	/** Should the global (footer) injection appear on this page? */
	public static function should_show( array $display, $post_id ) {
		if ( empty( $display['enabled'] ) ) {
			return false;
		}
		$in = in_array( (int) $post_id, $display['page_ids'] ?? array(), true );
		switch ( $display['scope'] ?? 'all' ) {
			case 'only':
				return $in;
			case 'except':
				return ! $in;
			default:
				return true;
		}
	}

	/**
	 * data-* attributes of the Damba embed script (order kept). Every value is re-validated: nothing
	 * from an option or an API answer reaches the page unchecked.
	 *
	 * @param array $dossier cached dossier (slug, handle, bubbleColor, bubbleTextColor, lang).
	 * @param array $display display options.
	 * @param array $over    overrides (mode, height, max-height) from a shortcode or block.
	 * @return array attr => value, empty when the dossier slug is unusable.
	 */
	public static function embed_attributes( array $dossier, array $display, array $over = array() ) {
		$slug = $dossier['slug'] ?? '';
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9-]{3,40}$/', $slug ) ) {
			return array();
		}
		$mode = $over['mode'] ?? $display['mode'] ?? 'bubble';
		$mode = in_array( $mode, array( 'bubble', 'inline' ), true ) ? $mode : 'bubble';
		$a    = array( 'data-dossier' => $slug );
		if ( ! empty( $dossier['handle'] ) && is_string( $dossier['handle'] ) && preg_match( '/^[a-z0-9]{4,32}$/', $dossier['handle'] ) ) {
			$a['data-account'] = $dossier['handle'];
		}
		$a['data-mode'] = $mode;
		if ( 'bubble' === $mode ) {
			$icon             = in_array( $display['icon'] ?? '', self::ICONS, true ) ? $display['icon'] : 'valet';
			$a['data-icon']   = $icon;
			if ( isset( $display['label'] ) && '' !== $display['label'] ) {
				$a['data-label'] = (string) $display['label'];
			}
			foreach ( array( 'bubbleColor' => 'data-button-color', 'bubbleTextColor' => 'data-button-text-color' ) as $k => $attr ) {
				if ( ! empty( $dossier[ $k ] ) && preg_match( '/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $dossier[ $k ] ) ) {
					$a[ $attr ] = $dossier[ $k ];
				}
			}
		} else {
			foreach ( array( 'height' => 'data-height', 'max-height' => 'data-max-height' ) as $k => $attr ) {
				if ( isset( $over[ $k ] ) && preg_match( '/^\d{2,4}$/', (string) $over[ $k ] ) ) {
					$a[ $attr ] = (string) $over[ $k ];
				}
			}
		}
		if ( isset( $dossier['lang'] ) && in_array( $dossier['lang'], array( 'fr', 'en' ), true ) ) {
			$a['data-lang'] = $dossier['lang'];
		}
		return $a;
	}

	private static function clean( $s, $multiline ) {
		$s = str_replace( array( "\r\n", "\r" ), "\n", $s );
		$s = preg_replace( $multiline ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/', '', $s );
		return trim( (string) $s );
	}

	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}
}
