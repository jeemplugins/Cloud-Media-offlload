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

$cloud->wrong_public_body = true;
$wrong_id                 = make_image( 'wrong-public-copy.jpg', 300, 200 );
$wrong_record             = $media->get_record( $wrong_id );
check( $wrong_record && ! array_filter( $wrong_record['files'], function ( $f ) { return 'broken' !== $f['status']; } ), 'incorrect public file contents fail verification' );
check( is_file( get_attached_file( $wrong_id ) ), 'incorrect public file contents never cause the local copy to be deleted' );
$cloud->wrong_public_body = false;
CMO_Repair::instance()->repair_attachment( $wrong_id );
check( ! is_file( get_attached_file( $wrong_id ) ), 'matching public contents allow the repaired local copy to be removed' );
wp_delete_attachment( $wrong_id, true );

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
$clip    = wp_basename( $media->main_rel( $id4 ) ); // clip.mp4, or clip-1.mp4 if an earlier run left one behind.
$posts   = array_filter( $cloud->log, function ( $l ) use ( $clip ) { return 'POST' === $l[0] && false !== strpos( $l[1], '/' . $clip . '?uploads' ); } );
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
$cloud->wrong_public_body = true;
$before                   = $media->get_record( $id );
$result                   = CMO_Repair::instance()->run_task( 'offload', $id );
$cloud->wrong_public_body = false;
check( 'failed' === $result['outcome'] && $before === $media->get_record( $id ) && count( $cloud->list_keys( 's3' ) ) === $s3_before, 'a move with incorrect public content keeps the old cloud copies' );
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
section( 'Tamper protection: plugin file checksums' );

/** Copies the shipped plugin files to a temporary folder. */
function cmo_test_release_copy() {
	$dir = trailingslashit( get_temp_dir() ) . 'cmo-release-' . wp_generate_password( 8, false );
	$src = untrailingslashit( CMO_PLUGIN_DIR );
	foreach ( array( 'loom-cloud-media-offload.php', 'uninstall.php', 'readme.txt', 'LICENSE' ) as $f ) {
		wp_mkdir_p( $dir );
		copy( "$src/$f", "$dir/$f" );
	}
	foreach ( array( 'includes', 'admin' ) as $sub ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$src/$sub", FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$rel = substr( $file->getPathname(), strlen( $src ) + 1 );
			wp_mkdir_p( dirname( "$dir/$rel" ) );
			copy( $file->getPathname(), "$dir/$rel" );
		}
	}
	return $dir;
}

$dev = CMO_Integrity::run( array( 'dir' => get_temp_dir() . 'cmo-empty-' . wp_generate_password( 6, false ), 'remote' => false ) );
check( 'unavailable' === $dev['status'], 'a copy without a checksum list reports "unavailable", not an alarm' );

$rel_dir  = cmo_test_release_copy();
$manifest = CMO_Integrity::build_manifest( $rel_dir, CMO_VERSION );
file_put_contents( "$rel_dir/checksums.json", wp_json_encode( $manifest ) );
check( isset( $manifest['files']['includes/class-media-offload.php'] ) && 64 === strlen( $manifest['files']['includes/class-media-offload.php'] ), 'the checksum list has a SHA-256 for every shipped file' );

$ok = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => false ) );
check( 'ok' === $ok['status'], 'an untouched release passes' );

file_put_contents( "$rel_dir/includes/class-logger.php", "\n/* injected */ eval(\$_GET['x']);", FILE_APPEND );
file_put_contents( "$rel_dir/includes/wp-cache.php", '<?php // backdoor' );
unlink( "$rel_dir/uninstall.php" );
$bad = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => false ) );
check( 'tampered' === $bad['status'], 'a modified plugin is reported as tampered' );
check( in_array( 'includes/class-logger.php', $bad['changed'], true ), 'the changed file is named' );
check( in_array( 'includes/wp-cache.php', $bad['extra'], true ) && $bad['extra_php'] > 0, 'an unexpected PHP file is named and flagged' );
check( in_array( 'uninstall.php', $bad['missing'], true ), 'the missing file is named' );
check( 'tampered' === get_option( CMO_Integrity::OPTION )['status'], 'the result is stored for the admin notice' );

