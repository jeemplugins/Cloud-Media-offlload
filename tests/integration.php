<?php
/**
 * Integration tests against a real WordPress install, with S3 and Dropbox
 * replaced by tests/fake-cloud.php. No network access is used.
 *
 * Usage (on a disposable test site, never production - it changes settings
 * and creates and deletes media):
 *
 *   php tests/integration.php /path/to/wordpress
 *
 * The plugin must be installed in that site as
 * wp-content/plugins/loom-cloud-media-offload.
 */

if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php tests/integration.php /path/to/wordpress\n" );
	exit( 2 );
}

require rtrim( $argv[1], '/' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once __DIR__ . '/fake-cloud.php';

$GLOBALS['cmo_failures'] = 0;
$GLOBALS['cmo_passes']   = 0;

function check( $condition, $label ) {
	if ( $condition ) {
		$GLOBALS['cmo_passes']++;
		echo "  ok    $label\n";
	} else {
		$GLOBALS['cmo_failures']++;
		echo "  FAIL  $label\n";
	}
}

function section( $title ) {
	echo "\n== $title\n";
}

/** Creates a JPEG in a temp file and imports it as an attachment. */
function make_image( $name, $width = 1200, $height = 800 ) {
	$tmp = wp_tempnam( $name );
	$img = imagecreatetruecolor( $width, $height );
	imagefill( $img, 0, 0, imagecolorallocate( $img, wp_rand( 0, 255 ), 120, 200 ) );
	imagejpeg( $img, $tmp, 80 );
	imagedestroy( $img );
	$id = media_handle_sideload(
		array(
			'name'     => $name,
			'tmp_name' => $tmp,
		),
		0
	);
	if ( is_wp_error( $id ) ) {
		echo 'Could not create test image: ' . $id->get_error_message() . "\n";
		exit( 1 );
	}
	return $id;
}

if ( ! is_plugin_active( 'loom-cloud-media-offload/loom-cloud-media-offload.php' ) ) {
	$activated = activate_plugin( 'loom-cloud-media-offload/loom-cloud-media-offload.php' );
	if ( is_wp_error( $activated ) ) {
		echo 'Activation failed: ' . $activated->get_error_message() . "\n";
		exit( 1 );
	}
	// activate_plugin() loads the file after plugins_loaded has fired.
	CMO_Plugin::instance()->init();
}
wp_set_current_user( 1 );

$cloud = new CMO_Test_Fake_Cloud( get_temp_dir() . 'cmo-fake-cloud-' . getmypid() );
$media = CMO_Media_Offload::instance();

/* ------------------------------------------------------------------------ */
section( 'AWS SigV4 signer matches the AWS documentation test vectors' );

$aws_key    = 'AKIAIOSFODNN7EXAMPLE';
$aws_secret = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';
$when       = gmmktime( 0, 0, 0, 5, 24, 2013 );
$empty_hash = hash( 'sha256', '' );

$h = CMO_S3_Signer::sign( 'GET', 'examplebucket.s3.amazonaws.com', '/test.txt', array( 'range' => 'bytes=0-9' ), $empty_hash, 'us-east-1', $aws_key, $aws_secret, array(), $when );
check( false !== strpos( $h['Authorization'], 'Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41' ), 'GET object example' );

$payload = 'Welcome to Amazon S3.';
$h       = CMO_S3_Signer::sign(
	'PUT',
	'examplebucket.s3.amazonaws.com',
	'/test$file.text',
	array(
		'date'                => 'Fri, 24 May 2013 00:00:00 GMT',
		'x-amz-storage-class' => 'REDUCED_REDUNDANCY',
	),
	hash( 'sha256', $payload ),
	'us-east-1',
	$aws_key,
	$aws_secret,
	array(),
	$when
);
check( false !== strpos( $h['Authorization'], 'Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd' ), 'PUT object example (path needing encoding)' );

$h = CMO_S3_Signer::sign(
	'GET',
	'examplebucket.s3.amazonaws.com',
	'/',
	array(),
	$empty_hash,
	'us-east-1',
	$aws_key,
	$aws_secret,
	array(
		'max-keys' => '2',
		'prefix'   => 'J',
	),
	$when
);
check( false !== strpos( $h['Authorization'], 'Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7' ), 'GET bucket with query string example' );

/* ------------------------------------------------------------------------ */
section( 'Encryption' );

$enc = CMO_Encryption::encrypt( 'super-secret' );
check( 0 === strpos( $enc, 'cmo2:' ), 'new values use the authenticated v2 format' );
check( 'super-secret' === CMO_Encryption::decrypt( $enc ), 'round trip' );
$raw      = base64_decode( substr( $enc, 5 ) );
$raw[20]  = chr( ord( $raw[20] ) ^ 1 );
$tampered = 'cmo2:' . base64_encode( $raw );
check( '' === CMO_Encryption::decrypt( $tampered ), 'tampered ciphertext is rejected' );

$iv     = random_bytes( 16 );
$legacy = base64_encode( $iv . openssl_encrypt( 'old-secret', 'aes-256-cbc', hash( 'sha256', AUTH_KEY, true ), OPENSSL_RAW_DATA, $iv ) );
check( 'old-secret' === CMO_Encryption::decrypt( $legacy ), '1.0.x values can still be read' );

update_option( 'cmo_settings', array_merge( CMO_Settings::defaults(), array( 's3' => array_merge( CMO_Settings::defaults()['s3'], array( 'secret_key' => $legacy ) ) ) ) );
CMO_Settings::migrate_encryption();
$migrated = CMO_Settings::get_settings()['s3']['secret_key'];
check( CMO_Encryption::is_current_format( $migrated ) && 'old-secret' === CMO_Encryption::decrypt( $migrated ), 'upgrade re-encrypts 1.0.x secrets' );

/* ------------------------------------------------------------------------ */
section( 'HTTPS is enforced' );

$r = CMO_Http::request( 'http://media-bucket.s3.us-east-1.amazonaws.com/x' );
check( is_wp_error( $r ) && 'cmo_insecure_url' === $r->get_error_code(), 'plain http:// request is refused before sending' );
check( 'https://a.test/x' === CMO_Http::force_https( 'http://a.test/x' ) && 'https://a.test/x' === CMO_Http::force_https( '//a.test/x' ), 'http and protocol-relative URLs are upgraded' );

add_filter(
	'pre_http_request',
	$redirect_to_http = function ( $pre, $args, $url ) {
		if ( 0 === strpos( $url, 'https://redirect.test/' ) ) {
			return array(
				'headers'  => array( 'location' => 'http://insecure.test/file.jpg' ),
				'body'     => '',
				'response' => array( 'code' => 302 ),
				'cookies'  => array(),
			);
		}
		return $pre;
	},
	5,
	3
);
$r = CMO_Http::request( 'https://redirect.test/file.jpg', array(), 5 );
check( is_wp_error( $r ) && 'cmo_insecure_url' === $r->get_error_code(), 'a redirect from https to http is refused' );
remove_filter( 'pre_http_request', $redirect_to_http, 5 );

$in_flight = new ReflectionProperty( 'CMO_Http', 'in_flight' );
$in_flight->setAccessible( true );
$in_flight->setValue( null, 1 );
add_filter( 'https_ssl_verify', '__return_false' );
$verify = apply_filters( 'https_ssl_verify', true, 'https://media-bucket.s3.us-east-1.amazonaws.com/' );
remove_filter( 'https_ssl_verify', '__return_false' );
$in_flight->setValue( null, 0 );
check( is_string( $verify ) && is_file( $verify ), 'another plugin cannot switch off certificate checks for our requests' );

$errors = CMO_Settings::update_settings(
	array(
		's3' => array(
			'form'     => '1',
			'endpoint' => 'http://minio.example.test:9000',
		),
	)
);
check( ! empty( $errors ) && '' === CMO_Settings::get_settings()['s3']['endpoint'], 'an http:// S3 endpoint is rejected and not saved' );
$errors = CMO_Settings::update_settings(
	array(
		's3' => array(
			'form'       => '1',
			'public_url' => 'cdn.example.test/media/',
		),
	)
);
check( empty( $errors ) && 'https://cdn.example.test/media' === CMO_Settings::get_settings()['s3']['public_url'], 'a public URL without scheme is stored as https://' );
$errors = CMO_Settings::update_settings(
	array(
		's3' => array(
			'form'   => '1',
			'bucket' => 'evil.test#',
		),
	)
);
check( ! empty( $errors ), 'a bucket name that could change the request host is rejected' );

check( 'https://www.dropbox.com/scl/fi/abc/photo.jpg?rlkey=xyz&raw=1' === CMO_Provider_Dropbox::to_direct_link( 'https://www.dropbox.com/scl/fi/abc/photo.jpg?rlkey=xyz&dl=0' ), 'current Dropbox links are converted to raw file links' );
check( 'https://www.dropbox.com/s/abc/photo.jpg?raw=1' === CMO_Provider_Dropbox::to_direct_link( 'http://www.dropbox.com/s/abc/photo.jpg?dl=0' ), 'legacy Dropbox links are converted and upgraded to https' );

/* ------------------------------------------------------------------------ */
section( 'Upload, verify, delete local copies, serve from the cloud' );

update_option( 'cmo_settings', CMO_Settings::defaults() );
CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => 's3',
		'delete_local'    => '1',
		'auto_repair'     => '1',
		's3'              => array(
			'form'       => '1',
			'access_key' => 'AKIATEST',
			'secret_key' => 'secret/with+chars%41',
			'bucket'     => 'media-bucket',
			'region'     => 'us-east-1',
			'acl'        => 'public-read',
		),
	)
);
check( 'secret/with+chars%41' === CMO_Settings::get_decrypted_settings()['s3']['secret_key'], 'secrets are stored byte for byte' );

