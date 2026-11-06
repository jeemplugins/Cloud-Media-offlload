<?php
/**
 * AWS Signature Version 4 request signing, implemented without the AWS SDK
 * so the plugin has zero Composer dependencies.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_S3_Signer {

	/**
	 * RFC 3986 encoding of each path segment, as SigV4 requires. The same
	 * encoded path must be used for the request URL, otherwise the signature
	 * will not match for file names with spaces or non-ASCII characters.
	 *
	 * @param string $path Unencoded path beginning with "/".
	 * @return string
	 */
	public static function encode_path( $path ) {
		return implode( '/', array_map( 'rawurlencode', explode( '/', (string) $path ) ) );
	}

	/**
	 * @param array $query Unencoded key => value pairs.
	 * @return string Canonical (sorted, RFC 3986 encoded) query string.
	 */
	public static function canonical_query( array $query ) {
		$encoded = array();
		foreach ( $query as $key => $value ) {
			$encoded[ rawurlencode( (string) $key ) ] = rawurlencode( (string) $value );
		}
		ksort( $encoded, SORT_STRING );
		$pairs = array();
		foreach ( $encoded as $key => $value ) {
			$pairs[] = $key . '=' . $value;
		}
		return implode( '&', $pairs );
	}

	/**
	 * Returns the full header set (including Authorization) to attach to the request.
	 *
	 * @param string $method
	 * @param string $host
	 * @param string $uri          Unencoded path beginning with "/".
	 * @param array  $headers      Extra headers to sign, e.g. content-type.
	 * @param string $payload_hash Hex SHA-256 of the request body.
	 * @param string $region
	 * @param string $access_key
	 * @param string $secret_key
	 * @param array  $query        Unencoded query parameters.
	 * @param int    $timestamp    For tests; defaults to now.
	 * @return array
	 */
	public static function sign( $method, $host, $uri, array $headers, $payload_hash, $region, $access_key, $secret_key, array $query = array(), $timestamp = null ) {
		$service    = 's3';
		$timestamp  = null === $timestamp ? time() : (int) $timestamp;
		$amz_date   = gmdate( 'Ymd\THis\Z', $timestamp );
		$date_stamp = gmdate( 'Ymd', $timestamp );

		$headers['host']                 = $host;
		$headers['x-amz-date']           = $amz_date;
		$headers['x-amz-content-sha256'] = $payload_hash;

		$lower_headers = array();
		foreach ( $headers as $key => $value ) {
			$lower_headers[ strtolower( trim( $key ) ) ] = preg_replace( '/\s+/', ' ', trim( (string) $value ) );
		}
		ksort( $lower_headers, SORT_STRING );

		$canonical_headers = '';
		foreach ( $lower_headers as $key => $value ) {
			$canonical_headers .= $key . ':' . $value . "\n";
		}
		$signed_headers = implode( ';', array_keys( $lower_headers ) );

		$canonical_request = implode(
			"\n",
			array(
				$method,
				self::encode_path( $uri ),
				self::canonical_query( $query ),
				$canonical_headers,
				$signed_headers,
				$payload_hash,
			)
		);

		$credential_scope = $date_stamp . '/' . $region . '/' . $service . '/aws4_request';
		$string_to_sign   = implode(
			"\n",
			array(
				'AWS4-HMAC-SHA256',
				$amz_date,
				$credential_scope,
				hash( 'sha256', $canonical_request ),
			)
		);

		$k_date    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $secret_key, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		unset( $lower_headers['host'] );
		$lower_headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $access_key . '/' . $credential_scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;

		return $lower_headers;
	}
}
