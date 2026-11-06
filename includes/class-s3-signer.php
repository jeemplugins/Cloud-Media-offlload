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
	 * Returns the full header set (including Authorization) to attach to the request.
	 *
	 * @param string $method
	 * @param string $host
	 * @param string $uri
	 * @param array  $headers Extra headers to sign, e.g. content-type.
	 * @param string $payload
	 * @param string $region
	 * @param string $access_key
	 * @param string $secret_key
	 * @return array
	 */
	public static function sign( $method, $host, $uri, array $headers, $payload, $region, $access_key, $secret_key ) {
		$service    = 's3';
		$amz_date   = gmdate( 'Ymd\THis\Z' );
		$date_stamp = gmdate( 'Ymd' );

		$headers['host']                 = $host;
		$headers['x-amz-date']           = $amz_date;
		$headers['x-amz-content-sha256'] = hash( 'sha256', $payload );

		$lower_headers = array();
		foreach ( $headers as $key => $value ) {
			$lower_headers[ strtolower( $key ) ] = trim( (string) $value );
		}
		ksort( $lower_headers );

		$canonical_headers = '';
		foreach ( $lower_headers as $key => $value ) {
			$canonical_headers .= $key . ':' . $value . "\n";
		}
		$signed_headers = implode( ';', array_keys( $lower_headers ) );

		$canonical_uri = implode( '/', array_map( 'rawurlencode', explode( '/', $uri ) ) );

		$canonical_request = implode( "\n", array(
			$method,
			$canonical_uri,
			'',
			$canonical_headers,
			$signed_headers,
			$lower_headers['x-amz-content-sha256'],
		) );

		$credential_scope = $date_stamp . '/' . $region . '/' . $service . '/aws4_request';
		$string_to_sign   = implode( "\n", array(
			'AWS4-HMAC-SHA256',
			$amz_date,
			$credential_scope,
			hash( 'sha256', $canonical_request ),
		) );

		$k_date    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $secret_key, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		$authorization = 'AWS4-HMAC-SHA256 Credential=' . $access_key . '/' . $credential_scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;

		unset( $lower_headers['host'] );
		$lower_headers['Authorization'] = $authorization;

		return $lower_headers;
	}
}
