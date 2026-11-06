<?php
/**
 * Wires the plugin into the media library lifecycle: uploads new files to
 * the active provider, rewrites the URLs WordPress serves, cleans up on
 * delete, and offers a bulk action to migrate files already in the library.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Media_Offload {

	const META_KEY = '_cmo_offload';

	public function register() {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_metadata_generated' ), 999, 2 );
		add_filter( 'wp_get_attachment_url', array( $this, 'filter_attachment_url' ), 10, 2 );
		add_filter( 'image_downsize', array( $this, 'filter_image_downsize' ), 10, 3 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_image_srcset' ), 10, 5 );
		add_action( 'delete_attachment', array( $this, 'on_attachment_deleted' ) );

		add_filter( 'manage_upload_columns', array( $this, 'add_storage_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_storage_column' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'add_bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'render_bulk_action_notice' ) );
	}

	/**
	 * @param array $metadata
	 * @param int   $attachment_id
	 * @return array
	 */
	public function on_metadata_generated( array $metadata, $attachment_id ) {
		$this->offload_attachment( $attachment_id, $metadata );
		return $metadata;
	}

	/**
	 * @param int   $attachment_id
	 * @param array $metadata
	 * @return true|WP_Error
	 */
	public function offload_attachment( $attachment_id, array $metadata = array() ) {
		$settings = CMO_Settings::get_settings();
		if ( empty( $settings['active_provider'] ) ) {
			return new WP_Error( 'cmo_no_provider', __( 'No storage provider is configured.', 'cloud-media-offload' ) );
		}

		$provider = CMO_Settings::get_provider();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$main_rel = get_post_meta( $attachment_id, '_wp_attached_file', true );
		if ( ! $main_rel ) {
			return new WP_Error( 'cmo_no_file', __( 'This attachment has no local file.', 'cloud-media-offload' ) );
		}
		$main_rel = ltrim( str_replace( '\\', '/', $main_rel ), '/' );

		$local_main_path = get_attached_file( $attachment_id );
		if ( ! $local_main_path || ! file_exists( $local_main_path ) ) {
			return new WP_Error( 'cmo_missing_file', __( 'Local file not found on disk.', 'cloud-media-offload' ) );
		}

		if ( empty( $metadata ) ) {
			$existing = wp_get_attachment_metadata( $attachment_id );
			$metadata = is_array( $existing ) ? $existing : array();
		}

		$dir = dirname( $main_rel );
		$dir = ( '.' === $dir ) ? '' : $dir;

		$upload_dir = wp_get_upload_dir();
		$basedir    = $upload_dir['basedir'];

		$targets = array( $main_rel => $local_main_path );
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_data ) {
				if ( empty( $size_data['file'] ) ) {
					continue;
				}
				$rel = $dir ? $dir . '/' . $size_data['file'] : $size_data['file'];
				if ( ! isset( $targets[ $rel ] ) ) {
					$targets[ $rel ] = $basedir . '/' . $rel;
				}
			}
		}

		$uploaded = array();
		foreach ( $targets as $rel => $local_path ) {
			if ( ! file_exists( $local_path ) ) {
				continue;
			}
			$filetype    = wp_check_filetype( $local_path );
			$post_mime   = get_post_mime_type( $attachment_id );
			$mime        = $filetype['type'] ? $filetype['type'] : ( $post_mime ? $post_mime : 'application/octet-stream' );

			$result = $provider->upload( $local_path, $rel, $mime );
			if ( is_wp_error( $result ) ) {
				foreach ( $uploaded as $done ) {
					$provider->delete( $done['id'] );
				}
				return $result;
			}
			$uploaded[ $rel ] = $result;
		}

		if ( empty( $uploaded ) ) {
			return new WP_Error( 'cmo_nothing_uploaded', __( 'No files were found to upload.', 'cloud-media-offload' ) );
		}

		update_post_meta( $attachment_id, self::META_KEY, array(
			'provider' => $settings['active_provider'],
			'files'    => $uploaded,
		) );

		if ( ! empty( $settings['delete_local'] ) ) {
			foreach ( $targets as $local_path ) {
				if ( file_exists( $local_path ) ) {
					wp_delete_file( $local_path );
				}
			}
		}

		return true;
	}

	/**
	 * @param int $attachment_id
	 * @return array
	 */
	private function get_offload_data( $attachment_id ) {
		$data = get_post_meta( $attachment_id, self::META_KEY, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param string $url
	 * @param int    $attachment_id
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		$offload = $this->get_offload_data( $attachment_id );
		if ( empty( $offload['files'] ) ) {
			return $url;
		}
		$attached = get_post_meta( $attachment_id, '_wp_attached_file', true );
		$main_rel = $attached ? ltrim( str_replace( '\\', '/', $attached ), '/' ) : '';
		if ( $main_rel && ! empty( $offload['files'][ $main_rel ]['url'] ) ) {
			return $offload['files'][ $main_rel ]['url'];
		}
		return $url;
	}

	/**
	 * Short-circuits image URL resolution so every registered image size
	 * (and the full-size original) resolves to its cloud URL directly,
	 * instead of relying on WordPress's basename-substitution guesswork
	 * (which only happens to work for path-predictable providers like S3).
	 *
	 * @param mixed      $downsize
	 * @param int        $attachment_id
	 * @param string|array $size
	 * @return array|false
	 */
	public function filter_image_downsize( $downsize, $attachment_id, $size ) {
		if ( ! is_string( $size ) ) {
			return $downsize;
		}

		$offload = $this->get_offload_data( $attachment_id );
		if ( empty( $offload['files'] ) ) {
			return $downsize;
		}

		$image_meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $image_meta ) || empty( $image_meta['file'] ) ) {
			return $downsize;
		}
		$main_rel = ltrim( str_replace( '\\', '/', $image_meta['file'] ), '/' );
		$dir      = dirname( $main_rel );
		$dir      = ( '.' === $dir ) ? '' : $dir;

		if ( 'full' === $size ) {
			if ( ! empty( $offload['files'][ $main_rel ]['url'] ) ) {
				return array(
					$offload['files'][ $main_rel ]['url'],
					isset( $image_meta['width'] ) ? $image_meta['width'] : 0,
					isset( $image_meta['height'] ) ? $image_meta['height'] : 0,
					false,
				);
			}
			return $downsize;
		}

		if ( empty( $image_meta['sizes'][ $size ]['file'] ) ) {
			return $downsize;
		}
		$size_data = $image_meta['sizes'][ $size ];
		$rel       = $dir ? $dir . '/' . $size_data['file'] : $size_data['file'];

		if ( empty( $offload['files'][ $rel ]['url'] ) ) {
			return $downsize;
		}

		return array(
			$offload['files'][ $rel ]['url'],
			isset( $size_data['width'] ) ? $size_data['width'] : 0,
			isset( $size_data['height'] ) ? $size_data['height'] : 0,
			true,
		);
	}

	/**
	 * Rewrites every candidate URL in a responsive-image srcset to its cloud
	 * URL, matched by width rather than by string substitution.
	 *
	 * @param array  $sources
	 * @param array  $size_array
	 * @param string $image_src
	 * @param array  $image_meta
	 * @param int    $attachment_id
	 * @return array
	 */
	public function filter_image_srcset( array $sources, array $size_array, $image_src, array $image_meta, $attachment_id ) {
		$offload = $this->get_offload_data( $attachment_id );
		if ( empty( $offload['files'] ) || empty( $image_meta['file'] ) ) {
			return $sources;
		}

		$main_rel = ltrim( str_replace( '\\', '/', $image_meta['file'] ), '/' );
		$dir      = dirname( $main_rel );
		$dir      = ( '.' === $dir ) ? '' : $dir;

		$width_map = array();
		if ( ! empty( $image_meta['width'] ) ) {
			$width_map[ (int) $image_meta['width'] ] = $main_rel;
		}
		if ( ! empty( $image_meta['sizes'] ) && is_array( $image_meta['sizes'] ) ) {
			foreach ( $image_meta['sizes'] as $size_data ) {
				if ( empty( $size_data['file'] ) || empty( $size_data['width'] ) ) {
					continue;
				}
				$rel = $dir ? $dir . '/' . $size_data['file'] : $size_data['file'];
				$width_map[ (int) $size_data['width'] ] = $rel;
			}
		}

		foreach ( $sources as $width => $source ) {
			if ( isset( $width_map[ $width ] ) && ! empty( $offload['files'][ $width_map[ $width ] ]['url'] ) ) {
				$sources[ $width ]['url'] = $offload['files'][ $width_map[ $width ] ]['url'];
			}
		}

		return $sources;
	}

	/** @param int $attachment_id */
	public function on_attachment_deleted( $attachment_id ) {
		$offload = $this->get_offload_data( $attachment_id );
		if ( empty( $offload['files'] ) || empty( $offload['provider'] ) ) {
			return;
		}
		$provider = CMO_Settings::get_provider( $offload['provider'] );
		if ( is_wp_error( $provider ) ) {
			return;
		}
		foreach ( $offload['files'] as $file ) {
			if ( ! empty( $file['id'] ) ) {
				$provider->delete( $file['id'] );
			}
		}
	}

	/**
	 * @param array $columns
	 * @return array
	 */
	public function add_storage_column( array $columns ) {
		$columns['cmo_storage'] = __( 'Storage', 'cloud-media-offload' );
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
		$offload = $this->get_offload_data( $attachment_id );
		if ( empty( $offload['provider'] ) ) {
			echo '<span class="cmo-badge cmo-badge-local">' . esc_html__( 'Local', 'cloud-media-offload' ) . '</span>';
			return;
		}
		$labels = array(
			's3'           => __( 'Amazon S3', 'cloud-media-offload' ),
			'google_drive' => __( 'Google Drive', 'cloud-media-offload' ),
			'dropbox'      => __( 'Dropbox', 'cloud-media-offload' ),
			'onedrive'     => __( 'OneDrive', 'cloud-media-offload' ),
		);
		$label = isset( $labels[ $offload['provider'] ] ) ? $labels[ $offload['provider'] ] : $offload['provider'];
		echo '<span class="cmo-badge cmo-badge-cloud">' . esc_html( $label ) . '</span>';
	}

	/**
	 * @param array $actions
	 * @return array
	 */
	public function add_bulk_action( array $actions ) {
		$actions['cmo_offload'] = __( 'Offload to cloud storage', 'cloud-media-offload' );
		return $actions;
	}

	/**
	 * @param string $redirect_to
	 * @param string $action
	 * @param array  $post_ids
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $action, array $post_ids ) {
		if ( 'cmo_offload' !== $action ) {
			return $redirect_to;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect_to;
		}

		$success = 0;
		$failed  = 0;
		foreach ( $post_ids as $attachment_id ) {
			$result = $this->offload_attachment( (int) $attachment_id );
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$success++;
			}
		}

		return add_query_arg( array(
			'cmo_offloaded' => $success,
			'cmo_failed'    => $failed,
		), $redirect_to );
	}

	public function render_bulk_action_notice() {
		if ( ! isset( $_GET['cmo_offloaded'] ) ) {
			return;
		}
		$success = (int) $_GET['cmo_offloaded'];
		$failed  = isset( $_GET['cmo_failed'] ) ? (int) $_GET['cmo_failed'] : 0;
		$class   = $failed ? 'notice-warning' : 'notice-success';
		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( sprintf(
				/* translators: 1: number offloaded, 2: number failed */
				__( 'Cloud Media Offload: %1$d file(s) offloaded, %2$d failed. Check the PHP error log for details on failures.', 'cloud-media-offload' ),
				$success,
				$failed
			) )
		);
	}
}
