<?php
/**
 * Plugin bootstrap: wires up all the pieces on plugins_loaded, handles
 * activation/deactivation, and runs one-time upgrade steps.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Plugin {

	const VERSION_OPTION  = 'cmo_version';
	const BACKFILL_OPTION = 'cmo_index_backfill_cursor';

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
		new CMO_OAuth_Handler();
		CMO_Media_Offload::instance()->register();
		CMO_Repair::instance()->register();
		CMO_Integrity::register();
		CMO_Backup::register();

		if ( is_admin() ) {
			( new CMO_Admin_Page() )->register();
			add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
		}
	}

	/**
	 * @return bool Whether this server can run the plugin.
	 */
	public static function requirements_met() {
		return version_compare( PHP_VERSION, CMO_MIN_PHP, '>=' )
			&& extension_loaded( 'openssl' )
			&& in_array( 'aes-256-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
	}

	public static function activate() {
		if ( ! self::requirements_met() ) {
			deactivate_plugins( plugin_basename( CMO_PLUGIN_FILE ) );
			wp_die(
				esc_html(
					sprintf(
						/* translators: %s: minimum PHP version */
						__( 'Loom Cloud Media Offload requires PHP %s or higher with the OpenSSL extension (AES-256-GCM). Please ask your host to upgrade PHP, then reactivate the plugin.', 'loom-cloud-media-offload' ),
						CMO_MIN_PHP
					)
				),
				esc_html__( 'Plugin Activation Error', 'loom-cloud-media-offload' ),
				array( 'back_link' => true )
			);
		}

		if ( false === get_option( CMO_Settings::OPTION_KEY, false ) ) {
			add_option( CMO_Settings::OPTION_KEY, CMO_Settings::defaults() );
		}
		CMO_Repair::schedule();
		CMO_Integrity::schedule();
		if ( ! CMO_Media_Offload::records_signed() && 0 === CMO_Repair::instance()->stats()['offloaded'] ) {
			CMO_Media_Offload::mark_records_signed(); // Nothing to sign on a fresh install.
		}
	}

	public static function deactivate() {
		// Settings and offload records stay, so reactivating is safe. Only
		// the scheduled health check is removed.
		CMO_Repair::unschedule();
		CMO_Integrity::unschedule();
	}

	/**
	 * One-time steps when upgrading from an older version, plus finishing
	 * the lookup-index backfill in small slices on later admin requests.
	 */
	public static function maybe_upgrade() {
		$installed = (string) get_option( self::VERSION_OPTION, '1.0.0' );

		if ( version_compare( $installed, CMO_VERSION, '<' ) ) {
			CMO_Settings::migrate_encryption();
			CMO_Repair::schedule();
			CMO_Integrity::schedule();
			if ( version_compare( $installed, '1.1.0', '<' ) ) {
				update_option( self::BACKFILL_OPTION, 0, false );
			}
			update_option( self::VERSION_OPTION, CMO_VERSION );
			// New code is on disk: check it against its checksum list.
			CMO_Integrity::run();
		}

		// Sign records saved before 1.3 (once; the marker is a file so a
		// database-only attacker cannot restart this pass).
		if ( ! CMO_Media_Offload::records_signed() && false === get_option( self::BACKFILL_OPTION, false ) ) {
			update_option( self::BACKFILL_OPTION, 0, false );
		}

		$cursor = get_option( self::BACKFILL_OPTION, false );
		if ( false !== $cursor ) {
			self::backfill_index( (int) $cursor );
		}
	}

	/**
	 * Re-saves older records so they get the content-rewrite index, the
	 * health flag and (since 1.3) a signature.
	 *
	 * @param int $cursor
	 */
	private static function backfill_index( $cursor ) {
		$media = CMO_Media_Offload::instance();
		$ids   = CMO_Repair::instance()->next_ids( $cursor, 200, true );
		foreach ( $ids as $attachment_id ) {
			$record = $media->get_record( $attachment_id );
			if ( $record ) {
				$media->save_record( $attachment_id, $record );
			}
			$cursor = $attachment_id;
		}
		if ( count( $ids ) < 200 ) {
			delete_option( self::BACKFILL_OPTION );
			CMO_Media_Offload::mark_records_signed();
		} else {
			update_option( self::BACKFILL_OPTION, $cursor, false );
		}
	}
}
