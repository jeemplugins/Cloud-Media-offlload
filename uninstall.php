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

foreach ( array( 'cmo_settings', 'cmo_log', 'cmo_version', 'cmo_health_cursor', 'cmo_index_backfill_cursor', 'cmo_integrity' ) as $cmo_option ) {
	delete_option( $cmo_option );
}

wp_clear_scheduled_hook( 'cmo_health_check' );
wp_clear_scheduled_hook( 'cmo_integrity_check' );
wp_clear_scheduled_hook( 'cmo_backup_cleanup' );
delete_option( 'cmo_backup_job' );

// Backup zips and their folder.
$cmo_uploads    = wp_get_upload_dir();
$cmo_backup_dir = trailingslashit( $cmo_uploads['basedir'] ) . 'loom-cloud-media-offload-backups';
if ( is_dir( $cmo_backup_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
	( new WP_Filesystem_Direct( null ) )->delete( $cmo_backup_dir, true );
}

wp_delete_file( trailingslashit( WP_CONTENT_DIR ) . '.loom-cloud-media-offload-records-signed.php' );

foreach ( array( '_cmo_offload', '_cmo_file', '_cmo_health', '_cmo_pending' ) as $cmo_meta_key ) {
	delete_post_meta_by_key( $cmo_meta_key );
}

global $wpdb;

// Per-user notices and OAuth state transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_cmo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_cmo\\_%'" );