// Attacker also rewrites the bundled list to match the injected code.
$forged = CMO_Integrity::build_manifest( $rel_dir, CMO_VERSION );
file_put_contents( "$rel_dir/checksums.json", wp_json_encode( $forged ) );
$local_only = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => false ) );
check( 'ok' === $local_only['status'], '(known limit) a forged bundled list fools the local-only check' );

add_filter(
	'pre_http_request',
	$github = function ( $pre, $args, $url ) use ( $manifest ) {
		if ( 0 === strpos( $url, 'https://github.com/jeemplugins/Cloud-Media-offlload/releases/download/' ) ) {
			return array(
				'headers'  => array( 'location' => 'https://release-assets.githubusercontent.com/checksums.json' ),
				'body'     => '',
				'response' => array( 'code' => 302 ),
				'cookies'  => array(),
			);
		}
		if ( 0 === strpos( $url, 'https://release-assets.githubusercontent.com/' ) ) {
			return array(
				'headers'  => array( 'content-type' => 'application/octet-stream' ),
				'body'     => wp_json_encode( $manifest ),
				'response' => array( 'code' => 200 ),
				'cookies'  => array(),
			);
		}
		return $pre;
	},
	5,
	3
);
$remote = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => true ) );
check( 'tampered' === $remote['status'] && $remote['manifest_altered'] && 'github' === $remote['source'], 'with the GitHub comparison on, a forged bundled list is caught' );
check( in_array( 'includes/class-logger.php', $remote['changed'], true ), 'and the injected file is still named' );
remove_filter( 'pre_http_request', $github, 5 );

add_filter(
	'pre_http_request',
	$github_down = function ( $pre, $args, $url ) {
		return false !== strpos( $url, 'github' ) ? new WP_Error( 'down', 'unreachable' ) : $pre;
	},
	5,
	3
);
$offline = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => true ) );
check( 'bundled' === $offline['source'] && '' !== $offline['remote_error'], 'if GitHub is unreachable the bundled list is used and the reason is reported' );
remove_filter( 'pre_http_request', $github_down, 5 );

$wrong = $manifest;
$wrong['version'] = '0.0.1';
file_put_contents( "$rel_dir/checksums.json", wp_json_encode( $wrong ) );
$mismatch = CMO_Integrity::run( array( 'dir' => $rel_dir, 'remote' => false ) );
check( 'tampered' === $mismatch['status'], 'a checksum list for another version is not trusted' );
CMO_Provider_Base::filesystem()->delete( $rel_dir, true );
delete_option( CMO_Integrity::OPTION );

/* ------------------------------------------------------------------------ */
section( 'Tamper protection: signed media records' );

$sid    = make_image( 'signed.jpg', 400, 300 );
$raw    = get_post_meta( $sid, CMO_Media_Offload::META_KEY, true );
$srel   = $media->main_rel( $sid );
$surl   = wp_get_attachment_url( $sid );
check( ! empty( $raw['sig'] ) && 64 === strlen( $raw['sig'] ), 'new records are signed' );
check( $media->get_record( $sid ) && 0 === strpos( $surl, 'https://media-bucket' ), 'a signed record is trusted and served' );

$evil                         = $raw;
$evil['files'][ $srel ]['url'] = 'https://attacker.example/malware.jpg';
update_post_meta( $sid, CMO_Media_Offload::META_KEY, $evil );
check( array() === $media->get_record( $sid ), 'a record edited in the database is rejected' );
check( false === strpos( wp_get_attachment_url( $sid ), 'attacker.example' ), 'the forged address is never served' );
check( 'tampered' === get_post_meta( $sid, CMO_Media_Offload::HEALTH_KEY, true ), 'the attachment is flagged as tampered' );
$content = apply_filters( 'the_content', '<img src="https://example.test/wp-content/uploads/' . $srel . '">' );
check( false === strpos( $content, 'attacker.example' ), 'old post content is not rewritten to the forged address' );

