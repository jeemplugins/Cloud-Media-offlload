<?php
/**
 * Microsoft OneDrive storage adapter (Microsoft Graph API v1.0).
 *
 * Uploads always use a resumable upload session, streamed from disk in
 * chunks instead of being loaded into memory whole.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_OneDrive extends CMO_OAuth_Provider {

	const GRAPH = 'https://graph.microsoft.com/v1.0';
	const SCOPE = 'offline_access Files.ReadWrite User.Read';

	/** @var string */
	private $tenant;
	/** @var string */
	private $folder_path;

	public function __construct( array $config ) {
		$this->load_oauth_config( $config, 'client_id', 'client_secret' );
		$this->tenant      = ! empty( $config['tenant'] ) ? (string) $config['tenant'] : 'common';
		$this->folder_path = self::clean_path( isset( $config['folder_path'] ) ? $config['folder_path'] : '' );
	}

	public function get_display_name() {
		return __( 'OneDrive', 'loom-cloud-media-offload' );
	}

	protected function token_endpoint() {
		return 'https://login.microsoftonline.com/' . rawurlencode( $this->tenant ) . '/oauth2/v2.0/token';
	}

	protected function refresh_extra_fields() {
		return array( 'scope' => self::SCOPE );
	}

	/**
	 * @param string $remote_path
	 * @return string
	 */
	private function full_path( $remote_path ) {
		return self::clean_path( ( $this->folder_path ? $this->folder_path . '/' : '' ) . $remote_path );
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		$size = $this->readable_size( $local_path );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$encoded = implode( '/', array_map( 'rawurlencode', explode( '/', $this->full_path( $remote_path ) ) ) );
		$session = $this->api(
			self::GRAPH . '/me/drive/root:/' . $encoded . ':/createUploadSession',
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'item' => array( '@microsoft.graph.conflictBehavior' => 'replace' ) ) ),
			)
		);
		$data    = CMO_Http::json( $session );
		if ( ! CMO_Http::is_success( $session ) || empty( $data['uploadUrl'] ) ) {
			return CMO_Http::error( 'cmo_onedrive_session_failed', __( 'Starting the OneDrive upload session', 'loom-cloud-media-offload' ), $session );
		}

		$item = $this->upload_chunks( $data['uploadUrl'], $local_path, $size );
		if ( is_wp_error( $item ) ) {
			// Free the server-side session (the URL is pre-authenticated).
			CMO_Http::request( $data['uploadUrl'], array( 'method' => 'DELETE' ) );
			return $item;
		}

		$url = $this->create_share_link( $item['id'] );
		if ( is_wp_error( $url ) ) {
			$this->delete( $item['id'] );
			return $url;
		}

		return array(
			'id'  => (string) $item['id'],
			'url' => $url,
		);
	}

	/**
	 * @param string $upload_url Pre-authenticated; must not get an Authorization header.
	 * @param string $local_path
	 * @param int    $size
	 * @return array|WP_Error The final driveItem.
	 */
	private function upload_chunks( $upload_url, $local_path, $size ) {
		$handle = fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed in chunks; WP_Filesystem has no partial-read API.
		if ( false === $handle ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not open local file for reading.', 'loom-cloud-media-offload' ) );
		}

		$item   = array();
		$offset = 0;

		while ( $offset < $size ) {
			$chunk = fread( $handle, (int) min( self::CHUNK_SIZE, $size - $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streamed in chunks; WP_Filesystem has no partial-read API.
			if ( false === $chunk || '' === $chunk ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
				return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'loom-cloud-media-offload' ) );
			}

			$response = CMO_Http::request(
				$upload_url,
				array(
					'method'  => 'PUT',
					'timeout' => 300,
					'headers' => array(
						'Content-Length' => (string) strlen( $chunk ),
						'Content-Range'  => 'bytes ' . $offset . '-' . ( $offset + strlen( $chunk ) - 1 ) . '/' . $size,
					),
					'body'    => $chunk,
				)
			);
			if ( ! CMO_Http::is_success( $response ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
				return CMO_Http::error( 'cmo_onedrive_upload_failed', __( 'OneDrive upload', 'loom-cloud-media-offload' ), $response );
			}
			if ( in_array( (int) wp_remote_retrieve_response_code( $response ), array( 200, 201 ), true ) ) {
				$item = CMO_Http::json( $response );
			}
			$offset += strlen( $chunk );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.

		if ( empty( $item['id'] ) ) {
			return new WP_Error( 'cmo_onedrive_upload_failed', __( 'OneDrive upload did not return a file ID.', 'loom-cloud-media-offload' ) );
		}
		return $item;
	}

	/**
	 * Creates an anonymous view link and converts it to a URL that returns
	 * the file itself rather than OneDrive's preview page.
	 *
	 * @param string $item_id
	 * @return string|WP_Error
	 */
	private function create_share_link( $item_id ) {
		$response = $this->api(
			self::GRAPH . '/me/drive/items/' . rawurlencode( (string) $item_id ) . '/createLink',
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'type'  => 'view',
						'scope' => 'anonymous',
					)
				),
			)
		);
		$body     = CMO_Http::json( $response );
		if ( ! CMO_Http::is_success( $response ) || empty( $body['link']['webUrl'] ) ) {
			return CMO_Http::error( 'cmo_onedrive_share_failed', __( 'Creating the OneDrive sharing link', 'loom-cloud-media-offload' ), $response );
		}
		return self::to_direct_link( $body['link']['webUrl'] );
	}

	/**
	 * Personal OneDrive links (1drv.ms / onedrive.live.com) are served raw
	 * through the shares API; work/school (SharePoint) links accept download=1.
	 *
	 * @param string $web_url
	 * @return string
	 */
	public static function to_direct_link( $web_url ) {
		$web_url = CMO_Http::force_https( $web_url );
		$host    = strtolower( (string) wp_parse_url( $web_url, PHP_URL_HOST ) );

		if ( in_array( $host, array( '1drv.ms', 'onedrive.live.com' ), true ) ) {
			$share_id = 'u!' . rtrim( strtr( base64_encode( $web_url ), '+/', '-_' ), '=' );
			$url      = 'https://api.onedrive.com/v1.0/shares/' . $share_id . '/root/content';
		} else {
			$url = $web_url . ( false === strpos( $web_url, '?' ) ? '?' : '&' ) . 'download=1';
		}
		return (string) apply_filters( 'cmo_onedrive_public_url', $url, $web_url );
	}

	public function download( $id, $local_path ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		// Graph answers 302 to a pre-authenticated download URL on another
		// host; CMO_Http follows it over HTTPS and drops the bearer token.
		return $this->stream_to_file(
			self::GRAPH . '/me/drive/items/' . rawurlencode( (string) $id ) . '/content',
			$this->with_auth( array() ),
			$local_path,
			__( 'OneDrive download', 'loom-cloud-media-offload' )
		);
	}

	public function get_public_url( $id, $remote_path ) {
		return $this->create_share_link( (string) $id );
	}

	public function delete( $id ) {
		$response = $this->api(
			self::GRAPH . '/me/drive/items/' . rawurlencode( (string) $id ),
			array( 'method' => 'DELETE' )
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 404 === $code;
	}

	public function test_connection() {
		$response = $this->api( self::GRAPH . '/me/drive' );
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_onedrive_auth_failed', __( 'Verifying the OneDrive connection', 'loom-cloud-media-offload' ), $response );
		}
		return true;
	}
}
