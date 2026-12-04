<?php
/**
 * Checks that a cloud URL really serves the file to an anonymous visitor
 * over HTTPS before the site switches to it (and before any local copy is
 * deleted).
 *
 * A URL passes when, following at most five HTTPS-only redirects, it answers
 * 200/206 and does not hand back an HTML page for a non-HTML file (which is
 * what a sign-in, preview or "access denied" page looks like).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Verifier {

	/**
	 * @param string $url
	 * @param string $expected_mime
	 * @return true|WP_Error
	 */
	public static function check( $url, $expected_mime = '' ) {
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

		$response = CMO_Http::request(
			$url,
			array(
				'method'              => 'GET',
				'timeout'             => 20,
				'headers'             => array( 'Range' => 'bytes=0-1023' ),
				'limit_response_size' => 4096,
			),
			5
		);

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
		if ( 200 !== $code && 206 !== $code ) {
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

		return true;
	}
}
