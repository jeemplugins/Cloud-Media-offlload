<?php
/**
 * Plugin file integrity (tamper detection).
 *
 * Every release ships `checksums.json`: a SHA-256 for each shipped file,
 * made by tools/build-release.php. This class hashes the files on disk and
 * reports anything changed, missing or added (a new .php file is the classic
 * sign of injected malware).
 *
 * The bundled list can be edited by whoever edits the files, so an
 * administrator can opt in to comparing it with the copy attached to the
 * GitHub release. That is the only outside request this class makes, and it
 * is off by default.
 *
 * Detection only: the plugin never deactivates itself, because that would
 * break every offloaded image on the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Integrity {

	const OPTION    = 'cmo_integrity';
	const CRON_HOOK = 'cmo_integrity_check';
	const MANIFEST  = 'checksums.json';
	const REMOTE    = 'https://github.com/jeemplugins/Cloud-Media-offlload/releases/download/v%s/checksums.json';
	const MAX_LIST  = 50;

	public static function register() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Builds a checksum list for a plugin folder. Shared by the release
	 * build script and the tests so both produce exactly the same format.
	 *
	 * @param string $dir
	 * @param string $version
	 * @return array
	 */
	public static function build_manifest( $dir, $version ) {
		return array(
			'plugin'    => 'loom-cloud-media-offload',
			'version'   => (string) $version,
			'algorithm' => 'sha256',
			'files'     => self::hash_tree( $dir ),
		);
	}

	/**
	 * @param string $dir
	 * @return array<string,string> relative path => sha256, sorted.
	 */
	public static function hash_tree( $dir ) {
		$dir   = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
		$files = array();
		if ( ! is_dir( $dir ) ) {
			return $files;
		}
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$rel = ltrim( substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $dir ) ), '/' );
			if ( self::MANIFEST === $rel ) {
				continue;
			}
			$files[ $rel ] = hash_file( 'sha256', $file->getPathname() );
		}
		ksort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * @param string $json
	 * @return array|WP_Error
	 */
	public static function parse_manifest( $json ) {
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) || empty( $data['files'] ) || ! is_array( $data['files'] ) || ( isset( $data['algorithm'] ) && 'sha256' !== $data['algorithm'] ) ) {
			return new WP_Error( 'cmo_manifest_invalid', __( 'The checksum list is not valid.', 'loom-cloud-media-offload' ) );
		}
		foreach ( $data['files'] as $path => $hash ) {
			if ( ! is_string( $path ) || ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/', $hash ) || false !== strpos( $path, '..' ) ) {
				return new WP_Error( 'cmo_manifest_invalid', __( 'The checksum list is not valid.', 'loom-cloud-media-offload' ) );
			}
		}
		$data['version'] = isset( $data['version'] ) ? (string) $data['version'] : '';
		return $data;
	}

	/**
	 * The checksum list published with this version's GitHub release.
	 *
	 * @param string $version
	 * @return array|WP_Error
	 */
	public static function remote_manifest( $version ) {
		$url      = (string) apply_filters( 'cmo_integrity_remote_url', sprintf( self::REMOTE, rawurlencode( $version ) ), $version );
		$response = CMO_Http::request(
			$url,
			array(
				'timeout'             => 15,
				'limit_response_size' => 1048576,
			),
			5
		);
		if ( ! CMO_Http::is_success( $response ) ) {
			return CMO_Http::error( 'cmo_manifest_remote', __( 'Downloading the published checksum list', 'loom-cloud-media-offload' ), $response );
		}
		return self::parse_manifest( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Runs a check and stores the result.
	 *
	 * @param array $args {
	 *     @type string    $dir    Plugin folder (default: this plugin).
	 *     @type bool|null $remote Compare with GitHub (default: the setting).
	 * }
	 * @return array Result.
	 */
	public static function run( $args = array() ) {
		$args     = is_array( $args ) ? $args : array();
		$settings = CMO_Settings::get_settings();
		$dir      = isset( $args['dir'] ) ? (string) $args['dir'] : CMO_PLUGIN_DIR;
		$remote   = isset( $args['remote'] ) ? (bool) $args['remote'] : ! empty( $settings['remote_integrity'] );

		$result = array(
			'status'           => 'ok',
			'checked'          => time(),
			'source'           => 'bundled',
			'remote_error'     => '',
			'manifest_altered' => false,
			'reason'           => '',
			'changed'          => array(),
			'missing'          => array(),
			'extra'            => array(),
			'extra_php'        => 0,
			'counts'           => array(
				'changed' => 0,
				'missing' => 0,
				'extra'   => 0,
			),
		);

		$path = rtrim( $dir, '/\\' ) . '/' . self::MANIFEST;
		if ( ! is_file( $path ) ) {
			$result['status'] = 'unavailable';
			$result['reason'] = __( 'No checksum list was found. This is normal for a development copy; release downloads include one.', 'loom-cloud-media-offload' );
			return self::store( $result );
		}

		$bundled = self::parse_manifest( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in the plugin folder.
		if ( is_wp_error( $bundled ) ) {
			$result['status'] = 'tampered';
			$result['reason'] = $bundled->get_error_message();
			return self::store( $result );
		}
		if ( CMO_VERSION !== $bundled['version'] ) {
			$result['status'] = 'tampered';
			/* translators: 1: version in the checksum list, 2: installed version */
			$result['reason'] = sprintf( __( 'The checksum list is for version %1$s, but version %2$s is installed.', 'loom-cloud-media-offload' ), $bundled['version'], CMO_VERSION );
			return self::store( $result );
		}

		$reference = $bundled['files'];
		if ( $remote ) {
			$published = self::remote_manifest( $bundled['version'] );
			if ( is_wp_error( $published ) ) {
				$result['remote_error'] = $published->get_error_message();
			} else {
				$result['source'] = 'github';
				if ( $published['files'] != $bundled['files'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- compares two arrays by content, order-independent.
					$result['manifest_altered'] = true;
				}
				$reference = $published['files'];
			}
		}

		$actual  = self::hash_tree( $dir );
		$changed = array();
		foreach ( $reference as $rel => $hash ) {
			if ( isset( $actual[ $rel ] ) && ! hash_equals( $hash, $actual[ $rel ] ) ) {
				$changed[] = $rel;
			}
		}
		$missing = array_values( array_diff( array_keys( $reference ), array_keys( $actual ) ) );
		$extra   = array_values( array_diff( array_keys( $actual ), array_keys( $reference ) ) );

		$result['counts']    = array(
			'changed' => count( $changed ),
			'missing' => count( $missing ),
			'extra'   => count( $extra ),
		);
		$result['extra_php'] = count( preg_grep( '/\.(php|phtml|phar)$/i', $extra ) );
		$result['changed']   = array_slice( $changed, 0, self::MAX_LIST );
		$result['missing']   = array_slice( $missing, 0, self::MAX_LIST );
		$result['extra']     = array_slice( $extra, 0, self::MAX_LIST );

		if ( $changed || $missing || $extra || $result['manifest_altered'] ) {
			$result['status'] = 'tampered';
		}
		return self::store( $result );
	}

	/**
	 * @param array $result
	 * @return array
	 */
	private static function store( array $result ) {
		$previous = get_option( self::OPTION, array() );
		update_option( self::OPTION, $result, false );

		$was = is_array( $previous ) && isset( $previous['status'] ) ? $previous['status'] : '';
		if ( $was !== $result['status'] ) {
			if ( 'tampered' === $result['status'] ) {
				CMO_Logger::log( 'error', self::summary( $result ) );
			} elseif ( 'ok' === $result['status'] ) {
				CMO_Logger::log( 'info', __( 'Plugin files match their published checksums.', 'loom-cloud-media-offload' ) );
			}
		}
		return $result;
	}

	/**
	 * One-line plain-language summary of a result.
	 *
	 * @param array $result
	 * @return string
	 */
	public static function summary( array $result ) {
		if ( 'unavailable' === $result['status'] || '' !== $result['reason'] ) {
			return $result['reason'];
		}
		if ( 'ok' === $result['status'] ) {
			return 'github' === $result['source']
				? __( 'All plugin files match the checksums published on GitHub.', 'loom-cloud-media-offload' )
				: __( 'All plugin files match the checksum list shipped with this version.', 'loom-cloud-media-offload' );
		}
		$parts = array();
		if ( $result['manifest_altered'] ) {
			$parts[] = __( 'the bundled checksum list differs from the one published on GitHub', 'loom-cloud-media-offload' );
		}
		if ( $result['counts']['changed'] ) {
			/* translators: %d: number of files */
			$parts[] = sprintf( _n( '%d file changed', '%d files changed', $result['counts']['changed'], 'loom-cloud-media-offload' ), $result['counts']['changed'] );
		}
		if ( $result['counts']['extra'] ) {
			/* translators: 1: number of files, 2: number of PHP files */
			$parts[] = sprintf( __( '%1$d unexpected file(s), %2$d of them PHP', 'loom-cloud-media-offload' ), $result['counts']['extra'], $result['extra_php'] );
		}
		if ( $result['counts']['missing'] ) {
			/* translators: %d: number of files */
			$parts[] = sprintf( _n( '%d file missing', '%d files missing', $result['counts']['missing'], 'loom-cloud-media-offload' ), $result['counts']['missing'] );
		}
		/* translators: %s: list of problems */
		return sprintf( __( 'Plugin files have been modified: %s. Reinstall the plugin from the official release.', 'loom-cloud-media-offload' ), implode( '; ', $parts ) );
	}

	/** Red notice on every admin screen while files are known to be modified. */
	public static function render_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$result = get_option( self::OPTION, array() );
		if ( ! is_array( $result ) || empty( $result['status'] ) || 'tampered' !== $result['status'] ) {
			return;
		}
		$url = add_query_arg(
			array(
				'page' => CMO_Admin_Page::PAGE_SLUG,
				'tab'  => 'tools',
			),
			admin_url( 'admin.php' )
		) . '#cmo-security';
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Loom Cloud Media Offload security alert:', 'loom-cloud-media-offload' ),
			esc_html( self::summary( $result ) ),
			esc_url( $url ),
			esc_html__( 'See details', 'loom-cloud-media-offload' )
		);
	}
}
