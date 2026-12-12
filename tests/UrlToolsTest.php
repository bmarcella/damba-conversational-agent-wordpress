<?php
use PHPUnit\Framework\TestCase;

final class UrlToolsTest extends TestCase {

	private const SITE = 'https://example.com/blog';

	public function return_urls() {
		return array(
			'same host and path'       => array( 'https://example.com/blog/wp-admin/admin.php?page=damba', true ),
			'path root of site'        => array( 'https://example.com/blog', true ),
			'host case ignored'        => array( 'https://EXAMPLE.com/blog/x', true ),
			'other host'               => array( 'https://evil.com/blog/x', false ),
			'subdomain'                => array( 'https://a.example.com/blog/x', false ),
			'suffix trick'             => array( 'https://example.com.evil.com/blog/x', false ),
			'credentials trick'        => array( 'https://example.com@evil.com/blog/x', false ),
			'userinfo on right host'   => array( 'https://user:pw@example.com/blog/x', false ),
			'http on public host'      => array( 'http://example.com/blog/x', false ),
			'other port'               => array( 'https://example.com:8443/blog/x', false ),
			'outside site path'        => array( 'https://example.com/other', false ),
			'path prefix trick'        => array( 'https://example.com/blogger', false ),
			'javascript scheme'        => array( 'javascript:alert(1)', false ),
			'data scheme'              => array( 'data:text/html;base64,AAAA', false ),
			'file scheme'              => array( 'file:///etc/passwd', false ),
			'ftp scheme'               => array( 'ftp://example.com/blog', false ),
			'protocol relative'        => array( '//example.com/blog/x', false ),
			'empty'                    => array( '', false ),
			'control char'             => array( "https://example.com/blog/\nx", false ),
			'space'                    => array( 'https://example.com/blog/a b', false ),
		);
	}

	/** @dataProvider return_urls */
	public function test_return_url( $url, $ok ) {
		$this->assertSame( $ok, Damba_CA_Url_Tools::is_valid_return_url( $url, self::SITE ) );
	}

