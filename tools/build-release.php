<?php
/**
 * Builds the release zip and its checksum list.
 *
 * Usage (from the repository root):
 *   php tools/build-release.php
 *
 * Output in dist/:
 *   loom-cloud-media-offload-<version>.zip  (contains checksums.json)
 *   checksums.json                           (attach to the GitHub release v<version>)
 *
 * The plugin's file check (includes/class-integrity.php) compares the files
 * on a site with checksums.json; with the opt-in GitHub comparison it also
 * downloads the copy attached to the release, so always attach the
 * checksums.json from the same build as the zip.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$root = dirname( __DIR__ );

// Reuse the plugin's own manifest code so the format can never drift.
define( 'ABSPATH', $root . '/' );
require $root . '/includes/class-integrity.php';

$header = file_get_contents( $root . '/loom-cloud-media-offload.php' );
if ( ! preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $header, $m ) ) {
	fwrite( STDERR, "Could not read the Version header.\n" );
	exit( 1 );
}
$version = $m[1];
if ( ! preg_match( "/define\\(\\s*'CMO_VERSION',\\s*'" . preg_quote( $version, '/' ) . "'\\s*\\)/", $header ) ) {
	fwrite( STDERR, "The Version header and CMO_VERSION differ.\n" );
	exit( 1 );
}

$slug  = 'loom-cloud-media-offload';
$dist  = $root . '/dist';
$stage = $dist . '/' . $slug;

// Fresh staging folder.
if ( is_dir( $stage ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $stage, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $stage );
}
@mkdir( $stage, 0755, true );

// Refuse to build from uncommitted changes: the zip must match a commit,
// and a new file that is not yet committed would otherwise be left out.
exec( 'git -C ' . escapeshellarg( $root ) . ' status --porcelain --untracked-files=all', $dirty, $code );
$dirty = array_filter(
	$dirty,
	function ( $line ) {
		return 0 !== strpos( substr( $line, 3 ), 'dist/' );
	}
);
if ( 0 !== $code || $dirty ) {
	fwrite( STDERR, "Commit or remove these changes before building:\n" . implode( "\n", $dirty ) . "\n" );
	exit( 1 );
}

// Tracked files only (never local leftovers), minus .distignore entries.
exec( 'git -C ' . escapeshellarg( $root ) . ' ls-files -z', $out, $code );
if ( 0 !== $code ) {
	fwrite( STDERR, "git ls-files failed; run this from a git checkout.\n" );
	exit( 1 );
}
$ignore = array_filter( array_map( 'trim', file( $root . '/.distignore' ) ) );
$files  = array_filter( explode( "\0", implode( '', $out ) ) );
foreach ( $files as $rel ) {
	$first = explode( '/', $rel )[0];
	foreach ( $ignore as $pattern ) {
		if ( fnmatch( $pattern, $first ) || fnmatch( $pattern, $rel ) ) {
			continue 2;
		}
	}
	@mkdir( dirname( "$stage/$rel" ), 0755, true );
	copy( "$root/$rel", "$stage/$rel" );
}

$manifest = CMO_Integrity::build_manifest( $stage, $version );
$json     = json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
file_put_contents( "$stage/checksums.json", $json );
file_put_contents( "$dist/checksums.json", $json );

$zip_path = "$dist/$slug-$version.zip";
@unlink( $zip_path );
$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "Could not create $zip_path\n" );
	exit( 1 );
}
$names = array_merge( array_keys( $manifest['files'] ), array( 'checksums.json' ) );
sort( $names );
foreach ( $names as $rel ) {
	$zip->addFile( "$stage/$rel", "$slug/$rel" );
}
$zip->close();

printf( "Built %s (%d files) and %s\nsha256 %s\n", $zip_path, count( $names ), "$dist/checksums.json", hash_file( 'sha256', $zip_path ) );
