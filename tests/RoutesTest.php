<?php
use PHPUnit\Framework\TestCase;

final class RoutesTest extends TestCase {

	private const P = '123e4567-e89b-12d3-a456-426614174000';
	private const I = '223e4567-e89b-12d3-a456-426614174000';

	public function test_every_route_stays_under_the_token_project() {
		foreach ( Damba_CA_Routes::keys() as $key ) {
			$r = Damba_CA_Routes::resolve( $key, self::P, array( 'id' => self::I, 'name' => 'a.pdf', 'attached' => true, 'flow' => 'f', 'enabled' => true, 'status' => 'new', 'payload' => array( 'title' => 'T' ) ) );
			$this->assertNotNull( $r, $key );
			$this->assertStringStartsWith( '/dossiers/mine/' . self::P, $r['path'], $key );
			$this->assertContains( $r['method'], array( 'GET', 'POST' ) );
			$this->assertStringNotContainsString( '..', $r['path'] );
			$this->assertStringNotContainsString( '{', $r['path'] );
		}
	}

	public function test_unknown_route_or_bad_project_is_refused() {
		$this->assertNull( Damba_CA_Routes::resolve( 'memory_dump', self::P ) );
		$this->assertNull( Damba_CA_Routes::resolve( '', self::P ) );
		$this->assertNull( Damba_CA_Routes::resolve( 'dossier_get', '../../admin' ) );
		$this->assertNull( Damba_CA_Routes::resolve( 'dossier_get', '' ) );
	}

	public function test_no_route_leaves_the_dossier_family() {
		foreach ( Damba_CA_Routes::keys() as $key ) {
			$r = Damba_CA_Routes::resolve( $key, self::P, array( 'id' => self::I, 'name' => 'n', 'attached' => 1, 'flow' => 'f', 'enabled' => 1, 'status' => 'new', 'payload' => array( 'title' => 'T' ) ) );
			$this->assertDoesNotMatchRegularExpression( '#/(vault|memory|auth|admin|orgs)#', $r['path'] );
		}
	}

	public function test_id_must_be_a_uuid() {
		foreach ( array( 'visitor_thread', 'unanswered_status' ) as $k ) {
			foreach ( array( null, '', '../x', '1', self::I . '/../..' ) as $bad ) {
				$this->assertNull( Damba_CA_Routes::resolve( $k, self::P, array( 'id' => $bad, 'status' => 'new' ) ), $k );
			}
		}
		$r = Damba_CA_Routes::resolve( 'visitor_thread', self::P, array( 'id' => self::I ) );
		$this->assertSame( '/dossiers/mine/' . self::P . '/visitors/' . self::I . '/messages', $r['path'] );
	}

	public function test_save_validates_payload() {
		$this->assertNull( Damba_CA_Routes::resolve( 'dossier_save', self::P, array( 'payload' => array( 'slug' => 'NO' ) ) ) );
		$this->assertNull( Damba_CA_Routes::resolve( 'dossier_save', self::P, array() ) );
		$r = Damba_CA_Routes::resolve( 'dossier_save', self::P, array( 'payload' => array( 'title' => 'T', 'embedDomains' => array( 'evil.com' ) ) ) );
		$this->assertSame( array( 'title' => 'T' ), $r['body'] ); // embedDomains is not user-writable from the screens.
	}

	public function test_tools_test_route_is_gone() {
		$this->assertNull( Damba_CA_Routes::resolve( 'tools_test', self::P, array( 'flow' => 'f' ) ) );
	}

	public function test_accented_text_is_cut_by_characters() {
		$this->assertNotNull( Damba_CA_Routes::resolve( 'docs_retire', self::P, array( 'name' => str_repeat( 'é', 300 ) ) ) );
		$this->assertNull( Damba_CA_Routes::resolve( 'docs_retire', self::P, array( 'name' => str_repeat( 'é', 301 ) ) ) );
		$b = Damba_CA_Routes::resolve( 'tools_set', self::P, array( 'flow' => 'f', 'enabled' => true, 'description' => str_repeat( 'é', 600 ), 'params' => array( array( 'name' => str_repeat( 'é', 50 ), 'description' => str_repeat( 'é', 400 ) ) ) ) )['body'];
		$this->assertSame( str_repeat( 'é', 500 ), $b['description'] );
		$this->assertSame( str_repeat( 'é', 40 ), $b['params'][0]['name'] );
		$this->assertSame( str_repeat( 'é', 300 ), $b['params'][0]['description'] );
	}

	public function test_empty_number_is_never_sent_as_zero() {
		$r = Damba_CA_Routes::resolve( 'dossier_save', self::P, array( 'payload' => array( 'title' => 'T', 'dailyBudget' => null, 'maxMessagesPerDay' => '' ) ) );
		$this->assertSame( array( 'title' => 'T' ), $r['body'] );
	}

	public function test_lists_are_clamped() {
		$r = Damba_CA_Routes::resolve( 'visitors_list', self::P, array( 'limit' => 100000, 'offset' => -5 ) );
		$this->assertSame( 100, $r['query']['limit'] );
		$this->assertSame( 0, $r['query']['offset'] );
		$this->assertSame( 365, Damba_CA_Routes::resolve( 'usage', self::P, array( 'days' => 99999 ) )['query']['days'] );
		$this->assertSame( 1, Damba_CA_Routes::resolve( 'usage', self::P, array( 'days' => 0 ) )['query']['days'] );
		$this->assertArrayNotHasKey( 'status', Damba_CA_Routes::resolve( 'unanswered_list', self::P, array( 'status' => 'drop table' ) )['query'] );
	}

	public function test_docs_and_tools_bodies() {
		$this->assertNull( Damba_CA_Routes::resolve( 'docs_attach', self::P, array( 'name' => 'a' ) ) );
		$this->assertNull( Damba_CA_Routes::resolve( 'docs_retire', self::P, array( 'name' => str_repeat( 'a', 301 ) ) ) );
		$this->assertSame( array( 'name' => 'a', 'attached' => false ), Damba_CA_Routes::resolve( 'docs_attach', self::P, array( 'name' => 'a', 'attached' => 'false' ) )['body'] );
		$this->assertNull( Damba_CA_Routes::resolve( 'tools_set', self::P, array( 'flow' => 'f', 'enabled' => true, 'kind' => 'admin' ) ) );
		$b = Damba_CA_Routes::resolve( 'tools_set', self::P, array( 'flow' => 'f', 'enabled' => '1', 'kind' => 'unanswered', 'params' => array( array( 'name' => 'x', 'description' => 'd' ), 'junk', array( 'name' => '' ) ) ) )['body'];
		$this->assertSame( array( array( 'name' => 'x', 'description' => 'd' ) ), $b['params'] );
		$this->assertNull( Damba_CA_Routes::resolve( 'unanswered_status', self::P, array( 'id' => self::I, 'status' => 'deleted' ) ) );
	}
}
