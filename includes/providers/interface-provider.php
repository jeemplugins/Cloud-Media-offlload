<?php
/**
 * Contract every storage provider adapter implements.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface CMO_Provider_Interface {

	/**
	 * Uploads a local file and makes it publicly reachable.
	 *
	 * @param string $local_path
	 * @param string $remote_path
	 * @param string $mime_type
	 * @return array|WP_Error array( 'id' => string, 'url' => string ) on success.
	 *         `id` is the provider-specific handle (S3 key, Drive file ID,
	 *         Dropbox path, OneDrive item ID) needed later to delete the file.
	 */
	public function upload( $local_path, $remote_path, $mime_type );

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
