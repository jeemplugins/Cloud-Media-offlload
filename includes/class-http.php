<?php
/**
 * The only way this plugin talks to the network.
 *
 * Every request goes through CMO_Http::request(), which:
 *  - refuses any URL that is not https:// (including every redirect hop),
 *  - forces TLS certificate verification on, even if another plugin turned it
 *    off globally through the `https_ssl_verify` filter,
 *  - rejects URLs that resolve to private/loopback addresses (SSRF guard),
 *  - drops the Authorization header when a redirect leaves the original host,
 *  - turns provider error responses into short, log-safe messages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Http {

	/** Maximum length of a provider error body quoted back to the admin. */
	const MAX_ERROR_LENGTH = 300;

	/** @var int Number of our requests currently in flight. */
	private static $in_flight = 0;

	/** @var bool */
	private static $guard_added = false;

	/**
	 * @param string $url
	 * @return bool
	 */
	public static function is_https( $url ) {
		return is_string( $url ) && 0 === strpos( strtolower( trim( $url ) ), 'https://' );
	}

	/**
	 * Upgrades an http:// or protocol-relative URL to https://. Any other
	 * scheme is left untouched (and will be refused by request()).
	 *
	 * @param string $url
	 * @return string
	 */
	public static function force_https( $url ) {
		$url = trim( (string) $url );
		if ( 0 === stripos( $url, 'http://' ) ) {
			return 'https://' . substr( $url, 7 );
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		return $url;
	}

	/**
	 * Sends an HTTPS request through the WordPress HTTP API.
	 *
	 * @param string $url
	 * @param array  $args          wp_remote_request() arguments.
	 * @param int    $max_redirects Redirects to follow (each hop must be https://).
	 * @return array|WP_Error
	 */
	public static function request( $url, array $args = array(), $max_redirects = 0 ) {
		$args = wp_parse_args(
			$args,
			array(
				'method'  => 'GET',
				'timeout' => 30,
			)
		);

		// Not overridable by callers: these are the security guarantees.
		$args['sslverify']          = true;
		$args['redirection']        = 0;
		$args['reject_unsafe_urls'] = (bool) apply_filters( 'cmo_reject_unsafe_urls', true, $url );

		$original_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$hops          = 0;

		while ( true ) {
			if ( ! self::is_https( $url ) ) {
				return new WP_Error(
					'cmo_insecure_url',
					__( 'Refused to connect: storage connections must use HTTPS.', 'loom-cloud-media-offload' )
				);
			}

			self::begin();
			$response = wp_remote_request( $url, $args );
			self::end();

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( is_array( $location ) ) {
				$location = end( $location );
			}

			if ( $code < 300 || $code >= 400 || 304 === $code || ! $location || $hops >= $max_redirects ) {
				return $response;
			}

			$url = self::absolute_location( (string) $location, $url );
			$hops++;

			// Never forward credentials to a different host.
			if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $original_host && isset( $args['headers'] ) && is_array( $args['headers'] ) ) {
				foreach ( array_keys( $args['headers'] ) as $header ) {
					if ( 'authorization' === strtolower( $header ) ) {
						unset( $args['headers'][ $header ] );
					}
				}
			}

			// 303 and the classic 301/302 POST behaviour: follow with GET, no body.
			if ( 303 === $code || ( in_array( $code, array( 301, 302 ), true ) && 'GET' !== $args['method'] && 'HEAD' !== $args['method'] ) ) {
				$args['method'] = 'GET';
				unset( $args['body'] );
			}
		}
	}

	/**
	 * Decodes a JSON response body. Returns an empty array for anything else.
	 *
	 * @param array|WP_Error $response
	 * @return array
	 */
	public static function json( $response ) {
		if ( is_wp_error( $response ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param array|WP_Error $response
	 * @return bool
	 */
	public static function is_success( $response ) {
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300;
	}

	/**
	 * Builds a WP_Error from a failed response with a short, human-readable
	 * reason pulled from the provider's JSON or XML error body.
	 *
	 * @param string         $code_slug
	 * @param string         $what      e.g. "S3 upload".
	 * @param array|WP_Error $response
	 * @return WP_Error
	 */
	public static function error( $code_slug, $what, $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$reason = self::extract_reason( wp_remote_retrieve_body( $response ) );

		return new WP_Error(
			$code_slug,
			sprintf(
				/* translators: 1: operation, e.g. "S3 upload", 2: HTTP status code, 3: reason given by the provider */
				__( '%1$s failed (HTTP %2$d): %3$s', 'loom-cloud-media-offload' ),
				$what,
				$status,
				'' !== $reason ? $reason : __( 'no details were returned', 'loom-cloud-media-offload' )
			),
			array( 'status' => $status )
		);
	}

	/**
	 * @param string $body
	 * @return string
	 */
	public static function extract_reason( $body ) {
		$body = (string) $body;
		$data = json_decode( $body, true );

		if ( is_array( $data ) ) {
			$candidates = array(
				isset( $data['error_description'] ) ? $data['error_description'] : null,
				isset( $data['error_summary'] ) ? $data['error_summary'] : null,
				isset( $data['error']['message'] ) ? $data['error']['message'] : null,
				isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : null,
				isset( $data['message'] ) ? $data['message'] : null,
			);
			foreach ( $candidates as $candidate ) {
				if ( is_string( $candidate ) && '' !== $candidate ) {
					return self::shorten( $candidate );
				}
			}
		}

		if ( preg_match( '#<Message>(.*?)</Message>#s', $body, $match ) ) {
			return self::shorten( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) );
		}

		return self::shorten( $body );
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function shorten( $text ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( strlen( $text ) > self::MAX_ERROR_LENGTH ) {
			$text = substr( $text, 0, self::MAX_ERROR_LENGTH ) . '...';
		}
		return $text;
	}

	/**
	 * @param string $location
	 * @param string $base
	 * @return string
	 */
	private static function absolute_location( $location, $base ) {
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $location ) ) {
			return $location;
		}
		$parts  = wp_parse_url( $base );
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( 0 === strpos( $location, '//' ) ) {
			return $parts['scheme'] . ':' . $location;
		}
		if ( 0 === strpos( $location, '/' ) ) {
			return $origin . $location;
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		return $origin . rtrim( dirname( $path ), '/' ) . '/' . $location;
	}

	private static function begin() {
		if ( ! self::$guard_added ) {
			add_filter( 'https_ssl_verify', array( __CLASS__, 'enforce_ssl_verify' ), PHP_INT_MAX );
			self::$guard_added = true;
		}
		self::$in_flight++;
	}

	private static function end() {
		self::$in_flight = max( 0, self::$in_flight - 1 );
	}

	/**
	 * Re-enables certificate verification for our own requests if anything
	 * switched it off.
	 *
	 * @param bool|string $verify
	 * @return bool|string
	 */
	public static function enforce_ssl_verify( $verify ) {
		if ( self::$in_flight > 0 && ! $verify ) {
			return ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		}
		return $verify;
	}
}
