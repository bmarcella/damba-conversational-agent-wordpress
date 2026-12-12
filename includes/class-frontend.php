<?php
/**
 * Chat display on the site: footer injection of the Damba embed script (bubble), the [damba_agent]
 * shortcode and a minimal server-rendered block. The conversation lives in an isolated frame served
 * by Damba; nothing of it passes through WordPress.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

class Damba_CA_Frontend {

	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'footer' ) );
		add_shortcode( 'damba_agent', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/** Ready to display: connected, dossier known and published. */
	private static function dossier() {
		if ( ! Damba_CA_Token_Store::connection() ) {
			return null;
		}
		$d = Damba_CA_Settings_Sync::cached_dossier();
		return ( $d['status'] ?? '' ) === 'published' ? $d : null;
	}

	private static function tag( array $attrs ) {
		if ( ! $attrs ) {
			return '';
		}
		$html = '<script src="' . esc_url( rtrim( Damba_CA_Api_Client::app_url(), '/' ) . '/valet.js' ) . '"';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		return $html . ' async></script>';
	}

	public static function footer() {
		$d = self::dossier();
		if ( ! $d || is_admin() || is_feed() ) {
			return;
		}
		$display = Damba_CA_Settings_Sync::display();
		if ( ! Damba_CA_Settings_Map::should_show( $display, (int) get_queried_object_id() ) ) {
			return;
		}
		echo self::tag( Damba_CA_Settings_Map::embed_attributes( $d, $display, array( 'mode' => 'bubble' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built by tag(), every part escaped.
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'mode' => 'inline', 'height' => '', 'max_height' => '' ), $atts, 'damba_agent' );
		return self::render( $atts );
	}

	public static function render( array $atts ) {
		$d = self::dossier();
		if ( ! $d ) {
			// Visitors see nothing; the owner is told why.
			return current_user_can( 'manage_options' )
				? '<p><em>' . esc_html__( 'Damba AI chat: not shown because the dossier is not published or the site is not connected.', 'damba-conversational-agent' ) . '</em></p>'
				: '';
		}
		$over = array(
			'mode'       => $atts['mode'] ?? 'inline',
			'height'     => $atts['height'] ?? '',
			'max-height' => $atts['max_height'] ?? '',
		);
		return self::tag( Damba_CA_Settings_Map::embed_attributes( $d, Damba_CA_Settings_Sync::display(), $over ) );
	}

	public static function register_block() {
		wp_register_script( 'damba-ca-block', DAMBA_CA_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-i18n' ), DAMBA_CA_VERSION, true );
		wp_set_script_translations( 'damba-ca-block', 'damba-conversational-agent', DAMBA_CA_DIR . 'languages' );
		register_block_type(
			'damba-conversational-agent/chat',
			array(
				'editor_script'   => 'damba-ca-block',
				'attributes'      => array(
					'mode'   => array( 'type' => 'string', 'default' => 'inline' ),
					'height' => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => function ( $attrs ) {
					return self::render( is_array( $attrs ) ? $attrs : array() );
				},
			)
		);
	}
}
