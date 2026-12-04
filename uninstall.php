<?php
/**
 * Fires only when the plugin is deleted from Plugins > Installed Plugins
 * (never on simple deactivation). Removes plugin settings, logs, scheduled
 * events and per-attachment records.
 *
 * Files already uploaded to the cloud provider are left in place. Before
 * deleting the plugin, use Health & Repair > "Copy files back to this
 * server" if local copies were removed, or the site will lose those files.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'cmo_settings', 'cmo_log', 'cmo_version', 'cmo_health_cursor', 'cmo_index_backfill_cursor' ) as $cmo_option ) {
	delete_option( $cmo_option );
}

wp_clear_scheduled_hook( 'cmo_health_check' );

global $wpdb;
foreach ( array( '_cmo_offload', '_cmo_file', '_cmo_health', '_cmo_pending' ) as $cmo_meta_key ) {
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $cmo_meta_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_query_meta_key
}

// Per-user notices and OAuth state transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_cmo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_cmo\\_%'" );
