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
		add_filter( 'fluent_cart/integration/global_integration_settings_mailerlite', array( $this, 'global_values' ) );
		add_filter( 'fluent_cart/integration/global_integration_fields_mailerlite', array( $this, 'global_fields' ) );
		add_action( 'fluent_cart/integration/save_global_integration_settings_mailerlite', array( $this, 'save_global' ) );
		add_action( 'fluent_cart/integration/authenticate_global_credentials_mailerlite', array( $this, 'save_global' ) );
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
		$token     = Settings::token();
		$masked    = $token ? Settings::mask( $token ) : '';

		$description = __( 'Connect one MailerLite account. Customers are added to the groups you choose only after they check the checkout opt-in and the order is paid. Enable double opt-in in MailerLite if new subscribers should confirm by email. This plugin never resubscribes someone MailerLite has suppressed.', 'mediaron-fluentcart-mailerlite' );
		if ( Settings::uses_constant() ) {
			$description .= ' ' . __( 'The API token is set with the MEDIARON_MAILERLITE_API_KEY constant and is not shown here. Remove that constant to disconnect.', 'mediaron-fluentcart-mailerlite' );
		}

		$section = $connected
			? sprintf(
				/* translators: %s: masked API token. */
				__( 'Connected. Token %s. Verify checks the token and refreshes groups. A failed check keeps the saved token.', 'mediaron-fluentcart-mailerlite' ),
				$masked
			)
			: '';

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
		);
	}

	/**
	 * Save, verify, or disconnect the global token.
	 *
	 * @param array $payload FluentCart passes settings_key and integration.
	 * @return void
	 */
	public function save_global( $payload ) {
		if ( ! Plugin::current_user_can_manage() ) {
			wp_send_json(
				array(
					'message' => __( 'You are not allowed to change MailerLite settings.', 'mediaron-fluentcart-mailerlite' ),
				),
				403
			);
		}

		$integration = isset( $payload['integration'] ) && is_array( $payload['integration'] ) ? $payload['integration'] : array();
		$disconnect  = isset( $integration['disconnect'] ) && 'yes' === $integration['disconnect'];

		if ( Settings::uses_constant() ) {
			if ( $disconnect ) {
				wp_send_json(
					array(
						'message' => __( 'The API token is defined by MEDIARON_MAILERLITE_API_KEY. Remove that constant to disconnect.', 'mediaron-fluentcart-mailerlite' ),
					),
					400
				);
			}
			$this->respond_to_verification( Settings::token(), false );
		}

		if ( $disconnect ) {
			Settings::disconnect();
			wp_send_json(
				array(
					'message' => __( 'MailerLite has been disconnected.', 'mediaron-fluentcart-mailerlite' ),
					'status'  => false,
				)
			);
		}

		$posted   = isset( $integration['apiKey'] ) ? trim( (string) $integration['apiKey'] ) : '';
		$existing = Settings::stored();
		$existing = isset( $existing['apiKey'] ) ? trim( (string) $existing['apiKey'] ) : '';
		$token    = '' === $posted ? $existing : $posted;

		if ( '' === $token ) {
			wp_send_json(
				array(
					'message' => __( 'Enter a MailerLite API token.', 'mediaron-fluentcart-mailerlite' ),
				),
				422
			);
		}

		$this->respond_to_verification( $token, '' !== $posted );
	}

	/**
	 * Verify a token and store it only after MailerLite accepts it.
	 *
	 * @param string $token    Token to verify.
	 * @param bool   $replace  Whether this is a newly submitted token.
	 * @return void
	 */
	private function respond_to_verification( $token, $replace ) {
		$client = new Api_Client( $token );
		$valid  = $client->verify();
		if ( is_wp_error( $valid ) ) {
			wp_send_json(
				array(
					'message' => $valid->get_error_message(),
				),
				422
			);
		}

		if ( $replace && ! Settings::uses_constant() ) {
			Settings::save_token( $token );
		}

		$groups = Settings::refresh_groups();
		if ( is_wp_error( $groups ) ) {
			wp_send_json(
				array(
					'message' => __( 'The token was accepted, but MailerLite groups could not be refreshed. The saved token was kept.', 'mediaron-fluentcart-mailerlite' ),
					'status'  => true,
				)
			);
		}

		wp_send_json(
			array(
				'message' => __( 'MailerLite is connected.', 'mediaron-fluentcart-mailerlite' ),
				'status'  => true,
			)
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
