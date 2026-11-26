<?php
/**
 * MailerLite client tests.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

use PHPUnit\Framework\TestCase;

/**
 * Covers request handling that must not leak credentials.
 */
class ApiClientTest extends TestCase {

	/**
	 * Group ids stay decimal strings, including ids past the JavaScript safe integer limit.
	 */
	public function test_group_ids_remain_strings() {
		$this->assertSame( '31985378335392975', Api_Client::normalize_group_id( '31985378335392975' ) );
		$this->assertSame( '', Api_Client::normalize_group_id( 1.5 ) );
		$this->assertSame( '', Api_Client::normalize_group_id( '12abc' ) );
	}

	/**
	 * The upsert body never includes a status or resubscribe flag.
	 */
	public function test_payload_omits_status_and_empty_fields() {
		$payload = Api_Client::subscriber_payload(
			'customer@example.com',
			array(
				'name'      => 'Jane',
				'last_name' => '',
			),
			array( '31985378335392975' )
		);

		$this->assertSame(
			array(
				'email'  => 'customer@example.com',
				'groups' => array( '31985378335392975' ),
				'fields' => array(
					'name' => 'Jane',
				),
			),
			$payload
		);
		$this->assertArrayNotHasKey( 'status', $payload );
		$this->assertArrayNotHasKey( 'resubscribe', $payload );
	}

	/**
	 * Suppressed subscribers are identified before a write.
	 */
	public function test_suppressed_statuses() {
		$this->assertTrue( Api_Client::is_suppressed( 'unsubscribed' ) );
		$this->assertTrue( Api_Client::is_suppressed( 'bounced' ) );
		$this->assertTrue( Api_Client::is_suppressed( 'junk' ) );
		$this->assertFalse( Api_Client::is_suppressed( 'unconfirmed' ) );
		$this->assertFalse( Api_Client::is_suppressed( 'active' ) );
	}

	/**
	 * A missing subscriber is distinct from an authentication failure.
	 */
	public function test_missing_subscriber_is_null_and_auth_failure_hides_the_token() {
		$client = $this->client(
			function ( $url, $args ) {
				if ( false !== strpos( $url, 'missing%40example.com' ) ) {
					return $this->response( 404, '{}' );
				}
				return new \WP_Error( 'http_request_failed', 'Bearer secret-token failed for ' . $url );
			}
		);

		$this->assertNull( $client->get_subscriber( 'missing@example.com' ) );

		$error = $client->get_subscriber( 'customer@example.com' );
		$this->assertInstanceOf( 'WP_Error', $error );
		$this->assertStringNotContainsString( 'secret-token', $error->get_error_message() );
		$this->assertTrue( $error->get_error_data()['retryable'] );
	}

	/**
	 * HTTP 401 is permanent, HTTP 429 keeps Retry-After, and a 2xx without an id is not success.
	 */
	public function test_status_codes() {
		$unauthorized = $this->client(
			function () {
				return $this->response( 401, '{"message":"no"}' );
			}
		)->verify();
		$this->assertSame( 'mailerlite_auth', $unauthorized->get_error_code() );
		$this->assertFalse( $unauthorized->get_error_data()['retryable'] );

		$throttled = $this->client(
			function () {
				return $this->response( 429, '{}', array( 'retry-after' => '90' ) );
			}
		)->verify();
		$this->assertSame( 'mailerlite_throttle', $throttled->get_error_code() );
		$this->assertSame( 90, $throttled->get_error_data()['retry_after'] );

		$ambiguous = $this->client(
			function () {
				return $this->response( 200, '{"data":{"email":"customer@example.com"}}' );
			}
		)->upsert_subscriber( 'customer@example.com', array(), array( '10' ) );
		$this->assertSame( 'mailerlite_ambiguous', $ambiguous->get_error_code() );
		$this->assertFalse( $ambiguous->get_error_data()['retryable'] );
	}