$evil2                        = $raw;
$evil2['files'][ $srel ]['id'] = 'some/other/object.jpg';
update_post_meta( $sid, CMO_Media_Offload::META_KEY, $evil2 );
$cloud->block_all_public = false;
$keys_before             = $cloud->list_keys( 's3' );
$victim                  = 'some/other/object.jpg';
wp_delete_attachment( $sid, true );
check( count( $cloud->list_keys( 's3' ) ) === count( $keys_before ), 'deleting an attachment with a forged record deletes nothing in the cloud' );

$sid2         = make_image( 'unsigned.jpg', 400, 300 );
$raw2         = get_post_meta( $sid2, CMO_Media_Offload::META_KEY, true );
$unsigned     = $raw2;
unset( $unsigned['sig'] );
CMO_Plugin::maybe_upgrade(); // First admin page load signs older records and writes the marker.
while ( false !== get_option( CMO_Plugin::BACKFILL_OPTION, false ) ) {
	CMO_Plugin::maybe_upgrade();
}
update_post_meta( $sid2, CMO_Media_Offload::META_KEY, $unsigned );
check( CMO_Media_Offload::records_signed() && array() === $media->get_record( $sid2 ), 'once records are signed, stripping the signature does not help an attacker' );

// A database-only attacker repoints the uploads folder to hide the marker.
$empty_uploads = get_temp_dir() . 'cmo-empty-uploads-' . wp_generate_password( 6, false );
wp_mkdir_p( $empty_uploads );
update_option( 'upload_path', $empty_uploads );
wp_upload_dir( null, false, true ); // As on the attacker's next page load (WordPress caches this per request).
check( CMO_Media_Offload::records_signed() && array() === $media->get_record( $sid2 ), 'changing the uploads folder setting does not hide the "records signed" marker' );
update_option( 'upload_path', '' );
wp_upload_dir( null, false, true );

CMO_Media_Offload::clear_signed_marker();
update_post_meta( $sid2, CMO_Media_Offload::META_KEY, $unsigned );
check( ! CMO_Media_Offload::records_signed() && $media->get_record( $sid2 ), 'before the one-time signing pass, older unsigned records still work' );
update_option( CMO_Plugin::VERSION_OPTION, '1.2.2' );
CMO_Plugin::maybe_upgrade();
while ( false !== get_option( CMO_Plugin::BACKFILL_OPTION, false ) ) {
	CMO_Plugin::maybe_upgrade();
}
$after = get_post_meta( $sid2, CMO_Media_Offload::META_KEY, true );
check( ! empty( $after['sig'] ) && CMO_Media_Offload::records_signed(), 'the upgrade signs older records and then closes the legacy path' );

$tampered3                          = $after;
$tampered3['files'][ $media->main_rel( $sid2 ) ]['url'] .= '?x=1';
update_post_meta( $sid2, CMO_Media_Offload::META_KEY, $tampered3 );
check( array() === $media->get_record( $sid2 ), 'tampered record rejected before trust' );
$trusted = CMO_Media_Offload::instance()->trust_all_records();
check( $trusted >= 1 && $media->get_record( $sid2 ), '"Trust current records" re-signs records after the admin has checked them' );
check( CMO_Repair::instance()->stats()['tampered'] === 0, 'no tampered records remain in the stats' );
wp_delete_attachment( $sid2, true );

/* ------------------------------------------------------------------------ */
section( 'Download a backup: media, active theme and settings' );

CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => 's3',
		'delete_local'    => '1',
		'auto_repair'     => '1',
	)
);
$cloud->block_all_public = false;
$cloud->fail_uploads     = false;
$in_cloud                = make_image( 'backup-cloud.jpg', 500, 400 );
check( ! is_file( get_attached_file( $in_cloud ) ), 'setup: one image exists only in the cloud' );
CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => '',
		'delete_local'    => '1',
		'auto_repair'     => '1',
	)
);
$on_server = make_image( 'backup-local.jpg', 300, 200 );
$gone      = make_image( 'backup-gone.jpg', 300, 200 );
wp_delete_file( get_attached_file( $gone ) );

