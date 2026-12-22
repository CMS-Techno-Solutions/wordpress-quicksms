<?php
use PHPUnit\Framework\TestCase;

/**
 * The same fixed values as the QuickSMS gateway's own test and the Laravel package's tests, so the three cannot drift apart.
 */
class SignatureTest extends TestCase {

	const SECRET = 'ss_test_vector_secret';
	const TIME   = 1765000000;
	const BODY   = '{"to":"+94771234567","body":"Hello","sender_id":"CMSTECH","client_reference":"vector-1"}';

	public function test_a_post_signature_is_the_value_quicksms_expects() {
		$this->assertSame(
			't=1765000000,v1=915a89a07d58b7223dc2a8822d06e254821b8db8e9d74585ca9e8e4879fbc3e2',
			Quicksms_Signature::for_request( self::SECRET, self::TIME, 'post', '/api/v1/messages', self::BODY )
		);
	}

	public function test_a_get_signature_is_the_value_quicksms_expects() {
		$this->assertSame(
			't=1765000000,v1=84f083f3f54b77b986fbd2e2f6671a01197d214e020f3301999a193581ce577d',
			Quicksms_Signature::for_request( self::SECRET, self::TIME, 'GET', '/api/v1/balance', '' )
		);
	}
}
