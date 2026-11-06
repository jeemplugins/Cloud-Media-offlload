<?php
/**
 * Amazon S3 tab. Expects $settings (array) from the including template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cmo_s3         = $settings['s3'];
$cmo_has_secret = '' !== $cmo_s3['secret_key'];
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmo-track-changes>
	<?php wp_nonce_field( 'cmo_save_settings' ); ?>
	<input type="hidden" name="action" value="cmo_save_settings">
	<input type="hidden" name="cmo_active_tab" value="s3">
	<input type="hidden" name="cmo[s3][form]" value="1">

	<h2 class="cmo-panel-title"><?php esc_html_e( 'Amazon S3', 'loom-cloud-media-offload' ); ?></h2>
	<p class="cmo-panel-intro"><?php esc_html_e( 'Works with Amazon S3 and S3-compatible services (Cloudflare R2, DigitalOcean Spaces, Backblaze B2, MinIO). This is the recommended provider for production sites, since it serves files with predictable, permanent URLs.', 'loom-cloud-media-offload' ); ?></p>

	<div class="cmo-field-row">
		<label for="cmo_s3_access_key"><?php esc_html_e( 'Access Key ID', 'loom-cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_access_key" name="cmo[s3][access_key]" value="<?php echo esc_attr( $cmo_s3['access_key'] ); ?>" autocomplete="off" spellcheck="false" class="regular-text">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_secret_key"><?php esc_html_e( 'Secret Access Key', 'loom-cloud-media-offload' ); ?></label>
		<div class="cmo-secret-input">
			<input type="password" id="cmo_s3_secret_key" name="cmo[s3][secret_key]" value="" autocomplete="new-password" spellcheck="false" class="regular-text" placeholder="<?php echo $cmo_has_secret ? esc_attr__( 'Saved - leave blank to keep it', 'loom-cloud-media-offload' ) : ''; ?>">
			<button type="button" class="button cmo-toggle-visibility" data-target="cmo_s3_secret_key" aria-controls="cmo_s3_secret_key" aria-pressed="false"><?php esc_html_e( 'Show', 'loom-cloud-media-offload' ); ?></button>
		</div>
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_bucket"><?php esc_html_e( 'Bucket name', 'loom-cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_bucket" name="cmo[s3][bucket]" value="<?php echo esc_attr( $cmo_s3['bucket'] ); ?>" class="regular-text" spellcheck="false" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{1,61}[A-Za-z0-9]">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_region"><?php esc_html_e( 'Region', 'loom-cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_region" name="cmo[s3][region]" value="<?php echo esc_attr( $cmo_s3['region'] ); ?>" class="regular-text" placeholder="us-east-1" spellcheck="false" pattern="[A-Za-z0-9\-]{2,32}">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_prefix"><?php esc_html_e( 'Destination folder (optional)', 'loom-cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_prefix" name="cmo[s3][prefix]" value="<?php echo esc_attr( $cmo_s3['prefix'] ); ?>" class="regular-text" placeholder="wp-content/uploads" spellcheck="false">
		<p class="cmo-field-help"><?php esc_html_e( 'Files are stored under this folder in the bucket, keeping their year/month structure. Changing it only affects files uploaded afterwards.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_public_url"><?php esc_html_e( 'Public file URL (CDN or custom domain, optional)', 'loom-cloud-media-offload' ); ?></label>
		<input type="url" id="cmo_s3_public_url" name="cmo[s3][public_url]" value="<?php echo esc_attr( $cmo_s3['public_url'] ); ?>" class="regular-text" placeholder="https://media.example.com" pattern="https://.*">
		<p class="cmo-field-help"><?php esc_html_e( 'Must start with https://. Required for Cloudflare R2 (use the r2.dev or custom domain) and when serving through CloudFront or another CDN. Leave blank to link straight to the bucket.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<details class="cmo-advanced" <?php echo ( $cmo_s3['endpoint'] || ! empty( $cmo_s3['path_style'] ) || 'public-read' !== $cmo_s3['acl'] ) ? 'open' : ''; ?>>
		<summary><?php esc_html_e( 'Advanced: custom endpoint, S3-compatible services, ACL', 'loom-cloud-media-offload' ); ?></summary>

		<div class="cmo-field-row">
			<label for="cmo_s3_endpoint"><?php esc_html_e( 'Custom endpoint', 'loom-cloud-media-offload' ); ?></label>
			<input type="url" id="cmo_s3_endpoint" name="cmo[s3][endpoint]" value="<?php echo esc_attr( $cmo_s3['endpoint'] ); ?>" class="regular-text" placeholder="https://xxxx.r2.cloudflarestorage.com" pattern="https://.*">
			<p class="cmo-field-help"><?php esc_html_e( 'Leave blank for Amazon S3. Set this for R2, Spaces, B2, MinIO and other S3-compatible services. Only https:// endpoints are accepted.', 'loom-cloud-media-offload' ); ?></p>
		</div>

		<div class="cmo-field-row cmo-field-row-checkbox">
			<label>
				<input type="checkbox" name="cmo[s3][path_style]" value="1" <?php checked( ! empty( $cmo_s3['path_style'] ) ); ?>>
				<?php esc_html_e( 'Use path-style URLs (bucket name in the path, not the subdomain)', 'loom-cloud-media-offload' ); ?>
			</label>
			<p class="cmo-field-help"><?php esc_html_e( 'Required by most non-AWS S3-compatible services. Turned on automatically for bucket names containing dots, which cannot use HTTPS otherwise.', 'loom-cloud-media-offload' ); ?></p>
		</div>

		<div class="cmo-field-row">
			<label for="cmo_s3_acl"><?php esc_html_e( 'Object ACL', 'loom-cloud-media-offload' ); ?></label>
			<select id="cmo_s3_acl" name="cmo[s3][acl]">
				<option value="public-read" <?php selected( $cmo_s3['acl'], 'public-read' ); ?>><?php esc_html_e( 'Public read (recommended)', 'loom-cloud-media-offload' ); ?></option>
				<option value="private" <?php selected( $cmo_s3['acl'], 'private' ); ?>><?php esc_html_e( 'Private (only with a CDN that can read private objects)', 'loom-cloud-media-offload' ); ?></option>
				<option value="none" <?php selected( $cmo_s3['acl'], 'none' ); ?>><?php esc_html_e( 'None (bucket has ACLs disabled)', 'loom-cloud-media-offload' ); ?></option>
			</select>
			<p class="cmo-field-help"><?php esc_html_e( 'Buckets created since 2023 often have ACLs disabled by default. If uploads fail with an ACL error, choose "None" and make objects public using a bucket policy instead.', 'loom-cloud-media-offload' ); ?></p>
		</div>
	</details>

	<p class="cmo-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'loom-cloud-media-offload' ); ?></button>
		<button type="button" class="button cmo-test-connection" data-provider="s3"><?php esc_html_e( 'Test Connection', 'loom-cloud-media-offload' ); ?></button>
		<span class="cmo-test-result" role="status" aria-live="polite"></span>
	</p>

	<div class="cmo-setup-help">
		<h3><?php esc_html_e( 'Setup steps', 'loom-cloud-media-offload' ); ?></h3>
		<ol>
			<li><?php esc_html_e( 'Create an S3 bucket in the AWS Console (or your S3-compatible provider\'s dashboard).', 'loom-cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Create an IAM user with a policy granting s3:PutObject, s3:GetObject, s3:DeleteObject and s3:AbortMultipartUpload on that bucket.', 'loom-cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Make objects publicly readable (ACL or bucket policy) or put a CDN in front and enter its address as the public file URL.', 'loom-cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Paste the access key and secret key above, along with the bucket name and region, and save.', 'loom-cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Click "Test Connection": it uploads a tiny image, loads it from its public HTTPS link and deletes it. Then switch new uploads to Amazon S3 on the General tab.', 'loom-cloud-media-offload' ); ?></li>
		</ol>
	</div>
</form>
