<?php
/**
 * In-process fake of Amazon S3 and Dropbox for the integration tests,
 * hooked into WordPress through `pre_http_request`. Objects are kept on disk.
 *
 * Switches used by the tests:
 *   $cloud->block_public[ key ]   anonymous GETs of that key answer 403
 *   $cloud->block_all_public      every anonymous GET answers 403
 *   $cloud->fail_uploads          every S3 PUT/POST answers 500
 *   $cloud->html_preview          anonymous GETs answer an HTML page
 */

class CMO_Test_Fake_Cloud {

	/** @var string */
	public $dir;
	public $block_public     = array();
	public $block_all_public = false;
	public $fail_uploads     = false;
	public $html_preview     = false;
	public $wrong_public_body = false;
	/** @var array[] Every request seen: [method, url]. */
	public $log = array();
	private $multipart = array();

	public function __construct( $dir ) {
		$this->dir = $dir;
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		add_filter( 'pre_http_request', array( $this, 'handle' ), 10, 3 );
	}

	public function get_object_for_test( $store, $key ) {
		$object = $this->get( $store, $key );
		return $object ? $object[0] : null;
	}

	public function list_keys( $store ) {
		$keys = array();
		foreach ( glob( $this->dir . '/*.meta' ) ?: array() as $meta_file ) {
			$meta = json_decode( file_get_contents( $meta_file ), true );
			if ( $meta['store'] === $store ) {
				$keys[] = $meta['key'];
			}
		}
		sort( $keys );
		return $keys;
	}

	private function path( $store, $key ) {
		return $this->dir . '/' . md5( $store . '|' . $key );
	}

	private function put( $store, $key, $body, $type ) {
		file_put_contents( $this->path( $store, $key ), $body );
		file_put_contents(
			$this->path( $store, $key ) . '.meta',
			json_encode(
				array(
					'store' => $store,
					'key'   => $key,
					'type'  => $type,
				)
			)
		);
	}

	private function get( $store, $key ) {
		$file = $this->path( $store, $key );
		if ( ! is_file( $file ) ) {
			return null;
		}
		$meta = json_decode( file_get_contents( $file . '.meta' ), true );
		return array( file_get_contents( $file ), $meta['type'] );
	}

	private function remove( $store, $key ) {
		@unlink( $this->path( $store, $key ) );
		@unlink( $this->path( $store, $key ) . '.meta' );
	}

