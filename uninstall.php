<?php
/**
 * TLDers Uptime Monitor uninstall.
 *
 * Scheduled checks always stop. Monitors, check history and settings are kept unless
 * "Delete a TLDers plugin's data when the plugin is deleted" is ticked on the TLDers dashboard.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'tlders_uptime_run' );
wp_clear_scheduled_hook( 'tlders_uptime_daily' );

if ( ! get_option( 'tlders_delete_data' ) ) {
	return;
}

global $wpdb;
$tlders_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'tlders_monitor' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $tlders_ids as $tlders_id ) {
	wp_delete_post( (int) $tlders_id, true );
}
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tlders_uptime" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
foreach ( array( 'tlders_uptime', 'tlders_uptime_db', 'tlders_uptime_key' ) as $tlders_option ) {
	delete_option( $tlders_option );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%tlders\\_status\\_html\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
