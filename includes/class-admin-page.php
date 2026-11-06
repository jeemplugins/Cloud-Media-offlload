<?php
/**
 * The Settings > Cloud Storage admin screen: menu registration, the
 * settings-save handler, the AJAX "Test Connection" endpoint, and asset
 * loading. Markup lives in admin/views/settings-page.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Admin_Page {

	const PAGE_SLUG = 'cloud-media-offload';

	/** @var array */
	private $tabs = array( 'general', 's3', 'google_drive', 'dropbox', 'onedrive' );

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_cmo_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_cmo_test_connection', array( $this, 'handle_test_connection' ) );
	}

	public function add_menu() {
		add_menu_page(
			__( 'Cloud Media Offload', 'cloud-media-offload' ),
			__( 'Cloud Storage', 'cloud-media-offload' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-cloud',
			80
		);
	}

	/** @param string $hook */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cmo-admin', CMO_PLUGIN_URL . 'admin/assets/admin.css', array(), CMO_VERSION );
		wp_enqueue_script( 'cmo-admin', CMO_PLUGIN_URL . 'admin/assets/admin.js', array(), CMO_VERSION, true );
		wp_localize_script( 'cmo-admin', 'cmoAdmin', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cmo_test_connection' ),
			'i18n'    => array(
				'testing' => __( 'Testing...', 'cloud-media-offload' ),
				'test'    => __( 'Test Connection', 'cloud-media-offload' ),
				'copied'  => __( 'Copied', 'cloud-media-offload' ),
				'copy'    => __( 'Copy', 'cloud-media-offload' ),
				'show'    => __( 'Show', 'cloud-media-offload' ),
				'hide'    => __( 'Hide', 'cloud-media-offload' ),
			),
		) );
	}

	/** @return string */
	private function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		return in_array( $tab, $this->tabs, true ) ? $tab : 'general';
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cloud-media-offload' ) );
		}
		check_admin_referer( 'cmo_save_settings' );

		$input = ( isset( $_POST['cmo'] ) && is_array( $_POST['cmo'] ) ) ? wp_unslash( $_POST['cmo'] ) : array();
		CMO_Settings::update_settings( $input );

		$tab = isset( $_POST['cmo_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['cmo_active_tab'] ) ) : 'general';
		if ( ! in_array( $tab, $this->tabs, true ) ) {
			$tab = 'general';
		}

		$redirect = add_query_arg( array(
			'page'      => self::PAGE_SLUG,
			'tab'       => $tab,
			'cmo_saved' => '1',
		), admin_url( 'admin.php' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_test_connection() {
		check_ajax_referer( 'cmo_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'cloud-media-offload' ) ) );
		}

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		if ( ! in_array( $provider, array( 's3', 'google_drive', 'dropbox', 'onedrive' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown storage provider.', 'cloud-media-offload' ) ) );
		}

		$provider_obj = CMO_Settings::get_provider( $provider );
		if ( is_wp_error( $provider_obj ) ) {
			wp_send_json_error( array( 'message' => $provider_obj->get_error_message() ) );
		}

		$result = $provider_obj->test_connection();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connection successful.', 'cloud-media-offload' ) ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cloud-media-offload' ) );
		}

		$active_tab = $this->current_tab();
		$settings   = CMO_Settings::get_settings();

		include CMO_PLUGIN_DIR . 'admin/views/settings-page.php';
	}
}
