<?php
/**
 * Symmetric encryption for provider secrets stored in the options table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Encryption {

	/**
	 * Derives an encryption key from the site's WordPress salts, so secrets
	 * become unreadable without this specific wp-config.php.
	 *
	 * @return string
	 */
	private static function get_key() {
		$secret = wp_salt( 'auth' );
		if ( defined( 'AUTH_KEY' ) && '' !== AUTH_KEY && 'put your unique phrase here' !== AUTH_KEY ) {
			$secret = AUTH_KEY;
		}
		return hash( 'sha256', $secret, true );
	}

	/**
	 * @param string $plaintext
	 * @return string
	 */
	public static function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}
		$iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );
		$iv        = openssl_random_pseudo_bytes( $iv_length );
		$cipher    = openssl_encrypt( $plaintext, 'aes-256-cbc', self::get_key(), OPENSSL_RAW_DATA, $iv );
		if ( false === $cipher ) {
			return '';
		}
		return base64_encode( $iv . $cipher );
	}

	/**
	 * @param string $encoded
	 * @return string
	 */
	public static function decrypt( $encoded ) {
		$encoded = (string) $encoded;
		if ( '' === $encoded ) {
			return '';
		}
		$raw = base64_decode( $encoded, true );
		if ( false === $raw ) {
			return '';
		}
		$iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );
		if ( strlen( $raw ) <= $iv_length ) {
			return '';
		}
		$iv        = substr( $raw, 0, $iv_length );
		$cipher    = substr( $raw, $iv_length );
		$plaintext = openssl_decrypt( $cipher, 'aes-256-cbc', self::get_key(), OPENSSL_RAW_DATA, $iv );
		return false === $plaintext ? '' : $plaintext;
	}
}
