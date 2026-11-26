<?php
/**
 * Schedules MailerLite feed work away from checkout.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action Scheduler queue, lock, and retry delays.
 */
class Job_Manager {

	const HOOK = 'mediaron_fluentcart_mailerlite_process_feed';

	const GROUP = 'mediaron-fluentcart-mailerlite';

	const LOCK_TTL = 1200;

	/**
	 * Listen for scheduled feed runs.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'handle' ), 10, 1 );
	}

	/**
	 * Queue the first attempt when one is not already waiting.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed id.
	 * @param string $scope    global or product.
	 * @return void
	 */
	public static function enqueue( $order_id, $feed_id, $scope ) {
		self::schedule( $order_id, $feed_id, $scope, 0, 0 );
	}

	/**
	 * Run one attempt, then schedule a retry when the failure is transient.
	 *
	 * @param array $args order_id, feed_id, scope, and attempt.
	 * @return void
	 */
	public static function handle( $args ) {
		if ( ! is_array( $args ) ) {
			return;
		}

		$order_id = isset( $args['order_id'] ) ? absint( $args['order_id'] ) : 0;
		$feed_id  = isset( $args['feed_id'] ) ? absint( $args['feed_id'] ) : 0;
		$scope    = ( isset( $args['scope'] ) && 'product' === $args['scope'] ) ? 'product' : 'global';
		$attempt  = isset( $args['attempt'] ) ? absint( $args['attempt'] ) : 0;
		if ( ! $order_id || ! $feed_id ) {
			return;
		}

		$lock = self::claim( $order_id, $feed_id, $scope );
		if ( '' === $lock ) {
			return;
		}

		try {
			$result = Feed_Processor::execute( $order_id, $feed_id, $scope );
		} catch ( \Throwable $exception ) {
			unset( $exception );
			$result = new \WP_Error(
				'mailerlite_exception',
				__( 'MailerLite could not finish this feed.', 'mediaron-fluentcart-mailerlite' ),
				array(
					'retryable' => true,
				)
			);
		}

		self::release( $lock );

		if ( ! is_wp_error( $result ) ) {
			return;
		}

		$data        = $result->get_error_data();
		$retryable   = is_array( $data ) && ! empty( $data['retryable'] );
		$retry_after = is_array( $data ) && isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0;
		$next        = $attempt + 1;
		$delay       = self::delay_for_attempt( $next, $retry_after );

		if ( $retryable && $delay > 0 ) {
			self::schedule( $order_id, $feed_id, $scope, $next, $delay );
			return;
		}

		Feed_Processor::log_final_failure( $order_id, $feed_id, $scope, $result->get_error_message() );
	}

	/**
	 * Seconds to wait before retry number $attempt (1 through 4).
	 *
	 * @param int $attempt     Retry number. Zero means there is no further retry.
	 * @param int $retry_after Retry-After seconds from MailerLite.
	 * @return int
	 */
	public static function delay_for_attempt( $attempt, $retry_after ) {
		$plan = array(
			1 => MINUTE_IN_SECONDS,
			2 => 5 * MINUTE_IN_SECONDS,
			3 => 30 * MINUTE_IN_SECONDS,
			4 => 120 * MINUTE_IN_SECONDS,
		);
		if ( ! isset( $plan[ $attempt ] ) ) {
			return 0;
		}
		$delay = $plan[ $attempt ];
		if ( $retry_after > $delay ) {
			$delay = $retry_after;
		}
		return min( $delay, DAY_IN_SECONDS );
	}

	/**
	 * Schedule one unique action.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed id.
	 * @param string $scope    global or product.
	 * @param int    $attempt  Zero for the first run.
	 * @param int    $delay    Seconds from now. Zero enqueues asynchronously.
	 * @return void
	 */
	private static function schedule( $order_id, $feed_id, $scope, $attempt, $delay ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$args = array(
			array(
				'order_id' => (int) $order_id,
				'feed_id'  => (int) $feed_id,
				'scope'    => $scope,
				'attempt'  => (int) $attempt,
			),
		);

		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP, true );
			return;
		}

		as_enqueue_async_action( self::HOOK, $args, self::GROUP, true );
	}

	/**
	 * Claim the feed for this order, or reclaim a stale claim.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed id.
	 * @param string $scope    global or product.
	 * @return string Lock option name, or empty when another worker holds it.
	 */
	private static function claim( $order_id, $feed_id, $scope ) {
		$key = self::lock_key( $order_id, $feed_id, $scope );
		if ( add_option( $key, (string) time(), '', false ) ) {
			return $key;
		}

		$existing = get_option( $key );
		if ( is_numeric( $existing ) && ( time() - (int) $existing ) > self::LOCK_TTL ) {
			delete_option( $key );
			if ( add_option( $key, (string) time(), '', false ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Release a claim.
	 *
	 * @param string $key Lock option name.
	 * @return void
	 */
	private static function release( $key ) {
		if ( '' !== $key ) {
			delete_option( $key );
		}
	}

	/**
	 * Option name used as the claim.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed id.
	 * @param string $scope    global or product.
	 * @return string
	 */
	private static function lock_key( $order_id, $feed_id, $scope ) {
		return 'mediaron_ml_lock_' . (int) $order_id . '_' . $scope . '_' . (int) $feed_id;
	}
}