	/**
	 * Successful upsert reads the subscriber id and does not follow redirects.
	 */
	public function test_upsert_success_disables_redirects() {
		$seen   = array();
		$client = $this->client(
			function ( $url, $args ) use ( &$seen ) {
				$seen = $args;
				return $this->response( 200, '{"data":{"id":"42","status":"unconfirmed"}}' );
			}
		);

		$result = $client->upsert_subscriber( 'customer@example.com', array( 'name' => 'Jane' ), array( '42' ) );
		$this->assertSame( '42', $result['data']['id'] );
		$this->assertSame( 0, $seen['redirection'] );
		$this->assertSame( 15, $seen['timeout'] );
		$this->assertStringStartsWith( 'Bearer ', $seen['headers']['Authorization'] );
		$this->assertStringStartsWith( 'https://connect.mailerlite.com/api/', 'https://connect.mailerlite.com/api/subscribers' );
	}

	/**
	 * Group pages are followed by page number on the fixed origin.
	 */
	public function test_group_pagination() {
		$pages  = array();
		$client = $this->client(
			function ( $url ) use ( &$pages ) {
				$pages[] = $url;
				if ( false !== strpos( $url, 'page=1' ) ) {
					return $this->response(
						200,
						'{"data":[{"id":"11","name":"One"}],"meta":{"last_page":2}}'
					);
				}
				return $this->response(
					200,
					'{"data":[{"id":"31985378335392975","name":"Two"}],"meta":{"last_page":2}}'
				);
			}
		);

		$groups = $client->list_groups();
		$this->assertCount( 2, $groups );
		$this->assertSame( '31985378335392975', $groups[1]['id'] );
		$this->assertStringContainsString( 'page=2', $pages[1] );
	}

	/**
	 * Retry delays follow the plan and honor a longer Retry-After.
	 */
	public function test_retry_delay() {
		$this->assertSame( 60, Job_Manager::delay_for_attempt( 1, 0 ) );
		$this->assertSame( 300, Job_Manager::delay_for_attempt( 2, 10 ) );
		$this->assertSame( 1800, Job_Manager::delay_for_attempt( 3, 0 ) );
		$this->assertSame( 7200, Job_Manager::delay_for_attempt( 4, 0 ) );
		$this->assertSame( 0, Job_Manager::delay_for_attempt( 5, 100 ) );
		$this->assertSame( 9000, Job_Manager::delay_for_attempt( 4, 9000 ) );
		$this->assertSame( DAY_IN_SECONDS, Job_Manager::delay_for_attempt( 1, DAY_IN_SECONDS + 50 ) );
	}

	/**
	 * Consent is stored only for an exact checked value and a real email.
	 */
	public function test_consent_parse() {
		$this->assertNull(
			Consent::parse_request(
				array(
					'billing_email' => 'customer@example.com',
				)
			)
		);
		$this->assertNull(
			Consent::parse_request(
				array(
					'mediaron_mailerlite_consent' => 'no',
					'billing_email'               => 'customer@example.com',
				)
			)
		);

		$record = Consent::parse_request(
			array(
				'mediaron_mailerlite_consent'        => 'yes',
				'mediaron_mailerlite_consent_label'  => 'News <b>please</b>',
				'mediaron_mailerlite_consent_source' => 'checkout-block',
				'billing_email'                      => 'Customer@Example.com',
			)
		);

		$this->assertTrue( $record['consent'] );
		$this->assertSame( 'customer@example.com', $record['email'] );
		$this->assertSame( 'News please', $record['label'] );
		$this->assertSame( 'checkout-block', $record['source'] );
		$this->assertArrayNotHasKey( 'ip', $record );
	}

	/**
	 * Build a client with a fake transport.
	 *
	 * @param callable $transport Transport.
	 * @return Api_Client
	 */
	private function client( $transport ) {
		return new Api_Client( 'secret-token', $transport );
	}

	/**
	 * Build a WordPress-shaped HTTP response.
	 *
	 * @param int    $code    Status code.
	 * @param string $body    Body.
	 * @param array  $headers Headers.
	 * @return array
	 */
	private function response( $code, $body, array $headers = array() ) {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
			'headers'  => $headers,
		);
	}
}
