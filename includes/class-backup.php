<?php
/**
 * "Download a backup": builds a zip of the media library (including files
 * that now live only in the cloud), the active theme (and its parent) and
 * the plugin settings without secrets, in small batches, then lets an
 * administrator download it through a nonce-checked admin link.
 *
 * The zip is never linked publicly: it sits in a folder that blocks listing
 * and direct access where the web server honours it, under an unguessable
 * name, and is deleted after 24 hours or on request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Backup {

	const OPTION       = 'cmo_backup_job';
	const CLEANUP_HOOK = 'cmo_backup_cleanup';
	const FOLDER       = 'loom-cloud-media-offload-backups';
	const BATCH        = 10;
	const TIME_BUDGET  = 15;
	const LOW_SPACE    = 524288000; // 500 MB.
	const MAX_MISSING  = 1000;
	const PART_SIZE    = 524288000; // 500 MB per zip (see split_reason below).

	public static function register() {
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
		$job = self::get_job();
		if ( $job && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			self::schedule_cleanup( self::last_activity( $job ) );
		}
	}

	/** @return string Backup folder, created and protected on first use. */
	public static function dir() {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . self::FOLDER;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$fs    = CMO_Provider_Base::filesystem();
		$guard = array(
			'index.php'  => "<?php // Silence is golden.\n",
			'.htaccess'  => "# Backups are downloaded through the WordPress admin only.\nRequire all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guard as $name => $content ) {
			if ( ! is_file( "$dir/$name" ) ) {
				$fs->put_contents( "$dir/$name", $content );
			}
		}
		return $dir;
	}

	/** @return array The current job, or array() if none. */
	public static function get_job() {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) && ! empty( $job['zips'] ) && is_array( $job['zips'] ) ? $job : array();
	}

	/**
	 * Large backups are split into several zips. PHP's ZipArchive rewrites the
	 * whole archive on every close(), so one growing zip makes each batch
	 * slower (about 1.2 s per GB measured) until requests time out and the
	 * file is left corrupt. Capping each zip keeps every batch fast.
	 *
	 * @return int Bytes.
	 */
	private static function part_size() {
		return max( 1, (int) apply_filters( 'cmo_backup_part_size', self::PART_SIZE ) );
	}

	/**
	 * @param array $job
	 * @param int   $part Zero-based part number; defaults to the last one.
	 * @return string
	 */
	public static function file_path( array $job, $part = null ) {
		$part = null === $part ? count( $job['zips'] ) - 1 : (int) $part;
		return self::dir() . '/' . basename( $job['zips'][ $part ] );
	}

	/** @return string */
	private static function new_zip_name() {
		return 'backup-' . wp_generate_password( 32, false ) . '.zip';
	}

	/**
	 * @param array $parts { media, theme, settings } booleans.
	 * @return array|WP_Error The new job.
	 */
	public static function start( array $parts ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'cmo_no_zip', __( 'This server\'s PHP has no Zip support (the zip extension), so a backup cannot be built. Ask your host to enable it.', 'loom-cloud-media-offload' ) );
		}
		$parts = array(
			'media'    => ! empty( $parts['media'] ),
			'theme'    => ! empty( $parts['theme'] ),
			'settings' => ! empty( $parts['settings'] ),
		);
		if ( ! in_array( true, $parts, true ) ) {
			return new WP_Error( 'cmo_backup_empty', __( 'Choose at least one thing to include in the backup.', 'loom-cloud-media-offload' ) );
		}

		self::delete();
		$dir  = self::dir();
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- disabled on some hosts.

		$job = array(
			'zips'      => array( self::new_zip_name() ),
			'parts'     => $parts,
			'status'    => 'running',
			'phase'     => 'extras',
			'cursor'    => 0,
			'examined'  => 0,
			'total'     => $parts['media'] ? CMO_Repair::instance()->stats()['total'] : 0,
			'files'     => 0,
			'missing'   => array(),
			'missing_n' => 0,
			'low_space' => false !== $free && $free < self::LOW_SPACE,
			'started'   => time(),
			'updated'   => time(),
			'finished'  => 0,
			'error'     => '',
		);
		update_option( self::OPTION, $job, false );
		self::schedule_cleanup();
		CMO_Logger::log( 'info', __( 'Backup started.', 'loom-cloud-media-offload' ) );
		return $job;
	}

	/**
	 * Adds the next batch to the zip.
	 *
	 * @return array|WP_Error The updated job.
	 */
	public static function step() {
		$job = self::get_job();
		if ( ! $job ) {
			return new WP_Error( 'cmo_backup_none', __( 'No backup is being built.', 'loom-cloud-media-offload' ) );
		}
		if ( 'running' !== $job['status'] ) {
			return $job;
		}

		$path = self::file_path( $job );
		clearstatcache( true, $path );
		if ( is_file( $path ) && filesize( $path ) >= self::part_size() ) {
			$job['zips'][] = self::new_zip_name();
			$path          = self::file_path( $job );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE ) ) {
			return self::fail( $job, __( 'Could not create the backup file. Check that the uploads folder is writable.', 'loom-cloud-media-offload' ) );
		}

		$temps = array();
		$start = microtime( true );
		$error = '';

		if ( 'extras' === $job['phase'] ) {
			if ( $job['parts']['settings'] ) {
				if ( $zip->addFromString( 'settings/settings.json', (string) wp_json_encode( self::settings_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) ) {
					$job['files']++;
				} else {
					$error = __( 'Could not add settings to the backup archive.', 'loom-cloud-media-offload' );
				}
			}
			if ( ! $error && $job['parts']['theme'] ) {
				$themes = self::add_themes( $zip );
				if ( is_wp_error( $themes ) ) {
					$error = $themes->get_error_message();
				} else {
					$job['files'] += $themes;
				}
			}
			$job['phase'] = $job['parts']['media'] ? 'media' : 'finish';
		} elseif ( 'media' === $job['phase'] ) {
			$job = self::add_media_batch( $zip, $job, $temps, $start );
		}

		if ( ! $error && 'finish' === $job['phase'] ) {
			if ( $zip->addFromString( 'backup-info.json', (string) wp_json_encode( self::info( $job ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) ) {
				$job['status']   = 'done';
				$job['finished'] = time();
			} else {
				$error = __( 'Could not add backup information to the archive.', 'loom-cloud-media-offload' );
			}
		}

		$closed = $zip->close();
		foreach ( $temps as $temp ) {
			wp_delete_file( $temp );
		}
		if ( ! $closed ) {
			return self::fail( $job, __( 'Writing the backup file failed. The server may be out of disk space.', 'loom-cloud-media-offload' ) );
		}
		if ( $error ) {
			return self::fail( $job, $error );
		}

		if ( 'done' === $job['status'] ) {
			$job['size'] = 0;
			foreach ( array_keys( $job['zips'] ) as $i ) {
				clearstatcache( true, self::file_path( $job, $i ) );
				$job['size'] += (int) filesize( self::file_path( $job, $i ) );
			}
			CMO_Logger::log(
				$job['missing_n'] ? 'warning' : 'info',
				sprintf(
					/* translators: 1: number of files, 2: number of missing files */
					__( 'Backup ready: %1$d files; %2$d media files could not be added (the reasons are in backup-info.json).', 'loom-cloud-media-offload' ),
					$job['files'],
					$job['missing_n']
				)
			);
		}
		$job['updated'] = time();
		update_option( self::OPTION, $job, false );
		self::schedule_cleanup();
		return $job;
	}

	/**
	 * @param ZipArchive $zip
	 * @param array      $job
	 * @param string[]   $temps Temporary downloads to delete once the zip is closed.
	 * @param float      $start
	 * @return array
	 */
	private static function add_media_batch( ZipArchive $zip, array $job, array &$temps, $start ) {
		$media     = CMO_Media_Offload::instance();
		$ids       = CMO_Repair::instance()->next_ids( $job['cursor'], self::BATCH, false );
		$providers = array();
		$dir       = self::dir();

		foreach ( $ids as $attachment_id ) {
			$record = $media->get_record( $attachment_id );
			$rels   = $media->attachment_files( $attachment_id );
			if ( $record ) {
				$rels = array_values( array_unique( array_merge( $rels, array_keys( $record['files'] ) ) ) );
			}

			foreach ( $rels as $rel ) {
				$local = $media->local_path( $rel );
				if ( is_file( $local ) ) {
					if ( $zip->addFile( $local, 'media/' . $rel ) ) {
						$job['files']++;
						continue;
					}
					$reason = __( 'Could not add the file to the backup archive.', 'loom-cloud-media-offload' );
				} else {
					$reason = __( 'Not on this server and not stored in the cloud.', 'loom-cloud-media-offload' );
				}
				if ( ! is_file( $local ) && $record && ! empty( $record['files'][ $rel ]['id'] ) ) {
					$key = $record['provider'];
					if ( ! isset( $providers[ $key ] ) ) {
						$provider          = CMO_Settings::is_connected( $key ) ? CMO_Settings::get_provider( $key ) : null;
						$providers[ $key ] = is_wp_error( $provider ) ? null : $provider;
					}
					if ( $providers[ $key ] ) {
						$temp       = $dir . '/tmp-' . wp_generate_password( 16, false );
						$downloaded = $providers[ $key ]->download( $record['files'][ $rel ]['id'], $temp );
						if ( true === $downloaded ) {
							$temps[] = $temp;
							if ( $zip->addFile( $temp, 'media/' . $rel ) ) {
								$job['files']++;
								continue;
							}
							$reason = __( 'Could not add the downloaded file to the backup archive.', 'loom-cloud-media-offload' );
						} else {
							/* translators: 1: provider name, 2: error message */
							$reason = sprintf( __( 'Stored in %1$s, but the download failed: %2$s', 'loom-cloud-media-offload' ), CMO_Settings::label( $key ), is_wp_error( $downloaded ) ? $downloaded->get_error_message() : '' );
						}
					} else {
						/* translators: %s: provider name */
						$reason = sprintf( __( 'Stored in %s, which is not connected.', 'loom-cloud-media-offload' ), CMO_Settings::label( $key ) );
					}
				}
				$job['missing_n']++;
				if ( count( $job['missing'] ) < self::MAX_MISSING ) {
					$job['missing'][] = array(
						'file'   => $rel,
						'reason' => $reason,
					);
				}
			}

			$job['cursor'] = $attachment_id;
			$job['examined']++;
			if ( microtime( true ) - $start > self::TIME_BUDGET ) {
				return $job; // Resume with the next attachment on the next request.
			}
		}

		if ( count( $ids ) < self::BATCH ) {
			$job['phase'] = 'finish';
		}
		return $job;
	}

	/**
	 * Active theme, plus the parent theme when a child theme is active.
	 *
	 * @param ZipArchive $zip
	 * @return int|WP_Error Files added or an archive error.
	 */
	private static function add_themes( ZipArchive $zip ) {
		$theme = wp_get_theme();
		$roots = array( $theme->get_stylesheet() => $theme->get_stylesheet_directory() );
		if ( $theme->get_template() !== $theme->get_stylesheet() ) {
			$roots[ $theme->get_template() ] = $theme->get_template_directory();
		}
		$count = 0;
		foreach ( $roots as $slug => $root ) {
			$root = untrailingslashit( str_replace( '\\', '/', $root ) );
			if ( ! is_dir( $root ) ) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}
				$rel = ltrim( substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $root ) ), '/' );
				if ( ! $zip->addFile( $file->getPathname(), 'themes/' . sanitize_file_name( $slug ) . '/' . $rel ) ) {
					return new WP_Error( 'cmo_backup_theme', __( 'Could not add a theme file to the backup archive.', 'loom-cloud-media-offload' ) );
				}
				$count++;
			}
		}
		return $count;
	}

	/** @return array Plugin settings with every secret and token removed. */
	public static function settings_export() {
		return array(
			'plugin'   => 'loom-cloud-media-offload',
			'version'  => CMO_VERSION,
			'exported' => gmdate( 'c' ),
			'note'     => 'Secret keys and sign-in tokens are not included. Re-enter them after restoring.',
			'settings' => CMO_Settings::export(),
		);
	}

	/**
	 * @param array $job
	 * @return array
	 */
	private static function info( array $job ) {
		$theme = wp_get_theme();
		return array(
			'created'       => gmdate( 'c', (int) $job['started'] ),
			'site'          => home_url(),
			'plugin'        => 'Loom Cloud Media Offload ' . CMO_VERSION,
			'includes'      => $job['parts'],
			'theme'         => $job['parts']['theme'] ? $theme->get_stylesheet() : null,
			'files'         => $job['files'],
			'missing_count' => $job['missing_n'],
			'missing'       => $job['missing'],
			'parts'         => count( $job['zips'] ),
			'restore'       => 'Copy media/ into wp-content/uploads/ and themes/ into wp-content/themes/.',
		);
	}

	/**
	 * @param array  $job
	 * @param string $message
	 * @return WP_Error
	 */
	private static function fail( array $job, $message ) {
		$job['status'] = 'failed';
		$job['error']  = $message;
		update_option( self::OPTION, $job, false );
		CMO_Logger::log( 'error', $message );
		return new WP_Error( 'cmo_backup_failed', $message );
	}

	/**
	 * @param int $part Zero-based part number.
	 * @return true|WP_Error Whether the current user may download that part.
	 */
	public static function download_check( $part = 0 ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'cmo_forbidden', __( 'You do not have permission to do this.', 'loom-cloud-media-offload' ) );
		}
		$job  = self::get_job();
		$part = (int) $part;
		if ( ! $job || 'done' !== $job['status'] || $part < 0 || ! isset( $job['zips'][ $part ] ) || ! is_file( self::file_path( $job, $part ) ) ) {
			return new WP_Error( 'cmo_backup_none', __( 'There is no finished backup to download. Create a new one.', 'loom-cloud-media-offload' ) );
		}
		return true;
	}

	/**
	 * Streams one part of the finished backup. Caller verified the nonce.
	 *
	 * @param int $part Zero-based part number.
	 */
	public static function send( $part = 0 ) {
		$ok = self::download_check( $part );
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), 403 );
		}
		$job   = self::get_job();
		$path  = self::file_path( $job, $part );
		$count = count( $job['zips'] );
		$name  = sanitize_title( get_bloginfo( 'name' ) ) . '-backup-' . gmdate( 'Y-m-d', (int) $job['started'] );
		$name  = sanitize_file_name( $name . ( $count > 1 ? '-part-' . ( $part + 1 ) . '-of-' . $count : '' ) . '.zip' );

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a large file without loading it into memory.
		exit;
	}

	/** Deletes the current backup file and job. */
	public static function delete() {
		$job = self::get_job();
		if ( $job ) {
			foreach ( array_keys( $job['zips'] ) as $i ) {
				if ( is_file( self::file_path( $job, $i ) ) ) {
					wp_delete_file( self::file_path( $job, $i ) );
				}
			}
		}
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		// Leftover temporary downloads from an interrupted build.
		foreach ( (array) glob( self::dir() . '/tmp-*' ) as $temp ) {
			if ( is_string( $temp ) && is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
		}
	}

	private static function schedule_cleanup( $last_activity = null ) {
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		$last_activity = null === $last_activity ? time() : (int) $last_activity;
		$when          = max( time() + MINUTE_IN_SECONDS, $last_activity + DAY_IN_SECONDS + MINUTE_IN_SECONDS );
		if ( ! wp_schedule_single_event( $when, self::CLEANUP_HOOK ) ) {
			CMO_Logger::log( 'warning', __( 'Could not schedule automatic backup cleanup. Delete the backup manually when it is no longer needed.', 'loom-cloud-media-offload' ) );
		}
	}

	private static function last_activity( array $job ) {
		return $job['finished'] ? (int) $job['finished'] : ( isset( $job['updated'] ) ? (int) $job['updated'] : (int) $job['started'] );
	}

	/** Deletes a backup that finished (or stalled) more than 24 hours ago. */
	public static function cleanup() {
		$job = self::get_job();
		if ( ! $job ) {
			return;
		}
		$last = self::last_activity( $job );
		if ( $last < time() - DAY_IN_SECONDS ) {
			self::delete();
			CMO_Logger::log( 'info', __( 'An old backup was deleted automatically after 24 hours.', 'loom-cloud-media-offload' ) );
		}
	}
}