$test = CMO_Repair::self_test( 's3' );
check( true === $test, 'Test Connection uploads, loads over HTTPS and deletes a test image' );
check( array() === $cloud->list_keys( 's3' ), 'the connection test leaves nothing behind' );

$id     = make_image( 'sunset photo.jpg' );
$record = $media->get_record( $id );
$files  = $media->attachment_files( $id );
check( $record && 's3' === $record['provider'], 'new upload is offloaded to S3' );
check( count( $record['files'] ) === count( $files ) && count( $files ) >= 4, 'original, every size and the pre-scaling original are uploaded (' . count( $files ) . ' files)' );
check( ! array_filter( $record['files'], function ( $f ) { return 'ok' !== $f['status'] || 0 !== strpos( $f['url'], 'https://' ); } ), 'every file was verified over HTTPS' );
check( ! array_filter( $files, function ( $rel ) use ( $media ) { return is_file( $media->local_path( $rel ) ); } ), 'local copies were deleted after verification' );

$url = wp_get_attachment_url( $id );
check( 0 === strpos( $url, 'https://media-bucket.s3.us-east-1.amazonaws.com/' ), 'wp_get_attachment_url() serves the cloud URL' );
$thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
check( $thumb && false !== strpos( $thumb[0], '-150x150.jpg' ) && 0 === strpos( $thumb[0], 'https://media-bucket' ), 'thumbnail size resolves to its own cloud file' );
$custom = wp_get_attachment_image_src( $id, array( 100, 100 ) );
check( $custom && 0 === strpos( $custom[0], 'https://media-bucket' ), 'custom array sizes resolve to a cloud file too' );
$html = wp_get_attachment_image( $id, 'large' );
check( false !== strpos( $html, 'srcset="https://media-bucket' ) && false === strpos( $html, 'example.test/wp-content/uploads' ), 'srcset points at cloud files only' );
check( 0 === strpos( wp_get_original_image_url( $id ), 'https://media-bucket' ), 'original (pre-scaling) image URL resolves to the cloud' );

