<?php
/**
 * Plugin bootstrap: wires up all the pieces on plugins_loaded, and handles
 * activation/deactivation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Plugin {

	/** @var CMO_Plugin|null */
	private static $instance = null;

	/** @return CMO_Plugin */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	public function init() {
		if ( function_exists( 'load_plugin_textdomain' ) ) {
			load_plugin_textdomain( 'cloud-media-offload', false, dirname( plugin_basename( CMO_PLUGIN_FILE ) ) . '/languages' );
		}

		new CMO_OAuth_Handler();

		$media_offload = new CMO_Media_Offload();
		$media_offload->register();

		if ( is_admin() ) {
			$admin_page = new CMO_Admin_Page();
			$admin_page->register();
		}
	}

	public static function activate() {
		if ( version_compare( PHP_VERSION, '5.6', '<' ) ) {
			deactivate_plugins( plugin_basename( CMO_PLUGIN_FILE ) );
			wp_die(
				esc_html__( 'Cloud Media Offload requires PHP 5.6 or higher. Please ask your host to upgrade PHP, then reactivate the plugin.', 'cloud-media-offload' ),
				esc_html__( 'Plugin Activation Error', 'cloud-media-offload' ),
				array( 'back_link' => true )
			);
		}

		if ( false === get_option( CMO_Settings::OPTION_KEY, false ) ) {
			update_option( CMO_Settings::OPTION_KEY, CMO_Settings::defaults() );
		}
	}

	public static function deactivate() {
		// Intentionally left blank. Settings and offloaded-file records are
		// only removed on uninstall, so deactivating and reactivating is safe.
	}
}
