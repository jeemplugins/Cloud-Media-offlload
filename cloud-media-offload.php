<?php
/**
 * Plugin Name:       Cloud Media Offload
 * Plugin URI:        https://example.com/cloud-media-offload
 * Description:       Offloads WordPress media library uploads to Amazon S3 (or S3-compatible storage), Google Drive, Dropbox, or Microsoft OneDrive.
 * Version:           1.0.0
 * Requires at least: 5.0
 * Requires PHP:      5.6
 * Author:            Your Name
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cloud-media-offload
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CMO_VERSION', '1.0.0' );
define( 'CMO_PLUGIN_FILE', __FILE__ );
define( 'CMO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once CMO_PLUGIN_DIR . 'includes/class-encryption.php';
require_once CMO_PLUGIN_DIR . 'includes/class-s3-signer.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/interface-provider.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-s3.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-google-drive.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-dropbox.php';
require_once CMO_PLUGIN_DIR . 'includes/providers/class-provider-onedrive.php';
require_once CMO_PLUGIN_DIR . 'includes/class-settings.php';
require_once CMO_PLUGIN_DIR . 'includes/class-oauth-handler.php';
require_once CMO_PLUGIN_DIR . 'includes/class-media-offload.php';
require_once CMO_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once CMO_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'CMO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CMO_Plugin', 'deactivate' ) );

CMO_Plugin::instance();