$main_rel  = $media->main_rel( $id );
$old_local = 'https://example.test/wp-content/uploads/' . $main_rel;
$content   = apply_filters( 'the_content', '<p><img src="' . $old_local . '" alt=""></p>' );
check( false !== strpos( $content, 'https://media-bucket.s3.us-east-1.amazonaws.com/' . $main_rel ) && false === strpos( $content, $old_local ), 'old post content is rewritten to the cloud URL' );
$content = apply_filters( 'the_content', '<p><a href="http://example.test/wp-content/uploads/' . $main_rel . '">file</a></p>' );
check( false !== strpos( $content, 'https://media-bucket' ), 'http:// upload links in content are rewritten too' );

$hints = apply_filters( 'wp_resource_hints', array(), 'preconnect' );
check( in_array( array( 'href' => 'https://media-bucket.s3.us-east-1.amazonaws.com' ), $hints, true ), 'pages preconnect to the media host' );

/* ------------------------------------------------------------------------ */
section( 'Files with the same name never overwrite each other' );

$first       = make_image( 'logo.jpg', 300, 200 );
$first_rel   = $media->main_rel( $first );
$first_url   = wp_get_attachment_url( $first );
$keys_before = $cloud->list_keys( 's3' );
check( ! is_file( get_attached_file( $first ) ), 'first logo.jpg is offloaded and its local copy removed' );
$second     = make_image( 'logo.jpg', 300, 200 );
$second_rel = $media->main_rel( $second );
check( $second_rel !== $first_rel, 'a second logo.jpg in the same month gets its own name (' . $second_rel . ')' );
check( wp_get_attachment_url( $first ) === $first_url && in_array( $first_rel, $cloud->list_keys( 's3' ), true ), 'the first file is untouched in the cloud' );
wp_delete_attachment( $second, true );
check( in_array( $first_rel, $cloud->list_keys( 's3' ), true ), 'deleting the second attachment leaves the first file in the cloud' );

