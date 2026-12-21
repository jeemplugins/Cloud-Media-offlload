<?php
/**
 * Health checks and self-repair.
 *
 * For every offloaded file, a repair pass:
 *   1. upgrades any http:// link to https://;
 *   2. checks the link as an anonymous visitor would load it;
 *   3. if broken, re-creates the provider's public link/permission;
 *   4. if still broken and the file is on this server, uploads it again;
 *   5. if still broken and the file is not on this server, copies it back
 *      from the cloud so the site can serve it locally;
 *   6. marks anything left as "broken", which makes the site serve the
 *      local copy instead of a dead link.
 *
 * Runs hourly in small batches (when automatic repair is on), on demand from
 * the Health & Repair tab, and from Media Library bulk actions. Uploads that
 * failed at upload time are retried here too.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Repair {

	const CRON_HOOK     = 'cmo_health_check';
	const CURSOR_OPTION = 'cmo_health_cursor';

	/** Tasks accepted from the admin screen. */
	const TASKS = array( 'offload', 'repair', 'restore' );

	/** @var CMO_Repair|null */
	private static $instance = null;

	/** @return CMO_Repair */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register() {
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/** @return CMO_Media_Offload */
	private function media() {
		return CMO_Media_Offload::instance();
	}

	/**
	 * @param int    $attachment_id
	 * @param string $rel
	 * @return string
	 */
	private function mime_for( $attachment_id, $rel ) {
		$type = wp_check_filetype( wp_basename( $rel ) );
		if ( ! empty( $type['type'] ) ) {
			return $type['type'];
		}
		$mime = get_post_mime_type( $attachment_id );
		return $mime ? $mime : 'application/octet-stream';
	}

	/**
	 * Verifies and repairs every cloud file of one attachment.
	 *
	 * @param int $attachment_id
	 * @return array{outcome:string,message:string} outcome: ok|repaired|failed|skipped.
	 */
	public function repair_attachment( $attachment_id ) {
		$media  = $this->media();
		$record = $media->get_record( $attachment_id );
		if ( ! $record ) {
			return array(
				'outcome' => 'skipped',
				'message' => __( 'Not offloaded.', 'loom-cloud-media-offload' ),
			);
		}

		$provider = null;
		if ( CMO_Settings::is_connected( $record['provider'] ) ) {
			$provider = CMO_Settings::get_provider( $record['provider'] );
			$provider = is_wp_error( $provider ) ? null : $provider;
		}

		$fixed  = 0;
		$broken = 0;
		$reason = '';

		foreach ( $record['files'] as $rel => $file ) {
			$mime  = $this->mime_for( $attachment_id, $rel );
			$local = $media->local_path( $rel );

			$https = CMO_Http::force_https( $file['url'] );
			if ( $https !== $file['url'] ) {
				$file['url'] = $https;
				$fixed++;
			}

			$check = CMO_Verifier::check( $file['url'], $mime, is_file( $local ) ? $local : '' );

			if ( is_wp_error( $check ) && $provider ) {
				// Re-share: recreate the public link/permission.
				$url = $provider->get_public_url( $file['id'], $rel );
				if ( is_string( $url ) && CMO_Http::is_https( CMO_Http::force_https( $url ) ) ) {
					$url   = CMO_Http::force_https( $url );
					$retry = CMO_Verifier::check( $url, $mime, is_file( $local ) ? $local : '' );
					if ( true === $retry ) {
						$file['url'] = $url;
						$check       = true;
					}
				}

				// Re-upload from this server.
				if ( true !== $check && is_file( $local ) ) {
					$uploaded = $provider->upload( $local, $rel, $mime );
					if ( ! is_wp_error( $uploaded ) ) {
						$url   = CMO_Http::force_https( $uploaded['url'] );
						$retry = CMO_Verifier::check( $url, $mime, $local );
						if ( true === $retry ) {
							if ( $file['id'] && (string) $uploaded['id'] !== (string) $file['id'] ) {
								$provider->delete( $file['id'] );
							}
							$file['id']  = (string) $uploaded['id'];
							$file['url'] = $url;
							$check       = true;
						} elseif ( (string) $uploaded['id'] !== (string) $file['id'] ) {
							$provider->delete( $uploaded['id'] );
						}
					}
				}

				// Keep the site working: bring the file back to this server.
				if ( true !== $check && ! is_file( $local ) && $file['id'] ) {
					$restored = $provider->download( $file['id'], $local );
					if ( true === $restored ) {
						CMO_Logger::log( 'info', __( 'Cloud link is broken, so the file was copied back to this server and is served from here.', 'loom-cloud-media-offload' ), $attachment_id );
					}
				}
			}

			if ( true === $check ) {
				if ( 'ok' !== $file['status'] ) {
					$fixed++;
				}
				$file['status'] = 'ok';
				$file['error']  = '';
			} else {
				$file['status'] = 'broken';
				$file['error']  = $check->get_error_message();
				$reason         = $file['error'];
				$broken++;
			}
			$file['checked']           = time();
			$record['files'][ $rel ] = $file;
		}

		$media->save_record( $attachment_id, $record );

		if ( $broken ) {
			$message = sprintf(
				/* translators: 1: number of files, 2: reason */
				__( '%1$d file(s) could not be repaired; the local copy is served where available. %2$s', 'loom-cloud-media-offload' ),
				$broken,
				$provider ? $reason : __( 'The storage provider is not connected, so only the links could be checked.', 'loom-cloud-media-offload' )
			);
			CMO_Logger::log( 'error', $message, $attachment_id );
			return array(
				'outcome' => 'failed',
				'message' => $message,
			);
		}

		$media->maybe_delete_local( $attachment_id );

		if ( $fixed ) {
			/* translators: %d: number of files */
			$message = sprintf( __( 'Repaired %d file(s).', 'loom-cloud-media-offload' ), $fixed );
			CMO_Logger::log( 'info', $message, $attachment_id );
			return array(
				'outcome' => 'repaired',
				'message' => $message,
			);
		}

		return array(
			'outcome' => 'ok',
			'message' => '',
		);
	}

	/**
	 * Copies every cloud file that is missing on this server back to it.
	 *
	 * @param int $attachment_id
	 * @return array{outcome:string,message:string}
	 */
	public function restore_attachment( $attachment_id ) {
		$media  = $this->media();
		$record = $media->get_record( $attachment_id );
		if ( ! $record ) {
			return array(
				'outcome' => 'skipped',
				'message' => '',
			);
		}
		$provider = CMO_Settings::get_provider( $record['provider'] );
		if ( is_wp_error( $provider ) || ! CMO_Settings::is_connected( $record['provider'] ) ) {
			return array(
				'outcome' => 'failed',
				/* translators: %s: provider name */
				'message' => sprintf( __( '%s is not connected.', 'loom-cloud-media-offload' ), CMO_Settings::label( $record['provider'] ) ),
			);
		}

		$copied = 0;
		foreach ( $record['files'] as $rel => $file ) {
			$local = $media->local_path( $rel );
			if ( is_file( $local ) || empty( $file['id'] ) ) {
				continue;
			}
			$result = $provider->download( $file['id'], $local );
			if ( is_wp_error( $result ) ) {
				CMO_Logger::log( 'error', $result->get_error_message(), $attachment_id );
				return array(
					'outcome' => 'failed',
					'message' => $result->get_error_message(),
				);
			}
			$copied++;
		}

		return array(
			'outcome' => $copied ? 'repaired' : 'ok',
			'message' => '',
		);
	}

	/**
	 * @param string $task          offload|repair|restore.
	 * @param int    $attachment_id
	 * @return array{outcome:string,message:string}
	 */
	public function run_task( $task, $attachment_id ) {
		switch ( $task ) {
			case 'repair':
				return $this->repair_attachment( $attachment_id );

			case 'restore':
				return $this->restore_attachment( $attachment_id );

			case 'offload':
				$settings = CMO_Settings::get_settings();
				$record   = $this->media()->get_record( $attachment_id );
				if ( $record && $record['provider'] === $settings['active_provider'] ) {
					return array(
						'outcome' => 'skipped',
						'message' => '',
					);
				}
				$result = $this->media()->offload_attachment( $attachment_id );
				if ( is_wp_error( $result ) ) {
					CMO_Logger::log( 'error', $result->get_error_message(), $attachment_id );
					return array(
						'outcome' => 'failed',
						'message' => $result->get_error_message(),
					);
				}
				return array(
					'outcome' => 'repaired',
					'message' => '',
				);
		}
		return array(
			'outcome' => 'failed',
			'message' => __( 'Unknown task.', 'loom-cloud-media-offload' ),
		);
	}

	/**
	 * Attachment IDs after a cursor, optionally only offloaded ones.
	 *
	 * @param int  $after
	 * @param int  $limit
	 * @param bool $offloaded_only
	 * @return int[]
	 */
	public function next_ids( $after, $limit, $offloaded_only ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $offloaded_only ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id > %d ORDER BY post_id ASC LIMIT %d", CMO_Media_Offload::META_KEY, $after, $limit ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID ASC LIMIT %d", $after, $limit ) );
		}
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * One step of a Health & Repair batch run.
	 *
	 * @param string $task
	 * @param int    $cursor Last attachment ID processed.
	 * @return array
	 */
	public function batch( $task, $cursor ) {
		$per_request = (int) apply_filters( 'cmo_batch_size', 5, $task );
		$examine     = 'offload' === $task ? 50 : $per_request;
		$ids         = $this->next_ids( $cursor, $examine, 'offload' !== $task );
		$counts      = array(
			'ok'       => 0,
			'repaired' => 0,
			'failed'   => 0,
			'skipped'  => 0,
		);
		$messages    = array();
		$worked      = 0;
		$examined    = 0;

		foreach ( $ids as $attachment_id ) {
			if ( $worked >= $per_request ) {
				break;
			}
			$cursor = $attachment_id;
			$examined++;
			$result = $this->run_task( $task, $attachment_id );
			$counts[ $result['outcome'] ]++;
			if ( 'skipped' !== $result['outcome'] ) {
				$worked++;
			}
			if ( 'failed' === $result['outcome'] && count( $messages ) < 5 ) {
				$messages[] = sprintf( '#%d %s: %s', $attachment_id, get_the_title( $attachment_id ), $result['message'] );
			}
		}

		return array(
			'cursor'   => $cursor,
			'examined' => $examined,
			'done'     => count( $ids ) < $examine && $examined === count( $ids ),
			'counts'   => $counts,
			'messages' => $messages,
		);
	}

	/** @return array */
	public function stats() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
		$offloaded = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", CMO_Media_Offload::META_KEY ) );
		$broken    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = 'broken'", CMO_Media_Offload::HEALTH_KEY ) );
		$tampered  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = 'tampered'", CMO_Media_Offload::HEALTH_KEY ) );
		$pending   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", CMO_Media_Offload::PENDING_KEY ) );
		// phpcs:enable
		return array(
			'total'     => $total,
			'offloaded' => $offloaded,
			'local'     => max( 0, $total - $offloaded ),
			'broken'    => $broken,
			'pending'   => $pending,
			'tampered'  => $tampered,
		);
	}

	/**
	 * Hourly: retry failed uploads, repair broken files first, then verify
	 * a rotating slice of the library.
	 */
	public function run_scheduled() {
		$settings = CMO_Settings::get_settings();
		if ( empty( $settings['auto_repair'] ) ) {
			return;
		}
		global $wpdb;
		$limit = (int) apply_filters( 'cmo_scheduled_batch_size', 5 );

		// 1. Retry automatic offloads that failed.
		if ( '' !== $settings['active_provider'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$pending = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND CAST(meta_value AS UNSIGNED) < %d ORDER BY post_id ASC LIMIT %d", CMO_Media_Offload::PENDING_KEY, CMO_Media_Offload::MAX_ATTEMPTS, $limit ) );
			foreach ( (array) $pending as $row ) {
				$result = $this->media()->offload_attachment( (int) $row->post_id );
				if ( is_wp_error( $result ) ) {
					update_post_meta( (int) $row->post_id, CMO_Media_Offload::PENDING_KEY, (int) $row->meta_value + 1 );
				}
			}
		}

		// 2. Files already known to be broken.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$broken = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = 'broken' ORDER BY post_id ASC LIMIT %d", CMO_Media_Offload::HEALTH_KEY, $limit ) );
		foreach ( (array) $broken as $attachment_id ) {
			$this->repair_attachment( (int) $attachment_id );
		}

		// 3. A rotating slice of everything else.
		$cursor = (int) get_option( self::CURSOR_OPTION, 0 );
		$ids    = $this->next_ids( $cursor, $limit, true );
		foreach ( $ids as $attachment_id ) {
			$this->repair_attachment( $attachment_id );
			$cursor = $attachment_id;
		}
		update_option( self::CURSOR_OPTION, count( $ids ) < $limit ? 0 : $cursor, false );
	}

	/**
	 * End-to-end check for the "Test connection" button: upload a tiny
	 * image, load it from its public URL over HTTPS, delete it.
	 *
	 * @param string $provider_key
	 * @return true|WP_Error
	 */
	public static function self_test( $provider_key ) {
		$provider = CMO_Settings::get_provider( $provider_key );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$auth = $provider->test_connection();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$temp = wp_tempnam( 'cmo-test.png' );
		// A valid 1x1 transparent PNG.
		$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $temp || ! CMO_Provider_Base::filesystem()->put_contents( $temp, $png ) ) {
			return new WP_Error( 'cmo_temp_failed', __( 'Could not create a temporary test file on this server.', 'loom-cloud-media-offload' ) );
		}

		$result = $provider->upload( $temp, 'cmo-connection-test/' . wp_generate_password( 12, false ) . '.png', 'image/png' );
		wp_delete_file( $temp );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$check = CMO_Verifier::check( CMO_Http::force_https( $result['url'] ), 'image/png' );
		$provider->delete( $result['id'] );

		if ( is_wp_error( $check ) ) {
			return new WP_Error(
				'cmo_public_url_failed',
				sprintf(
					/* translators: %s: reason */
					__( 'Uploading works, but visitors could not load the file from its public HTTPS link, so images would break. %s', 'loom-cloud-media-offload' ),
					$check->get_error_message()
				)
			);
		}
		return true;
	}
}
