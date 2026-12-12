<?php
use PHPUnit\Framework\TestCase;

final class TokenStoreTest extends TestCase {

	public function test_round_trip_generated() {
		mt_srand( 7 );
		for ( $i = 0; $i < 100; $i++ ) {
			$plain  = 'dmb_wp_' . bin2hex( random_bytes( mt_rand( 1, 60 ) ) );
			$secret = bin2hex( random_bytes( mt_rand( 1, 64 ) ) );
			$blob   = Damba_CA_Token_Store::encrypt( $plain, $secret );
			$this->assertStringNotContainsString( $plain, $blob );
			$this->assertSame( $plain, Damba_CA_Token_Store::decrypt( $blob, $secret ) );
		}
	}

	public function test_wrong_key_or_damaged_blob_gives_null() {
		$blob = Damba_CA_Token_Store::encrypt( 'dmb_wp_secret', 'key-a' );
		$this->assertNull( Damba_CA_Token_Store::decrypt( $blob, 'key-b' ) );
		$raw = base64_decode( $blob );
		$raw[ strlen( $raw ) - 1 ] = $raw[ strlen( $raw ) - 1 ] ^ "\x01";
		$this->assertNull( Damba_CA_Token_Store::decrypt( base64_encode( $raw ), 'key-a' ) );
		foreach ( array( '', 'not base64 !!', base64_encode( 'short' ), null ) as $bad ) {
			$this->assertNull( Damba_CA_Token_Store::decrypt( $bad, 'key-a' ) );
		}
	}

	public function test_two_encryptions_differ() {
		$this->assertNotSame( Damba_CA_Token_Store::encrypt( 'x', 'k' ), Damba_CA_Token_Store::encrypt( 'x', 'k' ) );
	}
}
