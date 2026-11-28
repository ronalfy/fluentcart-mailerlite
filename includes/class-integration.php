<?php
/**
 * FluentCart provider registration.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

use FluentCart\App\Modules\Integrations\BaseIntegrationManager;
use FluentCart\Framework\Support\Arr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MailerLite with FluentCart's native integration screens.
 */
class Integration extends BaseIntegrationManager {

	/**
	 * Set up the provider card and credential hooks.
	 */
	public function __construct() {
		parent::__construct( __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ), 'mailerlite', 15 );

		$this->description = __( 'Subscribe customers who opt in at checkout to MailerLite groups after their first paid order.', 'mediaron-fluentcart-mailerlite' );
		$this->logo        = plugins_url( 'assets/mailerlite.svg', MEDIARON_FCML_FILE );
		$this->category    = 'crm';
		$this->scopes      = array( 'global', 'product' );
	}

	/**
	 * Attach FluentCart hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'fluent_cart/register_integration_action', array( $this, 'register' ) );
		add_filter( 'fluent_cart/integration/addons', array( $this, 'register_addon' ) );
		add_filter( 'fluent_cart/integration/global_integration_settings_mailerlite', array( $this, 'global_values' ) );
		add_filter( 'fluent_cart/integration/global_integration_fields_mailerlite', array( $this, 'global_fields' ) );
		add_action( 'fluent_cart/integration/save_global_integration_settings_mailerlite', array( $this, 'save_global' ) );
		add_action( 'fluent_cart/integration/authenticate_global_credentials_mailerlite', array( $this, 'save_global' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'serve_global_settings' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_integrations_shortcut' ) );
	}

	/**
	 * Link the MailerLite module card to the connection screen.
	 *
	 * FluentCart renders integration cards as static rows and ignores config_url.
	 *
	 * @return void
	 */
	public function enqueue_integrations_shortcut() {
		if ( ! Plugin::current_user_can_manage() ) {
			return;
		}

		$page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( 'fluent-cart' !== $page ) {
			return;
		}

		$style_path = MEDIARON_FCML_DIR . 'assets/admin-integrations.css';
		$style_ver  = file_exists( $style_path ) ? (string) filemtime( $style_path ) : MEDIARON_FCML_VERSION;

		wp_enqueue_style(
			'mediaron-fcml-integrations',
			plugins_url( 'assets/admin-integrations.css', MEDIARON_FCML_FILE ),
			array(),
			$style_ver
		);
		wp_enqueue_script(
			'mediaron-fcml-integrations',
			plugins_url( 'assets/admin-integrations.js', MEDIARON_FCML_FILE ),
			array(),
			MEDIARON_FCML_VERSION,
			true
		);
		wp_localize_script(
			'mediaron-fcml-integrations',
			'mediaronFcmlIntegrations',
			array(
				'title' => __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ),
				'hash'  => '#/integrations/mailerlite',
				'label' => __( 'Settings', 'mediaron-fluentcart-mailerlite' ),
			)
		);
	}

	/**
	 * Add the module card on FluentCart → Integrations.
	 *
	 * @param array $addons Addon cards.
	 * @return array
	 */
	public function register_addon( $addons ) {
		if ( ! is_array( $addons ) ) {
			$addons = array();
		}

		$addons['mailerlite'] = array(
			'title'       => __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ),
			'description' => __( 'Subscribe customers who opt in at checkout after their first paid order.', 'mediaron-fluentcart-mailerlite' ),
			'logo'        => $this->logo,
			'enabled'     => Settings::is_connected(),
			'categories'  => array( 'crm', 'marketing' ),
			'config_url'  => admin_url( 'admin.php?page=fluent-cart#/integrations/mailerlite' ),
		);

		return $addons;
	}

	/**
	 * Report a connection without returning the token.
	 *
	 * @return array
	 */
	public function getApiSettings() {
		return array(
			'apiKey' => '',
			'status' => Settings::is_connected(),
		);
	}

	/**
	 * Values shown in the connection form. The token field is always empty.
	 *
	 * @return array
	 */
	public function global_values() {
		return array(
			'apiKey' => '',
			'status' => Settings::is_connected(),
		);
	}

	/**
	 * Schema for the native global settings screen.
	 *
	 * @return array
	 */
	public function global_fields() {
		$connected = Settings::is_connected();
		$masked    = '';
		if ( $connected && ! Settings::uses_constant() && Plugin::current_user_can_manage() ) {
			$token  = Settings::token();
			$masked = $token ? Settings::mask( $token ) : '';
		}

		$description = __( 'Connect one MailerLite account. Customers are added to the groups you choose only after they check the checkout opt-in and the order is paid. Enable double opt-in in MailerLite if new subscribers should confirm by email. This plugin never resubscribes someone MailerLite has suppressed.', 'mediaron-fluentcart-mailerlite' );
		if ( Settings::uses_constant() ) {
			$description .= ' ' . __( 'The API token is set with the MEDIARON_MAILERLITE_API_KEY constant and is not shown here. Remove that constant to disconnect.', 'mediaron-fluentcart-mailerlite' );
		}

		if ( ! $connected ) {
			$section = '';
		} elseif ( '' !== $masked ) {
			$section = sprintf(
				/* translators: %s: masked API token. */
				__( 'Connected. Token %s. Verify checks the token and refreshes groups. A failed check keeps the saved token.', 'mediaron-fluentcart-mailerlite' ),
				$masked
			);
		} else {
			$section = __( 'Connected. Verify checks the token and refreshes groups. A failed check keeps the saved token.', 'mediaron-fluentcart-mailerlite' );
		}
		if ( '' !== $section ) {
			$section = esc_html( $section ) . ' ' . self::integrations_shortcut();
		}

		return array(
			'logo'               => $this->logo,
			'menu_title'         => __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ),
			'menu_description'   => $description,
			'hide_on_valid'      => true,
			'save_button_text'   => __( 'Connect', 'mediaron-fluentcart-mailerlite' ),
			'config_instruction' => __( 'Create an API token in MailerLite under Integrations, then paste it here. Leave the field blank later to keep the saved token.', 'mediaron-fluentcart-mailerlite' ),
			'discard_settings'   => array(
				'section_description'    => $section,
				'disconnect_button_text' => __( 'Disconnect', 'mediaron-fluentcart-mailerlite' ),
				'verify_button_text'     => __( 'Verify and refresh groups', 'mediaron-fluentcart-mailerlite' ),
				'show_verify'            => true,
				'data'                   => array(
					'apiKey'     => '',
					'status'     => false,
					'disconnect' => 'yes',
				),
			),
			'fields'             => array(
				'apiKey' => array(
					'label'       => __( 'API token', 'mediaron-fluentcart-mailerlite' ),
					'type'        => 'password',
					'placeholder' => __( 'Paste a MailerLite API token', 'mediaron-fluentcart-mailerlite' ),
					'tips'        => __( 'A blank value keeps the current token. An invalid replacement is discarded.', 'mediaron-fluentcart-mailerlite' ),
				),
			),
			'valid_message'      => __( 'Your API Key is valid', 'mediaron-fluentcart-mailerlite' ),
			'invalid_message'    => __( 'Your API Key is not valid', 'mediaron-fluentcart-mailerlite' ),
		);
	}

	/**
	 * Serve the connection screen in the shape FluentCart's admin script reads.
	 *
	 * The script treats the JSON body as an HTTP response and reads
	 * `data.integration` and `data.settings`. FluentCart sends those keys at
	 * the top level, which leaves the screen on "Something is wrong!".
	 *
	 * @param mixed            $result  Short-circuit result.
	 * @param \WP_REST_Server  $server  REST server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed|\WP_REST_Response
	 */
	public function serve_global_settings( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}

		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/fluent-cart/' ) ) {
			return $result;
		}
		$suffix = '/integration/global-settings';
		if ( strlen( $route ) < strlen( $suffix ) || substr( $route, -strlen( $suffix ) ) !== $suffix ) {
			return $result;
		}
		if ( 'mailerlite' !== (string) $request->get_param( 'settings_key' ) ) {
			return $result;
		}

		$method = strtoupper( (string) $request->get_method() );
		if ( 'GET' === $method ) {
			if ( ! Plugin::current_user_can_view() ) {
				return new \WP_REST_Response(
					array(
						'message' => __( 'You are not allowed to view MailerLite settings.', 'mediaron-fluentcart-mailerlite' ),
					),
					403
				);
			}

			return new \WP_REST_Response(
				array(
					'data' => array(
						'integration' => $this->global_values(),
						'settings'    => $this->global_fields(),
					),
				),
				200
			);
		}

		if ( 'POST' !== $method ) {
			return $result;
		}

		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) {
			$payload = $request->get_params();
		}
		$saved = $this->save_result( $payload );
		if ( ! $saved['ok'] ) {
			return new \WP_REST_Response(
				array(
					'message' => $saved['message'],
				),
				$saved['code']
			);
		}

		return new \WP_REST_Response(
			array(
				'data' => $saved['body'],
			),
			$saved['code']
		);
	}

	/**
	 * Save, verify, or disconnect the global token.
	 *
	 * @param array $payload FluentCart passes settings_key and integration.
	 * @return void
	 */
	public function save_global( $payload ) {
		$result = $this->save_result( is_array( $payload ) ? $payload : array() );
		if ( ! $result['ok'] ) {
			wp_send_json(
				array(
					'message' => $result['message'],
				),
				$result['code']
			);
		}

		wp_send_json( $result['body'], $result['code'] );
	}

	/**
	 * Verify or disconnect a token and describe the outcome.
	 *
	 * @param array $payload Request payload.
	 * @return array ok, code, message, and body.
	 */
	private function save_result( array $payload ) {
		if ( ! Plugin::current_user_can_manage() ) {
			return $this->save_error( __( 'You are not allowed to change MailerLite settings.', 'mediaron-fluentcart-mailerlite' ), 403 );
		}

		$integration = isset( $payload['integration'] ) && is_array( $payload['integration'] ) ? $payload['integration'] : array();
		$disconnect  = isset( $integration['disconnect'] ) && 'yes' === $integration['disconnect'];

		if ( Settings::uses_constant() ) {
			if ( $disconnect ) {
				return $this->save_error( __( 'The API token is defined by MEDIARON_MAILERLITE_API_KEY. Remove that constant to disconnect.', 'mediaron-fluentcart-mailerlite' ), 400 );
			}
			return $this->verification_result( Settings::token(), false );
		}

		if ( $disconnect ) {
			Settings::disconnect();
			return array(
				'ok'      => true,
				'code'    => 200,
				'message' => '',
				'body'    => array(
					'message' => __( 'MailerLite has been disconnected.', 'mediaron-fluentcart-mailerlite' ),
					'status'  => false,
				),
			);
		}

		$posted = isset( $integration['apiKey'] ) ? trim( (string) $integration['apiKey'] ) : '';
		if ( '' !== $posted && ! Api_Client::is_usable_token( $posted ) ) {
			return $this->save_error( __( 'Enter a MailerLite API token without spaces or line breaks.', 'mediaron-fluentcart-mailerlite' ), 422 );
		}
		$existing = Settings::stored();
		$existing = isset( $existing['apiKey'] ) ? trim( (string) $existing['apiKey'] ) : '';
		if ( '' !== $existing && ! Api_Client::is_usable_token( $existing ) ) {
			$existing = '';
		}
		$token = '' === $posted ? $existing : $posted;

		if ( '' === $token ) {
			return $this->save_error( __( 'Enter a MailerLite API token.', 'mediaron-fluentcart-mailerlite' ), 422 );
		}

		return $this->verification_result( $token, '' !== $posted );
	}

	/**
	 * Verify a token and store it only after MailerLite accepts it.
	 *
	 * @param string $token   Token to verify.
	 * @param bool   $replace Whether this is a newly submitted token.
	 * @return array
	 */
	private function verification_result( $token, $replace ) {
		$client = new Api_Client( $token );
		$valid  = $client->verify();
		if ( is_wp_error( $valid ) ) {
			return $this->save_error( $valid->get_error_message(), 422 );
		}

		if ( $replace && ! Settings::uses_constant() ) {
			Settings::save_token( $token );
		}

		$groups = Settings::refresh_groups();
		if ( is_wp_error( $groups ) ) {
			return array(
				'ok'      => true,
				'code'    => 200,
				'message' => '',
				'body'    => array(
					'message' => __( 'The token was accepted, but MailerLite groups could not be refreshed. The saved token was kept.', 'mediaron-fluentcart-mailerlite' ),
					'status'  => true,
				),
			);
		}

		return array(
			'ok'      => true,
			'code'    => 200,
			'message' => '',
			'body'    => array(
				'message'      => __( 'MailerLite is connected.', 'mediaron-fluentcart-mailerlite' ),
				'status'       => true,
				'redirect_url' => self::integrations_url(),
			),
		);
	}

	/**
	 * Integrations list, where global feeds are added.
	 *
	 * @return string
	 */
	private static function integrations_url() {
		return admin_url( 'admin.php?page=fluent-cart#/integrations' );
	}

	/**
	 * Link back to the integrations list. The connected note is inserted as HTML.
	 *
	 * @return string
	 */
	private static function integrations_shortcut() {
		return '<a class="mediaron-fcml-back-link" href="' . esc_url( self::integrations_url() ) . '">' . esc_html__( 'Back to integrations', 'mediaron-fluentcart-mailerlite' ) . '</a>';
	}

	/**
	 * Build a failed save result.
	 *
	 * @param string $message Error text.
	 * @param int    $code    HTTP status.
	 * @return array
	 */
	private function save_error( $message, $code ) {
		return array(
			'ok'      => false,
			'code'    => (int) $code,
			'message' => $message,
			'body'    => array(),
		);
	}

	/**
	 * Default feed values.
	 *
	 * @param array $settings Incoming settings.
	 * @return array
	 */
	public function getIntegrationDefaults( $settings ) {
		unset( $settings );
		return array(
			'enabled'       => 'yes',
			'name'          => '',
			'group_ids'     => array(),
			'event_trigger' => array( 'order_paid_done' ),
		);
	}

	/**
	 * Feed editor fields.
	 *
	 * The first argument is the filter value. The saved feed is the second.
	 *
	 * @param array $fields    Ignored filter value.
	 * @param array $settings  Saved feed.
	 * @return array
	 */
	public function getSettingsFields( $fields, $settings = array() ) {
		unset( $fields );
		$saved = array();
		if ( is_array( $settings ) && isset( $settings['group_ids'] ) && is_array( $settings['group_ids'] ) ) {
			$saved = $settings['group_ids'];
		}

		return array(
			'fields'              => array(
				array(
					'key'         => 'name',
					'label'       => __( 'Feed title', 'mediaron-fluentcart-mailerlite' ),
					'required'    => true,
					'placeholder' => __( 'Name this feed', 'mediaron-fluentcart-mailerlite' ),
					'component'   => 'text',
				),
				array(
					'key'         => 'group_ids',
					'label'       => __( 'MailerLite groups', 'mediaron-fluentcart-mailerlite' ),
					'placeholder' => __( 'Select groups', 'mediaron-fluentcart-mailerlite' ),
					'component'   => 'select',
					'is_multiple' => true,
					'required'    => true,
					'options'     => Settings::group_options( $saved ),
					'inline_tip'  => __( 'The customer is added to these groups only when the checkout opt-in is checked and the order is paid. Other group memberships are left as they are. Double opt-in is controlled in MailerLite, not on this feed.', 'mediaron-fluentcart-mailerlite' ),
				),
				$this->actionFields(),
			),
			'button_require_list' => false,
			'integration_title'   => __( 'MailerLite', 'mediaron-fluentcart-mailerlite' ),
		);
	}

	/**
	 * Offer only the initial paid-order event.
	 *
	 * @return array
	 */
	public function actionFields(): array {
		return array(
			'require_list' => false,
			'required'     => true,
			'key'          => 'event_trigger',
			'options'      => array(
				'order' => array(
					'label'   => __( 'Orders', 'mediaron-fluentcart-mailerlite' ),
					'options' => array(
						array(
							'value' => 'order_paid_done',
							'label' => __( 'Order paid (initial purchase)', 'mediaron-fluentcart-mailerlite' ),
						),
					),
				),
			),
			'inline_tip'   => __( 'Renewals, refunds, and cancellations are not sent to MailerLite.', 'mediaron-fluentcart-mailerlite' ),
			'label'        => __( 'Event trigger', 'mediaron-fluentcart-mailerlite' ),
			'placeholder'  => __( 'Select event', 'mediaron-fluentcart-mailerlite' ),
			'component'    => 'selection_group',
		);
	}

	/**
	 * Reject unsupported events and normalize group ids.
	 *
	 * @param array|\WP_Error $data Feed data.
	 * @param array           $args Save context.
	 * @return array|\WP_Error
	 */
	public function validateFeedData( $data, $args ) {
		unset( $args );
		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			return $data;
		}

		$events = isset( $data['event_trigger'] ) ? (array) $data['event_trigger'] : array();
		$events = array_values( array_filter( array_map( 'strval', $events ) ) );
		if ( array( 'order_paid_done' ) !== $events ) {
			return new \WP_Error(
				'mailerlite_event',
				__( 'MailerLite feeds can only run when the initial order is paid.', 'mediaron-fluentcart-mailerlite' )
			);
		}

		$groups = isset( $data['group_ids'] ) ? (array) $data['group_ids'] : array();
		$ids    = array();
		foreach ( $groups as $group ) {
			$id = Api_Client::normalize_group_id( $group );
			if ( '' === $id ) {
				return new \WP_Error(
					'mailerlite_group',
					__( 'Choose a valid MailerLite group.', 'mediaron-fluentcart-mailerlite' )
				);
			}
			$ids[] = $id;
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return new \WP_Error(
				'mailerlite_group',
				__( 'Choose at least one MailerLite group.', 'mediaron-fluentcart-mailerlite' )
			);
		}

		$data['group_ids']     = $ids;
		$data['event_trigger'] = array( 'order_paid_done' );
		return $data;
	}

	/**
	 * Queue the feed. MailerLite is not called during checkout.
	 *
	 * The second argument keeps FluentCart's camelCase name.
	 *
	 * @param object $order     FluentCart order.
	 * @param array  $eventData Feed dispatch payload.
	 * @return void
	 */
	public function processAction( $order, $eventData ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$event_data = $eventData; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$trigger    = (string) Arr::get( $event_data, 'trigger', '' );
		if ( 'order_paid_done' !== $trigger ) {
			return;
		}
		if ( ! is_object( $order ) || empty( $order->id ) ) {
			return;
		}

		Job_Manager::enqueue(
			(int) $order->id,
			(int) Arr::get( $event_data, 'integration_id', 0 ),
			(string) Arr::get( $event_data, 'scope', 'global' )
		);
	}
}