	public function test_local_hosts_may_use_http() {
		foreach ( array( 'http://localhost:8080', 'http://127.0.0.1', 'http://[::1]:8080' ) as $site ) {
			$this->assertTrue( Damba_CA_Url_Tools::is_valid_return_url( $site . '/wp-admin/admin.php', $site ), $site );
		}
		$this->assertFalse( Damba_CA_Url_Tools::is_valid_return_url( 'http://localhost/x', 'http://127.0.0.1' ) );
		foreach ( array( 'http://shop.local', 'http://a.localhost', 'http://localhost.evil.com' ) as $site ) {
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_return_url( $site . '/x', $site ), $site );
		}
	}

	public function test_generated_hosts_never_cross() {
		mt_srand( 4242 );
		$abc = 'abcdefghijklmnopqrstuvwxyz0123456789-';
		for ( $i = 0; $i < 200; $i++ ) {
			$a = '';
			$b = '';
			for ( $j = mt_rand( 3, 12 ); $j > 0; $j-- ) {
				$a .= $abc[ mt_rand( 0, 35 ) ];
				$b .= $abc[ mt_rand( 0, 35 ) ];
			}
			$a = trim( $a, '-' ) . 'a';
			$b = trim( $b, '-' ) . 'b';
			$this->assertTrue( Damba_CA_Url_Tools::is_valid_return_url( "https://$a.com/x", "https://$a.com" ) );
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_return_url( "https://$b.com/x", "https://$a.com" ), "$a vs $b" );
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_return_url( "https://$a.com.$b.com/x", "https://$a.com" ) );
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_return_url( "https://$a.com@$b.com/x", "https://$a.com" ) );
		}
	}

	public function test_normalize_site_url() {
		$this->assertSame( 'https://example.com/blog', Damba_CA_Url_Tools::normalize_site_url( 'HTTPS://Example.com/blog/' ) );
		$this->assertSame( 'https://example.com:8443', Damba_CA_Url_Tools::normalize_site_url( 'https://example.com:8443/' ) );
		foreach ( array( '', 'example.com', 'javascript:alert(1)', 'https://u:p@example.com', "https://exa mple.com" ) as $bad ) {
			$this->assertSame( '', Damba_CA_Url_Tools::normalize_site_url( $bad ), $bad );
		}
		$this->assertSame( '', Damba_CA_Url_Tools::normalize_site_url( null ) );
	}

	public function test_pasted_token_site_must_match_home_url() {
		$this->assertTrue( Damba_CA_Url_Tools::same_site( 'https://Example.com/blog/', 'https://example.com/blog' ) );
		$this->assertFalse( Damba_CA_Url_Tools::same_site( 'https://other.com', 'https://example.com' ) );
		$this->assertFalse( Damba_CA_Url_Tools::same_site( null, 'https://example.com' ) );
		$this->assertFalse( Damba_CA_Url_Tools::same_site( 'https://example.com', '' ) );
	}

	public function test_consent_url() {
		$url = Damba_CA_Url_Tools::consent_url( 'https://app.damba.io/', 'https://example.com', 'abc123', 'https://example.com/wp-admin/admin.php?page=damba' );
		$this->assertStringStartsWith( 'https://app.damba.io/connect/wordpress?', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( 'https://example.com', $q['site'] );
		$this->assertSame( 'abc123', $q['state'] );
		$this->assertSame( 'https://example.com/wp-admin/admin.php?page=damba', $q['return'] );
		$this->assertArrayNotHasKey( 'scopes', $q );
	}

	public function test_consent_url_keeps_hostile_values_inside_their_parameter() {
		$ret = 'https://example.com/x?a=1&state=evil#frag';
		$url = Damba_CA_Url_Tools::consent_url( 'https://app.damba.io', 'https://example.com', 's', $ret );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( 's', $q['state'] );
		$this->assertSame( $ret, $q['return'] );
	}

	public function test_api_url_drops_empty_query_values() {
		$this->assertSame( 'https://api.damba.io/a/b?limit=5', Damba_CA_Url_Tools::api_url( 'https://api.damba.io/', '/a/b', array( 'limit' => 5, 'status' => '', 'x' => null ) ) );
		$this->assertSame( 'https://api.damba.io/a', Damba_CA_Url_Tools::api_url( 'https://api.damba.io', 'a' ) );
	}

	public function test_code_state_token_formats() {
		$this->assertTrue( Damba_CA_Url_Tools::is_valid_code( str_repeat( 'a', 16 ) ) );
		foreach ( array( str_repeat( 'a', 15 ), str_repeat( 'a', 201 ), 'abc def ghijklmnop', "aaaaaaaaaaaaaaaa\n", '', null, 12345678901234567 ) as $bad ) {
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_code( $bad ) );
		}
		$this->assertTrue( Damba_CA_Url_Tools::is_valid_state( str_repeat( 'Z9', 20 ) ) );
		foreach ( array( 'short', str_repeat( 'a', 129 ), str_repeat( 'a', 15 ) . '-', array(), null ) as $bad ) {
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_state( $bad ) );
		}
		$this->assertTrue( Damba_CA_Url_Tools::is_valid_token( 'dmb_wp_' . str_repeat( 'A1_-', 10 ) ) );
		foreach ( array( 'dmb_wp_short', 'dmb_mcp_' . str_repeat( 'a', 40 ), 'Bearer dmb_wp_' . str_repeat( 'a', 40 ), '' ) as $bad ) {
			$this->assertFalse( Damba_CA_Url_Tools::is_valid_token( $bad ) );
		}
	}

	public function test_uuid() {
		$this->assertTrue( Damba_CA_Url_Tools::is_uuid( '123e4567-e89b-12d3-a456-426614174000' ) );
		foreach ( array( '123e4567e89b12d3a456426614174000', '../etc', '123e4567-e89b-12d3-a456-42661417400Z', null, 5 ) as $bad ) {
			$this->assertFalse( Damba_CA_Url_Tools::is_uuid( $bad ) );
		}
	}

	/** The state comparison in class-connect.php must stay constant time. */
	public function test_connect_compares_state_with_hash_equals() {
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/class-connect.php' );
		$this->assertStringContainsString( 'hash_equals( $expected, $state )', $src );
		$this->assertDoesNotMatchRegularExpression( '/\$state\s*[!=]==?\s*\$expected|\$expected\s*[!=]==?\s*\$state/', $src );
	}
}
