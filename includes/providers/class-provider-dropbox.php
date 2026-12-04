<?php
/**
 * Dropbox storage adapter (Dropbox API v2).
 *
 * Small files use a single upload call; larger ones use an upload session
 * in chunks so they are never read into memory whole (and so files above
 * the 150 MB single-call limit work at all).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_Dropbox extends CMO_OAuth_Provider {

	const API     = 'https://api.dropboxapi.com/2';
	const CONTENT = 'https://content.dropboxapi.com/2';

	/** @var string Leading-slash folder, or "" for the root. */
	private $folder_path;

	public function __construct( array $config ) {
		$this->load_oauth_config( $config, 'app_key', 'app_secret' );
		$folder            = self::clean_path( isset( $config['folder_path'] ) ? $config['folder_path'] : '' );
		$this->folder_path = '' === $folder ? '' : '/' . $folder;
	}

	public function get_display_name() {
		return __( 'Dropbox', 'loom-cloud-media-offload' );
	}

	protected function token_endpoint() {
		return 'https://api.dropboxapi.com/oauth2/token';
	}

	/**
	 * @param string $remote_path
	 * @return string
	 */
	private function full_path( $remote_path ) {
		return $this->folder_path . '/' . self::clean_path( $remote_path );
	}

	/**
	 * Dropbox-API-Arg must be ASCII; wp_json_encode() escapes non-ASCII as \uXXXX.
	 *
	 * @param array $data
	 * @return string
	 */
	private static function api_arg( array $data ) {
		return (string) wp_json_encode( $data );
	}

	/**
	 * @param string $endpoint e.g. "/files/upload".
	 * @param array  $arg      Dropbox-API-Arg.
	 * @param string $body
	 * @return array|WP_Error
	 */
	private function content_call( $endpoint, array $arg, $body ) {
		return $this->api(
			self::CONTENT . $endpoint,
			array(
				'method'  => 'POST',
				'timeout' => 300,
				'headers' => array(
					'Dropbox-API-Arg' => self::api_arg( $arg ),
					'Content-Type'    => 'application/octet-stream',
				),
				'body'    => $body,
			)
		);
	}

	/**
	 * @param string $endpoint e.g. "/files/delete_v2".
	 * @param mixed  $payload
	 * @return array|WP_Error
	 */
	private function rpc( $endpoint, $payload ) {
		return $this->api(
			self::API . $endpoint,
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => null === $payload ? 'null' : wp_json_encode( $payload ),
			)
		);
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		$size = $this->readable_size( $local_path );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$path   = $this->full_path( $remote_path );
		$commit = array(
			'path'       => $path,
			'mode'       => 'overwrite',
			'autorename' => false,
			'mute'       => true,
		);

		if ( $size <= self::CHUNK_SIZE ) {
			$content = file_get_contents( $local_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a local upload (not a URL) as the request body.
			if ( false === $content ) {
				return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'loom-cloud-media-offload' ) );
			}
			$response = $this->content_call( '/files/upload', $commit, $content );
		} else {
			$response = $this->session_upload( $local_path, $size, $commit );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_dropbox_upload_failed', __( 'Dropbox upload', 'loom-cloud-media-offload' ), $response );
		}

		$url = $this->get_or_create_shared_link( $path );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		return array(
			'id'  => $path,
			'url' => $url,
		);
	}

	/**
	 * @param string $local_path
	 * @param int    $size
	 * @param array  $commit
	 * @return array|WP_Error Response of the finish call.
	 */
	private function session_upload( $local_path, $size, array $commit ) {
		$handle = fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed in chunks; WP_Filesystem has no partial-read API.
		if ( false === $handle ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not open local file for reading.', 'loom-cloud-media-offload' ) );
		}

		$chunk = (string) fread( $handle, self::CHUNK_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streamed in chunks; WP_Filesystem has no partial-read API.
		$start = $this->content_call( '/files/upload_session/start', array( 'close' => false ), $chunk );
		$data  = CMO_Http::json( $start );
		if ( ! CMO_Http::is_success( $start ) || empty( $data['session_id'] ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
			return CMO_Http::error( 'cmo_dropbox_upload_failed', __( 'Starting the Dropbox upload session', 'loom-cloud-media-offload' ), $start );
		}

		$session = $data['session_id'];
		$offset  = strlen( $chunk );

		while ( $offset < $size ) {
			$chunk = (string) fread( $handle, self::CHUNK_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streamed in chunks; WP_Filesystem has no partial-read API.
			if ( '' === $chunk ) {
				break;
			}
			$cursor = array(
				'session_id' => $session,
				'offset'     => $offset,
			);
			if ( $offset + strlen( $chunk ) >= $size ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
				return $this->content_call(
					'/files/upload_session/finish',
					array(
						'cursor' => $cursor,
						'commit' => $commit,
					),
					$chunk
				);
			}
			$append = $this->content_call( '/files/upload_session/append_v2', array( 'cursor' => $cursor ), $chunk );
			if ( ! CMO_Http::is_success( $append ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
				return CMO_Http::error( 'cmo_dropbox_upload_failed', __( 'Dropbox upload', 'loom-cloud-media-offload' ), $append );
			}
			$offset += strlen( $chunk );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.
		return $this->content_call(
			'/files/upload_session/finish',
			array(
				'cursor' => array(
					'session_id' => $session,
					'offset'     => $offset,
				),
				'commit' => $commit,
			),
			''
		);
	}

	/**
	 * @param string $path
	 * @return string|WP_Error
	 */
	private function get_or_create_shared_link( $path ) {
		$response = $this->rpc( '/sharing/create_shared_link_with_settings', array( 'path' => $path ) );
		$body     = CMO_Http::json( $response );

		if ( CMO_Http::is_success( $response ) && ! empty( $body['url'] ) ) {
			return self::to_direct_link( $body['url'] );
		}

		if ( isset( $body['error']['.tag'] ) && 'shared_link_already_exists' === $body['error']['.tag'] ) {
			if ( ! empty( $body['error']['shared_link_already_exists']['metadata']['url'] ) ) {
				return self::to_direct_link( $body['error']['shared_link_already_exists']['metadata']['url'] );
			}
			$list = $this->rpc(
				'/sharing/list_shared_links',
				array(
					'path'        => $path,
					'direct_only' => true,
				)
			);
			$data = CMO_Http::json( $list );
			if ( ! empty( $data['links'][0]['url'] ) ) {
				return self::to_direct_link( $data['links'][0]['url'] );
			}
		}

		return is_wp_error( $response )
			? $response
			: CMO_Http::error( 'cmo_dropbox_share_failed', __( 'Creating the Dropbox shared link', 'loom-cloud-media-offload' ), $response );
	}

	/**
	 * Turns a Dropbox share link into one that serves the raw file bytes.
	 *
	 * Handles both the legacy "/s/…?dl=0" links and the current
	 * "/scl/fi/…?rlkey=…&dl=0" links (the 1.0.0 regex only matched the
	 * former, so new links served an HTML preview page instead of the image).
	 *
	 * @param string $url
	 * @return string
	 */
	public static function to_direct_link( $url ) {
		$url   = CMO_Http::force_https( $url );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return $url;
		}
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
		}
		unset( $query['dl'], $query['raw'] );
		$query['raw'] = '1';

		return 'https://' . $parts['host'] . ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	public function download( $id, $local_path ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return $this->stream_to_file(
			self::CONTENT . '/files/download',
			$this->with_auth(
				array(
					'method'  => 'POST',
					'headers' => array( 'Dropbox-API-Arg' => self::api_arg( array( 'path' => (string) $id ) ) ),
				)
			),
			$local_path,
			__( 'Dropbox download', 'loom-cloud-media-offload' )
		);
	}

	public function get_public_url( $id, $remote_path ) {
		return $this->get_or_create_shared_link( '' !== (string) $id ? (string) $id : $this->full_path( $remote_path ) );
	}

	public function delete( $id ) {
		$response = $this->rpc( '/files/delete_v2', array( 'path' => (string) $id ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( CMO_Http::is_success( $response ) ) {
			return true;
		}
		// 409 path_lookup/not_found: already gone, which is the goal.
		$body = CMO_Http::json( $response );
		return 409 === (int) wp_remote_retrieve_response_code( $response )
			&& isset( $body['error_summary'] ) && false !== strpos( $body['error_summary'], 'not_found' );
	}

	public function test_connection() {
		$response = $this->rpc( '/users/get_current_account', null );
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_dropbox_auth_failed', __( 'Verifying the Dropbox connection', 'loom-cloud-media-offload' ), $response );
		}
		return true;
	}
}
