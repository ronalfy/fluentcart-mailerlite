<?php
/**
 * MailerLite checkout opt-in for FluentCart.
 *
 * @package MediaRon\FluentCartMailerLite
 *
 * @wordpress-plugin
 * Plugin Name:       MailerLite for FluentCart
 * Plugin URI:        https://mediaron.com
 * Description:       Adds an optional MailerLite opt-in to FluentCart checkout and subscribes customers after a paid order.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            MediaRon
 * Author URI:        https://mediaron.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mediaron-fluentcart-mailerlite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MEDIARON_FCML_VERSION', '1.0.0' );
define( 'MEDIARON_FCML_FILE', __FILE__ );
define( 'MEDIARON_FCML_DIR', plugin_dir_path( __FILE__ ) );
define( 'MEDIARON_FCML_MIN_FLUENTCART', '2.3.3' );

require_once MEDIARON_FCML_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( '\MediaRon\FluentCartMailerLite\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\MediaRon\FluentCartMailerLite\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\MediaRon\FluentCartMailerLite\Plugin', 'boot' ) );