	private function response( $code, $body = '', array $headers = array(), array $args = array() ) {
		if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $code < 300 ? $body : '' );
		}
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => ! empty( $args['stream'] ) ? '' : $body,
			'response' => array(
				'code'    => $code,
				'message' => get_status_header_desc( $code ),
			),
			'cookies'  => array(),
			'filename' => isset( $args['filename'] ) ? $args['filename'] : null,
		);
	}

	private function header( array $args, $name ) {
		foreach ( (array) ( isset( $args['headers'] ) ? $args['headers'] : array() ) as $key => $value ) {
			if ( strtolower( $key ) === strtolower( $name ) ) {
				return $value;
			}
		}
		return null;
	}

	public function handle( $pre, $args, $url ) {
		if ( false !== $pre ) {
			return $pre; // Another test filter already answered.
		}
		$this->log[] = array( $args['method'], $url );
		$parts       = wp_parse_url( $url );
		$host        = $parts['host'];
		$path        = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$query       = array();
		if ( isset( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		$method = $args['method'];
		$signed = null !== $this->header( $args, 'Authorization' );

		if ( 'https' !== $parts['scheme'] ) {
			return new WP_Error( 'test_plain_http', 'Fake cloud received a plain-HTTP request: ' . $url );
		}

		// ---- Amazon S3 (virtual-hosted bucket "media-bucket") ----------
		if ( 'media-bucket.s3.us-east-1.amazonaws.com' === $host ) {
			$key = ltrim( $path, '/' );
			if ( ! $signed ) {
				return $this->public_get( 's3', $key, $args );
			}
			if ( $this->fail_uploads && in_array( $method, array( 'PUT', 'POST' ), true ) ) {
				return $this->response( 500, '<Error><Code>InternalError</Code><Message>Simulated outage</Message></Error>', array(), $args );
			}
			if ( 'POST' === $method && array_key_exists( 'uploads', $query ) ) {
				$id                     = 'up-' . wp_generate_password( 8, false );
				$this->multipart[ $id ] = array(
					'key'   => $key,
					'type'  => $this->header( $args, 'content-type' ),
					'parts' => array(),
				);
				return $this->response( 200, '<InitiateMultipartUploadResult><UploadId>' . $id . '</UploadId></InitiateMultipartUploadResult>', array(), $args );
			}
			if ( 'PUT' === $method && isset( $query['partNumber'] ) ) {
				$this->multipart[ $query['uploadId'] ]['parts'][ (int) $query['partNumber'] ] = $args['body'];
				return $this->response( 200, '', array( 'etag' => '"' . md5( $args['body'] ) . '"' ), $args );
			}
			if ( 'POST' === $method && isset( $query['uploadId'] ) ) {
				$upload = $this->multipart[ $query['uploadId'] ];
				ksort( $upload['parts'] );
				$this->put( 's3', $upload['key'], implode( '', $upload['parts'] ), $upload['type'] );
				unset( $this->multipart[ $query['uploadId'] ] );
				return $this->response( 200, '<CompleteMultipartUploadResult/>', array(), $args );
			}
			if ( 'PUT' === $method ) {
				$this->put( 's3', $key, $args['body'], $this->header( $args, 'content-type' ) );
				return $this->response( 200, '', array( 'etag' => '"x"' ), $args );
			}
			if ( 'DELETE' === $method ) {
				$this->remove( 's3', $key );
				return $this->response( 204, '', array(), $args );
			}
			if ( 'GET' === $method ) {
				$object = $this->get( 's3', $key );
				return $object ? $this->response( 200, $object[0], array( 'content-type' => $object[1] ), $args ) : $this->response( 404, '<Error><Message>NoSuchKey</Message></Error>', array(), $args );
			}
		}

		// ---- Dropbox -----------------------------------------------------
		if ( 'content.dropboxapi.com' === $host ) {
			$arg = json_decode( $this->header( $args, 'Dropbox-API-Arg' ), true );
			if ( '/2/files/upload' === $path ) {
				$this->put( 'dropbox', $arg['path'], $args['body'], 'application/octet-stream' );
				return $this->response( 200, wp_json_encode( array( 'path_display' => $arg['path'] ) ), array(), $args );
			}
			if ( '/2/files/download' === $path ) {
				$object = $this->get( 'dropbox', $arg['path'] );
				return $object ? $this->response( 200, $object[0], array(), $args ) : $this->response( 409, '{"error_summary":"path/not_found/"}', array(), $args );
			}
		}
		if ( 'api.dropboxapi.com' === $host ) {
			$body = json_decode( (string) $args['body'], true );
			if ( '/2/sharing/create_shared_link_with_settings' === $path ) {
				$token = md5( $body['path'] );
				return $this->response( 200, wp_json_encode( array( 'url' => 'https://www.dropbox.com/scl/fi/' . $token . '/' . rawurlencode( basename( $body['path'] ) ) . '?rlkey=abc123&dl=0' ) ), array(), $args );
			}
			if ( '/2/files/delete_v2' === $path ) {
				$this->remove( 'dropbox', $body['path'] );
				return $this->response( 200, '{}', array(), $args );
			}
			if ( '/2/users/get_current_account' === $path ) {
				return $this->response( 200, '{"email":"owner@example.test"}', array(), $args );
			}
		}
		if ( 'www.dropbox.com' === $host && 0 === strpos( $path, '/scl/fi/' ) ) {
			if ( ! isset( $query['raw'] ) || '1' !== $query['raw'] ) {
				return $this->response( 200, '<html>Dropbox preview page</html>', array( 'content-type' => 'text/html' ), $args );
			}
			foreach ( $this->list_keys( 'dropbox' ) as $key ) {
				if ( md5( $key ) === explode( '/', $path )[3] ) {
					return $this->public_get( 'dropbox', $key, $args );
				}
			}
			return $this->response( 404, 'not found', array(), $args );
		}

		return new WP_Error( 'test_unexpected_request', 'Unexpected request in tests: ' . $method . ' ' . $url );
	}

	private function public_get( $store, $key, $args ) {
		if ( $this->block_all_public || isset( $this->block_public[ $key ] ) ) {
			return $this->response( 403, '<Error><Message>AccessDenied</Message></Error>', array( 'content-type' => 'application/xml' ), $args );
		}
		if ( $this->html_preview ) {
			return $this->response( 200, '<html>Sign in</html>', array( 'content-type' => 'text/html; charset=utf-8' ), $args );
		}
		$object = $this->get( $store, $key );
		if ( ! $object ) {
			return $this->response( 404, 'Not found', array(), $args );
		}
		$type = 'dropbox' === $store ? wp_check_filetype( $key )['type'] : $object[1];
		$body = $object[0];
		if ( $this->wrong_public_body ) {
			$body = '' === $body ? 'x' : substr( $body, 0, -1 ) . ( 'x' === substr( $body, -1 ) ? 'y' : 'x' );
		}
		if ( null !== $this->header( $args, 'Range' ) ) {
			return $this->response( 206, substr( $body, 0, 1024 ), array( 'content-type' => $type ), $args );
		}
		return $this->response( 200, $body, array( 'content-type' => $type ), $args );
	}
}
