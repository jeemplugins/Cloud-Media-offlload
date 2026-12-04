<?php
/**
 * Contract every storage provider adapter implements.
 *
 * All network access goes through CMO_Http, so every provider is HTTPS-only.
 * `$remote_path` is always the file's path relative to the uploads folder
 * (e.g. "2024/05/photo-300x200.jpg"); each provider adds its own configured
 * destination folder or prefix.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface CMO_Provider_Interface {

	/**
	 * Uploads a local file and makes it publicly reachable over HTTPS.
	 *
	 * @param string $local_path
	 * @param string $remote_path
	 * @param string $mime_type
	 * @return array|WP_Error array( 'id' => string, 'url' => string ) on success.
	 *         `id` is the provider-specific handle (S3 key, Drive file ID,
	 *         Dropbox path, OneDrive item ID) used to delete or download it.
	 */
	public function upload( $local_path, $remote_path, $mime_type );

	/**
	 * Downloads a stored file back to the local disk.
	 *
	 * @param string $id         Handle returned by upload().
	 * @param string $local_path Destination path; parent folders are created.
	 * @return true|WP_Error
	 */
	public function download( $id, $local_path );

	/**
	 * Returns (re-creating sharing permissions or links if needed) the public
	 * HTTPS URL for a stored file. Used to repair broken links.
	 *
	 * @param string $id
	 * @param string $remote_path
	 * @return string|WP_Error
	 */
	public function get_public_url( $id, $remote_path );

	/**
	 * @param string $id The provider-specific handle returned by upload().
	 * @return bool|WP_Error
	 */
	public function delete( $id );

	/**
	 * Verifies the stored credentials actually work.
	 *
	 * @return bool|WP_Error
	 */
	public function test_connection();

	/** @return string */
	public function get_display_name();
}
