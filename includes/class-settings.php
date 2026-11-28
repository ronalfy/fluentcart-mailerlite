<?php
/**
 * Token storage and group cache.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the MailerLite token in FluentCart's option meta.
 */
class Settings {

	const OPTION_KEY = '_integration_api_mailerlite';

	const CACHE_TTL = 900;

	/**
	 * Active token. A defined constant wins over the saved value.
	 *
	 * @return string
	 */
	public static function token() {
		if ( self::uses_constant() ) {
			$token = trim( (string) MEDIARON_MAILERLITE_API_KEY );
		} else {
			$stored = self::stored();
			$token  = isset( $stored['apiKey'] ) ? trim( (string) $stored['apiKey'] ) : '';
		}
		if ( ! Api_Client::is_usable_token( $token ) ) {
			return '';
		}
		return $token;
	}

	/**
	 * Whether the token comes from wp-config.php.
	 *
	 * @return bool
	 */
	public static function uses_constant() {
		return defined( 'MEDIARON_MAILERLITE_API_KEY' ) && '' !== trim( (string) MEDIARON_MAILERLITE_API_KEY );
	}

	/**
	 * Whether a verified token is available.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		if ( '' === self::token() ) {
			return false;
		}
		if ( self::uses_constant() ) {
			return true;
		}
		$stored = self::stored();
		return ! empty( $stored['status'] );
	}

	/**
	 * Saved settings. The token is included for internal use only.
	 *
	 * @return array
	 */
	public static function stored() {
		if ( ! function_exists( 'fluent_cart_get_option' ) ) {
			return array(
				'apiKey' => '',
				'status' => false,
			);
		}
		$stored = fluent_cart_get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args(
			$stored,
			array(
				'apiKey' => '',
				'status' => false,
			)
		);
	}

	/**
	 * Mask a token for the settings screen.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function mask( $token ) {
		$token  = (string) $token;
		$length = strlen( $token );
		if ( $length < 8 ) {
			return str_repeat( '•', max( 4, $length ) );
		}
		return substr( $token, 0, 4 ) . str_repeat( '•', 8 ) . substr( $token, -4 );
	}

	/**
	 * Persist a verified token and drop the previous group cache.
	 *
	 * @param string $token Verified token.
	 * @return void
	 */
	public static function save_token( $token ) {
		$token = trim( (string) $token );
		if ( ! Api_Client::is_usable_token( $token ) ) {
			return;
		}
		$previous = self::token();
		self::forget_groups( $previous );
		fluent_cart_update_option(
			self::OPTION_KEY,
			array(
				'apiKey' => $token,
				'status' => true,
			)
		);
		self::forget_groups( $token );
	}

	/**
	 * Remove the stored token. A constant token is unaffected.
	 *
	 * @return void
	 */
	public static function disconnect() {
		$previous = self::stored();
		$previous = isset( $previous['apiKey'] ) ? (string) $previous['apiKey'] : '';
		self::forget_groups( $previous );
		fluent_cart_update_option(
			self::OPTION_KEY,
			array(
				'apiKey' => '',
				'status' => false,
			)
		);
	}

	/**
	 * Group options for a feed select, including saved ids missing from MailerLite.
	 *
	 * @param array $saved_ids Ids already stored on the feed.
	 * @return array Map of id => label.
	 */
	public static function group_options( array $saved_ids ) {
		$groups  = self::groups();
		$options = array();
		$known   = array();

		if ( is_array( $groups ) ) {
			foreach ( $groups as $group ) {
				$id = Api_Client::normalize_group_id( isset( $group['id'] ) ? $group['id'] : '' );
				if ( '' === $id ) {
					continue;
				}
				$name = isset( $group['name'] ) ? sanitize_text_field( (string) $group['name'] ) : '';
				if ( '' === $name ) {
					$name = $id;
				}
				$options[ $id ] = $name;
				$known[ $id ]   = true;
			}
		}

		foreach ( $saved_ids as $saved ) {
			$id = Api_Client::normalize_group_id( $saved );
			if ( '' === $id || isset( $known[ $id ] ) ) {
				continue;
			}
			$options[ $id ] = sprintf(
				/* translators: %s: MailerLite group id. */
				__( 'Deleted group (%s)', 'mediaron-fluentcart-mailerlite' ),
				$id
			);
		}

		return $options;
	}

	/**
	 * Cached groups, refreshed when the cache is empty.
	 *
	 * @return array|\WP_Error
	 */
	public static function groups() {
		$token = self::token();
		if ( '' === $token ) {
			return array();
		}

		$cached = get_transient( self::cache_key( $token ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$client = new Api_Client( $token );
		$result = $client->list_groups();
		if ( is_wp_error( $result ) ) {
			return self::backup_groups( $token );
		}
		self::store_groups( $token, $result );
		return $result;
	}

	/**
	 * Replace the cached group list for the active token.
	 *
	 * @return array|\WP_Error
	 */
	public static function refresh_groups() {
		$token = self::token();
		if ( '' === $token ) {
			return array();
		}
		$client = new Api_Client( $token );
		$result = $client->list_groups();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::store_groups( $token, $result );
		return $result;
	}

	/**
	 * Delete one token's group cache.
	 *
	 * @param string $token Token whose cache should be removed.
	 * @return void
	 */
	public static function forget_groups( $token ) {
		if ( '' === (string) $token ) {
			return;
		}
		delete_transient( self::cache_key( $token ) );
		delete_option( self::backup_key( $token ) );
	}

	/**
	 * Save a successful group list for 15 minutes and keep a fallback copy.
	 *
	 * @param string $token  API token.
	 * @param array  $groups Group rows.
	 * @return void
	 */
	private static function store_groups( $token, array $groups ) {
		set_transient( self::cache_key( $token ), $groups, self::CACHE_TTL );
		update_option( self::backup_key( $token ), $groups, false );
	}

	/**
	 * Last successful group list for a token.
	 *
	 * @param string $token API token.
	 * @return array
	 */
	private static function backup_groups( $token ) {
		$backup = get_option( self::backup_key( $token ), array() );
		return is_array( $backup ) ? $backup : array();
	}

	/**
	 * Transient name for a token. The token itself is not stored in the key.
	 *
	 * @param string $token API token.
	 * @return string
	 */
	private static function cache_key( $token ) {
		return 'mediaron_ml_groups_' . md5( (string) $token );
	}

	/**
	 * Option name for the fallback group list. The token is not stored in the name.
	 *
	 * @param string $token API token.
	 * @return string
	 */
	private static function backup_key( $token ) {
		return 'mediaron_ml_groups_last_' . md5( (string) $token );
	}
}
