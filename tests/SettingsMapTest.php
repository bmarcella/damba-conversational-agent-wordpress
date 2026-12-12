<?php
use PHPUnit\Framework\TestCase;

final class SettingsMapTest extends TestCase {

	public function test_valid_payload_maps_and_unknown_keys_are_dropped() {
		$r = Damba_CA_Settings_Map::to_dto( array(
			'title' => '  Mon agent ', 'slug' => 'mon-agent', 'lang' => 'fr', 'requireOtp' => 'true', 'dailyBudget' => '500',
			'recordsPolicy' => 'aggregates', 'unknown' => 'x', 'token' => 'dmb_wp_leak',
		) );
		$this->assertSame( array(), $r['errors'] );
		$this->assertEquals( array( 'title' => 'Mon agent', 'slug' => 'mon-agent', 'lang' => 'fr', 'requireOtp' => true, 'dailyBudget' => 500, 'recordsPolicy' => 'aggregates' ), $r['dto'] );
	}

	public function test_empty_number_or_slug_is_omitted_but_zero_is_kept() {
		$r = Damba_CA_Settings_Map::to_dto( array( 'dailyBudget' => null, 'maxMessagesPerDay' => '', 'maxMessagesPerVisitor' => '  ', 'slug' => '', 'maxReplyTokens' => 0, 'longReplyParts' => '0' ) );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( array( 'maxReplyTokens' => 0, 'longReplyParts' => 0 ), $r['dto'] );
	}

	public function test_privacy_url_is_lowercase_https_only() {
		$this->assertSame( array( 'privacyUrl' ), Damba_CA_Settings_Map::to_dto( array( 'privacyUrl' => 'HTTPS://a.com/p' ) )['errors'] );
		$this->assertSame( array(), Damba_CA_Settings_Map::to_dto( array( 'privacyUrl' => 'https://a.com/p' ) )['errors'] );
	}

	public function test_partial_upsert_only_returns_present_keys() {
		$this->assertSame( array( 'valetPlugs' => false ), Damba_CA_Settings_Map::to_dto( array( 'valetPlugs' => false ) )['dto'] );
		$this->assertSame( array(), Damba_CA_Settings_Map::to_dto( array() )['dto'] );
	}

	public function invalid() {
		return array(
			array( 'slug', 'AB' ), array( 'slug', 'has space' ), array( 'slug', str_repeat( 'a', 41 ) ),
			array( 'lang', 'de' ), array( 'recordsPolicy', 'all' ), array( 'requireOtp', 'maybe' ),
			array( 'dailyBudget', -1 ), array( 'dailyBudget', '12abc' ), array( 'dailyBudget', 5000001 ), array( 'dailyBudget', 1.5 ),
			array( 'title', str_repeat( 'a', 121 ) ), array( 'title', array( 'x' ) ),
			array( 'privacyUrl', 'http://insecure.example' ), array( 'privacyUrl', 'javascript:alert(1)' ),
			array( 'returnUrl', 'ftp://x.y' ), array( 'bubbleColor', 'red' ), array( 'bubbleColor', '#12' ),
			array( 'unansweredForm', '../x' ),
		);
	}

	/** @dataProvider invalid */
	public function test_invalid_values_are_reported_not_coerced( $key, $value ) {
		$r = Damba_CA_Settings_Map::to_dto( array( $key => $value ) );
		$this->assertSame( array( $key ), $r['errors'] );
		$this->assertArrayNotHasKey( $key, $r['dto'] );
	}

	public function test_boundaries() {
		$ok = array( 'title' => str_repeat( 'é', 120 ), 'dailyBudget' => 5000000, 'bubbleColor' => '#0a7', 'privacyUrl' => '', 'returnUrl' => 'http://a.b', 'slug' => 'abc' );
		$this->assertSame( array(), Damba_CA_Settings_Map::to_dto( $ok )['errors'] );
	}

