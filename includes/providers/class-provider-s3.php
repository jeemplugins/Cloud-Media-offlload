<?php
/**
 * Amazon S3 (and S3-compatible services: Cloudflare R2, DigitalOcean Spaces,
 * Backblaze B2, MinIO, ...) storage adapter.
 *
 * Always HTTPS. Files above the multipart threshold are uploaded in parts so
 * large videos are never read into memory whole.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_S3 extends CMO_Provider_Base {

	/** Files larger than this use multipart upload. */
	const MULTIPART_THRESHOLD = 33554432; // 32 MiB.

	/** Multipart part size (S3 minimum is 5 MiB). */
	const PART_SIZE = 16777216; // 16 MiB.

	/** @var string */
	private $access_key;
	/** @var string */
	private $secret_key;
	/** @var string */
	private $region;
	/** @var string */
	private $bucket;
	/** @var string Host (and optional port) of a custom endpoint, no scheme. */
	private $endpoint_host = '';
	/** @var bool */
	private $path_style;
	/** @var string */
	private $acl;
	/** @var string */
	private $prefix;
	/** @var string */
	private $public_url;

	public function __construct( array $config ) {
		$this->access_key = isset( $config['access_key'] ) ? (string) $config['access_key'] : '';
		$this->secret_key = isset( $config['secret_key'] ) ? (string) $config['secret_key'] : '';
		$this->region     = ! empty( $config['region'] ) ? (string) $config['region'] : 'us-east-1';
		$this->bucket     = isset( $config['bucket'] ) ? trim( (string) $config['bucket'], '/' ) : '';
		$this->path_style = ! empty( $config['path_style'] );
		$this->acl        = isset( $config['acl'] ) ? (string) $config['acl'] : 'public-read';
		$this->prefix     = isset( $config['prefix'] ) ? self::clean_path( $config['prefix'] ) : '';
		$this->public_url = isset( $config['public_url'] ) ? rtrim( CMO_Http::force_https( $config['public_url'] ), '/' ) : '';

		if ( ! empty( $config['endpoint'] ) ) {
			$parsed = wp_parse_url( CMO_Http::force_https( $config['endpoint'] ) );
			if ( ! empty( $parsed['host'] ) ) {
				$this->endpoint_host = strtolower( $parsed['host'] ) . ( isset( $parsed['port'] ) ? ':' . (int) $parsed['port'] : '' );
			}
		}

		// Virtual-hosted URLs for bucket names containing dots fail TLS
		// certificate validation (*.s3.amazonaws.com does not match a.b.s3...).
		if ( false !== strpos( $this->bucket, '.' ) ) {
			$this->path_style = true;
		}
	}

	public function get_display_name() {
		return __( 'Amazon S3', 'loom-cloud-media-offload' );
	}

	/** @return string */
	private function host() {
		if ( $this->endpoint_host ) {
			return $this->endpoint_host;
		}
		if ( $this->path_style ) {
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon S3 API host for the bucket the site owner configures (declared under "External services" in readme.txt); not a plugin asset.
			return 's3.' . $this->region . '.amazonaws.com';
		}
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon S3 API host for the bucket the site owner configures (declared under "External services" in readme.txt); not a plugin asset.
		return $this->bucket . '.s3.' . $this->region . '.amazonaws.com';
	}

	/**
	 * @param string $key
	 * @return string Unencoded request path.
	 */
	private function object_uri( $key ) {
		if ( $this->path_style || $this->endpoint_host ) {
			return '/' . $this->bucket . '/' . $key;
		}
		return '/' . $key;
	}

	/**
	 * @param string $remote_path
	 * @return string Object key including the configured prefix.
	 */
	private function key_for( $remote_path ) {
		return self::clean_path( ( $this->prefix ? $this->prefix . '/' : '' ) . $remote_path );
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function url_for_key( $key ) {
		if ( $this->public_url ) {
			return $this->public_url . CMO_S3_Signer::encode_path( '/' . $key );
		}
		return 'https://' . $this->host() . CMO_S3_Signer::encode_path( $this->object_uri( $key ) );
	}

	/**
	 * @param string $method
	 * @param string $key
	 * @param string $body
	 * @param array  $headers
	 * @param array  $query
	 * @param array  $extra_args Extra wp_remote_request() args (e.g. streaming).
	 * @return array|WP_Error
	 */
	private function request( $method, $key, $body = '', array $headers = array(), array $query = array(), array $extra_args = array() ) {
		$host = $this->host();
		$uri  = $this->object_uri( $key );

		$signed = CMO_S3_Signer::sign( $method, $host, $uri, $headers, hash( 'sha256', $body ), $this->region, $this->access_key, $this->secret_key, $query );

		$url = 'https://' . $host . CMO_S3_Signer::encode_path( $uri );
		if ( $query ) {
			$url .= '?' . CMO_S3_Signer::canonical_query( $query );
		}

		$args = array_merge(
			array(
				'method'  => $method,
				'headers' => $signed,
				'timeout' => 120,
			),
			$extra_args
		);
		if ( '' !== $body ) {
			$args['body'] = $body;
		}

		return CMO_Http::request( $url, $args );
	}

	/** @return true|WP_Error */
	private function check_configured() {
		if ( '' === $this->access_key || '' === $this->secret_key || '' === $this->bucket ) {
			return new WP_Error( 'cmo_s3_not_configured', __( 'Amazon S3 is not fully configured: enter an access key, secret key and bucket.', 'loom-cloud-media-offload' ) );
		}
		return true;
	}

	/**
	 * @param string $mime_type
	 * @return array
	 */
	private function object_headers( $mime_type ) {
		$headers = array(
			'content-type'  => $mime_type,
			'cache-control' => (string) apply_filters( 'cmo_s3_cache_control', 'public, max-age=31536000', $mime_type ),
		);
		if ( $this->acl && 'none' !== $this->acl ) {
			$headers['x-amz-acl'] = $this->acl;
		}
		return $headers;
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		$ready = $this->check_configured();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$size = $this->readable_size( $local_path );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$key = $this->key_for( $remote_path );

		if ( $size > (int) apply_filters( 'cmo_s3_multipart_threshold', self::MULTIPART_THRESHOLD ) ) {
			$result = $this->multipart_upload( $local_path, $key, $mime_type, $size );
		} else {
			$payload = file_get_contents( $local_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a local upload (not a URL) as the request body.
			if ( false === $payload ) {
				return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'loom-cloud-media-offload' ) );
			}
			$response = $this->request( 'PUT', $key, $payload, $this->object_headers( $mime_type ) );
			$result   = CMO_Http::is_success( $response ) ? true : CMO_Http::error( 'cmo_s3_upload_failed', __( 'S3 upload', 'loom-cloud-media-offload' ), $response );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'id'  => $key,
			'url' => $this->url_for_key( $key ),
		);
	}

	/**
	 * @param string $local_path
	 * @param string $key
	 * @param string $mime_type
	 * @param int    $size
	 * @return true|WP_Error
	 */
	private function multipart_upload( $local_path, $key, $mime_type, $size ) {
		$init = $this->request( 'POST', $key, '', $this->object_headers( $mime_type ), array( 'uploads' => '' ) );
		if ( ! CMO_Http::is_success( $init ) || ! preg_match( '#<UploadId>([^<]+)</UploadId>#', wp_remote_retrieve_body( $init ), $match ) ) {
			return CMO_Http::error( 'cmo_s3_upload_failed', __( 'Starting the S3 multipart upload', 'loom-cloud-media-offload' ), $init );
		}
		$upload_id = html_entity_decode( $match[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );

		$handle = fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed in chunks; WP_Filesystem has no partial-read API.
		if ( false === $handle ) {
			$this->request( 'DELETE', $key, '', array(), array( 'uploadId' => $upload_id ) );
			return new WP_Error( 'cmo_read_failed', __( 'Could not open local file for reading.', 'loom-cloud-media-offload' ) );
		}

		$parts  = array();
		$number = 1;
		$error  = null;

		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, self::PART_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streamed in chunks; WP_Filesystem has no partial-read API.
			if ( false === $chunk ) {
				$error = new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'loom-cloud-media-offload' ) );
				break;
			}
			if ( '' === $chunk ) {
				break;
			}
			$response = $this->request(
				'PUT',
				$key,
				$chunk,
				array(),
				array(
					'partNumber' => (string) $number,
					'uploadId'   => $upload_id,
				)
			);
			$etag     = wp_remote_retrieve_header( $response, 'etag' );
			if ( ! CMO_Http::is_success( $response ) || ! $etag ) {
				$error = CMO_Http::error( 'cmo_s3_upload_failed', __( 'S3 multipart upload', 'loom-cloud-media-offload' ), $response );
				break;
			}
			$parts[ $number ] = is_array( $etag ) ? end( $etag ) : $etag;
			$number++;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed in chunks; WP_Filesystem has no partial-read API.

		if ( null === $error ) {
			$xml = '<CompleteMultipartUpload>';
			foreach ( $parts as $part_number => $etag ) {
				$xml .= '<Part><PartNumber>' . (int) $part_number . '</PartNumber><ETag>' . esc_xml( $etag ) . '</ETag></Part>';
			}
			$xml     .= '</CompleteMultipartUpload>';
			$complete = $this->request( 'POST', $key, $xml, array( 'content-type' => 'application/xml' ), array( 'uploadId' => $upload_id ) );

			// S3 can answer 200 with an <Error> body for CompleteMultipartUpload.
			if ( CMO_Http::is_success( $complete ) && false === strpos( wp_remote_retrieve_body( $complete ), '<Error>' ) ) {
				return true;
			}
			$error = CMO_Http::error( 'cmo_s3_upload_failed', __( 'Completing the S3 multipart upload', 'loom-cloud-media-offload' ), $complete );
		}

		$this->request( 'DELETE', $key, '', array(), array( 'uploadId' => $upload_id ) );
		return $error;
	}

	public function download( $id, $local_path ) {
		$ready = $this->check_configured();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$dir = dirname( $local_path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'cmo_mkdir_failed', __( 'Could not create the local uploads folder.', 'loom-cloud-media-offload' ) );
		}
		$temp     = $local_path . '.cmo-part';
		$response = $this->request(
			'GET',
			$id,
			'',
			array(),
			array(),
			array(
				'stream'   => true,
				'filename' => $temp,
				'timeout'  => 300,
			)
		);
		if ( ! CMO_Http::is_success( $response ) ) {
			if ( file_exists( $temp ) ) {
				wp_delete_file( $temp );
			}
			return CMO_Http::error( 'cmo_download_failed', __( 'S3 download', 'loom-cloud-media-offload' ), $response );
		}
		if ( ! self::filesystem()->move( $temp, $local_path, true ) ) {
			wp_delete_file( $temp );
			return new WP_Error( 'cmo_write_failed', __( 'Could not write the downloaded file to disk.', 'loom-cloud-media-offload' ) );
		}
		return true;
	}

	public function get_public_url( $id, $remote_path ) {
		return $this->url_for_key( '' !== (string) $id ? (string) $id : $this->key_for( $remote_path ) );
	}

	public function delete( $id ) {
		$ready = $this->check_configured();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$response = $this->request( 'DELETE', (string) $id );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 404 === $code;
	}

	public function test_connection() {
		$ready = $this->check_configured();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$key = $this->key_for( '.cmo-connection-test-' . wp_generate_password( 12, false ) . '.txt' );
		$put = $this->request( 'PUT', $key, 'Loom Cloud Media Offload connection test', array( 'content-type' => 'text/plain' ) );
		if ( ! CMO_Http::is_success( $put ) ) {
			return CMO_Http::error( 'cmo_s3_auth_failed', __( 'S3 test upload', 'loom-cloud-media-offload' ), $put );
		}
		$this->delete( $key );
		return true;
	}
}