class CMO_Test_Rejecting_Zip extends ZipArchive {
	public function addFile( ...$args ): bool {
		return false;
	}
}
$batch_method = new ReflectionMethod( 'CMO_Backup', 'add_media_batch' );
$batch_method->setAccessible( true );
$batch_job = array( 'cursor' => $on_server - 1, 'examined' => 0, 'files' => 0, 'missing' => array(), 'missing_n' => 0, 'phase' => 'media' );
$batch_temps = array();
$batch_job = $batch_method->invokeArgs( null, array( new CMO_Test_Rejecting_Zip(), $batch_job, &$batch_temps, microtime( true ) ) );
check( 0 === $batch_job['files'] && in_array( $media->main_rel( $on_server ), array_column( $batch_job['missing'], 'file' ), true ), 'a rejected ZIP addition is reported as missing, not counted as backed up' );
foreach ( $batch_temps as $batch_temp ) {
	wp_delete_file( $batch_temp );
}
CMO_Settings::update_settings(
	array(
		'general_form'    => '1',
		'active_provider' => 's3',
		'delete_local'    => '1',
		'auto_repair'     => '1',
	)
);

$job = CMO_Backup::start(
	array(
		'media'    => true,
		'theme'    => true,
		'settings' => true,
	)
);
check( ! is_wp_error( $job ) && 'running' === $job['status'], 'a backup job starts' );
check( (bool) wp_next_scheduled( CMO_Backup::CLEANUP_HOOK ), 'cleanup is scheduled before a backup finishes' );
$guard = 0;
do {
	$job = CMO_Backup::step();
} while ( ! is_wp_error( $job ) && 'running' === $job['status'] && ++$guard < 500 );
check( ! is_wp_error( $job ) && 'done' === $job['status'], 'the backup finishes in batches' );

$zip_path = CMO_Backup::file_path( $job );
$zip      = new ZipArchive();
check( true === $zip->open( $zip_path ), 'the backup is a readable zip' );
$names = array();
for ( $i = 0; $i < $zip->numFiles; $i++ ) {
	$names[] = $zip->getNameIndex( $i );
}
$cloud_rel = $media->main_rel( $in_cloud );
check( in_array( 'media/' . $cloud_rel, $names, true ), 'a file stored only in the cloud is fetched into the backup' );
check( in_array( 'media/' . $media->main_rel( $on_server ), $names, true ), 'a file on this server is in the backup' );
check( (bool) preg_grep( '#^media/.+-150x150\.jpg$#', $names ), 'generated image sizes are included' );
$theme = wp_get_theme();
check( in_array( 'themes/' . $theme->get_stylesheet() . '/style.css', $names, true ), 'the active theme is included' );
if ( $theme->get_template() !== $theme->get_stylesheet() ) {
	check( in_array( 'themes/' . $theme->get_template() . '/style.css', $names, true ), 'the parent theme is included' );
}
$settings_json = $zip->getFromName( 'settings/settings.json' );
check( false !== $settings_json && false === strpos( $settings_json, 'secret_key' ) && false === strpos( $settings_json, 'refresh_token' ) && false !== strpos( $settings_json, 'media-bucket' ), 'settings are included without secret keys or tokens' );
$info = json_decode( (string) $zip->getFromName( 'backup-info.json' ), true );
$missing_files = is_array( $info ) ? array_column( $info['missing'], 'reason', 'file' ) : array();
check( isset( $missing_files[ $media->main_rel( $gone ) ] ) && false !== strpos( $missing_files[ $media->main_rel( $gone ) ], 'not stored in the cloud' ), 'a file that exists nowhere is listed with the reason, not silently skipped' );
check( $zip->getFromName( 'media/' . $cloud_rel ) === $cloud->get_object_for_test( 's3', $cloud_rel ), 'the fetched cloud file is byte-for-byte correct' );
$zip->close();
check( ! is_file( get_attached_file( $in_cloud ) ), 'fetching for the backup leaves no extra files on the server' );

$dir = dirname( $zip_path );
check( is_file( $dir . '/index.php' ) && is_file( $dir . '/.htaccess' ) && 32 <= strlen( pathinfo( $zip_path, PATHINFO_FILENAME ) ), 'the backup folder blocks listing and direct access, and the file name is unguessable' );

wp_set_current_user( 0 );
check( is_wp_error( CMO_Backup::download_check() ), 'a logged-out visitor cannot download the backup' );
wp_set_current_user( 1 );
check( true === CMO_Backup::download_check(), 'an administrator can download the backup' );

