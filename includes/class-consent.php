<?php
/**
 * Checkout opt-in block and order consent.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

use FluentCart\App\Models\Customer;
use FluentCart\App\Models\Order;
use FluentCart\App\Models\OrderMeta;
use FluentCart\App\Services\Renderer\CheckoutRenderContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the checkbox and stores consent on the order that was placed.
 */
class Consent {

	const META_KEY = 'mediaron_mailerlite_consent';

	const BLOCK = 'mediaron/mailerlite-checkout-opt-in';

	const FIELD = 'mediaron_mailerlite_consent';

	const NONCE_ACTION = 'mediaron_mailerlite_consent';

	const NONCE_FIELD = 'mediaron_mailerlite_consent_nonce';

	const SIGNATURE_FIELD = 'mediaron_mailerlite_consent_sig';

	/**
	 * Consent captured during this place-order request.
	 *
	 * @var array|null
	 */
	private static $pending = null;

	/**
	 * Whether the shortcode or modal hook already printed the checkbox.
	 *
	 * @var bool
	 */
	private static $hook_rendered = false;

	/**
	 * Register the block, checkout hook, and privacy callbacks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'fluent_cart/before_payment_methods', array( __CLASS__, 'render_for_classic_checkout' ) );
		add_filter( 'fluent_cart/checkout/validate_before_process', array( __CLASS__, 'capture' ), 10, 2 );
		add_action( 'fluent_cart/order_created', array( __CLASS__, 'store' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Default checkbox label.
	 *
	 * @return string
	 */
	public static function default_label() {
		return __( 'Keep me informed about product news, updates, and special offers.', 'mediaron-fluentcart-mailerlite' );
	}