// Even if a path collision reaches the plugin some other way, it refuses to overwrite.
$intruder = wp_insert_attachment(
	array(
		'post_mime_type' => 'image/jpeg',
		'post_title'     => 'intruder',
		'post_status'    => 'inherit',
	),
	$first_rel
);
file_put_contents( $media->local_path( $first_rel ), 'not the real logo' );
$result = $media->offload_attachment( $intruder );
check( is_wp_error( $result ) && 'cmo_path_conflict' === $result->get_error_code(), 'an upload to a path owned by another attachment is refused' );
wp_delete_file( $media->local_path( $first_rel ) );
wp_delete_attachment( $intruder, true );
check( in_array( $first_rel, $cloud->list_keys( 's3' ), true ), 'deleting an attachment never deletes a cloud file another attachment uses' );
wp_delete_attachment( $first, true );

/* ------------------------------------------------------------------------ */
section( 'A broken cloud link falls back to the local copy and is repaired' );

$thumb_rel                         = dirname( $main_rel ) . '/' . wp_get_attachment_metadata( $id )['sizes']['thumbnail']['file'];
$cloud->block_public[ $thumb_rel ] = true;
$result                            = CMO_Repair::instance()->repair_attachment( $id );
$record                            = $media->get_record( $id );
check( 'failed' === $result['outcome'] && 'broken' === $record['files'][ $thumb_rel ]['status'], 'repair detects the broken link' );
check( is_file( $media->local_path( $thumb_rel ) ), 'the file was copied back from the cloud to this server' );
$thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
check( $thumb && 0 === strpos( $thumb[0], 'https://example.test/wp-content/uploads/' ), 'the site now serves the local copy instead of a broken image' );
check( 'broken' === get_post_meta( $id, '_cmo_health', true ), 'attachment is flagged as needing attention' );

