<?php
/**
 * Stubs used by the MailerLite unit tests.
 *
 * @package MediaRon\FluentCartMailerLite
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stand-in.
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		public $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		public $message;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		public $data;

		/**
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Error data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/**
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing Value to test.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * @param mixed $data Value to encode.
	 * @return string
	 */
	function wp_json_encode( $data ) {
		return (string) json_encode( $data );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * @param array $response HTTP response.
	 * @return int
	 */
	function wp_remote_retrieve_response_code( $response ) {
		return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * @param array $response HTTP response.
	 * @return string
	 */
	function wp_remote_retrieve_body( $response ) {
		return isset( $response['body'] ) ? (string) $response['body'] : '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	/**
	 * @param array  $response HTTP response.
	 * @param string $header   Header name.
	 * @return string
	 */
	function wp_remote_retrieve_header( $response, $header ) {
		$header  = strtolower( $header );
		$headers = isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array();
		return isset( $headers[ $header ] ) ? (string) $headers[ $header ] : '';
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function __( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function sanitize_text_field( $text ) {
		return trim( wp_strip_all_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) {
		return trim( html_entity_decode( strip_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	/**
	 * @param string $email Email.
	 * @return string
	 */
	function sanitize_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * @param string $email Email.
	 * @return bool
	 */
	function is_email( $email ) {
		return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * @param string $value Value.
	 * @return string
	 */
	function wp_unslash( $value ) {
		return stripslashes( (string) $value );
	}
}

if ( ! function_exists( 'wp_hash' ) ) {
	/**
	 * Sign a string with the test key.
	 *
	 * @param string $data   Data to sign.
	 * @param string $scheme Unused auth scheme.
	 * @return string
	 */
	function wp_hash( $data, $scheme = 'auth' ) {
		unset( $scheme );
		return hash_hmac( 'sha256', (string) $data, 'mediaron-mailerlite-test-key' );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	/**
	 * Build a deterministic nonce for tests.
	 *
	 * @param string $action Nonce action.
	 * @return string
	 */
	function wp_create_nonce( $action = '-1' ) {
		return substr( wp_hash( 'nonce|' . (string) $action ), 0, 12 );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * Accept only the nonce this bootstrap would create.
	 *
	 * @param string $nonce  Nonce.
	 * @param string $action Nonce action.
	 * @return int|false
	 */
	function wp_verify_nonce( $nonce, $action = '-1' ) {
		$expected = wp_create_nonce( $action );
		$nonce    = (string) $nonce;
		if ( strlen( $nonce ) !== strlen( $expected ) ) {
			return false;
		}
		return hash_equals( $expected, $nonce ) ? 1 : false;
	}
}

require_once dirname( __DIR__ ) . '/includes/class-api-client.php';
require_once dirname( __DIR__ ) . '/includes/class-job-manager.php';
require_once dirname( __DIR__ ) . '/includes/class-consent.php';
