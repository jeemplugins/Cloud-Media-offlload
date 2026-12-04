<?php
/**
 * Shared plumbing for provider adapters: safe streaming downloads, OAuth2
 * token refresh, and remote-path normalisation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class CMO_Provider_Base implements CMO_Provider_Interface {

	/** Chunk size for resumable uploads: a multiple of 320 KiB and 256 KiB. */
	const CHUNK_SIZE = 10485760; // 10 MiB.

	/**
	 * WordPress's direct filesystem class, for files PHP itself writes in
	 * the uploads folder (downloads, temporary files). FTP/SSH credentials
	 * are never needed there, so the direct method is always the right one.
	 *
	 * @return WP_Filesystem_Direct
	 */
	public static function filesystem() {
		static $filesystem = null;
		if ( null === $filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			// Normally defined by WP_Filesystem(); the direct class needs them for chmod.
			if ( ! defined( 'FS_CHMOD_DIR' ) ) {
				define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 | 0755 ) );
			}
			if ( ! defined( 'FS_CHMOD_FILE' ) ) {
				define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
			}
			$filesystem = new WP_Filesystem_Direct( null );
		}
		return $filesystem;
	}

	/**
	 * Normalises a relative path and rejects traversal segments.
	 *
	 * @param string $path
	 * @return string
	 */
	public static function clean_path( $path ) {
		$parts = array();
		foreach ( explode( '/', str_replace( '\\', '/', (string) $path ) ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				continue;
			}
			$parts[] = $segment;
		}
		return implode( '/', $parts );
	}

	/**
	 * Streams a remote file to disk via a temporary file, so a failed
	 * download never leaves a truncated file at the final path.
	 *
	 * @param string $url
	 * @param array  $args
	 * @param string $local_path
	 * @param string $what       Label used in error messages.
	 * @return true|WP_Error
	 */
	protected function stream_to_file( $url, array $args, $local_path, $what ) {
		$dir = dirname( $local_path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'cmo_mkdir_failed', __( 'Could not create the local uploads folder.', 'loom-cloud-media-offload' ) );
		}

		$temp = $local_path . '.cmo-part';
		$args = array_merge(
			array( 'timeout' => 300 ),
			$args,
			array(
				'stream'   => true,
				'filename' => $temp,
			)
		);

		$response = CMO_Http::request( $url, $args, 5 );
		if ( ! CMO_Http::is_success( $response ) ) {
			$error = is_wp_error( $response ) ? $response : CMO_Http::error( 'cmo_download_failed', $what, $response );
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
			return $error;
		}

		if ( ! file_exists( $temp ) || ! self::filesystem()->move( $temp, $local_path, true ) ) {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
			return new WP_Error( 'cmo_write_failed', __( 'Could not write the downloaded file to disk.', 'loom-cloud-media-offload' ) );
		}

		return true;
	}

	/**
	 * @param string $local_path
	 * @return int|WP_Error File size.
	 */
	protected function readable_size( $local_path ) {
		if ( ! is_file( $local_path ) || ! is_readable( $local_path ) ) {
			return new WP_Error( 'cmo_missing_file', __( 'Local file not found.', 'loom-cloud-media-offload' ) );
		}
		$size = filesize( $local_path );
		if ( false === $size ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'loom-cloud-media-offload' ) );
		}
		return (int) $size;
	}
}

/**
 * Base for the OAuth2 providers (Google Drive, Dropbox, OneDrive).
 */
abstract class CMO_OAuth_Provider extends CMO_Provider_Base {

	/** @var string */
	protected $client_id = '';
	/** @var string */
	protected $client_secret = '';
	/** @var string */
	protected $access_token = '';
	/** @var string */
	protected $refresh_token = '';
	/** @var int */
	protected $expires_at = 0;
	/** @var callable|null */
	protected $token_updater;

	/** @return string HTTPS token endpoint. */
	abstract protected function token_endpoint();

	/** @return array Extra fields for the refresh request (e.g. scope). */
	protected function refresh_extra_fields() {
		return array();
	}