unset( $cloud->block_public[ $thumb_rel ] );
$result = CMO_Repair::instance()->repair_attachment( $id );
check( 'repaired' === $result['outcome'], 'once the link works again the repair succeeds' );
check( 0 === strpos( wp_get_attachment_image_src( $id, 'thumbnail' )[0], 'https://media-bucket' ), 'and the cloud URL is served again' );
check( ! is_file( $media->local_path( $thumb_rel ) ), 'and the temporary local copy is removed (delete-local is on)' );

/* ------------------------------------------------------------------------ */
section( 'Unverifiable uploads never delete local files' );

$cloud->block_all_public = true;
$id2                     = make_image( 'blocked.jpg' );
$record2                 = $media->get_record( $id2 );
check( $record2 && ! array_filter( $record2['files'], function ( $f ) { return 'broken' !== $f['status']; } ), 'files are recorded as broken' );
check( is_file( get_attached_file( $id2 ) ), 'local copy is kept' );
check( 0 === strpos( wp_get_attachment_url( $id2 ), 'https://example.test/wp-content/uploads/' ), 'the local URL is served' );
$cloud->block_all_public = false;

$cloud->html_preview = true;
$check               = CMO_Verifier::check( 'https://media-bucket.s3.us-east-1.amazonaws.com/' . $main_rel, 'image/jpeg' );
check( is_wp_error( $check ) && 'cmo_html_instead_of_file' === $check->get_error_code(), 'a link that returns a preview/sign-in page is detected' );
$cloud->html_preview = false;

/* ------------------------------------------------------------------------ */
section( 'Failed uploads keep the file local and are retried automatically' );

$cloud->fail_uploads = true;
$id3                 = make_image( 'outage.jpg' );
check( ! $media->get_record( $id3 ), 'nothing is recorded when the upload fails' );
check( '1' === get_post_meta( $id3, '_cmo_pending', true ), 'the attachment is queued for a retry' );
check( is_file( get_attached_file( $id3 ) ) && 0 === strpos( wp_get_attachment_url( $id3 ), 'https://example.test/' ), 'it is served locally meanwhile' );
check( array() === array_filter( $cloud->list_keys( 's3' ), function ( $k ) { return false !== strpos( $k, 'outage' ); } ), 'partial uploads were rolled back' );
$cloud->fail_uploads = false;
CMO_Repair::instance()->run_scheduled();
check( $media->get_record( $id3 ) && '' === get_post_meta( $id3, '_cmo_pending', true ), 'the scheduled health check retried and offloaded it' );

/* ------------------------------------------------------------------------ */
section( 'Large files use S3 multipart upload' );

add_filter( 'cmo_s3_multipart_threshold', function () { return 1024 * 1024; } );
$big = wp_tempnam( 'clip.mp4' );
file_put_contents( $big, random_bytes( 18 * 1024 * 1024 ) );
$id4 = media_handle_sideload(
	array(
		'name'     => 'clip.mp4',
		'tmp_name' => $big,
	),
	0
);
$record4 = $media->get_record( $id4 );
$posts   = array_filter( $cloud->log, function ( $l ) { return 'POST' === $l[0] && false !== strpos( $l[1], 'clip.mp4?uploads' ); } );
check( $record4 && 'ok' === reset( $record4['files'] )['status'], '18 MB video offloaded and verified' );
check( count( $posts ) === 1, 'it went through a multipart upload' );

/* ------------------------------------------------------------------------ */
section( 'Edited / regenerated images are synced' );

$meta                              = wp_get_attachment_metadata( $id );
$new_file                          = pathinfo( $main_rel, PATHINFO_FILENAME ) . '-77x77.jpg';
$new_rel                           = dirname( $main_rel ) . '/' . $new_file;
$new_path                          = $media->local_path( $new_rel );
$img                               = imagecreatetruecolor( 77, 77 );
imagejpeg( $img, $new_path );
$meta['sizes']['cmo_test']         = array(
	'file'      => $new_file,
	'width'     => 77,
	'height'    => 77,
	'mime-type' => 'image/jpeg',
);
wp_update_attachment_metadata( $id, $meta );
$record = $media->get_record( $id );
check( isset( $record['files'][ $new_rel ] ) && 'ok' === $record['files'][ $new_rel ]['status'], 'a new size added later is uploaded' );

