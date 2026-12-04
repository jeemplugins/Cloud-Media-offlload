<?php
/**
 * Google Drive storage adapter (Drive API v3, drive.file scope).
 *
 * Uses the resumable upload protocol for every file: the old multipart
 * upload is limited to 5 MB and loaded the whole file into memory.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_Google_Drive extends CMO_OAuth_Provider {

	const API    = 'https://www.googleapis.com/drive/v3/files';
	const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

	/** @var string */
	private $folder_id;

	public function __construct( array $config ) {
		$this->load_oauth_config( $config, 'client_id', 'client_secret' );
		$this->folder_id = isset( $config['folder_id'] ) ? (string) $config['folder_id'] : '';
	}

	public function get_display_name() {
		return __( 'Google Drive', 'loom-cloud-media-offload' );
	}

	protected function token_endpoint() {
		return 'https://oauth2.googleapis.com/token';
	}

	/**
	 * @param string $file_id
	 * @return string
	 */
	private function public_url_for( $file_id ) {
		return (string) apply_filters(
			'cmo_google_drive_public_url',
			'https://drive.google.com/uc?export=view&id=' . rawurlencode( $file_id ),
			$file_id
		);
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		$size = $this->readable_size( $local_path );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$metadata = array(
			'name'     => self::clean_path( $remote_path ),
			'mimeType' => $mime_type,
		);
		if ( $this->folder_id ) {
			$metadata['parents'] = array( $this->folder_id );
		}

		$session = $this->api(
			self::UPLOAD . '?uploadType=resumable&supportsAllDrives=true&fields=id',
			array(
				'method'  => 'POST',
				'headers' => array(
					'Content-Type'            => 'application/json; charset=UTF-8',
					'X-Upload-Content-Type'   => $mime_type,
					'X-Upload-Content-Length' => (string) $size,
				),
				'body'    => wp_json_encode( $metadata ),
			)
		);
		$session_url = wp_remote_retrieve_header( $session, 'location' );
		if ( ! CMO_Http::is_success( $session ) || ! $session_url ) {
			return CMO_Http::error( 'cmo_gdrive_upload_failed', __( 'Starting the Google Drive upload', 'loom-cloud-media-offload' ), $session );
		}

		$item = $this->upload_chunks( (string) $session_url, $local_path, $size );
		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$file_id = (string) $item['id'];
		$shared  = $this->make_public( $file_id );
		if ( is_wp_error( $shared ) ) {
			// A private file would render as a broken image: undo the upload.
			$this->delete( $file_id );
			return $shared;
		}

		return array(
			'id'  => $file_id,
			'url' => $this->public_url_for( $file_id ),
		);
	}

	/**
	 * @param string $session_url
	 * @param string $local_path
	 * @param int    $size
	 * @return array|WP_Error Decoded file resource.
	 */
	private function upload_chunks( $session_url, $local_path, $size ) {
		$handle = fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed in chunks; WP_Filesystem has no partial-read API.
		if ( false === $handle ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not open local file for reading.', 'loom-cloud-media-offload' ) );
		}

		$offset = 0;
		$result = new WP_Error( 'cmo_gdrive_upload_failed', __( 'Google Drive upload did not return a file ID.', 'loom-cloud-media-offload' ) );

		do {
			$chunk = (string) fread( $handle, self::CHUNK_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streamed in chunks; WP_Filesystem has no partial-read API.
			$len   = strlen( $chunk );
			$range = $size > 0 ? 'bytes ' . $offset . '-' . ( $offset + $len - 1 ) . '/' . $size : 'bytes */0';

			$response = CMO_Http::request(
				$session_url,
				array(
					'method'  => 'PUT',
					'timeout' => 300,
					'headers' => array( 'Content-Range' => $range ),
					'body'    => $chunk,
				)
			);
			$code     = (int) wp_remote_retrieve_response_code( $response );

			if ( 308 === $code ) {
				$offset += $len;
				continue;
			}
			if ( CMO_Http::is_success( $response ) ) {
				$data   = CMO_Http::json( $response );
				$result = ! empty( $data['id'] ) ? $data : $result;
			} else {
				$result = CMO_Http::error( 'cmo_gdrive_upload_failed', __( 'Google Drive upload', 'loom-cloud-media-offload' ), $response );
			}
			break;
		} while ( $offset < $size );

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
		return $result;
	}

	/**
	 * @param string $file_id
	 * @return true|WP_Error
	 */
	private function make_public( $file_id ) {
		$response = $this->api(
			self::API . '/' . rawurlencode( $file_id ) . '/permissions?supportsAllDrives=true',
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'role' => 'reader',
						'type' => 'anyone',
					)
				),
			)
		);
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_gdrive_share_failed', __( 'Sharing the Google Drive file publicly', 'loom-cloud-media-offload' ), $response );
		}
		return true;
	}

	public function download( $id, $local_path ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return $this->stream_to_file(
			self::API . '/' . rawurlencode( (string) $id ) . '?alt=media&supportsAllDrives=true',
			$this->with_auth( array() ),
			$local_path,
			__( 'Google Drive download', 'loom-cloud-media-offload' )
		);
	}

	public function get_public_url( $id, $remote_path ) {
		$shared = $this->make_public( (string) $id );
		return is_wp_error( $shared ) ? $shared : $this->public_url_for( (string) $id );
	}

	public function delete( $id ) {
		$response = $this->api(
			self::API . '/' . rawurlencode( (string) $id ) . '?supportsAllDrives=true',
			array( 'method' => 'DELETE' )
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 404 === $code;
	}

	public function test_connection() {
		$response = $this->api( 'https://www.googleapis.com/drive/v3/about?fields=user' );
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_gdrive_auth_failed', __( 'Verifying the Google Drive connection', 'loom-cloud-media-offload' ), $response );
		}
		return true;
	}
}
