<?php
/**
 * MailerLite HTTP client.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calls the modern MailerLite API. Tokens and customer details are omitted from errors.
 */
class Api_Client {

	const BASE = 'https://connect.mailerlite.com/api/';

	const SUPPRESSED_STATUSES = array( 'unsubscribed', 'bounced', 'junk' );

	/**
	 * API token.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * HTTP transport. Receives the URL and request args and returns a WP HTTP response.
	 *
	 * @var callable
	 */
	private $transport;

	/**
	 * Create a client for one token.
	 *
	 * @param string        $token     Bearer token.
	 * @param callable|null $transport Optional transport for tests.
	 */
	public function __construct( $token, $transport = null ) {
		$this->token     = (string) $token;
		$this->transport = is_callable( $transport ) ? $transport : array( $this, 'wordpress_transport' );
	}

	/**
	 * Whether a subscriber status must not be written to.
	 *
	 * @param string $status MailerLite status.
	 * @return bool
	 */
	public static function is_suppressed( $status ) {
		return in_array( (string) $status, self::SUPPRESSED_STATUSES, true );
	}

	/**
	 * Whether a token can be sent in an Authorization header.
	 *
	 * Empty values, whitespace, and control characters are rejected so a pasted
	 * token cannot break the header.
	 *
	 * @param string $token API token.
	 * @return bool
	 */
	public static function is_usable_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return false;
		}
		return ! preg_match( '/[\s\x00-\x1F\x7F]/', $token );
	}

	/**
	 * Keep a MailerLite group id as a decimal string.
	 *
	 * @param mixed $id Raw id.
	 * @return string Empty when the id is not a decimal string.
	 */
	public static function normalize_group_id( $id ) {
		if ( is_float( $id ) ) {
			return '';
		}
		if ( is_int( $id ) ) {
			$id = (string) $id;
		}
		$id = trim( (string) $id );
		if ( ! preg_match( '/^[0-9]{1,30}$/', $id ) ) {
			return '';
		}
		return $id;
	}

	/**
	 * Build a create/upsert body. Status and resubscribe are never included.
	 *
	 * @param string $email  Customer email.
	 * @param array  $fields Optional name and last_name.
	 * @param array  $groups Group ids.
	 * @return array
	 */
	public static function subscriber_payload( $email, array $fields, array $groups ) {
		$payload = array(
			'email'  => $email,
			'groups' => array_values( $groups ),
		);

		$clean = array();
		foreach ( array( 'name', 'last_name' ) as $key ) {
			if ( ! isset( $fields[ $key ] ) ) {
				continue;
			}
			$value = sanitize_text_field( (string) $fields[ $key ] );
			if ( '' !== $value ) {
				$clean[ $key ] = $value;
			}
		}
		if ( $clean ) {
			$payload['fields'] = $clean;
		}

		return $payload;
	}

	/**
	 * Confirm the token by reading the first page of groups.
	 *
	 * @return true|\WP_Error
	 */
	public function verify() {
		$result = $this->request( 'GET', 'groups?limit=1&page=1' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	/**
	 * Load every group page.
	 *
	 * @return array|\WP_Error List of id/name pairs.
	 */
	public function list_groups() {
		$groups = array();
		$page   = 1;

		do {
			$result = $this->request( 'GET', 'groups?limit=100&page=' . $page );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$rows = array();
			if ( isset( $result['data'] ) && is_array( $result['data'] ) ) {
				$rows = $result['data'];
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$id = self::normalize_group_id( isset( $row['id'] ) ? $row['id'] : '' );
				if ( '' === $id ) {
					continue;
				}
				$groups[] = array(
					'id'   => $id,
					'name' => self::plain_text( isset( $row['name'] ) ? $row['name'] : '', $id ),
				);
			}

			$last = isset( $result['meta']['last_page'] ) ? (int) $result['meta']['last_page'] : 1;
			++$page;
		} while ( $page <= $last && $page <= 20 );

		return $groups;
	}

	/**
	 * Fetch one subscriber.
	 *
	 * @param string $email Email address.
	 * @return array|null|\WP_Error Null when MailerLite returns 404.
	 */
	public function get_subscriber( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return new \WP_Error( 'mailerlite_email', __( 'MailerLite was not given a valid email address.', 'mediaron-fluentcart-mailerlite' ) );
		}

		return $this->request( 'GET', 'subscribers/' . rawurlencode( $email ), null, true );
	}

	/**
	 * Create or update a subscriber without changing status or other groups.
	 *
	 * @param string $email  Email address.
	 * @param array  $fields Optional name fields.
	 * @param array  $groups Group ids.
	 * @return array|\WP_Error Subscriber payload including id.
	 */
	public function upsert_subscriber( $email, array $fields, array $groups ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return new \WP_Error( 'mailerlite_email', __( 'MailerLite was not given a valid email address.', 'mediaron-fluentcart-mailerlite' ) );
		}

		$ids = array();
		foreach ( $groups as $group ) {
			$id = self::normalize_group_id( $group );
			if ( '' === $id ) {
				return new \WP_Error( 'mailerlite_group', __( 'A MailerLite group id is invalid.', 'mediaron-fluentcart-mailerlite' ) );
			}
			$ids[] = $id;
		}
		if ( ! $ids ) {
			return new \WP_Error( 'mailerlite_group', __( 'A MailerLite group is required.', 'mediaron-fluentcart-mailerlite' ) );
		}

		$result = $this->request( 'POST', 'subscribers', self::subscriber_payload( $email, $fields, $ids ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$id = '';
		if ( isset( $result['data']['id'] ) ) {
			$id = self::normalize_group_id( $result['data']['id'] );
		}
		if ( '' === $id ) {
			return new \WP_Error(
				'mailerlite_ambiguous',
				__( 'MailerLite returned an incomplete response.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => false,
				)
			);
		}

		$result['data']['id'] = $id;
		return $result;
	}

	/**
	 * Perform one API request and return decoded JSON, null for a tolerated 404, or WP_Error.
	 *
	 * @param string     $method          HTTP method.
	 * @param string     $path            Path under the API origin.
	 * @param array|null $body            JSON body.
	 * @param bool       $allow_not_found Return null on HTTP 404.
	 * @return array|null|\WP_Error
	 */
	private function request( $method, $path, $body = null, $allow_not_found = false ) {
		if ( ! self::is_usable_token( $this->token ) ) {
			return new \WP_Error(
				'mailerlite_auth',
				__( 'MailerLite rejected the API token.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => false,
				)
			);
		}

		$url = self::BASE . ltrim( (string) $path, '/' );
		if ( 0 !== strpos( $url, self::BASE ) ) {
			return new \WP_Error( 'mailerlite_url', __( 'MailerLite request was blocked.', 'mediaron-fluentcart-mailerlite' ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = call_user_func( $this->transport, $url, $args );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'mailerlite_http',
				__( 'MailerLite could not be reached.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => true,
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code && $allow_not_found ) {
			return null;
		}

		$retry_after = self::retry_after_seconds( wp_remote_retrieve_header( $response, 'retry-after' ) );

		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return new \WP_Error(
				'mailerlite_auth',
				__( 'MailerLite rejected the API token.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => false,
				)
			);
		}
		if ( 422 === $code ) {
			return new \WP_Error(
				'mailerlite_validation',
				__( 'MailerLite rejected the subscriber details.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => false,
				)
			);
		}
		if ( 429 === $code ) {
			return new \WP_Error(
				'mailerlite_throttle',
				__( 'MailerLite rate limit was reached.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable'   => true,
					'retry_after' => $retry_after,
				)
			);
		}
		if ( $code >= 500 || $code < 200 ) {
			return new \WP_Error(
				'mailerlite_http',
				__( 'MailerLite returned a server error.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable'   => true,
					'retry_after' => $retry_after,
				)
			);
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'mailerlite_ambiguous',
				__( 'MailerLite returned an incomplete response.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => false,
				)
			);
		}

		return $decoded;
	}

	/**
	 * Convert a Retry-After header into seconds, capped at 24 hours.
	 *
	 * @param mixed $header Header value.
	 * @return int
	 */
	public static function retry_after_seconds( $header ) {
		$header = trim( (string) $header );
		if ( '' === $header ) {
			return 0;
		}
		if ( preg_match( '/^[0-9]+$/', $header ) ) {
			$seconds = (int) $header;
		} else {
			$stamp = strtotime( $header );
			if ( ! $stamp ) {
				return 0;
			}
			$seconds = $stamp - time();
		}
		if ( $seconds < 0 ) {
			return 0;
		}
		return min( $seconds, DAY_IN_SECONDS );
	}

	/**
	 * Plain text for a label that may be shown in the admin.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Used when the value is empty after sanitizing.
	 * @return string
	 */
	private static function plain_text( $value, $fallback ) {
		$text = sanitize_text_field( (string) $value );
		return '' === $text ? (string) $fallback : $text;
	}

	/**
	 * Default WordPress HTTP transport.
	 *
	 * @param string $url  Request URL.
	 * @param array  $args Request args.
	 * @return array|\WP_Error
	 */
	private function wordpress_transport( $url, $args ) {
		return wp_remote_request( $url, $args );
	}
}
