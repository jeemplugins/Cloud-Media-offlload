<?php
/**
 * Wires the plugin into the media library lifecycle.
 *
 * - Uploads new files (original, every generated size, and the pre-scaling
 *   "original_image") to the active provider, or moves them from the
 *   provider they are on now.
 * - Verifies each cloud URL over HTTPS before the site switches to it, and
 *   only deletes local copies once every file is verified.
 * - Serves the cloud URL, and falls back to the local copy for any file whose
 *   cloud copy is marked broken, so a storage problem does not break pages.
 * - Rewrites old upload URLs inside post content at render time.
 * - Keeps the cloud copy in sync when images are edited or regenerated.
 *
 * Per-attachment record (post meta `_cmo_offload`):
 *   array(
 *     'version'   => 2,
 *     'provider'  => 's3',
 *     'offloaded' => 1700000000,
 *     'files'     => array(
 *       '2024/05/a.jpg' => array( 'id' => ..., 'url' => 'https://...', 'status' => 'ok|broken|unverified', 'checked' => ts, 'error' => '' ),
 *     ),
 *   )
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Media_Offload {

	const META_KEY     = '_cmo_offload';
	const INDEX_KEY    = '_cmo_file';
	const HEALTH_KEY   = '_cmo_health';
	const PENDING_KEY  = '_cmo_pending';
	const MAX_ATTEMPTS = 5;

	/** @var CMO_Media_Offload|null */
	private static $instance = null;

	/** @var array<int,bool> Attachments being processed (recursion guard). */
	private $busy = array();

	/** @var array<string,int> rel path => attachment ID (0 = not offloaded). */
	private $path_cache = array();

	/** @return CMO_Media_Offload */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register() {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_metadata_generated' ), 999, 2 );
		add_filter( 'wp_update_attachment_metadata', array( $this, 'on_metadata_updated' ), 999, 2 );
		add_filter( 'wp_get_attachment_url', array( $this, 'filter_attachment_url' ), 99, 2 );
		add_filter( 'wp_get_original_image_url', array( $this, 'filter_original_image_url' ), 99, 2 );
		add_filter( 'image_downsize', array( $this, 'filter_image_downsize' ), 10, 3 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_image_srcset' ), 99, 5 );
		add_action( 'delete_attachment', array( $this, 'on_attachment_deleted' ) );
		add_filter( 'wp_unique_filename', array( $this, 'unique_filename' ), 10, 4 );
		add_filter( 'wp_resource_hints', array( $this, 'resource_hints' ), 10, 2 );

		$content_filters = (array) apply_filters( 'cmo_content_filters', array( 'the_content', 'the_excerpt', 'widget_text_content', 'widget_block_content' ) );
		foreach ( $content_filters as $filter ) {
			// After blocks (9) and shortcodes (11, added earlier), before
			// wp_filter_content_tags (12) adds srcset.
			add_filter( $filter, array( $this, 'filter_content' ), 11 );
		}

		add_filter( 'manage_upload_columns', array( $this, 'add_storage_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_storage_column' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'render_bulk_action_notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/* ---------------------------------------------------------------------
	 * Records and paths
	 * ------------------------------------------------------------------- */

	/**
	 * @param int $attachment_id
	 * @return array Normalised record, or array() when the attachment is local.
	 */
	public function get_record( $attachment_id ) {
		$data = $this->get_record_raw( $attachment_id );
		if ( ! $data ) {
			return array();
		}
		if ( ! $this->signature_ok( $data ) ) {
			$this->flag_tampered( $attachment_id );
			return array();
		}
		return $data;
	}

	/**
	 * The stored record without signature checks. Only for re-signing after
	 * an administrator chose to trust the current records.
	 *
	 * @param int $attachment_id
	 * @return array
	 */
	public function get_record_raw( $attachment_id ) {
		$data = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $data ) || empty( $data['provider'] ) || empty( $data['files'] ) || ! is_array( $data['files'] ) ) {
			return array();
		}
		foreach ( $data['files'] as $rel => $file ) {
			if ( ! is_array( $file ) || empty( $file['url'] ) ) {
				unset( $data['files'][ $rel ] );
				continue;
			}
			// 1.0.x records have no status: they were never verified.
			$data['files'][ $rel ] = array_merge(
				array(
					'id'      => '',
					'status'  => 'unverified',
					'checked' => 0,
					'error'   => '',
				),
				$file
			);
		}
		return $data['files'] ? $data : array();
	}

	/**
	 * Saves a record and refreshes the lookup index and health flag.
	 *
	 * @param int   $attachment_id
	 * @param array $record
	 */
	public function save_record( $attachment_id, array $record ) {
		$record['version'] = 3;
		$record['sig']     = self::sign( $record );
		update_post_meta( $attachment_id, self::META_KEY, $record );

		delete_post_meta( $attachment_id, self::INDEX_KEY );
		$broken = false;
		foreach ( $record['files'] as $rel => $file ) {
			add_post_meta( $attachment_id, self::INDEX_KEY, (string) $rel );
			$this->path_cache[ (string) $rel ] = (int) $attachment_id;
			if ( 'broken' === $file['status'] ) {
				$broken = true;
			}
		}
		update_post_meta( $attachment_id, self::HEALTH_KEY, $broken ? 'broken' : 'ok' );
	}

	/* ---------------------------------------------------------------------
	 * Record signatures (tamper protection)
	 * ------------------------------------------------------------------- */

	/**
	 * Signature over the parts of a record that decide what is served and
	 * deleted: the provider and each file's path, cloud ID and URL. Status
	 * fields change on every health check and are not signed.
	 *
	 * @param array $record
	 * @return string
	 */
	public static function sign( array $record ) {
		$files = array();
		foreach ( (array) $record['files'] as $rel => $file ) {
			$files[] = array( (string) $rel, (string) ( isset( $file['id'] ) ? $file['id'] : '' ), (string) ( isset( $file['url'] ) ? $file['url'] : '' ) );
		}
		usort(
			$files,
			function ( $a, $b ) {
				return strcmp( $a[0], $b[0] );
			}
		);
		return CMO_Encryption::mac( wp_json_encode( array( (string) $record['provider'], $files ) ), 'records/v1' );
	}

	/**
	 * @param array $record Raw record.
	 * @return bool
	 */
	private function signature_ok( array $record ) {
		if ( empty( $record['sig'] ) || ! is_string( $record['sig'] ) ) {
			// Unsigned records are only accepted until the one-time signing
			// pass after upgrading to 1.3 has finished.
			return ! self::records_signed();
		}
		return hash_equals( self::sign( $record ), $record['sig'] );
	}

	/**
	 * @param int $attachment_id
	 */
	private function flag_tampered( $attachment_id ) {
		if ( 'tampered' === get_post_meta( $attachment_id, self::HEALTH_KEY, true ) ) {
			return;
		}
		update_post_meta( $attachment_id, self::HEALTH_KEY, 'tampered' );
		CMO_Logger::log( 'error', __( 'This file\'s storage record was changed outside the plugin (signature check failed). It is served from this server and will not be deleted from the cloud. Check it, then use "Trust current records" if the change was intended.', 'loom-cloud-media-offload' ), $attachment_id );
	}

	/**
	 * Marks that every record has been signed. Kept as a file, not in the
	 * database, so an attacker who can only edit the database cannot reopen
	 * the "unsigned records are accepted" path. The location comes from the
	 * WP_CONTENT_DIR constant: the uploads folder would not do, because its
	 * location is the `upload_path` option, which lives in the database.
	 *
	 * @return string
	 */
	private static function signed_marker_path() {
		return trailingslashit( WP_CONTENT_DIR ) . '.loom-cloud-media-offload-records-signed.php';
	}

	/** @return bool */
	public static function records_signed() {
		return file_exists( self::signed_marker_path() );
	}

	/** @return bool Whether the marker was written. */
	public static function mark_records_signed() {
		$written = CMO_Provider_Base::filesystem()->put_contents( self::signed_marker_path(), "<?php // Loom Cloud Media Offload: all media records are signed.\n" );
		if ( ! $written ) {
			CMO_Logger::log(
				'error',
				/* translators: %s: file path */
				sprintf( __( 'Could not write %s. Until it exists, media records saved before version 1.3 are accepted without a signature. Make the wp-content folder writable for the web server, then load any admin page.', 'loom-cloud-media-offload' ), self::signed_marker_path() )
			);
		}
		return (bool) $written;
	}

	/** Test and uninstall helper. */
	public static function clear_signed_marker() {
		if ( file_exists( self::signed_marker_path() ) ) {
			wp_delete_file( self::signed_marker_path() );
		}
	}

	/**
	 * Re-signs every record as it is stored now. Only for administrators who
	 * have checked the records (for example after changing wp-config salts).
	 *
	 * @return int Number of records re-signed.
	 */
	public function trust_all_records() {
		$count  = 0;
		$cursor = 0;
		do {
			$ids = CMO_Repair::instance()->next_ids( $cursor, 200, true );
			foreach ( $ids as $attachment_id ) {
				$cursor = $attachment_id;
				$record = $this->get_record_raw( $attachment_id );
				if ( $record ) {
					$this->save_record( $attachment_id, $record );
					$count++;
				}
			}
		} while ( count( $ids ) === 200 );
		self::mark_records_signed();
		CMO_Logger::log(
			'warning',
			/* translators: %d: number of records */
			sprintf( __( 'An administrator trusted and re-signed %d media records.', 'loom-cloud-media-offload' ), $count )
		);
		return $count;
	}

	/**
	 * @param int $attachment_id
	 */
	public function forget_record( $attachment_id ) {
		delete_post_meta( $attachment_id, self::META_KEY );
		delete_post_meta( $attachment_id, self::INDEX_KEY );
		delete_post_meta( $attachment_id, self::HEALTH_KEY );
	}

	/** @return array{basedir:string,baseurl:string} */
	private function upload_dir() {
		$dir = wp_get_upload_dir();
		return array(
			'basedir' => untrailingslashit( str_replace( '\\', '/', $dir['basedir'] ) ),
			'baseurl' => untrailingslashit( $dir['baseurl'] ),
		);
	}

	/**
	 * @param int $attachment_id
	 * @return string Main file path relative to the uploads folder.
	 */
	public function main_rel( $attachment_id ) {
		$file = str_replace( '\\', '/', (string) get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$base = $this->upload_dir()['basedir'] . '/';
		if ( 0 === strpos( $file, $base ) ) {
			$file = substr( $file, strlen( $base ) );
		}
		return CMO_Provider_Base::clean_path( $file );
	}

	/**
	 * Every file that belongs to an attachment, relative to the uploads folder.
	 *
	 * @param int        $attachment_id
	 * @param array|null $metadata
	 * @return string[] Main file first.
	 */
	public function attachment_files( $attachment_id, $metadata = null ) {
		$main = $this->main_rel( $attachment_id );
		if ( '' === $main ) {
			return array();
		}
		if ( ! is_array( $metadata ) ) {
			$metadata = wp_get_attachment_metadata( $attachment_id );
			$metadata = is_array( $metadata ) ? $metadata : array();
		}
		$dir   = dirname( $main );
		$dir   = '.' === $dir ? '' : $dir . '/';
		$files = array( $main );

		if ( ! empty( $metadata['original_image'] ) ) {
			$files[] = $dir . wp_basename( $metadata['original_image'] );
		}
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $dir . wp_basename( $size['file'] );
				}
			}
		}
		return array_values( array_unique( $files ) );
	}

	/**
	 * @param string $rel
	 * @return string
	 */
	public function local_path( $rel ) {
		return $this->upload_dir()['basedir'] . '/' . CMO_Provider_Base::clean_path( $rel );
	}

	/**
	 * @param string $rel
	 * @return string
	 */
	public function local_url( $rel ) {
		return $this->upload_dir()['baseurl'] . '/' . CMO_Provider_Base::clean_path( $rel );
	}

	/**
	 * @param string $local_path
	 * @param int    $attachment_id
	 * @return string
	 */
	private function mime_for( $local_path, $attachment_id ) {
		$type = wp_check_filetype( wp_basename( $local_path ) );
		if ( ! empty( $type['type'] ) ) {
			return $type['type'];
		}
		$post_mime = get_post_mime_type( $attachment_id );
		return $post_mime ? $post_mime : 'application/octet-stream';
	}

	/**
	 * @param array $files Record files.
	 * @return bool
	 */
	private static function all_ok( array $files ) {
		foreach ( $files as $file ) {
			if ( 'ok' !== $file['status'] ) {
				return false;
			}
		}
		return ! empty( $files );
	}

	/**
	 * Attachments, other than $exclude_id, whose offloaded files include $rel.
	 * Read straight from the database so it is never stale.
	 *
	 * @param string $rel
	 * @param int    $exclude_id
	 * @return int[]
	 */
	public function path_owners( $rel, $exclude_id = 0 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s AND post_id <> %d", self::INDEX_KEY, $rel, (int) $exclude_id ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * WordPress makes upload names unique by looking at the local folder only.
	 * Once local copies are deleted, a new "logo.png" would get the same path
	 * (and cloud address) as an offloaded "logo.png" and overwrite it. Count
	 * offloaded files as taken so the new upload becomes "logo-1.png".
	 *
	 * @param string        $filename
	 * @param string        $ext
	 * @param string        $dir
	 * @param callable|null $unique_filename_callback
	 * @return string
	 */
	public function unique_filename( $filename, $ext = '', $dir = '', $unique_filename_callback = null ) {
		if ( $unique_filename_callback || '' === (string) $dir ) {
			return $filename;
		}
		$base = $this->upload_dir()['basedir'];
		$dir  = untrailingslashit( str_replace( '\\', '/', (string) $dir ) );
		if ( $dir !== $base && 0 !== strpos( $dir . '/', $base . '/' ) ) {
			return $filename;
		}
		$rel_dir = CMO_Provider_Base::clean_path( substr( $dir, strlen( $base ) ) );
		$prefix  = '' === $rel_dir ? '' : $rel_dir . '/';

		$info      = pathinfo( $filename );
		$name      = $info['filename'];
		$extension = isset( $info['extension'] ) && '' !== $info['extension'] ? '.' . $info['extension'] : '';
		$candidate = $filename;

		for ( $number = 1; $number < 10000; $number++ ) {
			if ( ! $this->path_owners( $prefix . $candidate ) && ! file_exists( $dir . '/' . $candidate ) ) {
				break;
			}
			$candidate = $name . '-' . $number . $extension;
		}
		return $candidate;
	}

	/* ---------------------------------------------------------------------
	 * Offloading
	 * ------------------------------------------------------------------- */

	/**
	 * Uploads (or moves) an attachment's files to a provider.
	 *
	 * Safe by construction: the site keeps using the old location until the
	 * new copies are uploaded and verified; a failed transfer is rolled back
	 * without touching files the previous record still points to.
	 *
	 * @param int   $attachment_id
	 * @param array $args {
	 *     @type string     $provider     Target provider; defaults to the active one.
	 *     @type array|null $metadata     Attachment metadata, if already known.
	 *     @type bool       $only_missing Upload only files the record lacks.
	 * }
	 * @return true|WP_Error
	 */
	public function offload_attachment( $attachment_id, array $args = array() ) {
		$attachment_id = (int) $attachment_id;
		$settings      = CMO_Settings::get_settings();
		$args          = array_merge(
			array(
				'provider'     => $settings['active_provider'],
				'metadata'     => null,
				'only_missing' => false,
			),
			$args
		);
		$target        = (string) $args['provider'];

		if ( '' === $target ) {
			return new WP_Error( 'cmo_no_provider', __( 'No storage provider is active.', 'loom-cloud-media-offload' ) );
		}
		if ( ! CMO_Settings::is_connected( $target ) ) {
			return new WP_Error(
				'cmo_not_connected',
				/* translators: %s: provider name */
				sprintf( __( '%s is not connected.', 'loom-cloud-media-offload' ), CMO_Settings::label( $target ) )
			);
		}
		if ( ! empty( $this->busy[ $attachment_id ] ) ) {
			return new WP_Error( 'cmo_busy', __( 'This attachment is already being processed.', 'loom-cloud-media-offload' ) );
		}

		$provider = CMO_Settings::get_provider( $target );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$rels = $this->attachment_files( $attachment_id, $args['metadata'] );
		if ( ! $rels ) {
			return new WP_Error( 'cmo_no_file', __( 'This attachment has no file.', 'loom-cloud-media-offload' ) );
		}
		$main = $rels[0];

		$old       = $this->get_record( $attachment_id );
		$same      = $old && $old['provider'] === $target;
		$old_store = null;
		if ( $old ) {
			$old_store = $same ? $provider : CMO_Settings::get_provider( $old['provider'] );
			if ( is_wp_error( $old_store ) ) {
				$old_store = null;
			}
		}

		$todo = $rels;
		if ( $same && $args['only_missing'] ) {
			$todo = array_values( array_diff( $rels, array_keys( $old['files'] ) ) );
		} elseif ( $old && ! $same ) {
			// Moving: take every file the old record holds (e.g. sizes kept
			// from earlier image edits that old posts may still reference).
			$todo = array_values( array_unique( array_merge( $rels, array_keys( $old['files'] ) ) ) );
		}
		if ( ! $todo ) {
			return true;
		}

		// Never write over a cloud file that belongs to another attachment.
		foreach ( $todo as $rel ) {
			if ( $this->path_owners( $rel, $attachment_id ) ) {
				return new WP_Error(
					'cmo_path_conflict',
					sprintf(
						/* translators: %s: file path */
						__( '%s is already used by another media file, so it was not uploaded (that would overwrite the other file). Rename the file and upload it again.', 'loom-cloud-media-offload' ),
						$rel
					)
				);
			}
		}

		$this->busy[ $attachment_id ] = true;

		$uploaded = array();
		$mimes    = array();
		$error    = null;

		foreach ( $todo as $rel ) {
			$local = $this->local_path( $rel );

			if ( ! is_file( $local ) ) {
				// Local copy gone (e.g. "delete local copy" was on): fetch it
				// from where it is stored now so it can be moved.
				if ( $old_store && ! empty( $old['files'][ $rel ]['id'] ) ) {
					$fetched = $old_store->download( $old['files'][ $rel ]['id'], $local );
					if ( is_wp_error( $fetched ) ) {
						$error = $fetched;
						break;
					}
				} elseif ( $rel === $main ) {
					$error = new WP_Error( 'cmo_missing_file', __( 'The file is missing on this server and has no cloud copy to copy from.', 'loom-cloud-media-offload' ) );
					break;
				} else {
					continue; // A size that was never generated on disk.
				}
			}

			$mimes[ $rel ] = $this->mime_for( $local, $attachment_id );
			$result        = $provider->upload( $local, $rel, $mimes[ $rel ] );
			if ( is_wp_error( $result ) ) {
				$error = $result;
				break;
			}

			$url = CMO_Http::force_https( $result['url'] );
			if ( ! CMO_Http::is_https( $url ) ) {
				$provider->delete( $result['id'] );
				$error = new WP_Error( 'cmo_insecure_url', __( 'The storage provider returned a non-HTTPS link, which is not allowed.', 'loom-cloud-media-offload' ) );
				break;
			}

			$uploaded[ $rel ] = array(
				'id'      => (string) $result['id'],
				'url'     => $url,
				'status'  => 'unverified',
				'checked' => 0,
				'error'   => '',
			);
		}

		if ( null === $error && ! $uploaded ) {
			$error = new WP_Error( 'cmo_nothing_uploaded', __( 'No files were found to upload.', 'loom-cloud-media-offload' ) );
		}

		if ( null !== $error ) {
			$this->roll_back( $provider, $uploaded, $same ? $old : array() );
			unset( $this->busy[ $attachment_id ] );
			return $error;
		}

		// Verify every new URL as an anonymous visitor would load it.
		$verify = (bool) apply_filters( 'cmo_verify_uploads', true, $attachment_id );
		foreach ( $uploaded as $rel => $file ) {
			if ( ! $verify ) {
				continue;
			}
			$check                       = CMO_Verifier::check( $file['url'], $mimes[ $rel ], $this->local_path( $rel ) );
			$uploaded[ $rel ]['status']  = is_wp_error( $check ) ? 'broken' : 'ok';
			$uploaded[ $rel ]['checked'] = time();
			$uploaded[ $rel ]['error']   = is_wp_error( $check ) ? $check->get_error_message() : '';
		}

		// Moving between providers: never swap a working location for a
		// broken one. Undo and keep serving from where the files are now.
		if ( $old && ! $same && ! self::all_ok( $uploaded ) ) {
			$first = reset( $uploaded );
			foreach ( $uploaded as $file ) {
				if ( 'broken' === $file['status'] ) {
					$first = $file;
					break;
				}
			}
			$this->roll_back( $provider, $uploaded, array() );
			unset( $this->busy[ $attachment_id ] );
			return new WP_Error(
				'cmo_verify_failed',
				sprintf(
					/* translators: 1: provider name, 2: reason */
					__( 'Uploaded to %1$s, but the files are not publicly reachable over HTTPS, so the attachment stays where it is. %2$s', 'loom-cloud-media-offload' ),
					CMO_Settings::label( $target ),
					$first['error']
				)
			);
		}

		$files  = $same ? array_merge( $old['files'], $uploaded ) : $uploaded;
		$record = array(
			'provider'  => $target,
			'offloaded' => time(),
			'files'     => $files,
		);
		$this->save_record( $attachment_id, $record );
		delete_post_meta( $attachment_id, self::PENDING_KEY );

		// Remove superseded cloud copies, now that the new ones are live.
		if ( $old && $old_store ) {
			foreach ( $old['files'] as $rel => $file ) {
				if ( empty( $file['id'] ) || ! isset( $uploaded[ $rel ] ) ) {
					continue;
				}
				// Same provider: only when re-uploading produced a new handle
				// (e.g. a new Drive file ID) and the new copy works.
				if ( $same && ( $uploaded[ $rel ]['id'] === $file['id'] || 'ok' !== $uploaded[ $rel ]['status'] ) ) {
					continue;
				}
				$old_store->delete( $file['id'] );
			}
		}

		$broken = array_filter(
			$uploaded,
			function ( $file ) {
				return 'broken' === $file['status'];
			}
		);
		if ( $broken ) {
			$first = reset( $broken );
			CMO_Logger::log(
				'warning',
				sprintf(
					/* translators: 1: number of files, 2: provider, 3: reason */
					__( '%1$d file(s) uploaded to %2$s are not publicly reachable yet; the local copy is served instead. %3$s', 'loom-cloud-media-offload' ),
					count( $broken ),
					CMO_Settings::label( $target ),
					$first['error']
				),
				$attachment_id
			);
		} else {
			CMO_Logger::log(
				'info',
				sprintf(
					/* translators: 1: number of files, 2: provider */
					__( '%1$d file(s) offloaded to %2$s and verified over HTTPS.', 'loom-cloud-media-offload' ),
					count( $uploaded ),
					CMO_Settings::label( $target )
				),
				$attachment_id
			);
		}

		$this->maybe_delete_local( $attachment_id );

		unset( $this->busy[ $attachment_id ] );
		return true;
	}

	/**
	 * Deletes uploaded objects after a failed transfer, except ones the
	 * previous record still references (an overwrite at the same S3 key or
	 * Dropbox path must not delete the file the site is still using).
	 *
	 * @param CMO_Provider_Interface $provider
	 * @param array                  $uploaded
	 * @param array                  $keep_record
	 */
	private function roll_back( $provider, array $uploaded, array $keep_record ) {
		$keep = array();
		if ( $keep_record ) {
			foreach ( $keep_record['files'] as $file ) {
				$keep[] = (string) $file['id'];
			}
		}
		foreach ( $uploaded as $file ) {
			if ( ! in_array( $file['id'], $keep, true ) ) {
				$provider->delete( $file['id'] );
			}
		}
	}

	/**
	 * Removes local copies when the setting is on and every cloud copy has
	 * been verified. Never deletes a file whose cloud copy is unverified or
	 * broken, so the site always has something to serve.
	 *
	 * @param int $attachment_id
	 */
	public function maybe_delete_local( $attachment_id ) {
		$settings = CMO_Settings::get_settings();
		$record   = $this->get_record( $attachment_id );
		if ( empty( $settings['delete_local'] ) || ! $record || ! self::all_ok( $record['files'] ) ) {
			return;
		}
		if ( ! (bool) apply_filters( 'cmo_delete_local_copy', true, $attachment_id, $record ) ) {
			return;
		}
		foreach ( array_keys( $record['files'] ) as $rel ) {
			$local = $this->local_path( $rel );
			if ( is_file( $local ) ) {
				wp_delete_file( $local );
			}
		}
	}

	/**
	 * @param array $metadata
	 * @param int   $attachment_id
	 * @return array
	 */
	public function on_metadata_generated( $metadata, $attachment_id ) {
		if ( ! is_array( $metadata ) ) {
			return $metadata;
		}
		$settings = CMO_Settings::get_settings();
		if ( '' === $settings['active_provider'] ) {
			return $metadata;
		}

		$result = $this->offload_attachment( $attachment_id, array( 'metadata' => $metadata ) );
		if ( is_wp_error( $result ) ) {
			// Keep serving locally and let the scheduled health check retry.
			update_post_meta( $attachment_id, self::PENDING_KEY, 1 );
			CMO_Logger::log(
				'error',
				sprintf(
					/* translators: %s: error message */
					__( 'Automatic offload failed; the file stays on this server and will be retried. %s', 'loom-cloud-media-offload' ),
					$result->get_error_message()
				),
				$attachment_id
			);
		}
		return $metadata;
	}

	/**
	 * Uploads files added to an already-offloaded attachment: image edits,
	 * regenerated thumbnails, new sizes.
	 *
	 * @param array $data
	 * @param int   $attachment_id
	 * @return array
	 */
	public function on_metadata_updated( $data, $attachment_id ) {
		if ( ! is_array( $data ) || ! empty( $this->busy[ $attachment_id ] ) ) {
			return $data;
		}
		$record = $this->get_record( $attachment_id );
		if ( ! $record ) {
			return $data;
		}
		$missing = array_diff( $this->attachment_files( $attachment_id, $data ), array_keys( $record['files'] ) );
		if ( ! $missing ) {
			return $data;
		}
		$result = $this->offload_attachment(
			$attachment_id,
			array(
				'provider'     => $record['provider'],
				'metadata'     => $data,
				'only_missing' => true,
			)
		);
		if ( is_wp_error( $result ) ) {
			update_post_meta( $attachment_id, self::PENDING_KEY, 1 );
			CMO_Logger::log( 'error', $result->get_error_message(), $attachment_id );
		}
		return $data;
	}

	/** @param int $attachment_id */
	public function on_attachment_deleted( $attachment_id ) {
		$record = $this->get_record( $attachment_id );
		if ( ! $record ) {
			return;
		}
		$provider = CMO_Settings::get_provider( $record['provider'] );
		if ( is_wp_error( $provider ) ) {
			return;
		}
		foreach ( $record['files'] as $rel => $file ) {
			if ( empty( $file['id'] ) || $this->is_shared_object( $record['provider'], $file['id'], $rel, $attachment_id ) ) {
				continue;
			}
			$result = $provider->delete( $file['id'] );
			if ( true !== $result ) {
				CMO_Logger::log(
					'warning',
					sprintf(
						/* translators: %s: provider name */
						__( 'Could not delete a file from %s; remove it there manually if needed.', 'loom-cloud-media-offload' ),
						CMO_Settings::label( $record['provider'] )
					),
					$attachment_id
				);
			}
		}
	}

	/**
	 * Whether another attachment's record points at the same cloud object
	 * (possible for files offloaded before 1.2.0).
	 *
	 * @param string $provider
	 * @param string $id
	 * @param string $rel
	 * @param int    $attachment_id
	 * @return bool
	 */
	private function is_shared_object( $provider, $id, $rel, $attachment_id ) {
		foreach ( $this->path_owners( $rel, $attachment_id ) as $other ) {
			$other_record = $this->get_record( $other );
			if ( $other_record && $other_record['provider'] === $provider && isset( $other_record['files'][ $rel ] ) && (string) $other_record['files'][ $rel ]['id'] === (string) $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hosts the browser must reach to load offloaded media for a provider.
	 *
	 * @param string $provider
	 * @return string[] https:// origins.
	 */
	public static function media_origins( $provider ) {
		switch ( $provider ) {
			case 's3':
				$store = CMO_Settings::get_provider( 's3' );
				if ( is_wp_error( $store ) ) {
					return array();
				}
				$url = $store->get_public_url( '', 'x' );
				break;
			case 'dropbox':
				return array( 'https://www.dropbox.com', 'https://dl.dropboxusercontent.com' );
			case 'google_drive':
				return array( 'https://drive.google.com', 'https://drive.usercontent.google.com' );
			case 'onedrive':
				return array( 'https://api.onedrive.com' );
			default:
				return array();
		}
		$parts = wp_parse_url( (string) $url );
		return empty( $parts['host'] ) ? array() : array( 'https://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) );
	}

	/**
	 * Lets browsers open the connection to the media host early, which
	 * shortens the time to the largest image (LCP) on pages that use it.
	 *
	 * @param array  $urls
	 * @param string $relation
	 * @return array
	 */
	public function resource_hints( $urls, $relation ) {
		if ( 'preconnect' !== $relation || is_admin() ) {
			return $urls;
		}
		$settings = CMO_Settings::get_settings();
		if ( '' === $settings['active_provider'] || ! CMO_Settings::is_connected( $settings['active_provider'] ) ) {
			return $urls;
		}
		foreach ( self::media_origins( $settings['active_provider'] ) as $origin ) {
			$urls[] = array( 'href' => $origin );
		}
		return $urls;
	}

	/* ---------------------------------------------------------------------
	 * Serving URLs
	 * ------------------------------------------------------------------- */

	/**
	 * The URL to serve for one file of an attachment, or null if the plugin
	 * has nothing to say about it. A cloud copy marked broken falls back to
	 * the local file whenever one exists.
	 *
	 * @param int    $attachment_id
	 * @param string $rel
	 * @return string|null
	 */
	public function resolve_url( $attachment_id, $rel ) {
		$record = $this->get_record( $attachment_id );
		if ( ! $record || ! isset( $record['files'][ $rel ] ) ) {
			return null;
		}
		$file = $record['files'][ $rel ];
		if ( 'broken' === $file['status'] && is_file( $this->local_path( $rel ) ) ) {
			return $this->local_url( $rel );
		}
		return CMO_Http::force_https( $file['url'] );
	}

	/**
	 * @param string $url
	 * @param int    $attachment_id
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		$resolved = $this->resolve_url( $attachment_id, $this->main_rel( $attachment_id ) );
		return null === $resolved ? $url : $resolved;
	}

	/**
	 * @param string $url
	 * @param int    $attachment_id
	 * @return string
	 */
	public function filter_original_image_url( $url, $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! $this->get_record( $attachment_id ) || ! is_array( $meta ) || empty( $meta['original_image'] ) ) {
			return $url;
		}
		$dir      = dirname( $this->main_rel( $attachment_id ) );
		$rel      = ( '.' === $dir ? '' : $dir . '/' ) . wp_basename( $meta['original_image'] );
		$resolved = $this->resolve_url( $attachment_id, $rel );
		if ( null !== $resolved ) {
			return $resolved;
		}
		return is_file( $this->local_path( $rel ) ) ? $this->local_url( $rel ) : $url;
	}

	/**
	 * Resolves every image size (named or array dimensions) directly to the
	 * right file, instead of WordPress's file-name substitution on the main
	 * URL, which breaks for Drive/Dropbox/OneDrive links. Mirrors
	 * image_downsize() for widths, heights and the intermediate flag.
	 *
	 * @param mixed        $downsize
	 * @param int          $attachment_id
	 * @param string|int[] $size
	 * @return array|false|mixed
	 */
	public function filter_image_downsize( $downsize, $attachment_id, $size ) {
		if ( false !== $downsize || ! $this->get_record( $attachment_id ) ) {
			return $downsize;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		$meta = is_array( $meta ) ? $meta : array();
		$main = $this->main_rel( $attachment_id );
		$dir  = dirname( $main );
		$dir  = '.' === $dir ? '' : $dir . '/';

		$intermediate = image_get_intermediate_size( $attachment_id, $size );
		if ( $intermediate && ! empty( $intermediate['file'] ) ) {
			$rel    = $dir . wp_basename( $intermediate['file'] );
			$width  = isset( $intermediate['width'] ) ? (int) $intermediate['width'] : 0;
			$height = isset( $intermediate['height'] ) ? (int) $intermediate['height'] : 0;
			$is_int = true;
		} elseif ( wp_attachment_is_image( $attachment_id ) ) {
			$rel    = $main;
			$width  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
			$is_int = false;
		} else {
			return $downsize; // Not an image and no preview: let WordPress decide.
		}

		$url = $this->resolve_url( $attachment_id, $rel );
		if ( null === $url ) {
			if ( ! is_file( $this->local_path( $rel ) ) ) {
				return $downsize;
			}
			$url = $this->local_url( $rel );
		}

		list( $width, $height ) = image_constrain_size_for_editor( $width, $height, $size );
		return array( $url, $width, $height, $is_int );
	}

	/**
	 * Rewrites each srcset candidate to the right file, matched by width.
	 *
	 * @param array  $sources
	 * @param array  $size_array
	 * @param string $image_src
	 * @param array  $image_meta
	 * @param int    $attachment_id
	 * @return array
	 */
	public function filter_image_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		if ( ! is_array( $sources ) || ! is_array( $image_meta ) || ! $this->get_record( $attachment_id ) ) {
			return $sources;
		}
		$main = $this->main_rel( $attachment_id );
		$dir  = dirname( $main );
		$dir  = '.' === $dir ? '' : $dir . '/';

		$by_width = array();
		if ( ! empty( $image_meta['width'] ) ) {
			$by_width[ (int) $image_meta['width'] ] = $main;
		}
		if ( ! empty( $image_meta['sizes'] ) && is_array( $image_meta['sizes'] ) ) {
			foreach ( $image_meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && ! empty( $size['width'] ) ) {
					$by_width[ (int) $size['width'] ] = $dir . wp_basename( $size['file'] );
				}
			}
		}

		foreach ( $sources as $width => $source ) {
			if ( isset( $by_width[ $width ] ) ) {
				$url = $this->resolve_url( $attachment_id, $by_width[ $width ] );
				if ( null !== $url ) {
					$sources[ $width ]['url'] = $url;
				}
			}
		}
		return $sources;
	}

	/**
	 * Rewrites upload URLs that were saved into post content before (or
	 * without) the plugin, so existing posts keep showing their media after
	 * local copies are removed. Runs at render time; stored content is never
	 * modified.
	 *
	 * @param string $content
	 * @return string
	 */
	public function filter_content( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		$base = preg_replace( '#^https?:#i', '', $this->upload_dir()['baseurl'] ); // "//example.com/wp-content/uploads".
		if ( false === stripos( $content, $base ) ) {
			return $content;
		}

		$pattern = '#(?:https?:)?' . preg_quote( $base, '#' ) . '/([^\s"\'<>?\#,()\\\\]+)#i';
		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			return $content;
		}

		$wanted = array();
		foreach ( $matches as $match ) {
			$wanted[ $match[0] ] = CMO_Provider_Base::clean_path( rawurldecode( $match[1] ) );
		}

		$ids          = $this->lookup_paths( array_values( array_unique( $wanted ) ) );
		$replacements = array();
		foreach ( $wanted as $found => $rel ) {
			if ( empty( $ids[ $rel ] ) ) {
				continue;
			}
			$url = $this->resolve_url( $ids[ $rel ], $rel );
			if ( null !== $url && $url !== $found && preg_replace( '#^https?:#i', '', $url ) !== preg_replace( '#^https?:#i', '', $found ) ) {
				$replacements[ $found ] = $url;
			}
		}

		return $replacements ? strtr( $content, $replacements ) : $content;
	}

	/**
	 * @param string[] $rels
	 * @return array<string,int> rel => attachment ID (0 when not offloaded).
	 */
	private function lookup_paths( array $rels ) {
		global $wpdb;

		$missing = array_values( array_diff( $rels, array_keys( $this->path_cache ) ) );
		foreach ( array_chunk( $missing, 200 ) as $chunk ) {
			foreach ( $chunk as $rel ) {
				$this->path_cache[ $rel ] = 0;
			}
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders)", array_merge( array( self::INDEX_KEY ), $chunk ) ) );
			foreach ( (array) $rows as $row ) {
				$this->path_cache[ $row->meta_value ] = (int) $row->post_id;
			}
		}

		$result = array();
		foreach ( $rels as $rel ) {
			$result[ $rel ] = isset( $this->path_cache[ $rel ] ) ? $this->path_cache[ $rel ] : 0;
		}
		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Media Library screen
	 * ------------------------------------------------------------------- */

	/**
	 * @param array $columns
	 * @return array
	 */
	public function add_storage_column( $columns ) {
		$columns['cmo_storage'] = __( 'Storage', 'loom-cloud-media-offload' );
		return $columns;
	}

	/**
	 * @param string $column_name
	 * @param int    $attachment_id
	 */
	public function render_storage_column( $column_name, $attachment_id ) {
		if ( 'cmo_storage' !== $column_name ) {
			return;
		}
		$record = $this->get_record( $attachment_id );
		if ( ! $record ) {
			if ( 'tampered' === get_post_meta( $attachment_id, self::HEALTH_KEY, true ) ) {
				echo '<span class="cmo-badge cmo-badge-error">' . esc_html__( 'Tampered - served locally', 'loom-cloud-media-offload' ) . '</span>';
				return;
			}
			if ( get_post_meta( $attachment_id, self::PENDING_KEY, true ) ) {
				echo '<span class="cmo-badge cmo-badge-warning">' . esc_html__( 'Local - retry pending', 'loom-cloud-media-offload' ) . '</span>';
				return;
			}
			echo '<span class="cmo-badge cmo-badge-local">' . esc_html__( 'Local', 'loom-cloud-media-offload' ) . '</span>';
			return;
		}
		echo '<span class="cmo-badge cmo-badge-cloud">' . esc_html( CMO_Settings::label( $record['provider'] ) ) . '</span>';
		if ( 'broken' === get_post_meta( $attachment_id, self::HEALTH_KEY, true ) ) {
			echo ' <span class="cmo-badge cmo-badge-warning">' . esc_html__( 'Needs repair', 'loom-cloud-media-offload' ) . '</span>';
		}
	}

	/**
	 * @param array $actions
	 * @return array
	 */
	public function add_bulk_actions( $actions ) {
		$actions['cmo_offload'] = __( 'Offload to cloud storage', 'loom-cloud-media-offload' );
		$actions['cmo_repair']  = __( 'Check and repair cloud files', 'loom-cloud-media-offload' );
		$actions['cmo_restore'] = __( 'Copy files back to this server', 'loom-cloud-media-offload' );
		return $actions;
	}

	/**
	 * Core verifies the bulk-media nonce before this filter runs.
	 *
	 * @param string $redirect_to
	 * @param string $action
	 * @param array  $post_ids
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $action, $post_ids ) {
		$tasks = array( 'cmo_offload', 'cmo_repair', 'cmo_restore' );
		if ( ! in_array( $action, $tasks, true ) || ! current_user_can( 'upload_files' ) ) {
			return $redirect_to;
		}

		$done   = 0;
		$failed = 0;
		foreach ( array_map( 'absint', (array) $post_ids ) as $attachment_id ) {
			if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
				$failed++;
				continue;
			}
			$result = CMO_Repair::instance()->run_task( substr( $action, 4 ), $attachment_id );
			if ( 'failed' === $result['outcome'] ) {
				$failed++;
			} else {
				$done++;
			}
		}

		return add_query_arg(
			array(
				'cmo_task'   => substr( $action, 4 ),
				'cmo_done'   => $done,
				'cmo_failed' => $failed,
			),
			$redirect_to
		);
	}

	public function render_bulk_action_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['cmo_task'], $_GET['cmo_done'] ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		$task   = sanitize_key( wp_unslash( $_GET['cmo_task'] ) );
		$done   = absint( $_GET['cmo_done'] );
		$failed = isset( $_GET['cmo_failed'] ) ? absint( $_GET['cmo_failed'] ) : 0;
		// phpcs:enable

		$labels = array(
			/* translators: 1: number processed, 2: number failed */
			'offload' => __( 'Loom Cloud Media Offload: %1$d file(s) offloaded, %2$d failed.', 'loom-cloud-media-offload' ),
			/* translators: 1: number processed, 2: number failed */
			'repair'  => __( 'Loom Cloud Media Offload: %1$d file(s) checked, %2$d still need attention.', 'loom-cloud-media-offload' ),
			/* translators: 1: number processed, 2: number failed */
			'restore' => __( 'Loom Cloud Media Offload: %1$d file(s) copied back to this server, %2$d failed.', 'loom-cloud-media-offload' ),
		);
		if ( ! isset( $labels[ $task ] ) ) {
			return;
		}
		$tools_url = add_query_arg(
			array(
				'page' => CMO_Admin_Page::PAGE_SLUG,
				'tab'  => 'tools',
			),
			admin_url( 'admin.php' )
		);
		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s %3$s</p></div>',
			esc_attr( $failed ? 'notice-warning' : 'notice-success' ),
			esc_html( sprintf( $labels[ $task ], $done, $failed ) ),
			$failed ? '<a href="' . esc_url( $tools_url ) . '">' . esc_html__( 'See the activity log', 'loom-cloud-media-offload' ) . '</a>' : ''
		);
	}

	/**
	 * @param string[] $args
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		return array_merge( $args, array( 'cmo_task', 'cmo_done', 'cmo_failed' ) );
	}
}