	/**
	 * Register the dynamic block.
	 *
	 * @return void
	 */
	public static function register_block() {
		$script = 'mediaron-mailerlite-checkout-opt-in-editor';
		wp_register_script(
			$script,
			plugins_url( 'blocks/checkout-opt-in/editor.js', MEDIARON_FCML_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			MEDIARON_FCML_VERSION,
			true
		);

		register_block_type(
			MEDIARON_FCML_DIR . 'blocks/checkout-opt-in',
			array(
				'editor_script'   => $script,
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block inside a FluentCart checkout form.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Unused saved content.
	 * @param \WP_Block $block      Block instance.
	 * @return string
	 */
	public static function render_block( $attributes, $content = '', $block = null ) {
		unset( $content, $block );
		$cart = CheckoutRenderContext::cart();
		if ( ! self::should_display( $cart ) ) {
			return '';
		}

		$meta   = CheckoutRenderContext::meta();
		$source = isset( $meta['surface'] ) ? (string) $meta['surface'] : 'checkout-block';
		return self::markup( self::label_from_attributes( $attributes ), $source );
	}

	/**
	 * Print the checkbox on shortcode and modal checkouts, which have no block canvas.
	 *
	 * @param array $data Hook payload.
	 * @return void
	 */
	public static function render_for_classic_checkout( $data ) {
		$meta = CheckoutRenderContext::meta();
		if ( isset( $meta['surface'] ) && 'checkout-block' === $meta['surface'] ) {
			return;
		}
		if ( self::$hook_rendered ) {
			return;
		}

		$cart = null;
		if ( is_array( $data ) && isset( $data['cart'] ) ) {
			$cart = $data['cart'];
		}
		if ( ! $cart ) {
			$cart = CheckoutRenderContext::cart();
		}
		if ( ! self::should_display( $cart ) ) {
			return;
		}

		$source = 'checkout-shortcode';
		if ( is_array( $data ) && isset( $data['context'] ) && 'modal' === $data['context'] ) {
			$source = 'modal-checkout';
		}
		self::$hook_rendered = true;
		echo self::markup( self::default_label(), $source ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes.
	}

	/**
	 * Remember a checked opt-in from the place-order request.
	 *
	 * @param mixed $result Existing validation result.
	 * @param array $data   Submitted checkout fields.
	 * @return mixed
	 */
	public static function capture( $result, $data ) {
		if ( is_wp_error( $result ) || ! is_array( $data ) ) {
			return $result;
		}
		self::$pending = self::parse_request( $data );
		return $result;
	}

	/**
	 * Copy the captured consent onto the new order.
	 *
	 * @param array $payload Order created event.
	 * @return void
	 */
	public static function store( $payload ) {
		$pending       = self::$pending;
		self::$pending = null;
		if ( ! is_array( $pending ) || empty( $payload['order'] ) || ! is_object( $payload['order'] ) ) {
			return;
		}
		if ( ! method_exists( $payload['order'], 'updateMeta' ) ) {
			return;
		}
		$payload['order']->updateMeta( self::META_KEY, $pending );
	}

	/**
	 * Build a consent record from a place-order payload.
	 *
	 * @param array $data Request data.
	 * @return array|null
	 */
	public static function parse_request( array $data ) {
		$value = isset( $data[ self::FIELD ] ) ? $data[ self::FIELD ] : '';
		if ( is_array( $value ) ) {
			return null;
		}
		$value = self::unslash_string( $value );
		if ( 'yes' !== $value ) {
			return null;
		}

		$email = isset( $data['billing_email'] ) ? sanitize_email( self::unslash_string( $data['billing_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			return null;
		}

		$label   = isset( $data['mediaron_mailerlite_consent_label'] ) ? self::unslash_string( $data['mediaron_mailerlite_consent_label'] ) : '';
		$label   = self::clean_label( $label );
		$source  = isset( $data['mediaron_mailerlite_consent_source'] ) ? sanitize_key( self::unslash_string( $data['mediaron_mailerlite_consent_source'] ) ) : '';
		$allowed = array( 'checkout-block', 'checkout-shortcode', 'modal-checkout' );
		if ( ! in_array( $source, $allowed, true ) || ! self::consent_proof_is_valid( $data, $label, $source ) ) {
			return null;
		}

		return array(
			'consent'       => true,
			'consented_at'  => gmdate( 'c' ),
			'label'         => $label,
			'label_version' => substr( md5( $label ), 0, 12 ),
			'source'        => $source,
			'email'         => strtolower( $email ),
		);
	}

	/**
	 * Register the privacy exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['mediaron-fluentcart-mailerlite'] = array(
			'exporter_friendly_name' => __( 'MailerLite checkout consent', 'mediaron-fluentcart-mailerlite' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the privacy eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['mediaron-fluentcart-mailerlite'] = array(
			'eraser_friendly_name' => __( 'MailerLite checkout consent', 'mediaron-fluentcart-mailerlite' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export consent stored on orders for an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		$orders = self::orders_for_email( $email_address, $page );
		$export = array();
		foreach ( $orders as $order ) {
			$consent = $order->getMeta( self::META_KEY, array() );
			if ( ! is_array( $consent ) || empty( $consent['consent'] ) ) {
				continue;
			}
			$data     = array(
				array(
					'name'  => __( 'Marketing consent', 'mediaron-fluentcart-mailerlite' ),
					'value' => __( 'Yes', 'mediaron-fluentcart-mailerlite' ),
				),
				array(
					'name'  => __( 'Consented at', 'mediaron-fluentcart-mailerlite' ),
					'value' => isset( $consent['consented_at'] ) ? (string) $consent['consented_at'] : '',
				),
				array(
					'name'  => __( 'Consent label', 'mediaron-fluentcart-mailerlite' ),
					'value' => isset( $consent['label'] ) ? (string) $consent['label'] : '',
				),
				array(
					'name'  => __( 'Consent source', 'mediaron-fluentcart-mailerlite' ),
					'value' => isset( $consent['source'] ) ? (string) $consent['source'] : '',
				),
			);
			$export[] = array(
				'group_id'    => 'mediaron-fluentcart-mailerlite',
				'group_label' => __( 'MailerLite checkout consent', 'mediaron-fluentcart-mailerlite' ),
				'item_id'     => 'order-' . (int) $order->id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $export,
			'done' => count( $orders ) < 20,
		);
	}

	/**
	 * Delete local consent and feed execution meta for an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) {
		$orders          = self::orders_for_email( $email_address, $page );
		$removed         = false;
		$consent_removed = false;
		foreach ( $orders as $order ) {
			$consent_deleted = OrderMeta::query()->where( 'order_id', $order->id )->where( 'meta_key', self::META_KEY )->delete();
			$feed_deleted    = OrderMeta::query()->where( 'order_id', $order->id )->where( 'meta_key', 'like', 'mediaron_mailerlite_feed_%' )->delete();
			if ( $consent_deleted || $feed_deleted ) {
				$removed = true;
			}
			if ( $consent_deleted ) {
				$consent_removed = true;
			}
		}

		$messages = array();
		if ( $consent_removed ) {
			$messages[] = __( 'MailerLite checkout consent stored on the order was removed. The person was not removed from MailerLite.', 'mediaron-fluentcart-mailerlite' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $orders ) < 20,
		);
	}

	/**
	 * Whether the checkbox should be shown for this cart.
	 *
	 * @param mixed $cart FluentCart cart.
	 * @return bool
	 */
	private static function should_display( $cart ) {
		if ( ! is_object( $cart ) || empty( $cart->cart_data ) || ! is_array( $cart->cart_data ) ) {
			return false;
		}
		return Feed_Processor::cart_has_matching_feed( $cart->cart_data );
	}

	/**
	 * Checkbox markup. The checkbox is optional and unchecked.
	 *
	 * @param string $label  Visible label.
	 * @param string $source Checkout surface.
	 * @return string
	 */
	private static function markup( $label, $source ) {
		$id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'mediaron-mailerlite-consent-' ) : 'mediaron-mailerlite-consent';
		ob_start();
		?>
		<div class="fct_checkout_form_section mediaron-mailerlite-opt-in" data-fct-checkout-form-section>
			<div class="fct_form_section_body">
				<label for="<?php echo esc_attr( $id ); ?>" class="fct_input_label fct_input_label_checkbox">
					<input
						type="checkbox"
						class="fct-input fct-input-checkbox"
						id="<?php echo esc_attr( $id ); ?>"
						name="<?php echo esc_attr( self::FIELD ); ?>"
						value="yes"
					/>
					<?php echo esc_html( $label ); ?>
				</label>
				<input type="hidden" name="mediaron_mailerlite_consent_label" value="<?php echo esc_attr( $label ); ?>" />
				<input type="hidden" name="mediaron_mailerlite_consent_source" value="<?php echo esc_attr( $source ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( self::NONCE_FIELD ); ?>" value="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( self::SIGNATURE_FIELD ); ?>" value="<?php echo esc_attr( self::consent_signature( $label, $source ) ); ?>" />
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Label from a block attribute, falling back to the default.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function label_from_attributes( $attributes ) {
		$label = '';
		if ( is_array( $attributes ) && isset( $attributes['label'] ) ) {
			$label = self::clean_label( (string) $attributes['label'] );
		}
		return '' === $label ? self::default_label() : $label;
	}

	/**
	 * Signature of the label and checkout surface that were rendered.
	 *
	 * @param string $label  Visible label.
	 * @param string $source Checkout surface.
	 * @return string
	 */
	private static function consent_signature( $label, $source ) {
		return wp_hash( (string) $label . '|' . (string) $source );
	}

	/**
	 * Whether this request carries the nonce and signature for the rendered label.
	 *
	 * @param array  $data   Request data.
	 * @param string $label  Cleaned label.
	 * @param string $source Allowed checkout surface.
	 * @return bool
	 */
	private static function consent_proof_is_valid( array $data, $label, $source ) {
		$nonce = isset( $data[ self::NONCE_FIELD ] ) ? $data[ self::NONCE_FIELD ] : '';
		if ( is_array( $nonce ) || ! wp_verify_nonce( self::unslash_string( $nonce ), self::NONCE_ACTION ) ) {
			return false;
		}

		$signature = isset( $data[ self::SIGNATURE_FIELD ] ) ? $data[ self::SIGNATURE_FIELD ] : '';
		if ( is_array( $signature ) ) {
			return false;
		}
		$signature = self::unslash_string( $signature );
		$expected  = self::consent_signature( $label, $source );
		if ( strlen( $signature ) !== strlen( $expected ) ) {
			return false;
		}
		return hash_equals( $expected, $signature );
	}

	/**
	 * Strip tags and limit a label.
	 *
	 * @param string $label Raw label.
	 * @return string
	 */
	private static function clean_label( $label ) {
		$label = sanitize_text_field( $label );
		if ( strlen( $label ) > 300 ) {
			$label = substr( $label, 0, 300 );
		}
		return $label;
	}

	/**
	 * Unslash a scalar request value.
	 *
	 * @param mixed $value Request value.
	 * @return string
	 */
	private static function unslash_string( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$value = (string) $value;
		return function_exists( 'wp_unslash' ) ? wp_unslash( $value ) : stripslashes( $value );
	}

	/**
	 * Orders belonging to an email address, 20 per page.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number.
	 * @return array
	 */
	private static function orders_for_email( $email_address, $page ) {
		$email = sanitize_email( $email_address );
		if ( ! is_email( $email ) ) {
			return array();
		}
		$customer_ids = Customer::query()->where( 'email', $email )->pluck( 'id' );
		if ( is_object( $customer_ids ) && method_exists( $customer_ids, 'all' ) ) {
			$customer_ids = $customer_ids->all();
		}
		if ( ! is_array( $customer_ids ) || ! $customer_ids ) {
			return array();
		}
		$page  = max( 1, (int) $page );
		$found = Order::query()
			->whereIn( 'customer_id', $customer_ids )
			->orderBy( 'id', 'ASC' )
			->offset( ( $page - 1 ) * 20 )
			->limit( 20 )
			->get();
		if ( is_object( $found ) && method_exists( $found, 'all' ) ) {
			return $found->all();
		}
		return is_array( $found ) ? $found : array();
	}
}