CMO_Backup::delete();
check( ! is_file( $zip_path ) && ! CMO_Backup::get_job(), '"Delete backup" removes the file and the job' );

$only_theme = CMO_Backup::start(
	array(
		'media'    => false,
		'theme'    => true,
		'settings' => false,
	)
);
do {
	$only_theme = CMO_Backup::step();
} while ( ! is_wp_error( $only_theme ) && 'running' === $only_theme['status'] );
$zip->open( CMO_Backup::file_path( $only_theme ) );
check( false === $zip->locateName( 'settings/settings.json' ) && ! preg_grep( '#^media/#', array_map( array( $zip, 'getNameIndex' ), range( 0, $zip->numFiles - 1 ) ) ), 'unticked parts are left out' );
$zip->close();
update_option( CMO_Backup::OPTION, array_merge( CMO_Backup::get_job(), array( 'finished' => time() - 2 * DAY_IN_SECONDS ) ), false );
CMO_Backup::cleanup();
check( ! CMO_Backup::get_job(), 'backups older than 24 hours are deleted automatically' );

$stalled = CMO_Backup::start( array( 'media' => true ) );
$stalled['started'] = time() - 3 * DAY_IN_SECONDS;
unset( $stalled['updated'] );
update_option( CMO_Backup::OPTION, $stalled, false );
wp_clear_scheduled_hook( CMO_Backup::CLEANUP_HOOK );
CMO_Backup::register();
check( (bool) wp_next_scheduled( CMO_Backup::CLEANUP_HOOK ), 'an older unfinished backup with no cleanup event is rescheduled' );
CMO_Backup::cleanup();
check( ! CMO_Backup::get_job(), 'a stalled unfinished backup is cleaned up' );

// Large libraries are split into parts so no single zip is rewritten for minutes.
add_filter( 'cmo_backup_part_size', $tiny_parts = function () { return 1; } );
$cloud->fail_uploads = false;
$split               = CMO_Backup::start(
	array(
		'media'    => true,
		'theme'    => false,
		'settings' => false,
	)
);
do {
	$split = CMO_Backup::step();
} while ( ! is_wp_error( $split ) && 'running' === $split['status'] );
remove_filter( 'cmo_backup_part_size', $tiny_parts );
$part_count = count( $split['zips'] );
$all_names  = array();
$valid      = true;
for ( $i = 0; $i < $part_count; $i++ ) {
	$valid = $valid && true === $zip->open( CMO_Backup::file_path( $split, $i ) );
	for ( $j = 0; $j < $zip->numFiles; $j++ ) {
		$all_names[] = $zip->getNameIndex( $j );
	}
	$zip->close();
}
check( $part_count > 1 && $valid, 'a backup larger than the part size is split into several valid zips (' . $part_count . ')' );
check( in_array( 'media/' . $media->main_rel( $in_cloud ), $all_names, true ) && in_array( 'backup-info.json', $all_names, true ), 'together the parts hold every file and the backup info' );
check( true === CMO_Backup::download_check( $part_count - 1 ) && is_wp_error( CMO_Backup::download_check( $part_count ) ), 'each part can be downloaded; a part number that does not exist is refused' );
$part_paths = array_map( function ( $i ) use ( $split ) { return CMO_Backup::file_path( $split, $i ); }, range( 0, $part_count - 1 ) );
CMO_Backup::delete();
check( ! array_filter( $part_paths, 'is_file' ), '"Delete backup" removes every part' );
foreach ( array( $in_cloud, $on_server, $gone ) as $cleanup_id ) {
	wp_delete_attachment( $cleanup_id, true );
}

/* ------------------------------------------------------------------------ */
section( 'No plain-HTTP request was ever sent' );

check( ! array_filter( $cloud->log, function ( $l ) { return 0 !== strpos( $l[1], 'https://' ); } ), 'all ' . count( $cloud->log ) . ' storage requests used HTTPS' );

foreach ( array( $id2, $id3, $id4, $id5 ) as $cleanup ) {
	wp_delete_attachment( $cleanup, true );
}

echo "\n{$GLOBALS['cmo_passes']} passed, {$GLOBALS['cmo_failures']} failed\n";
exit( $GLOBALS['cmo_failures'] ? 1 : 0 );
