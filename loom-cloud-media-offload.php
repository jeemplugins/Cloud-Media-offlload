<?php
/**
 * Plugin Name:       Loom Cloud Media Offload
 * Plugin URI:        https://jeemplugins.com/cloud-media-offload
 * Description:       Offloads WordPress media library uploads to Amazon S3 (or S3-compatible storage), Google Drive, Dropbox, or Microsoft OneDrive over HTTPS only, verifies every file before serving it, and repairs broken links automatically.
 * Version:           1.4.1
 * Requires at least: 5.5
 * Requires PHP:      7.4
 * Author:            jeemplugins.com
 * Author URI:        https://jeemplugins.com
 * Contact:           jassim.mohammad@jeemplugins.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       loom-cloud-media-offload
 *
 * Copyright (C) 2026 Jassim Mohammad (jeemplugins.com).
 * Split licence: the PHP code is GPL v2 or later; all other files (CSS, JS,
 * images, documentation) and the plugin's name and brand are proprietary,
 * all rights reserved. See LICENSE.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CMO_VERSION', '1.4.1' );
define( 'CMO_MIN_PHP', '7.4' );
define( 'CMO_PLUGIN_FILE', __FILE__ );
define( 'CMO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CMO_PLUGIN_PAGE', 'https://jeemplugins.com/cloud-media-offload' );
define( 'CMO_SUPPORT_EMAIL', 'loomcloud.media@jeemplugins.com' );

if ( version_compare( PHP_VERSION, CMO_MIN_PHP, '<' ) ) {
	// Do not load code this PHP version cannot run; explain on the admin screens.
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Loom Cloud Media Offload needs PHP 7.4 or higher and is not running. Please ask your host to upgrade PHP.', 'loom-cloud-media-offload' ) . '</p></div>';
		}
	);
	return;
}

require_once CMO_PLUGIN_DIR . 'includes/class-http.php';
require_once CMO_PLUGIN_DIR . 'includes/class-logger.php';
require_once CMO_PLUGIN_DIR . 'includes/class-encryption.php';
require_once CMO_PLUGIN_DIR . 'includes/class-s3-signer.php';
require_once CMO_PLUGIN_DIR . 'includes/class-verifier.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/interface-provider.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/abstract-provider.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-s3.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-google-drive.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-dropbox.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-onedrive.php';
require_once CMO_PLUGIN_DIR . 'includes/class-settings.php';
require_once CMO_PLUGIN_DIR . 'includes/class-oauth-handler.php';
require_once CMO_PLUGIN_DIR . 'includes/class-media-offload.php';
require_once CMO_PLUGIN_DIR . 'includes/class-repair.php';
require_once CMO_PLUGIN_DIR . 'includes/class-integrity.php';
require_once CMO_PLUGIN_DIR . 'includes/class-backup.php';
require_once CMO_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once CMO_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'CMO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CMO_Plugin', 'deactivate' ) );

CMO_Plugin::instance();