	public function test_questions_lines_deduplicated_and_capped() {
		$lines = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$lines[] = "Question $i";
		}
		$text = implode( "\r\n", array_merge( array( 'Même', 'même', '', '   ', str_repeat( 'x', 141 ) ), $lines ) );
		$dto  = Damba_CA_Settings_Map::to_dto( array( 'suggestedQuestions' => $text ) )['dto']['suggestedQuestions'];
		$this->assertCount( 6, $dto );
		$this->assertSame( 'Même', $dto[0] );
		$this->assertSame( 'Question 0', $dto[1] );
		$this->assertSame( $dto, Damba_CA_Settings_Map::to_dto( array( 'suggestedQuestions' => $dto ) )['dto']['suggestedQuestions'] ); // Array in, same array out.
	}

	public function test_control_characters_stripped() {
		$this->assertSame( 'ab', Damba_CA_Settings_Map::to_dto( array( 'title' => "a\x00b" ) )['dto']['title'] );
		$this->assertSame( "a\nb", Damba_CA_Settings_Map::to_dto( array( 'description' => "a\r\nb\x07" ) )['dto']['description'] );
	}

	public function test_generated_ints_never_leave_bounds() {
		mt_srand( 99 );
		for ( $i = 0; $i < 200; $i++ ) {
			$n = mt_rand( -10, 5000010 );
			$r = Damba_CA_Settings_Map::to_dto( array( 'dailyBudget' => $n ) );
			if ( $n >= 0 && $n <= 5000000 ) {
				$this->assertSame( $n, $r['dto']['dailyBudget'] );
			} else {
				$this->assertSame( array( 'dailyBudget' ), $r['errors'] );
			}
		}
	}

	public function test_embed_domains_merge() {
		$this->assertSame( array(), Damba_CA_Settings_Map::merge_embed_domains( array(), 'a.com' )['domains'] ); // Empty = everyone: stay open.
		$m = Damba_CA_Settings_Map::merge_embed_domains( array( 'b.com' ), 'A.com' );
		$this->assertSame( array( 'b.com', 'a.com' ), $m['domains'] );
		$this->assertTrue( $m['changed'] );
		$this->assertFalse( Damba_CA_Settings_Map::merge_embed_domains( array( 'a.com' ), 'a.com' )['changed'] );
		$this->assertFalse( Damba_CA_Settings_Map::merge_embed_domains( array( '*.a.com' ), 'shop.a.com' )['changed'] );
		$this->assertTrue( Damba_CA_Settings_Map::merge_embed_domains( array( '*.a.com' ), 'evila.com' )['changed'] );
		$this->assertTrue( Damba_CA_Settings_Map::merge_embed_domains( array( '*.a.com' ), 'a.com' )['changed'] );
		$full = Damba_CA_Settings_Map::merge_embed_domains( array_map( function ( $i ) {
			return "d$i.com";
		}, range( 1, 30 ) ), 'new.com' );
		$this->assertFalse( $full['changed'] );
		$this->assertTrue( $full['full'] );
		$this->assertCount( 30, $full['domains'] );
	}

	public function test_display_sanitizing_and_visibility() {
		$d = Damba_CA_Settings_Map::sanitize_display( array( 'mode' => 'evil', 'icon' => '<x>', 'scope' => 'only', 'page_ids' => '3, 5; x, 0, 3', 'label' => "Hi\n" ) );
		$this->assertSame( 'bubble', $d['mode'] );
		$this->assertSame( 'valet', $d['icon'] );
		$this->assertSame( array( 3, 5 ), $d['page_ids'] );
		$this->assertSame( 'Hi', $d['label'] );
		$this->assertTrue( Damba_CA_Settings_Map::should_show( $d, 3 ) );
		$this->assertFalse( Damba_CA_Settings_Map::should_show( $d, 4 ) );
		$d['scope'] = 'except';
		$this->assertFalse( Damba_CA_Settings_Map::should_show( $d, 3 ) );
		$this->assertTrue( Damba_CA_Settings_Map::should_show( $d, 4 ) );
		$d['enabled'] = false;
		$this->assertFalse( Damba_CA_Settings_Map::should_show( $d, 4 ) );
	}

	public function test_embed_attributes_validate_everything() {
		$display = Damba_CA_Settings_Map::default_display();
		$a       = Damba_CA_Settings_Map::embed_attributes( array( 'slug' => 'mon-agent', 'handle' => 'acme42', 'bubbleColor' => '#007a55', 'lang' => 'fr' ), $display );
		$this->assertSame( 'mon-agent', $a['data-dossier'] );
		$this->assertSame( 'acme42', $a['data-account'] );
		$this->assertSame( 'bubble', $a['data-mode'] );
		$this->assertSame( '#007a55', $a['data-button-color'] );
		$this->assertSame( 'fr', $a['data-lang'] );
		$this->assertSame( array(), Damba_CA_Settings_Map::embed_attributes( array( 'slug' => '"><script>' ), $display ) );
		$bad = Damba_CA_Settings_Map::embed_attributes( array( 'slug' => 'abc', 'handle' => 'x"y', 'bubbleColor' => 'red;x', 'lang' => 'xx' ), $display );
		$this->assertSame( array( 'data-dossier', 'data-mode', 'data-icon' ), array_keys( $bad ) );
		$inline = Damba_CA_Settings_Map::embed_attributes( array( 'slug' => 'abc' ), $display, array( 'mode' => 'inline', 'height' => '500', 'max-height' => '9x' ) );
		$this->assertSame( '500', $inline['data-height'] );
		$this->assertArrayNotHasKey( 'data-max-height', $inline );
		$this->assertArrayNotHasKey( 'data-icon', $inline );
	}
}
