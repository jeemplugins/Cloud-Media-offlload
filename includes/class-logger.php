<?php
/**
 * Small activity log shown on the Health & Repair tab, so failures are
 * visible to the site owner instead of disappearing silently.
 *
 * Stored as a capped, non-autoloaded option. Never pass secrets or tokens
 * into a log message.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Logger {

	const OPTION_KEY  = 'cmo_log';
	const MAX_ENTRIES = 100;

	/**
	 * @param string $level   info|warning|error.
	 * @param string $message
	 * @param int    $attachment_id
	 */
	public static function log( $level, $message, $attachment_id = 0 ) {
		$level = in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info';

		$entries = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}

		array_unshift(
			$entries,
			array(
				'time'          => time(),
				'level'         => $level,
				'message'       => wp_strip_all_tags( (string) $message ),
				'attachment_id' => (int) $attachment_id,
			)
		);

		update_option( self::OPTION_KEY, array_slice( $entries, 0, self::MAX_ENTRIES ), false );

		if ( 'info' !== $level && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf( '[Loom Cloud Media Offload] %s: %s%s', $level, $message, $attachment_id ? ' (attachment #' . (int) $attachment_id . ')' : '' ) );
		}
	}

	/**
	 * @param int $limit
	 * @return array
	 */
	public static function entries( $limit = 25 ) {
		$entries = get_option( self::OPTION_KEY, array() );
		return is_array( $entries ) ? array_slice( $entries, 0, (int) $limit ) : array();
	}

	public static function clear() {
		delete_option( self::OPTION_KEY );
	}
}
