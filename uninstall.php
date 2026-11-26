<?php
/**
 * Remove plugin-owned settings and local consent records.
 *
 * Orders and MailerLite subscribers are left in place.
 *
 * @package MediaRon\FluentCartMailerLite
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete this plugin's options, token row, and order meta.
 *
 * @return void
 */
function mediaron_fluentcart_mailerlite_uninstall() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name = %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			'mediaron_ml_groups_index',
			$wpdb->esc_like( '_transient_mediaron_ml_groups_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_mediaron_ml_groups_' ) . '%',
			$wpdb->esc_like( 'mediaron_ml_lock_' ) . '%',
			$wpdb->esc_like( '_transient_mediaron_ml_' ) . '%',
			$wpdb->esc_like( 'mediaron_ml_groups_last_' ) . '%'
		)
	);

	$meta_table = $wpdb->prefix . 'fct_meta';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$meta_table} WHERE object_type = %s AND meta_key = %s",
			'option',
			'_integration_api_mailerlite'
		)
	);

	$order_meta = $wpdb->prefix . 'fct_order_meta';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$order_meta} WHERE meta_key = %s OR meta_key LIKE %s",
			'mediaron_mailerlite_consent',
			$wpdb->esc_like( 'mediaron_mailerlite_feed_' ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

mediaron_fluentcart_mailerlite_uninstall();