	/**
	 * @param array  $config
	 * @param string $id_key
	 * @param string $secret_key
	 */
	protected function load_oauth_config( array $config, $id_key, $secret_key ) {
		$this->client_id     = isset( $config[ $id_key ] ) ? (string) $config[ $id_key ] : '';
		$this->client_secret = isset( $config[ $secret_key ] ) ? (string) $config[ $secret_key ] : '';
		$this->access_token  = isset( $config['access_token'] ) ? (string) $config['access_token'] : '';
		$this->refresh_token = isset( $config['refresh_token'] ) ? (string) $config['refresh_token'] : '';
		$this->expires_at    = isset( $config['expires_at'] ) ? (int) $config['expires_at'] : 0;
		$this->token_updater = isset( $config['token_updater'] ) && is_callable( $config['token_updater'] ) ? $config['token_updater'] : null;
	}

	/**
	 * Refreshes the access token when it is missing or about to expire.
	 *
	 * @param bool $force Refresh even if the cached token looks valid.
	 * @return true|WP_Error
	 */
	protected function ensure_token( $force = false ) {
		if ( ! $force && $this->access_token && time() < ( $this->expires_at - 120 ) ) {
			return true;
		}
		if ( '' === $this->refresh_token ) {
			return new WP_Error(
				'cmo_not_connected',
				sprintf(
					/* translators: %s: provider name */
					__( '%s is not connected. Open its tab and click Connect.', 'loom-cloud-media-offload' ),
					$this->get_display_name()
				)
			);
		}

		$response = CMO_Http::request(
			$this->token_endpoint(),
			array(
				'method' => 'POST',
				'body'   => array_merge(
					array(
						'grant_type'    => 'refresh_token',
						'refresh_token' => $this->refresh_token,
						'client_id'     => $this->client_id,
						'client_secret' => $this->client_secret,
					),
					$this->refresh_extra_fields()
				),
			)
		);

		$body = CMO_Http::json( $response );
		if ( ! CMO_Http::is_success( $response ) || empty( $body['access_token'] ) ) {
			$error = is_wp_error( $response ) ? $response : CMO_Http::error( 'cmo_refresh_failed', __( 'Refreshing the access token', 'loom-cloud-media-offload' ), $response );
			return new WP_Error(
				'cmo_refresh_failed',
				sprintf(
					/* translators: 1: provider name, 2: error detail */
					__( 'Could not refresh the %1$s access token. Try reconnecting. (%2$s)', 'loom-cloud-media-offload' ),
					$this->get_display_name(),
					$error->get_error_message()
				)
			);
		}

		$this->access_token = (string) $body['access_token'];
		$this->expires_at   = time() + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600 );
		if ( ! empty( $body['refresh_token'] ) ) {
			$this->refresh_token = (string) $body['refresh_token'];
		}

		if ( $this->token_updater ) {
			call_user_func(
				$this->token_updater,
				array(
					'access_token'  => $this->access_token,
					'refresh_token' => $this->refresh_token,
					'expires_at'    => $this->expires_at,
				)
			);
		}

		return true;
	}

	/**
	 * Sends an authenticated API request, refreshing the token once and
	 * retrying if the provider answers 401.
	 *
	 * @param string $url
	 * @param array  $args
	 * @param int    $redirects
	 * @return array|WP_Error
	 */
	protected function api( $url, array $args = array(), $redirects = 0 ) {
		$ready = $this->ensure_token();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$response = CMO_Http::request( $url, $this->with_auth( $args ), $redirects );
		if ( ! is_wp_error( $response ) && 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$ready = $this->ensure_token( true );
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			$response = CMO_Http::request( $url, $this->with_auth( $args ), $redirects );
		}
		return $response;
	}

	/**
	 * @param array $args
	 * @return array
	 */
	protected function with_auth( array $args ) {
		$args['headers']                  = isset( $args['headers'] ) ? $args['headers'] : array();
		$args['headers']['Authorization'] = 'Bearer ' . $this->access_token;
		return $args;
	}
}