/* ------------------------------------------------------------------------ */
section( 'Moving to another provider keeps the site working' );

CMO_Settings::update_settings(
	array(
		'dropbox' => array(
			'app_key'     => 'dbkey',
			'app_secret'  => 'dbsecret',
			'folder_path' => 'site-media',
		),
	)
);
CMO_Settings::update_provider_token(
	'dropbox',
	array(
		'access_token'  => 'at',
		'refresh_token' => 'rt',
		'expires_at'    => time() + 3600,
	)
);
CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => 'dropbox',
		'delete_local'    => '1',
		'auto_repair'     => '1',
	)
);
$s3_before = count( $cloud->list_keys( 's3' ) );
$result    = CMO_Repair::instance()->run_task( 'offload', $id );
$record    = $media->get_record( $id );
check( 'repaired' === $result['outcome'] && 'dropbox' === $record['provider'], 'attachment moved to Dropbox (local copies were downloaded from S3 first)' );
check( 0 === strpos( wp_get_attachment_url( $id ), 'https://www.dropbox.com/scl/fi/' ) && false !== strpos( wp_get_attachment_url( $id ), 'raw=1' ), 'site now serves raw Dropbox links over HTTPS' );
check( ! array_filter( $record['files'], function ( $f ) { return 'ok' !== $f['status']; } ), 'every moved file was verified' );
check( count( $cloud->list_keys( 's3' ) ) === $s3_before - count( $record['files'] ), 'the old S3 copies were removed only after the move succeeded' );
check( ! is_file( get_attached_file( $id ) ), 'temporary local copies were cleaned up again' );

$cloud->block_all_public = true;
$id5                     = make_image( 'move-fails.jpg' );
$cloud->block_all_public = false;
CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => 's3',
		'delete_local'    => '1',
		'auto_repair'     => '1',
	)
);
$cloud->block_all_public = true;
$before                  = $media->get_record( $id );
$result                  = CMO_Repair::instance()->run_task( 'offload', $id );
$cloud->block_all_public = false;
check( 'failed' === $result['outcome'] && $before === $media->get_record( $id ), 'a move whose new links do not work is undone, the old location stays live' );

/* ------------------------------------------------------------------------ */
section( 'Health & Repair batches and copying files back' );

$batch = CMO_Repair::instance()->batch( 'restore', 0 );
check( isset( $batch['cursor'], $batch['counts'] ), 'batch API returns cursor and counts' );
while ( ! $batch['done'] ) {
	$batch = CMO_Repair::instance()->batch( 'restore', $batch['cursor'] );
}
check( is_file( get_attached_file( $id ) ), 'copy-back restores the missing local files' );
$stats = CMO_Repair::instance()->stats();
check( $stats['offloaded'] >= 4 && $stats['total'] >= 5, 'stats count offloaded media' );

/* ------------------------------------------------------------------------ */
section( 'Deleting an attachment deletes its cloud copies' );

$keys = $cloud->list_keys( 'dropbox' );
wp_delete_attachment( $id, true );
check( count( $cloud->list_keys( 'dropbox' ) ) < count( $keys ) && ! array_filter( $cloud->list_keys( 'dropbox' ), function ( $k ) { return false !== strpos( $k, 'sunset' ); } ), 'cloud files removed' );

/* ------------------------------------------------------------------------ */
section( 'No plain-HTTP request was ever sent' );

check( ! array_filter( $cloud->log, function ( $l ) { return 0 !== strpos( $l[1], 'https://' ); } ), 'all ' . count( $cloud->log ) . ' storage requests used HTTPS' );

foreach ( array( $id2, $id3, $id4, $id5 ) as $cleanup ) {
	wp_delete_attachment( $cleanup, true );
}

echo "\n{$GLOBALS['cmo_passes']} passed, {$GLOBALS['cmo_failures']} failed\n";
exit( $GLOBALS['cmo_failures'] ? 1 : 0 );
