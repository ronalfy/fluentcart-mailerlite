<?php
/**
 * Plugin bootstrap.
 *
 * @package MediaRon\FluentCartMailerLite
 */

namespace MediaRon\FluentCartMailerLite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the integration after FluentCart and FluentCart Pro are available.
 */
class Plugin {

	/**
	 * Activation is intentionally empty. Scheduled work is registered on boot.
	 *
	 * @return void
	 */
	public static function activate() {
	}

	/**
	 * Stop queued MailerLite jobs without deleting settings.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'mediaron_fluentcart_mailerlite_process_feed' );
		}
	}

	/**
	 * Register hooks once both required plugins are loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );

		if ( ! self::dependencies_met() ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}

		require_once MEDIARON_FCML_DIR . 'includes/class-api-client.php';
		require_once MEDIARON_FCML_DIR . 'includes/class-settings.php';
		require_once MEDIARON_FCML_DIR . 'includes/class-job-manager.php';
		require_once MEDIARON_FCML_DIR . 'includes/class-feed-processor.php';
		require_once MEDIARON_FCML_DIR . 'includes/class-consent.php';
		require_once MEDIARON_FCML_DIR . 'includes/class-integration.php';

		Job_Manager::register();
		Consent::register();
		( new Integration() )->register_hooks();
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'mediaron-fluentcart-mailerlite', false, dirname( plugin_basename( MEDIARON_FCML_FILE ) ) . '/languages' );
	}

	/**
	 * Whether FluentCart and FluentCart Pro are new enough.
	 *
	 * @return bool
	 */
	public static function dependencies_met() {
		if ( ! defined( 'FLUENTCART_VERSION' ) || ! defined( 'FLUENTCART_PRO_PLUGIN_VERSION' ) ) {
			return false;
		}

		return version_compare( FLUENTCART_VERSION, MEDIARON_FCML_MIN_FLUENTCART, '>=' )
			&& version_compare( FLUENTCART_PRO_PLUGIN_VERSION, MEDIARON_FCML_MIN_FLUENTCART, '>=' );
	}

	/**
	 * Explain a missing or old dependency.
	 *
	 * @return void
	 */
	public static function dependency_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'MailerLite for FluentCart requires FluentCart and FluentCart Pro 2.3.3 or newer.', 'mediaron-fluentcart-mailerlite' );
		echo '</p></div>';
	}

	/**
	 * Whether the current user may change integration settings.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return self::current_user_has_integration_permission( 'integrations/manage' );
	}

	/**
	 * Whether the current user may view integration settings.
	 *
	 * @return bool
	 */
	public static function current_user_can_view() {
		return self::current_user_has_integration_permission( 'integrations/view' )
			|| self::current_user_can_manage();
	}

	/**
	 * Check one FluentCart integration permission.
	 *
	 * @param string $permission Permission slug.
	 * @return bool
	 */
	private static function current_user_has_integration_permission( $permission ) {
		if ( class_exists( '\FluentCart\App\Services\Permission\PermissionManager' ) ) {
			return \FluentCart\App\Services\Permission\PermissionManager::hasPermission( $permission );
		}

		return current_user_can( 'manage_options' );
	}
}
