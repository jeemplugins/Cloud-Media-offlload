<?php
/**
 * Authenticated encryption for provider secrets stored in the options table.
 *
 * Format v2: "cmo2:" . base64( nonce[12] . tag[16] . ciphertext ), AES-256-GCM,
 * key derived with HKDF from CMO_ENCRYPTION_KEY (if defined in wp-config.php)
 * or the site's auth salts. GCM is authenticated, so a tampered value fails
 * to decrypt instead of decrypting to attacker-chosen bytes.
 *
 * Values written by 1.0.x (AES-256-CBC, no prefix, no MAC) are still read so
 * existing installs keep working; CMO_Plugin::maybe_upgrade() re-encrypts
 * them in the v2 format.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Encryption {

	const PREFIX     = 'cmo2:';
	const CIPHER     = 'aes-256-gcm';
	const NONCE_LEN  = 12;
	const TAG_LEN    = 16;
	const LEGACY_CBC = 'aes-256-cbc';

	/** @return string 32-byte key. */
	private static function get_key() {
		$material = ( defined( 'CMO_ENCRYPTION_KEY' ) && '' !== (string) CMO_ENCRYPTION_KEY )
			? (string) CMO_ENCRYPTION_KEY
			: wp_salt( 'auth' );
		// The context label predates the rename; changing it would make every
		// saved secret unreadable.
		return hash_hkdf( 'sha256', $material, 32, 'cloud-media-offload/settings/v2' );
	}

	/**
	 * HMAC-SHA256 with a key derived from wp-config secrets (never from the
	 * database), so someone who can only write to the database cannot forge it.
	 *
	 * @param string $data
	 * @param string $context Separates keys for different uses.
	 * @return string Hex digest.
	 */
	public static function mac( $data, $context ) {
		$material = ( defined( 'CMO_ENCRYPTION_KEY' ) && '' !== (string) CMO_ENCRYPTION_KEY )
			? (string) CMO_ENCRYPTION_KEY
			: wp_salt( 'auth' );
		$key      = hash_hkdf( 'sha256', $material, 32, 'loom-cloud-media-offload/' . $context );
		return hash_hmac( 'sha256', (string) $data, $key );
	}

	/**
	 * Exactly the 1.0.x key derivation, used only to read old values.
	 *
	 * @return string
	 */
	private static function get_legacy_key() {
		$secret = wp_salt( 'auth' );
		if ( defined( 'AUTH_KEY' ) && '' !== AUTH_KEY && 'put your unique phrase here' !== AUTH_KEY ) {
			$secret = AUTH_KEY;
		}
		return hash( 'sha256', $secret, true );
	}

	/**
	 * @param string $plaintext
	 * @return string Empty string on failure or empty input.
	 */
	public static function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}
		try {
			$nonce = random_bytes( self::NONCE_LEN );
		} catch ( Exception $e ) {
			return '';
		}
		$tag    = '';
		$cipher = openssl_encrypt( $plaintext, self::CIPHER, self::get_key(), OPENSSL_RAW_DATA, $nonce, $tag, '', self::TAG_LEN );
		if ( false === $cipher ) {
			return '';
		}
		return self::PREFIX . base64_encode( $nonce . $tag . $cipher );
	}

	/**
	 * @param string $encoded
	 * @return string Empty string if the value cannot be decrypted.
	 */
	public static function decrypt( $encoded ) {
		$encoded = (string) $encoded;
		if ( '' === $encoded ) {
			return '';
		}

		if ( ! self::is_current_format( $encoded ) ) {
			return self::decrypt_legacy( $encoded );
		}

		$raw = base64_decode( substr( $encoded, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) <= self::NONCE_LEN + self::TAG_LEN ) {
			return '';
		}
		$nonce     = substr( $raw, 0, self::NONCE_LEN );
		$tag       = substr( $raw, self::NONCE_LEN, self::TAG_LEN );
		$cipher    = substr( $raw, self::NONCE_LEN + self::TAG_LEN );
		$plaintext = openssl_decrypt( $cipher, self::CIPHER, self::get_key(), OPENSSL_RAW_DATA, $nonce, $tag );
		return false === $plaintext ? '' : $plaintext;
	}

	/**
	 * @param string $encoded
	 * @return bool
	 */
	public static function is_current_format( $encoded ) {
		return 0 === strpos( (string) $encoded, self::PREFIX );
	}

	/**
	 * @param string $encoded
	 * @return string
	 */
	private static function decrypt_legacy( $encoded ) {
		$raw = base64_decode( $encoded, true );
		if ( false === $raw ) {
			return '';
		}
		$iv_length = openssl_cipher_iv_length( self::LEGACY_CBC );
		if ( strlen( $raw ) <= $iv_length ) {
			return '';
		}
		$plaintext = openssl_decrypt( substr( $raw, $iv_length ), self::LEGACY_CBC, self::get_legacy_key(), OPENSSL_RAW_DATA, substr( $raw, 0, $iv_length ) );
		return false === $plaintext ? '' : $plaintext;
	}
}
