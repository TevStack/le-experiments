<?php
/**
 * Uninstall: only removes data if "Delete all data when the plugin is deleted" is ticked.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$le_x_settings = get_option( 'le_x_settings', array() );
if ( empty( $le_x_settings['storage']['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Option templates made for experiments.
$le_x_templates = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_le_x_template'" ); // phpcs:ignore WordPress.DB
foreach ( $le_x_templates as $le_x_tid ) {
	wp_delete_post( (int) $le_x_tid, true );
}

foreach ( array( 'experiments', 'slots', 'options', 'visitors', 'log' ) as $le_x_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}le_x_{$le_x_table}" ); // phpcs:ignore WordPress.DB
}

delete_option( 'le_x_settings' );
delete_option( 'le_x_db_version' );
delete_transient( 'le_x_running' );
wp_clear_scheduled_hook( 'le_x_daily' );
