<?php
/**
 * Dropbox storage adapter (Dropbox API v2).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_Dropbox implements CMO_Provider_Interface {

	/** @var string */
	private $app_key;
	/** @var string */
	private $app_secret;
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
		$this->app_key       = isset( $config['app_key'] ) ? $config['app_key'] : '';
		$this->app_secret    = isset( $config['app_secret'] ) ? $config['app_secret'] : '';
		$this->folder_path   = '/' . trim( isset( $config['folder_path'] ) ? (string) $config['folder_path'] : '', '/' );
		$this->access_token  = isset( $config['access_token'] ) ? $config['access_token'] : '';
		$this->refresh_token = isset( $config['refresh_token'] ) ? $config['refresh_token'] : '';
		$this->expires_at    = isset( $config['expires_at'] ) ? (int) $config['expires_at'] : 0;
		$this->token_updater = isset( $config['token_updater'] ) ? $config['token_updater'] : null;
	}

	public function get_display_name() {
		return __( 'Dropbox', 'cloud-media-offload' );
	}

	private function full_path( $remote_path ) {
		$folder = '/' === $this->folder_path ? '' : $this->folder_path;
		return $folder . '/' . ltrim( $remote_path, '/' );
	}

	/**
	 * @return true|WP_Error
	 */
	private function ensure_token() {
		if ( $this->access_token && time() < ( $this->expires_at - 60 ) ) {
			return true;
		}
		if ( ! $this->refresh_token ) {
			return new WP_Error( 'cmo_dropbox_not_connected', __( 'Dropbox is not connected.', 'cloud-media-offload' ) );
		}

		$response = wp_remote_post( 'https://api.dropbox.com/oauth2/token', array(
			'timeout' => 30,
			'body'    => array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $this->refresh_token,
				'client_id'     => $this->app_key,
				'client_secret' => $this->app_secret,
			),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			return new WP_Error( 'cmo_dropbox_refresh_failed', __( 'Failed to refresh the Dropbox access token. Try reconnecting.', 'cloud-media-offload' ) );
		}

		$this->access_token = $body['access_token'];
		$this->expires_at   = time() + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 14400 );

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

		$path    = $this->full_path( $remote_path );
		$api_arg = wp_json_encode( array(
			'path'       => $path,
			'mode'       => 'overwrite',
			'autorename' => false,
			'mute'       => true,
		) );

		$response = wp_remote_post( 'https://content.dropboxapi.com/2/files/upload', array(
			'timeout' => 120,
			'headers' => array(
				'Authorization'   => 'Bearer ' . $this->access_token,
				'Dropbox-API-Arg' => $api_arg,
				'Content-Type'    => 'application/octet-stream',
			),
			'body'    => $content,
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_dropbox_upload_failed', sprintf(
				/* translators: 1: HTTP status code, 2: response body */
				__( 'Dropbox upload failed (HTTP %1$d): %2$s', 'cloud-media-offload' ),
				$code,
				wp_remote_retrieve_body( $response )
			) );
		}

		$url = $this->get_or_create_shared_link( $path );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		return array( 'id' => $path, 'url' => $url );
	}

	/**
	 * @param string $path
	 * @return string|WP_Error
	 */
	private function get_or_create_shared_link( $path ) {
		$response = wp_remote_post( 'https://api.dropboxapi.com/2/sharing/create_shared_link_with_settings', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'path' => $path ) ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = wp_remote_retrieve_response_code( $response );

		if ( $code >= 200 && $code < 300 && ! empty( $body['url'] ) ) {
			return $this->to_direct_link( $body['url'] );
		}

		if ( isset( $body['error']['.tag'] ) && 'shared_link_already_exists' === $body['error']['.tag'] ) {
			$list = wp_remote_post( 'https://api.dropboxapi.com/2/sharing/list_shared_links', array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'path' => $path, 'direct_only' => true ) ),
			) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$list_body = json_decode( wp_remote_retrieve_body( $list ), true );
			if ( ! empty( $list_body['links'][0]['url'] ) ) {
				return $this->to_direct_link( $list_body['links'][0]['url'] );
			}
		}

		return new WP_Error( 'cmo_dropbox_share_failed', __( 'Could not create a Dropbox shared link for the uploaded file.', 'cloud-media-offload' ) );
	}

	private function to_direct_link( $url ) {
		return preg_replace( '/\?dl=0$/', '?raw=1', $url );
	}

	public function delete( $id ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = wp_remote_post( 'https://api.dropboxapi.com/2/files/delete_v2', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'path' => $id ) ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 409 === $code;
	}

	public function test_connection() {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = wp_remote_post( 'https://api.dropboxapi.com/2/users/get_current_account', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => 'null',
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_dropbox_auth_failed', __( 'Could not verify the Dropbox connection.', 'cloud-media-offload' ) );
		}
		return true;
	}
}
