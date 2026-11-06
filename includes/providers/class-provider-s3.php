<?php
/**
 * Amazon S3 (and S3-compatible services: Cloudflare R2, DigitalOcean Spaces,
 * Backblaze B2, MinIO, ...) storage adapter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Provider_S3 implements CMO_Provider_Interface {

	/** @var string */
	private $access_key;
	/** @var string */
	private $secret_key;
	/** @var string */
	private $region;
	/** @var string */
	private $bucket;
	/** @var string */
	private $endpoint;
	/** @var bool */
	private $path_style;
	/** @var string */
	private $acl;

	public function __construct( array $config ) {
		$this->access_key = isset( $config['access_key'] ) ? $config['access_key'] : '';
		$this->secret_key = isset( $config['secret_key'] ) ? $config['secret_key'] : '';
		$this->region     = ! empty( $config['region'] ) ? $config['region'] : 'us-east-1';
		$this->bucket     = isset( $config['bucket'] ) ? $config['bucket'] : '';
		$this->endpoint   = isset( $config['endpoint'] ) ? rtrim( (string) $config['endpoint'], '/' ) : '';
		$this->path_style = ! empty( $config['path_style'] );
		$this->acl        = isset( $config['acl'] ) ? $config['acl'] : 'public-read';
	}

	public function get_display_name() {
		return __( 'Amazon S3', 'cloud-media-offload' );
	}

	private function get_scheme_and_host() {
		if ( $this->endpoint ) {
			$parsed = wp_parse_url( $this->endpoint );
			return array(
				isset( $parsed['scheme'] ) ? $parsed['scheme'] : 'https',
				isset( $parsed['host'] ) ? $parsed['host'] : $this->endpoint,
			);
		}
		if ( $this->path_style ) {
			return array( 'https', 's3.' . $this->region . '.amazonaws.com' );
		}
		return array( 'https', $this->bucket . '.s3.' . $this->region . '.amazonaws.com' );
	}

	private function get_object_uri( $remote_path ) {
		$remote_path = ltrim( $remote_path, '/' );
		if ( $this->path_style || $this->endpoint ) {
			return '/' . trim( $this->bucket, '/' ) . '/' . $remote_path;
		}
		return '/' . $remote_path;
	}

	public function get_public_url( $remote_path ) {
		$parts  = $this->get_scheme_and_host();
		$scheme = $parts[0];
		$host   = $parts[1];
		return $scheme . '://' . $host . $this->get_object_uri( $remote_path );
	}

	/**
	 * @param string $method
	 * @param string $remote_path
	 * @param string $payload
	 * @param array  $extra_headers
	 * @return array|WP_Error wp_remote_request()-style response.
	 */
	private function request( $method, $remote_path, $payload = '', array $extra_headers = array() ) {
		$parts  = $this->get_scheme_and_host();
		$scheme = $parts[0];
		$host   = $parts[1];
		$uri    = $this->get_object_uri( $remote_path );

		$signed_headers = CMO_S3_Signer::sign(
			$method,
			$host,
			$uri,
			$extra_headers,
			$payload,
			$this->region,
			$this->access_key,
			$this->secret_key
		);

		$args = array(
			'method'  => $method,
			'headers' => $signed_headers,
			'timeout' => 60,
		);
		if ( 'PUT' === $method ) {
			$args['body'] = $payload;
		}

		return wp_remote_request( $scheme . '://' . $host . $uri, $args );
	}

	public function upload( $local_path, $remote_path, $mime_type ) {
		if ( ! file_exists( $local_path ) ) {
			return new WP_Error( 'cmo_missing_file', __( 'Local file not found.', 'cloud-media-offload' ) );
		}
		if ( '' === $this->access_key || '' === $this->secret_key || '' === $this->bucket ) {
			return new WP_Error( 'cmo_s3_not_configured', __( 'Amazon S3 is not fully configured.', 'cloud-media-offload' ) );
		}
		$payload = file_get_contents( $local_path );
		if ( false === $payload ) {
			return new WP_Error( 'cmo_read_failed', __( 'Could not read local file.', 'cloud-media-offload' ) );
		}

		$headers = array( 'content-type' => $mime_type );
		if ( $this->acl && 'none' !== $this->acl ) {
			$headers['x-amz-acl'] = $this->acl;
		}

		$response = $this->request( 'PUT', $remote_path, $payload, $headers );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_s3_upload_failed', sprintf(
				/* translators: 1: HTTP status code, 2: response body */
				__( 'S3 upload failed (HTTP %1$d): %2$s', 'cloud-media-offload' ),
				$code,
				wp_remote_retrieve_body( $response )
			) );
		}

		return array( 'id' => ltrim( $remote_path, '/' ), 'url' => $this->get_public_url( $remote_path ) );
	}

	public function delete( $id ) {
		$response = $this->request( 'DELETE', $id );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		return ( $code >= 200 && $code < 300 ) || 404 === $code;
	}

	public function test_connection() {
		if ( '' === $this->access_key || '' === $this->secret_key ) {
			return new WP_Error( 'cmo_s3_no_credentials', __( 'Enter an access key and secret key first.', 'cloud-media-offload' ) );
		}
		if ( '' === $this->bucket ) {
			return new WP_Error( 'cmo_s3_no_bucket', __( 'Enter a bucket name first.', 'cloud-media-offload' ) );
		}

		$test_key = '.cmo-connection-test-' . time() . '.txt';
		$put      = $this->request( 'PUT', $test_key, 'cloud-media-offload connection test', array( 'content-type' => 'text/plain' ) );
		if ( is_wp_error( $put ) ) {
			return $put;
		}
		$code = wp_remote_retrieve_response_code( $put );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'cmo_s3_auth_failed', sprintf(
				/* translators: 1: HTTP status code, 2: response body */
				__( 'S3 test upload failed (HTTP %1$d): %2$s', 'cloud-media-offload' ),
				$code,
				wp_remote_retrieve_body( $put )
			) );
		}

		$this->delete( $test_key );
		return true;
	}
}
