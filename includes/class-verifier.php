<?php
/**
 * Checks that a cloud URL really serves the file to an anonymous visitor
 * over HTTPS before the site switches to it (and before any local copy is
 * deleted).
 *
 * A URL passes when, following at most five HTTPS-only redirects, it answers
 * 200/206 and does not hand back an HTML page for a non-HTML file. When a
 * local file is supplied, the complete response must also match it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Verifier {

	/**
	 * @param string $url
	 * @param string $expected_mime
	 * @param string $local_path Optional local file to compare byte-for-byte.
	 * @return true|WP_Error
	 */
	public static function check( $url, $expected_mime = '', $local_path = '' ) {
		if ( ! CMO_Http::is_https( $url ) ) {
			return new WP_Error( 'cmo_insecure_url', __( 'The file URL is not HTTPS.', 'loom-cloud-media-offload' ) );
		}

		/**
		 * Lets tests or unusual setups replace the check.
		 *
		 * @param null|true|WP_Error $result Return non-null to short-circuit.
		 */
		$pre = apply_filters( 'cmo_pre_verify_url', null, $url, $expected_mime );
		if ( null !== $pre ) {
			return $pre;
		}

		$temp = '';
		$args = array(
			'method'              => 'GET',
			'timeout'             => 20,
			'headers'             => array( 'Range' => 'bytes=0-1023' ),
			'limit_response_size' => 4096,
		);
		if ( '' !== $local_path ) {
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$temp = wp_tempnam( 'cmo-verify' );
			if ( ! $temp ) {
				return new WP_Error( 'cmo_verify_temp', __( 'Could not create a temporary file to verify the cloud copy.', 'loom-cloud-media-offload' ) );
			}
			$args = array(
				'method'   => 'GET',
				'timeout'  => 300,
				'headers'  => array( 'Accept-Encoding' => 'identity' ),
				'stream'   => true,
				'filename' => $temp,
			);
		}
		$response = CMO_Http::request( $url, $args, 5 );
		$result   = self::check_response( $response, $expected_mime, $local_path, $temp );
		if ( $temp ) {
			wp_delete_file( $temp );
		}
		return $result;
	}

	private static function check_response( $response, $expected_mime, $local_path, $temp ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'cmo_unreachable',
				sprintf(
					/* translators: %s: error message */
					__( 'The file could not be reached over HTTPS: %s', 'loom-cloud-media-offload' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code && ( 206 !== $code || '' !== $local_path ) ) {
			return new WP_Error(
				'cmo_bad_status',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'The file URL answered HTTP %d instead of serving the file.', 'loom-cloud-media-offload' ),
					$code
				),
				array( 'status' => $code )
			);
		}

		$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		if ( $expected_mime && 0 !== strpos( $expected_mime, 'text/' ) && 0 === strpos( $type, 'text/html' ) ) {
			return new WP_Error( 'cmo_html_instead_of_file', __( 'The file URL returns a web page (preview or sign-in page) instead of the file itself.', 'loom-cloud-media-offload' ) );
		}

		if ( '' !== $local_path ) {
			$local  = @fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- files are compared in bounded chunks.
			$remote = @fopen( $temp, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
			$match  = false;
			if ( $local && $remote ) {
				$match = true;
				while ( ! feof( $local ) || ! feof( $remote ) ) {
					$a = fread( $local, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
					$b = fread( $remote, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
					if ( false === $a || false === $b || $a !== $b ) {
						$match = false;
						break;
					}
				}
			}
			if ( $local ) {
				fclose( $local ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( $remote ) {
				fclose( $remote ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( ! $match ) {
				return new WP_Error( 'cmo_verify_mismatch', __( 'The public cloud file could not be matched to the local file.', 'loom-cloud-media-offload' ) );
			}
		}
		return true;
	}
}
