<?php
/**
 * Remove every trace of the plugin when it is deleted from the plugins screen.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop the custom tables.
foreach ( array( 'attempts', 'blacklist', 'whitelist', 'logs' ) as $als_table ) {
	$als_name = $wpdb->prefix . 'als_' . $als_table;
	$wpdb->query( "DROP TABLE IF EXISTS {$als_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

// Remove options and cached notices.
delete_option( 'als_settings' );
delete_option( 'als_db_version' );
delete_transient( 'als_notify_throttle' );
delete_site_transient( 'als_github_release' );

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_als_notice_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_als_notice_' ) . '%'
	)
);

// Stop the daily maintenance job.
wp_clear_scheduled_hook( 'als_daily_cleanup' );
