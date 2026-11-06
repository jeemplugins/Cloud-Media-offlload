<?php
/**
 * Google Drive storage adapter (Drive API v3, drive.file scope).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_Google_Drive implements CMO_Provider_Interface {

	/** @var string */
	private $client_id;
	/** @var string */
	private $client_secret;
	/** @var string */
	private $folder_id;
	/** @var string */
	private $access_token;
	/** @var string */
	private $refresh_token;
	/** @var int */
	private $expires_at;
	/** @var callable|null */
	private $token_updater;

	public function __construct( array $config ) {
		$this->client_id     = isset( $config['client_id'] ) ? $config['client_id'] : '';
		$this->client_secret = isset( $config['client_secret'] ) ? $config['client_secret'] : '';
		$this->folder_id     = isset( $config['folder_id'] ) ? $config['folder_id'] : '';
		$this->access_token  = isset( $config['access_token'] ) ? $config['access_token'] : '';
		$this->refresh_token = isset( $config['refresh_token'] ) ? $config['refresh_token'] : '';
		$this->expires_at    = isset( $config['expires_at'] ) ? (int) $config['expires_at'] : 0;
		$this->token_updater = isset( $config['token_updater'] ) ? $config['token_updater'] : null;
	}

	public function get_display_name() {
		return __( 'Google Drive', 'cloud-media-offload' );
	}

	/**
	 * @return true|WP_Error
	 */
	private function ensure_token() {
		if ( $this->access_token && time() < ( $this->expires_at - 60 ) ) {
			return true;
		}
		if ( ! $this->refresh_token ) {
			return new WP_Error( 'cmo_gdrive_not_connected', __( 'Google Drive is not connected.', 'cloud-media-offload' ) );
		}

		$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
			'timeout' => 30,
			'body'    => array(
				'client_id'     => $this->client_id,
				'client_secret' => $this->client_secret,
				'refresh_token' => $this->refresh_token,
				'grant_type'    => 'refresh_token',
			),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			return new WP_Error( 'cmo_gdrive_refresh_failed', __( 'Failed to refresh the Google Drive access token. Try reconnecting.', 'cloud-media-offload' ) );
		}

		$this->access_token = $body['access_token'];
		$this->expires_at   = time() + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600 );

		if ( is_callable( $this->token_updater ) ) {
			call_user_func( $this->token_updater, array(
				'access_token'  => $this->access_token,
				'refresh_token' => $this->refresh_token,
				'expires_at'    => $this->expires_at,
			) );
		}

		return true;
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		if ( ! file_exists( $local_path ) ) {
			return new WP_Error( 'cmo_missing_file', __( 'Local file not found.', 'cloud-media-offload' ) );
		}
		$content = file_get_contents( $local_path );
		if ( false === $content ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'cloud-media-offload' ) );
		}

		$metadata = array( 'name' => $remote_path );
		if ( $this->folder_id ) {
			$metadata['parents'] = array( $this->folder_id );
		}

		$boundary = 'cmo-' . md5( uniqid( '', true ) );
		$body  = '--' . $boundary . "\r\n";
		$body .= "Content-Type: application/json; charset=UTF-8\r\n\r\n";
		$body .= wp_json_encode( $metadata ) . "\r\n";
		$body .= '--' . $boundary . "\r\n";
		$body .= 'Content-Type: ' . $mime_type . "\r\n\r\n";
		$body .= $content . "\r\n";
		$body .= '--' . $boundary . '--';

		$response = wp_remote_post( 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id', array(
			'timeout' => 120,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'multipart/related; boundary=' . $boundary,
			),
			'body'    => $body,
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || empty( $data['id'] ) ) {
			return new WP_Error( 'cmo_gdrive_upload_failed', sprintf(
				/* translators: 1: HTTP status code, 2: response body */
				__( 'Google Drive upload failed (HTTP %1$d): %2$s', 'cloud-media-offload' ),
				$code,
				wp_remote_retrieve_body( $response )
			) );
		}

		$file_id = $data['id'];
		$this->make_public( $file_id );

		return array( 'id' => $file_id, 'url' => 'https://drive.google.com/uc?export=view&id=' . $file_id );
	}

	private function make_public( $file_id ) {
		wp_remote_post( 'https://www.googleapis.com/drive/v3/files/' . $file_id . '/permissions', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'role' => 'reader', 'type' => 'anyone' ) ),
		) );
	}

	public function delete( $id ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = wp_remote_request( 'https://www.googleapis.com/drive/v3/files/' . $id, array(
			'method'  => 'DELETE',
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->access_token ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 404 === $code;
	}

	public function test_connection() {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = wp_remote_get( 'https://www.googleapis.com/drive/v3/about?fields=user', array(
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->access_token ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_gdrive_auth_failed', __( 'Could not verify the Google Drive connection.', 'cloud-media-offload' ) );
		}
		return true;
	}
}
