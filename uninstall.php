<?php
/**
 * Fires only when the plugin is deleted from Plugins > Installed Plugins
 * (never on simple deactivation). Removes plugin settings and per-attachment
 * offload records. Files already uploaded to the cloud provider are left in
 * place, since the plugin no longer has a way to reach them once its own
 * settings are gone and account details cannot be safely inferred.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'cmo_settings' );

global $wpdb;
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_cmo_offload' ) );
