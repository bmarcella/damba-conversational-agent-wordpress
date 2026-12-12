<?php
/**
 * Admin page: connection screen when not connected, otherwise a tabbed app (assets/admin.js) that
 * reads and writes the dossier through one AJAX gateway. Every request: nonce + manage_options, a
 * closed list of routes (Damba_CA_Routes), the token never leaves the server.
 *
 * @package Damba_Conversational_Agent
 */

defined( 'ABSPATH' ) || exit;

class Damba_CA_Admin_Page {

	const HOOK = 'toplevel_page_damba';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_damba_ca_api', array( __CLASS__, 'ajax_api' ) );
		add_action( 'wp_ajax_damba_ca_display', array( __CLASS__, 'ajax_display' ) );
	}

	public static function menu() {
		add_menu_page( __( 'Damba AI', 'damba-conversational-agent' ), __( 'Damba AI', 'damba-conversational-agent' ), 'manage_options', 'damba', array( __CLASS__, 'render' ), 'dashicons-format-chat', 80 );
	}

	/** Notice code => array( class, message ). */
	private static function notices() {
		return array(
			'connected'     => array( 'success', __( 'Connected to Damba.', 'damba-conversational-agent' ) ),
			'disconnected'  => array( 'success', __( 'Disconnected. The token was forgotten here; revoke it in Damba (Configuration, Embed) if the site is retired.', 'damba-conversational-agent' ) ),
			'denied'        => array( 'warning', __( 'The connection was declined in Damba.', 'damba-conversational-agent' ) ),
			'state'         => array( 'error', __( 'The connection request expired or did not match. Try again.', 'damba-conversational-agent' ) ),
			'code'          => array( 'error', __( 'Damba returned an invalid code. Try again.', 'damba-conversational-agent' ) ),
			'exchange'      => array( 'error', __( 'Damba refused the connection code. Try again.', 'damba-conversational-agent' ) ),
			'bad_site'      => array( 'error', __( 'This site address cannot be used to connect (https is required, except on a local site).', 'damba-conversational-agent' ) ),
			'token_format'  => array( 'error', __( 'This does not look like a Damba token.', 'damba-conversational-agent' ) ),
			'token_refused' => array( 'error', __( 'Damba did not accept this token.', 'damba-conversational-agent' ) ),
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'damba-conversational-agent' ), '', array( 'response' => 403 ) );
		}
		$conn = Damba_CA_Token_Store::connection();
		echo '<div class="wrap damba-ca"><div class="damba-ca-head"><h1>' . esc_html__( 'Damba AI', 'damba-conversational-agent' ) . '</h1>';
		if ( $conn ) {
			self::connection_card( $conn );
		}
		echo '</div><hr class="wp-header-end" />';
		$code = isset( $_GET['damba_notice'] ) ? sanitize_key( wp_unslash( $_GET['damba_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- display only.
		$all  = self::notices();
		if ( isset( $all[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $all[ $code ][0] ), esc_html( $all[ $code ][1] ) );
		}
		if ( $conn && get_option( 'damba_ca_domains_full' ) ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html__( 'The list of allowed domains in Damba is full (30): this site could not be added. Remove one in Damba (Configuration, Embed).', 'damba-conversational-agent' ) );
		}
		if ( $conn ) {
			echo '<div id="damba-ca-app"><p class="damba-ca-loading"><span class="spinner is-active"></span>' . esc_html__( 'Loading...', 'damba-conversational-agent' ) . '</p></div>';
		} else {
			self::connect_screen();
		}
		echo '</div>';
	}

	private static function connect_screen() {
		echo '<div class="damba-ca-welcome">';
		echo '<h2>' . esc_html__( 'Connect this site to Damba', 'damba-conversational-agent' ) . '</h2>';
		echo '<p>' . esc_html__( 'Connect this site to your Damba account, pick a public dossier, tune your Damba AI agent here and show its chat on your site.', 'damba-conversational-agent' ) . '</p>';
		echo '<ol class="damba-ca-steps">';
		$steps = array(
			__( 'Sign in to Damba and choose the public dossier to use.', 'damba-conversational-agent' ),
			__( 'Allow this site. You come back here automatically.', 'damba-conversational-agent' ),
			__( 'Tune your agent in the tabs, then show its chat on your pages.', 'damba-conversational-agent' ),
		);
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="damba_ca_connect" />';
		wp_nonce_field( 'damba_ca_connect' );
		submit_button( __( 'Connect to Damba', 'damba-conversational-agent' ), 'primary large', 'submit', false );
		echo '</form>';
		echo '<details class="damba-ca-token"><summary>' . esc_html__( 'Connect with a token', 'damba-conversational-agent' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'If the button does not work (for example on a private network), create a WordPress token in Damba (Configuration, Embed) and paste it here.', 'damba-conversational-agent' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="damba_ca_manual" />';
		wp_nonce_field( 'damba_ca_manual' );
		echo '<input type="password" name="damba_token" class="regular-text" autocomplete="off" spellcheck="false" placeholder="dmb_wp_..." aria-label="' . esc_attr__( 'Connect with a token', 'damba-conversational-agent' ) . '" /> ';
		submit_button( __( 'Verify and connect', 'damba-conversational-agent' ), 'secondary', 'submit', false );
		echo '</form></details></div>';
	}

	/** Header part of a connected page: state pills (dossier ones filled by admin.js) and Disconnect. */
	private static function connection_card( array $conn ) {
		$exp = ! empty( $conn['expires_at'] ) ? mysql2date( get_option( 'date_format' ), (string) $conn['expires_at'], true ) : '';
		echo '<div class="damba-ca-conn"><span class="damba-ca-pill is-on"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' . esc_html__( 'Connected', 'damba-conversational-agent' ) . '</span>';
		echo '<span id="damba-ca-status" class="damba-ca-status" aria-live="polite"></span>';
		if ( $exp ) {
			/* translators: %s: expiry date. */
			echo '<span class="damba-ca-meta">' . esc_html( sprintf( __( 'token valid until %s', 'damba-conversational-agent' ), $exp ) ) . '</span>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="damba_ca_disconnect" />';
		wp_nonce_field( 'damba_ca_disconnect' );
		submit_button( __( 'Disconnect', 'damba-conversational-agent' ), 'secondary small', 'submit', false );
		echo '</form></div>';
	}

	public static function assets( $hook ) {
		if ( self::HOOK !== $hook || ! Damba_CA_Token_Store::connection() ) {
			if ( self::HOOK === $hook ) {
				wp_enqueue_style( 'damba-ca-admin', DAMBA_CA_URL . 'assets/admin.css', array(), DAMBA_CA_VERSION );
			}
			return;
		}
		wp_enqueue_style( 'damba-ca-admin', DAMBA_CA_URL . 'assets/admin.css', array(), DAMBA_CA_VERSION );
		wp_enqueue_script( 'damba-ca-admin', DAMBA_CA_URL . 'assets/admin.js', array(), DAMBA_CA_VERSION, true );
		$conn  = Damba_CA_Token_Store::connection();
		$pages = array();
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
			$pages[] = array( 'id' => (int) $p->ID, 'title' => wp_strip_all_tags( get_the_title( $p ) ) );
		}
		wp_localize_script(
			'damba-ca-admin',
			'dambaCA',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'damba_ca_ajax' ),
				'scopes'    => array_values( (array) ( $conn['scopes'] ?? array() ) ),
				'display'   => Damba_CA_Settings_Sync::display(),
				'pages'     => $pages,
				'dossierUrl' => esc_url_raw( rtrim( Damba_CA_Api_Client::app_url(), '/' ) ),
				'strings'   => self::strings(),
			)
		);
	}

	/** Every sentence the admin script shows (the script holds no text of its own). */
	public static function strings() {
		$t = array(
			'tab_dossier'   => __( 'Dossier', 'damba-conversational-agent' ),
			'tab_prompt'    => __( 'Instructions', 'damba-conversational-agent' ),
			'tab_documents' => __( 'Documents', 'damba-conversational-agent' ),
			'tab_actions'   => __( 'Actions', 'damba-conversational-agent' ),
			'tab_visitors'  => __( 'Visitors', 'damba-conversational-agent' ),
			'tab_unanswered' => __( 'Unanswered', 'damba-conversational-agent' ),
			'tab_display'   => __( 'Display', 'damba-conversational-agent' ),
			'tab_usage'     => __( 'Usage', 'damba-conversational-agent' ),
			'loading'       => __( 'Loading...', 'damba-conversational-agent' ),
			'error'         => __( 'Something went wrong. Try again.', 'damba-conversational-agent' ),
			'save'          => __( 'Save', 'damba-conversational-agent' ),
			'saved'         => __( 'Saved.', 'damba-conversational-agent' ),
			'read_only'     => __( 'This connection can read but not change the dossier.', 'damba-conversational-agent' ),
			'empty'         => __( 'Nothing here yet.', 'damba-conversational-agent' ),
			'previous'      => __( 'Previous', 'damba-conversational-agent' ),
			'next'          => __( 'Next', 'damba-conversational-agent' ),
			'status'        => __( 'Status', 'damba-conversational-agent' ),
			'published'     => __( 'Published', 'damba-conversational-agent' ),
			'not_published' => __( 'Not published', 'damba-conversational-agent' ),
			'publish'       => __( 'Publish', 'damba-conversational-agent' ),
			'unpublish'     => __( 'Unpublish', 'damba-conversational-agent' ),
			'f_title'       => __( 'Title', 'damba-conversational-agent' ),
			'f_slug'        => __( 'Address name (3 to 40 letters, digits or dashes)', 'damba-conversational-agent' ),
			'f_description' => __( 'Description', 'damba-conversational-agent' ),
			'f_objective'   => __( 'Objective', 'damba-conversational-agent' ),
			'f_lang'        => __( 'Language', 'damba-conversational-agent' ),
			'lang_fr'       => __( 'French', 'damba-conversational-agent' ),
			'lang_en'       => __( 'English', 'damba-conversational-agent' ),
			'f_welcome'     => __( 'Welcome message', 'damba-conversational-agent' ),
			'f_questions'   => __( 'Suggested questions (one per line, 6 at most)', 'damba-conversational-agent' ),
			'f_privacy'     => __( 'Privacy policy address (https)', 'damba-conversational-agent' ),
			'f_return'      => __( 'Return address', 'damba-conversational-agent' ),
			'f_records'     => __( 'Records the agent may use', 'damba-conversational-agent' ),
			'rec_none'      => __( 'None', 'damba-conversational-agent' ),
			'rec_aggregates' => __( 'Totals only', 'damba-conversational-agent' ),
			'rec_read'      => __( 'Read records', 'damba-conversational-agent' ),
			'f_otp'         => __( 'Ask visitors to confirm their email', 'damba-conversational-agent' ),
			'f_noforms'     => __( 'Do not offer forms', 'damba-conversational-agent' ),
			'f_hidesources' => __( 'Hide sources under answers', 'damba-conversational-agent' ),
			'f_voice'       => __( 'Allow voice messages', 'damba-conversational-agent' ),
			'f_images'      => __( 'Allow images', 'damba-conversational-agent' ),
			'f_stream'      => __( 'Show answers as they are written', 'damba-conversational-agent' ),
			'f_notify'      => __( 'Email me when a visitor writes', 'damba-conversational-agent' ),
			'f_budget'      => __( 'Daily budget (0 = no limit)', 'damba-conversational-agent' ),
			'f_maxvisitor'  => __( 'Messages per visitor (0 = no limit)', 'damba-conversational-agent' ),
			'f_maxday'      => __( 'Messages per day (0 = no limit)', 'damba-conversational-agent' ),
			'f_prompt'      => __( 'Instructions for your agent', 'damba-conversational-agent' ),
			'f_plugs'       => __( 'Use the connected tools', 'damba-conversational-agent' ),
			'f_cross'       => __( 'Answer in the visitor language', 'damba-conversational-agent' ),
			'f_repair'      => __( 'Repair misheard words', 'damba-conversational-agent' ),
			'f_structure'   => __( 'Complete missing parts of long answers', 'damba-conversational-agent' ),
			'validate'      => __( 'Check the instructions', 'damba-conversational-agent' ),
			'validated'     => __( 'Check finished.', 'damba-conversational-agent' ),
			'prompt_status' => __( 'Last check', 'damba-conversational-agent' ),
			'doc_attached'  => __( 'Read by the agent', 'damba-conversational-agent' ),
			'doc_facts'     => __( 'facts', 'damba-conversational-agent' ),
			'doc_retire'    => __( 'Retire', 'damba-conversational-agent' ),
			'doc_retired'   => __( 'Retired', 'damba-conversational-agent' ),
			'tool_enabled'  => __( 'Available to the agent', 'damba-conversational-agent' ),
			'tool_desc'     => __( 'What this action does, in a sentence', 'damba-conversational-agent' ),
			'unanswered_flow' => __( 'Action when the agent has no answer', 'damba-conversational-agent' ),
			'none'          => __( 'None', 'damba-conversational-agent' ),
			'col_name'      => __( 'Name', 'damba-conversational-agent' ),
			'col_email'     => __( 'Email', 'damba-conversational-agent' ),
			'col_messages'  => __( 'Messages', 'damba-conversational-agent' ),
			'col_last'      => __( 'Last seen', 'damba-conversational-agent' ),
			'col_day'       => __( 'Day', 'damba-conversational-agent' ),
			'col_tokens'    => __( 'Volume', 'damba-conversational-agent' ),
			'col_question'  => __( 'Question', 'damba-conversational-agent' ),
			'col_asked'     => __( 'Asked', 'damba-conversational-agent' ),
			'col_state'     => __( 'State', 'damba-conversational-agent' ),
			'open_thread'   => __( 'Read the conversation', 'damba-conversational-agent' ),
			'close'         => __( 'Close', 'damba-conversational-agent' ),
			'no_scope_visitors' => __( 'This connection is not allowed to read visitors.', 'damba-conversational-agent' ),
			'st_new'        => __( 'New', 'damba-conversational-agent' ),
			'st_handled'    => __( 'Handled', 'damba-conversational-agent' ),
			'st_ignored'    => __( 'Ignored', 'damba-conversational-agent' ),
			'unanswered_form' => __( 'Form offered to the visitor', 'damba-conversational-agent' ),
			'd_enabled'     => __( 'Show the chat on this site', 'damba-conversational-agent' ),
			'd_mode'        => __( 'Style', 'damba-conversational-agent' ),
			'd_bubble'      => __( 'Floating bubble', 'damba-conversational-agent' ),
			'd_inline'      => __( 'Inside the page (shortcode or block only)', 'damba-conversational-agent' ),
			'd_icon'        => __( 'Bubble icon', 'damba-conversational-agent' ),
			'd_label'       => __( 'Bubble label (empty = default)', 'damba-conversational-agent' ),
			'd_scope'       => __( 'Pages', 'damba-conversational-agent' ),
			'd_all'         => __( 'All pages', 'damba-conversational-agent' ),
			'd_only'        => __( 'Only the pages ticked below', 'damba-conversational-agent' ),
			'd_except'      => __( 'All pages except those ticked below', 'damba-conversational-agent' ),
			'd_color'       => __( 'Bubble color (#rrggbb, empty = default)', 'damba-conversational-agent' ),
			'd_text_color'  => __( 'Bubble text color (#rrggbb, empty = default)', 'damba-conversational-agent' ),
			'd_help'        => __( 'To place the chat inside a page, use the shortcode [damba_agent] or the Damba AI chat block.', 'damba-conversational-agent' ),
			'd_unpublished' => __( 'The chat is only shown once the dossier is published.', 'damba-conversational-agent' ),
			'u_days'        => __( 'Days shown', 'damba-conversational-agent' ),
			'sec_page'      => __( 'Public page', 'damba-conversational-agent' ),
			'sec_links'     => __( 'Links', 'damba-conversational-agent' ),
			'sec_agent'     => __( 'Agent behavior', 'damba-conversational-agent' ),
			'sec_limits'    => __( 'Limits', 'damba-conversational-agent' ),
			'view_page'     => __( 'View the public page', 'damba-conversational-agent' ),
			'open_damba'    => __( 'Open Damba', 'damba-conversational-agent' ),
			'new_tab'       => __( '(opens in a new tab)', 'damba-conversational-agent' ),
			'empty_docs'    => __( 'No document yet. Add documents to this dossier in Damba.', 'damba-conversational-agent' ),
			'empty_actions' => __( 'No action yet. Create a flow in Damba to offer it here.', 'damba-conversational-agent' ),
			'empty_visitors' => __( 'No visitor yet. Conversations appear here once the chat is on your site.', 'damba-conversational-agent' ),
			'empty_unanswered' => __( 'No unanswered question. Questions the agent could not answer appear here.', 'damba-conversational-agent' ),
			'empty_usage'   => __( 'No usage over this period.', 'damba-conversational-agent' ),
		);
		return $t;
	}

	/** Verify nonce and capability for an AJAX call; ends the request on failure. */
	private static function ajax_guard() {
		if ( ! check_ajax_referer( 'damba_ca_ajax', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'damba-conversational-agent' ) ), 403 );
		}
	}

	/** Gateway to the closed list of Damba routes. */
	public static function ajax_api() {
		self::ajax_guard();
		$conn = Damba_CA_Token_Store::connection();
		if ( ! $conn ) {
			wp_send_json_error( array( 'message' => __( 'Not connected to Damba.', 'damba-conversational-agent' ) ), 400 );
		}
		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$params = isset( $_POST['params'] ) ? json_decode( wp_unslash( $_POST['params'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded then validated by Damba_CA_Routes.
		$params = is_array( $params ) ? $params : array();
		if ( 'dossier_save' === $key ) {
			$map = Damba_CA_Settings_Map::to_dto( is_array( $params['payload'] ?? null ) ? $params['payload'] : array() );
			if ( $map['errors'] ) {
				/* translators: %s: list of field names. */
				wp_send_json_error( array( 'message' => sprintf( __( 'These values are not valid: %s', 'damba-conversational-agent' ), implode( ', ', $map['errors'] ) ) ), 400 );
			}
		}
		$req = Damba_CA_Routes::resolve( $key, $conn['project_id'], $params );
		if ( ! $req ) {
			wp_send_json_error( array( 'message' => __( 'This request is not valid.', 'damba-conversational-agent' ) ), 400 );
		}
		$res = Damba_CA_Api_Client::request( $req['method'], $req['path'], $req['body'], $req['query'] );
		if ( is_wp_error( $res ) ) {
			$st = $res->get_error_data();
			wp_send_json_error( array( 'message' => $res->get_error_message() ), is_array( $st ) && isset( $st['status'] ) ? (int) $st['status'] : 502 );
		}
		if ( in_array( $key, array( 'dossier_save', 'publish', 'unpublish' ), true ) ) {
			Damba_CA_Settings_Sync::sync(); // Refresh the front-end cache (status, slug, colors).
		}
		wp_send_json_success( $res['data'] );
	}

	/** Display options kept in WordPress. */
	public static function ajax_display() {
		self::ajax_guard();
		$raw = isset( $_POST['display'] ) ? json_decode( wp_unslash( $_POST['display'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized by sanitize_display().
		$d   = Damba_CA_Settings_Map::sanitize_display( is_array( $raw ) ? $raw : array() );
		update_option( Damba_CA_Settings_Sync::OPTION_DISPLAY, $d, false );
		wp_send_json_success( $d );
	}
}
