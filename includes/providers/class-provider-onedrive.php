<?php
/**
 * Microsoft OneDrive storage adapter (Microsoft Graph API v1.0).
 *
 * Uploads always use a resumable upload session so both small images and
 * large video files are handled the same way, streamed from disk in chunks
 * instead of being loaded into memory whole.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_OneDrive implements CMO_Provider_Interface {

	/** @var string */
	private $client_id;
	/** @var string */
	private $client_secret;
	/** @var string */
	private $tenant;
	/** @var string */
	private $folder_path;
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
		$this->tenant         = ! empty( $config['tenant'] ) ? $config['tenant'] : 'common';
		$this->folder_path   = trim( isset( $config['folder_path'] ) ? (string) $config['folder_path'] : '', '/' );
		$this->access_token  = isset( $config['access_token'] ) ? $config['access_token'] : '';
		$this->refresh_token = isset( $config['refresh_token'] ) ? $config['refresh_token'] : '';
		$this->expires_at    = isset( $config['expires_at'] ) ? (int) $config['expires_at'] : 0;
		$this->token_updater = isset( $config['token_updater'] ) ? $config['token_updater'] : null;
	}

	public function get_display_name() {
		return __( 'OneDrive', 'cloud-media-offload' );
	}

	private function full_path( $remote_path ) {
		$parts = array_filter( array( $this->folder_path, ltrim( $remote_path, '/' ) ) );
		return implode( '/', $parts );
	}

	/**
	 * @return true|WP_Error
	 */
	private function ensure_token() {
		if ( $this->access_token && time() < ( $this->expires_at - 60 ) ) {
			return true;
		}
		if ( ! $this->refresh_token ) {
			return new WP_Error( 'cmo_onedrive_not_connected', __( 'OneDrive is not connected.', 'cloud-media-offload' ) );
		}

		$response = wp_remote_post( 'https://login.microsoftonline.com/' . $this->tenant . '/oauth2/v2.0/token', array(
			'timeout' => 30,
			'body'    => array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $this->refresh_token,
				'client_id'     => $this->client_id,
				'client_secret' => $this->client_secret,
				'scope'         => 'offline_access Files.ReadWrite',
			),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			return new WP_Error( 'cmo_onedrive_refresh_failed', __( 'Failed to refresh the OneDrive access token. Try reconnecting.', 'cloud-media-offload' ) );
		}

		$this->access_token  = $body['access_token'];
		$this->refresh_token = ! empty( $body['refresh_token'] ) ? $body['refresh_token'] : $this->refresh_token;
		$this->expires_at    = time() + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600 );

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
		$size = filesize( $local_path );
		if ( false === $size ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'cloud-media-offload' ) );
		}

		$path         = $this->full_path( $remote_path );
		$encoded_path = implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );

		$session_response = wp_remote_post( 'https://graph.microsoft.com/v1.0/me/drive/root:/' . $encoded_path . ':/createUploadSession', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array(
				'item' => array( '@microsoft.graph.conflictBehavior' => 'replace' ),
			) ),
		) );
		if ( is_wp_error( $session_response ) ) {
			return $session_response;
		}

		$session = json_decode( wp_remote_retrieve_body( $session_response ), true );
		if ( empty( $session['uploadUrl'] ) ) {
			return new WP_Error( 'cmo_onedrive_session_failed', sprintf(
				/* translators: %s: response body */
				__( 'Could not start the OneDrive upload session: %s', 'cloud-media-offload' ),
				wp_remote_retrieve_body( $session_response )
			) );
		}

		$item = $this->upload_chunks( $session['uploadUrl'], $local_path, $size );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( empty( $item['id'] ) ) {
			return new WP_Error( 'cmo_onedrive_upload_failed', __( 'OneDrive upload did not return a file ID.', 'cloud-media-offload' ) );
		}

		$url = $this->create_share_link( $item['id'] );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		return array( 'id' => $item['id'], 'url' => $url );
	}

	/**
	 * @param string $upload_url
	 * @param string $local_path
	 * @param int    $size
	 * @return array|WP_Error The final driveItem response body, decoded.
	 */
	private function upload_chunks( $upload_url, $local_path, $size ) {
		$chunk_size = 10 * 1024 * 1024; // Must be a multiple of 320 KiB; 10 MiB qualifies.
		$handle     = fopen( $local_path, 'rb' );
		if ( false === $handle ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not open local file for reading.', 'cloud-media-offload' ) );
		}

		$item   = null;
		$offset = 0;

		while ( $offset < $size ) {
			$length = min( $chunk_size, $size - $offset );
			$chunk  = fread( $handle, $length );
			if ( false === $chunk ) {
				fclose( $handle );
				return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'cloud-media-offload' ) );
			}
			$range_end = $offset + strlen( $chunk ) - 1;

			$chunk_response = wp_remote_request( $upload_url, array(
				'method'  => 'PUT',
				'timeout' => 120,
				'headers' => array(
					'Content-Length' => (string) strlen( $chunk ),
					'Content-Range'  => 'bytes ' . $offset . '-' . $range_end . '/' . $size,
				),
				'body'    => $chunk,
			) );

			if ( is_wp_error( $chunk_response ) ) {
				fclose( $handle );
				return $chunk_response;
			}
			$code = wp_remote_retrieve_response_code( $chunk_response );
			if ( ! in_array( $code, array( 200, 201, 202 ), true ) ) {
				fclose( $handle );
				return new WP_Error( 'cmo_onedrive_upload_failed', sprintf(
					/* translators: 1: HTTP status code, 2: response body */
					__( 'OneDrive upload failed (HTTP %1$d): %2$s', 'cloud-media-offload' ),
					$code,
					wp_remote_retrieve_body( $chunk_response )
				) );
			}
			if ( in_array( $code, array( 200, 201 ), true ) ) {
				$item = json_decode( wp_remote_retrieve_body( $chunk_response ), true );
			}
			$offset += strlen( $chunk );
		}

		fclose( $handle );
		return null === $item ? array() : $item;
	}

	/**
	 * @param string $item_id
	 * @return string|WP_Error
	 */
	private function create_share_link( $item_id ) {
		$response = wp_remote_post( 'https://graph.microsoft.com/v1.0/me/drive/items/' . $item_id . '/createLink', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'type' => 'view', 'scope' => 'anonymous' ) ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['link']['webUrl'] ) ) {
			return new WP_Error( 'cmo_onedrive_share_failed', __( 'Could not create a OneDrive sharing link for the uploaded file.', 'cloud-media-offload' ) );
		}
		$web_url   = $body['link']['webUrl'];
		$separator = ( false === strpos( $web_url, '?' ) ) ? '?' : '&';
		return $web_url . $separator . 'download=1';
	}

	public function delete( $id ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = wp_remote_request( 'https://graph.microsoft.com/v1.0/me/drive/items/' . $id, array(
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
		$response = wp_remote_get( 'https://graph.microsoft.com/v1.0/me/drive', array(
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->access_token ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_onedrive_auth_failed', __( 'Could not verify the OneDrive connection.', 'cloud-media-offload' ) );
		}
		return true;
	}
}
