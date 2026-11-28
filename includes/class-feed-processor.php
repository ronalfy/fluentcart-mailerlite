<?php
/**
 * Decides whether a paid order may be sent to MailerLite.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

use FluentCart\App\Helpers\Status;
use FluentCart\App\Models\Meta;
use FluentCart\App\Models\Order;
use FluentCart\App\Models\ProductMeta;
use FluentCart\Framework\Support\Arr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reloads the order, consent, and feed before any contact data leaves WordPress.
 */
class Feed_Processor {

	/**
	 * Run one feed for one order.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed row id.
	 * @param string $scope    global or product.
	 * @return true|\WP_Error True when the feed is finished or intentionally skipped.
	 */
	public static function execute( $order_id, $feed_id, $scope ) {
		$order = Order::with( array( 'customer', 'order_items' ) )->find( $order_id );
		if ( ! $order ) {
			return true;
		}

		$state_key = self::state_key( $scope, $feed_id );
		$state     = $order->getMeta( $state_key, array() );
		if ( is_array( $state ) && isset( $state['status'] ) && 'complete' === $state['status'] ) {
			return true;
		}

		$feed = self::load_feed( $feed_id, $scope );
		if ( is_wp_error( $feed ) ) {
			self::log( $order, $feed_id, $scope, $feed->get_error_message(), 'info' );
			return true;
		}

		$reason = self::skip_reason( $order, $feed, $scope );
		if ( '' !== $reason ) {
			self::log( $order, $feed_id, $scope, $reason, 'info' );
			return true;
		}

		$token = Settings::token();
		if ( '' === $token ) {
			self::log( $order, $feed_id, $scope, __( 'MailerLite is disconnected, so this feed was skipped.', 'mediaron-fluentcart-mailerlite' ), 'info' );
			return true;
		}

		$email  = strtolower( trim( (string) $order->customer->email ) );
		$client = new Api_Client( $token );
		$found  = $client->get_subscriber( $email );
		if ( is_wp_error( $found ) ) {
			return $found;
		}

		if ( is_array( $found ) ) {
			$status = isset( $found['data']['status'] ) ? (string) $found['data']['status'] : '';
			if ( Api_Client::is_suppressed( $status ) ) {
				self::log(
					$order,
					$feed_id,
					$scope,
					__( 'MailerLite already has this subscriber suppressed, so they were not changed.', 'mediaron-fluentcart-mailerlite' ),
					'info'
				);
				return true;
			}
		}

		$fields = array();
		$first  = sanitize_text_field( (string) $order->customer->first_name );
		$last   = sanitize_text_field( (string) $order->customer->last_name );
		if ( '' !== $first ) {
			$fields['name'] = $first;
		}
		if ( '' !== $last ) {
			$fields['last_name'] = $last;
		}

		$result = $client->upsert_subscriber( $email, $fields, $feed['group_ids'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$remote_status = isset( $result['data']['status'] ) ? (string) $result['data']['status'] : '';
		if ( 'unconfirmed' === $remote_status ) {
			$message = __( 'MailerLite updated an unconfirmed subscriber without activating them.', 'mediaron-fluentcart-mailerlite' );
		} else {
			$message = __( 'MailerLite added the customer to the selected groups.', 'mediaron-fluentcart-mailerlite' );
		}
		self::log( $order, $feed_id, $scope, $message, 'info' );
		$order->updateMeta(
			$state_key,
			array(
				'status'       => 'complete',
				'completed_at' => gmdate( 'c' ),
			)
		);

		return true;
	}

	/**
	 * Record the last failure after retries are exhausted.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $feed_id  Feed id.
	 * @param string $scope    global or product.
	 * @param string $message  Safe failure text.
	 * @return void
	 */
	public static function log_final_failure( $order_id, $feed_id, $scope, $message ) {
		$order = Order::find( $order_id );
		if ( ! $order ) {
			return;
		}
		self::log(
			$order,
			$feed_id,
			$scope,
			sprintf(
				/* translators: %s: safe error message. */
				__( 'MailerLite stopped after retries. Check the API token and groups, then place a new test order. %s', 'mediaron-fluentcart-mailerlite' ),
				$message
			),
			'error'
		);
		$order->updateMeta(
			self::state_key( $scope, $feed_id ),
			array(
				'status'    => 'failed',
				'message'   => $message,
				'failed_at' => gmdate( 'c' ),
			)
		);
	}

	/**
	 * Whether any enabled feed could apply to the cart currently being rendered.
	 *
	 * @param array $items Cart line items.
	 * @return bool
	 */
	public static function cart_has_matching_feed( array $items ) {
		$lines = array();
		foreach ( $items as $item ) {
			$line = self::line_ids( $item );
			if ( $line['product_id'] ) {
				$lines[] = $line;
			}
		}
		if ( ! $lines ) {
			return false;
		}

		$globals = Meta::query()->where( 'object_type', 'order_integration' )->where( 'meta_key', 'mailerlite' )->get();
		foreach ( $globals as $feed ) {
			if ( self::feed_config_is_active( $feed->meta_value ) ) {
				return true;
			}
		}

		$product_ids = array();
		foreach ( $lines as $line ) {
			$product_ids[] = $line['product_id'];
		}
		$product_ids = array_values( array_unique( $product_ids ) );

		$products = ProductMeta::query()
			->where( 'object_type', 'product_integration' )
			->where( 'meta_key', 'mailerlite' )
			->whereIn( 'object_id', $product_ids )
			->get();
		foreach ( $products as $feed ) {
			if ( ! self::feed_config_is_active( $feed->meta_value ) ) {
				continue;
			}
			$limits = self::variation_limits( $feed->meta_value );
			foreach ( $lines as $line ) {
				if ( $line['product_id'] !== (int) $feed->object_id ) {
					continue;
				}
				if ( ! $limits || in_array( $line['variation_id'], $limits, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Explain why a feed should not call MailerLite. Empty means it may proceed.
	 *
	 * @param object $order FluentCart order.
	 * @param array  $feed  Normalized feed.
	 * @param string $scope global or product.
	 * @return string
	 */
	private static function skip_reason( $order, array $feed, $scope ) {
		if ( Status::ORDER_TYPE_RENEWAL === $order->type ) {
			return __( 'This order is a renewal, so MailerLite was not updated.', 'mediaron-fluentcart-mailerlite' );
		}
		if ( Status::PAYMENT_PAID !== $order->payment_status ) {
			return __( 'This order is not paid, so MailerLite was not updated.', 'mediaron-fluentcart-mailerlite' );
		}

		$consent = $order->getMeta( Consent::META_KEY, array() );
		$given   = is_array( $consent ) && isset( $consent['consent'] ) ? $consent['consent'] : null;
		if ( true !== $given ) {
			return __( 'Marketing consent was not given, so MailerLite was not updated.', 'mediaron-fluentcart-mailerlite' );
		}

		$email = '';
		if ( $order->customer && ! empty( $order->customer->email ) ) {
			$email = strtolower( trim( (string) $order->customer->email ) );
		}
		$consented = isset( $consent['email'] ) ? strtolower( trim( (string) $consent['email'] ) ) : '';
		if ( '' === $email || $email !== $consented ) {
			return __( 'Marketing consent does not match this order, so MailerLite was not updated.', 'mediaron-fluentcart-mailerlite' );
		}

		if ( 'global' === $scope ) {
			return '';
		}

		$matched = false;
		$items   = $order->order_items ? $order->order_items : array();
		foreach ( $items as $item ) {
			if ( (int) $item->post_id !== (int) $feed['product_id'] ) {
				continue;
			}
			$limits = isset( $feed['variation_ids'] ) ? $feed['variation_ids'] : array();
			if ( ! $limits || in_array( (int) $item->object_id, $limits, true ) ) {
				$matched = true;
				break;
			}
		}
		if ( ! $matched ) {
			return __( 'This feed does not match the products on the order, so MailerLite was not updated.', 'mediaron-fluentcart-mailerlite' );
		}

		return '';
	}

	/**
	 * Load a feed row and normalize it.
	 *
	 * @param int    $feed_id Feed id.
	 * @param string $scope   global or product.
	 * @return array|\WP_Error
	 */
	private static function load_feed( $feed_id, $scope ) {
		if ( 'product' === $scope ) {
			$row = ProductMeta::query()->where( 'id', $feed_id )->where( 'object_type', 'product_integration' )->where( 'meta_key', 'mailerlite' )->first();
		} else {
			$row = Meta::query()->where( 'id', $feed_id )->where( 'object_type', 'order_integration' )->where( 'meta_key', 'mailerlite' )->first();
		}
		if ( ! $row || ! self::feed_config_is_active( $row->meta_value ) ) {
			return new \WP_Error( 'mailerlite_feed', __( 'The MailerLite feed is disabled or was deleted, so it was skipped.', 'mediaron-fluentcart-mailerlite' ) );
		}

		$config = $row->meta_value;
		$ids    = array();
		foreach ( (array) Arr::get( $config, 'group_ids', array() ) as $group ) {
			$id = Api_Client::normalize_group_id( $group );
			if ( '' !== $id ) {
				$ids[] = $id;
			}
		}
		if ( ! $ids ) {
			return new \WP_Error( 'mailerlite_feed', __( 'The MailerLite feed has no groups, so it was skipped.', 'mediaron-fluentcart-mailerlite' ) );
		}

		$variations = self::variation_limits( $config );

		return array(
			'group_ids'     => array_values( array_unique( $ids ) ),
			'product_id'    => isset( $row->object_id ) ? (int) $row->object_id : 0,
			'variation_ids' => $variations,
		);
	}

	/**
	 * Whether a saved feed is enabled for the initial paid order.
	 *
	 * @param mixed $config Feed meta.
	 * @return bool
	 */
	private static function feed_config_is_active( $config ) {
		if ( ! is_array( $config ) || 'yes' !== Arr::get( $config, 'enabled' ) ) {
			return false;
		}
		$events = (array) Arr::get( $config, 'event_trigger', array() );
		return in_array( 'order_paid_done', $events, true );
	}

	/**
	 * Variation ids stored on a product feed. An empty list matches every variation.
	 *
	 * @param mixed $config Feed meta.
	 * @return array
	 */
	private static function variation_limits( $config ) {
		if ( ! is_array( $config ) ) {
			return array();
		}
		$limits = array();
		foreach ( (array) Arr::get( $config, 'conditional_variation_ids', array() ) as $variation ) {
			$variation = absint( $variation );
			if ( $variation ) {
				$limits[] = $variation;
			}
		}
		return $limits;
	}

	/**
	 * Product and variation ids from a cart or order line.
	 *
	 * @param mixed $item Line item.
	 * @return array
	 */
	private static function line_ids( $item ) {
		$product_id   = 0;
		$variation_id = 0;
		if ( is_array( $item ) ) {
			$product_id   = (int) Arr::get( $item, 'post_id', 0 );
			$variation_id = (int) Arr::get( $item, 'object_id', 0 );
		} elseif ( is_object( $item ) ) {
			$product_id   = isset( $item->post_id ) ? (int) $item->post_id : 0;
			$variation_id = isset( $item->object_id ) ? (int) $item->object_id : 0;
		}
		return array(
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
		);
	}

	/**
	 * Order meta key for one feed execution.
	 *
	 * @param string $scope   global or product.
	 * @param int    $feed_id Feed id.
	 * @return string
	 */
	public static function state_key( $scope, $feed_id ) {
		return 'mediaron_mailerlite_feed_' . $scope . '_' . (int) $feed_id . '_order_paid_done';
	}

	/**
	 * Write an order activity line that does not include the customer or the token.
	 *
	 * @param object $order   FluentCart order.
	 * @param int    $feed_id Feed id.
	 * @param string $scope   global or product.
	 * @param string $message Safe message.
	 * @param string $type    info or error.
	 * @return void
	 */
	private static function log( $order, $feed_id, $scope, $message, $type ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'addLog' ) ) {
			return;
		}
		$order->addLog(
			sprintf(
				/* translators: 1: feed id, 2: global or product. */
				__( 'MailerLite feed %1$d (%2$s)', 'mediaron-fluentcart-mailerlite' ),
				(int) $feed_id,
				$scope
			),
			$message,
			$type
		);
	}
}
