<?php
/**
 * The Cloud Storage admin screen: menu registration, the settings-save
 * handler, AJAX endpoints ("Test connection", Health & Repair batches),
 * one-time notices, and asset loading. Markup lives in admin/views/.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Admin_Page {

	const PAGE_SLUG = 'loom-cloud-media-offload';

	/** @var string[] */
	const TABS = array( 'general', 's3', 'google_drive', 'dropbox', 'onedrive', 'tools' );

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_cmo_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_cmo_clear_log', array( $this, 'handle_clear_log' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_cmo_test_connection', array( $this, 'handle_test_connection' ) );
		add_action( 'wp_ajax_cmo_tools_batch', array( $this, 'handle_tools_batch' ) );
		add_action( 'wp_ajax_cmo_integrity_check', array( $this, 'handle_integrity_check' ) );
		add_action( 'admin_post_cmo_trust_records', array( $this, 'handle_trust_records' ) );
		add_action( 'wp_ajax_cmo_backup_start', array( $this, 'handle_backup_start' ) );
		add_action( 'wp_ajax_cmo_backup_step', array( $this, 'handle_backup_step' ) );
		add_action( 'admin_post_cmo_backup_download', array( $this, 'handle_backup_download' ) );
		add_action( 'admin_post_cmo_backup_delete', array( $this, 'handle_backup_delete' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CMO_PLUGIN_FILE ), array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ) );
	}

	/** @return string */
	public static function settings_url() {
		return add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'loom-cloud-media-offload' ) . '</a>' );
		return $links;
	}

	/**
	 * Documentation and support links under the plugin description.
	 *
	 * @param array  $meta
	 * @param string $file
	 * @return array
	 */
	public function row_meta( $meta, $file ) {
		if ( plugin_basename( CMO_PLUGIN_FILE ) !== $file ) {
			return $meta;
		}
		$meta[] = '<a href="' . esc_url( CMO_PLUGIN_PAGE . '/#docs' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'loom-cloud-media-offload' ) . '</a>';
		$meta[] = '<a href="' . esc_url( 'mailto:' . CMO_SUPPORT_EMAIL ) . '">' . esc_html__( 'Support', 'loom-cloud-media-offload' ) . '</a>';
		return $meta;
	}

	/**
	 * Support contact in the footer of the plugin's own screen only.
	 *
	 * @param string $text
	 * @return string
	 */
	public function footer_text( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . self::PAGE_SLUG !== $screen->id ) {
			return $text;
		}
		return sprintf(
			/* translators: 1: support e-mail link, 2: plugin page link */
			esc_html__( 'Need help? Email %1$s or read the guide at %2$s.', 'loom-cloud-media-offload' ),
			'<a href="' . esc_url( 'mailto:' . CMO_SUPPORT_EMAIL ) . '">' . esc_html( CMO_SUPPORT_EMAIL ) . '</a>',
			'<a href="' . esc_url( CMO_PLUGIN_PAGE ) . '" target="_blank" rel="noopener noreferrer">jeemplugins.com</a>'
		);
	}

	/* ---------------------------------------------------------------------
	 * One-time notices (kept server-side, so nothing a link can inject).
	 * ------------------------------------------------------------------- */

	/**
	 * @param string $type    success|info|warning|error.
	 * @param string $message Plain text.
	 */
	public static function add_notice( $type, $message ) {
		$key     = 'cmo_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		$notices = is_array( $notices ) ? $notices : array();

		$notices[] = array(
			'type'    => in_array( $type, array( 'success', 'info', 'warning', 'error' ), true ) ? $type : 'info',
			'message' => (string) $message,
		);
		set_transient( $key, $notices, 5 * MINUTE_IN_SECONDS );
	}

	/** @return array */
	public static function take_notices() {
		$key     = 'cmo_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		delete_transient( $key );
		return is_array( $notices ) ? $notices : array();
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------- */

	public function add_menu() {
		add_menu_page(
			__( 'Loom Cloud Media Offload', 'loom-cloud-media-offload' ),
			__( 'Loom Cloud', 'loom-cloud-media-offload' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-cloud',
			80
		);
	}

	/** @param string $hook */
	public function enqueue_assets( $hook ) {
		if ( 'upload.php' === $hook ) {
			wp_enqueue_style( 'cmo-admin', CMO_PLUGIN_URL . 'admin/assets/admin.css', array(), CMO_VERSION );
			return;
		}
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cmo-admin', CMO_PLUGIN_URL . 'admin/assets/admin.css', array(), CMO_VERSION );
		wp_enqueue_script( 'cmo-admin', CMO_PLUGIN_URL . 'admin/assets/admin.js', array(), CMO_VERSION, true );
		wp_localize_script(
			'cmo-admin',
			'cmoAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cmo_admin_ajax' ),
				'i18n'    => array(
					'testing'      => __( 'Testing...', 'loom-cloud-media-offload' ),
					'copied'       => __( 'Copied', 'loom-cloud-media-offload' ),
					'show'         => __( 'Show', 'loom-cloud-media-offload' ),
					'hide'         => __( 'Hide', 'loom-cloud-media-offload' ),
					'requestError' => __( 'The request failed. Check your connection and try again.', 'loom-cloud-media-offload' ),
					'saveFirst'    => __( 'You have unsaved changes. Save them first: the test uses the saved settings.', 'loom-cloud-media-offload' ),
					'running'      => __( 'Working... keep this page open.', 'loom-cloud-media-offload' ),
					'checking'     => __( 'Checking...', 'loom-cloud-media-offload' ),
					/* translators: 1: attachments processed, 2: total, 3: files added */
					'backupProgress' => __( 'Adding media: %1$d of %2$d attachments (%3$d files so far)', 'loom-cloud-media-offload' ),
					'backupPrep'     => __( 'Adding theme and settings...', 'loom-cloud-media-offload' ),
					'noChange'     => __( 'Checked just now. No change since the last check.', 'loom-cloud-media-offload' ),
					'saveFirstConnect' => __( 'You have unsaved changes. Save them first: Connect uses the saved app credentials.', 'loom-cloud-media-offload' ),
					'stopped'      => __( 'Stopped.', 'loom-cloud-media-offload' ),
					/* translators: 1: attachments processed, 2: total */
					'progress'     => __( '%1$d of about %2$d attachments checked', 'loom-cloud-media-offload' ),
					/* translators: 1: succeeded or fine, 2: repaired/moved, 3: failed */
					'summary'      => __( 'Done. %1$d fine, %2$d updated, %3$d need attention.', 'loom-cloud-media-offload' ),
				),
			)
		);
	}

	/** @return string */
	private function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $tab, self::TABS, true ) ? $tab : 'general';
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'loom-cloud-media-offload' ), 403 );
		}

		$active_tab = $this->current_tab();
		$settings   = CMO_Settings::get_settings();
		$notices    = self::take_notices();

		include CMO_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/* ---------------------------------------------------------------------
	 * Handlers
	 * ------------------------------------------------------------------- */

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'loom-cloud-media-offload' ), 403 );
		}
		check_admin_referer( 'cmo_save_settings' );

		$input  = ( isset( $_POST['cmo'] ) && is_array( $_POST['cmo'] ) ) ? wp_unslash( $_POST['cmo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field in update_settings().
		$errors = CMO_Settings::update_settings( $input );

		if ( $errors ) {
			foreach ( $errors as $error ) {
				self::add_notice( 'error', $error );
			}
			self::add_notice( 'warning', __( 'Other changes were saved; the fields listed above kept their previous values.', 'loom-cloud-media-offload' ) );
		} else {
			self::add_notice( 'success', __( 'Settings saved.', 'loom-cloud-media-offload' ) );
		}

		$settings = CMO_Settings::get_settings();
		if ( isset( $input['general_form'] ) && '' !== $settings['active_provider'] && ! CMO_Settings::is_connected( $settings['active_provider'] ) ) {
			self::add_notice(
				'warning',
				sprintf(
					/* translators: %s: provider name */
					__( '%s is selected but not connected yet, so new uploads will stay on this server until you connect it.', 'loom-cloud-media-offload' ),
					CMO_Settings::label( $settings['active_provider'] )
				)
			);
		}

		$tab = isset( $_POST['cmo_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['cmo_active_tab'] ) ) : 'general';
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => in_array( $tab, self::TABS, true ) ? $tab : 'general',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'loom-cloud-media-offload' ), 403 );
		}
		check_admin_referer( 'cmo_clear_log' );
		CMO_Logger::clear();
		self::add_notice( 'success', __( 'Activity log cleared.', 'loom-cloud-media-offload' ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'tools',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private function check_ajax() {
		if ( ! check_ajax_referer( 'cmo_admin_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page and try again.', 'loom-cloud-media-offload' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'loom-cloud-media-offload' ) ), 403 );
		}
	}

	public function handle_test_connection() {
		$this->check_ajax();

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check_ajax().
		if ( ! in_array( $provider, CMO_Settings::PROVIDERS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown storage provider.', 'loom-cloud-media-offload' ) ) );
		}

		$result = CMO_Repair::self_test( $provider );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connection works: a test image was uploaded, loaded from its public HTTPS link, and removed.', 'loom-cloud-media-offload' ) ) );
	}

	public function handle_integrity_check() {
		$this->check_ajax();
		$result = CMO_Integrity::run();
		wp_send_json_success(
			array(
				'status'  => $result['status'],
				'message' => CMO_Integrity::summary( $result ),
			)
		);
	}

	public function handle_backup_start() {
		$this->check_ajax();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check_ajax().
		$job = CMO_Backup::start(
			array(
				'media'    => ! empty( $_POST['media'] ),
				'theme'    => ! empty( $_POST['theme'] ),
				'settings' => ! empty( $_POST['settings'] ),
			)
		);
		// phpcs:enable
		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ) );
		}
		wp_send_json_success( self::backup_progress( $job ) );
	}

	public function handle_backup_step() {
		$this->check_ajax();
		$job = CMO_Backup::step();
		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ) );
		}
		wp_send_json_success( self::backup_progress( $job ) );
	}

	/**
	 * @param array $job
	 * @return array What the progress bar needs; never the file name.
	 */
	private static function backup_progress( array $job ) {
		return array(
			'status'    => $job['status'],
			'examined'  => (int) $job['examined'],
			'total'     => (int) $job['total'],
			'files'     => (int) $job['files'],
			'missing'   => (int) $job['missing_n'],
			'lowSpace'  => ! empty( $job['low_space'] ),
			'size'      => isset( $job['size'] ) ? size_format( (int) $job['size'] ) : '',
		);
	}

	public function handle_backup_download() {
		check_admin_referer( 'cmo_backup_download' );
		CMO_Backup::send( isset( $_GET['part'] ) ? absint( $_GET['part'] ) : 0 );
	}

	public function handle_backup_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'loom-cloud-media-offload' ), 403 );
		}
		check_admin_referer( 'cmo_backup_delete' );
		CMO_Backup::delete();
		self::add_notice( 'success', __( 'Backup deleted.', 'loom-cloud-media-offload' ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'tools',
				),
				admin_url( 'admin.php' )
			) . '#cmo-backup'
		);
		exit;
	}

	public function handle_trust_records() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'loom-cloud-media-offload' ), 403 );
		}
		check_admin_referer( 'cmo_trust_records' );
		$count = CMO_Media_Offload::instance()->trust_all_records();
		/* translators: %d: number of records */
		self::add_notice( 'success', sprintf( __( '%d media records re-signed. Their stored addresses are now trusted again.', 'loom-cloud-media-offload' ), $count ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'tools',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_tools_batch() {
		$this->check_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check_ajax().
		$task   = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$cursor = isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0;
		// phpcs:enable

		if ( ! in_array( $task, CMO_Repair::TASKS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown task.', 'loom-cloud-media-offload' ) ) );
		}
		$settings = CMO_Settings::get_settings();
		if ( 'offload' === $task && ( '' === $settings['active_provider'] || ! CMO_Settings::is_connected( $settings['active_provider'] ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose and connect a storage provider on the General tab first.', 'loom-cloud-media-offload' ) ) );
		}

		$result          = CMO_Repair::instance()->batch( $task, $cursor );
		$result['stats'] = CMO_Repair::instance()->stats();
		wp_send_json_success( $result );
	}
}
