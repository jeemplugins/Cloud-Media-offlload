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
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'cmo_save_settings' ); ?>
	<input type="hidden" name="action" value="cmo_save_settings">
	<input type="hidden" name="cmo_active_tab" value="s3">

	<h2 class="cmo-panel-title"><?php esc_html_e( 'Amazon S3', 'cloud-media-offload' ); ?></h2>
	<p class="cmo-panel-intro"><?php esc_html_e( 'Works with Amazon S3 and S3-compatible services (Cloudflare R2, DigitalOcean Spaces, Backblaze B2, MinIO). This is the recommended provider for production sites, since it serves files with predictable, permanent URLs.', 'cloud-media-offload' ); ?></p>

	<div class="cmo-field-row">
		<label for="cmo_s3_access_key"><?php esc_html_e( 'Access Key ID', 'cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_access_key" name="cmo[s3][access_key]" value="<?php echo esc_attr( $cmo_s3['access_key'] ); ?>" autocomplete="off" spellcheck="false" class="regular-text">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_secret_key"><?php esc_html_e( 'Secret Access Key', 'cloud-media-offload' ); ?></label>
		<div class="cmo-secret-input">
			<input type="password" id="cmo_s3_secret_key" name="cmo[s3][secret_key]" value="" autocomplete="new-password" spellcheck="false" class="regular-text" placeholder="<?php echo $cmo_has_secret ? esc_attr__( 'Saved - leave blank to keep it', 'cloud-media-offload' ) : ''; ?>">
			<button type="button" class="button cmo-toggle-visibility" data-target="cmo_s3_secret_key"><?php esc_html_e( 'Show', 'cloud-media-offload' ); ?></button>
		</div>
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_bucket"><?php esc_html_e( 'Bucket name', 'cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_bucket" name="cmo[s3][bucket]" value="<?php echo esc_attr( $cmo_s3['bucket'] ); ?>" class="regular-text">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_s3_region"><?php esc_html_e( 'Region', 'cloud-media-offload' ); ?></label>
		<input type="text" id="cmo_s3_region" name="cmo[s3][region]" value="<?php echo esc_attr( $cmo_s3['region'] ); ?>" class="regular-text" placeholder="us-east-1">
	</div>

	<details class="cmo-advanced">
		<summary><?php esc_html_e( 'Advanced: custom endpoint, S3-compatible services, ACL', 'cloud-media-offload' ); ?></summary>

		<div class="cmo-field-row">
			<label for="cmo_s3_endpoint"><?php esc_html_e( 'Custom endpoint', 'cloud-media-offload' ); ?></label>
			<input type="url" id="cmo_s3_endpoint" name="cmo[s3][endpoint]" value="<?php echo esc_attr( $cmo_s3['endpoint'] ); ?>" class="regular-text" placeholder="https://xxxx.r2.cloudflarestorage.com">
			<p class="cmo-field-help"><?php esc_html_e( 'Leave blank for real Amazon S3. Set this for R2, Spaces, B2, MinIO, and other S3-compatible services.', 'cloud-media-offload' ); ?></p>
		</div>

		<div class="cmo-field-row cmo-field-row-checkbox">
			<label>
				<input type="checkbox" name="cmo[s3][path_style]" value="1" <?php checked( ! empty( $cmo_s3['path_style'] ) ); ?>>
				<?php esc_html_e( 'Use path-style URLs (bucket name in the path, not the subdomain)', 'cloud-media-offload' ); ?>
			</label>
			<p class="cmo-field-help"><?php esc_html_e( 'Required by most non-AWS S3-compatible services.', 'cloud-media-offload' ); ?></p>
		</div>

		<div class="cmo-field-row">
			<label for="cmo_s3_acl"><?php esc_html_e( 'Object ACL', 'cloud-media-offload' ); ?></label>
			<select id="cmo_s3_acl" name="cmo[s3][acl]">
				<option value="public-read" <?php selected( $cmo_s3['acl'], 'public-read' ); ?>><?php esc_html_e( 'Public read (recommended)', 'cloud-media-offload' ); ?></option>
				<option value="private" <?php selected( $cmo_s3['acl'], 'private' ); ?>><?php esc_html_e( 'Private', 'cloud-media-offload' ); ?></option>
				<option value="none" <?php selected( $cmo_s3['acl'], 'none' ); ?>><?php esc_html_e( 'None (bucket has ACLs disabled)', 'cloud-media-offload' ); ?></option>
			</select>
			<p class="cmo-field-help"><?php esc_html_e( 'Buckets created since 2023 often have ACLs disabled by default. If uploads fail with an ACL error, choose "None" and make objects public using a bucket policy instead.', 'cloud-media-offload' ); ?></p>
		</div>
	</details>

	<p class="cmo-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'cloud-media-offload' ); ?></button>
		<button type="button" class="button cmo-test-connection" data-provider="s3"><?php esc_html_e( 'Test Connection', 'cloud-media-offload' ); ?></button>
		<span class="cmo-test-result" aria-live="polite"></span>
	</p>

	<div class="cmo-setup-help">
		<h3><?php esc_html_e( 'Setup steps', 'cloud-media-offload' ); ?></h3>
		<ol>
			<li><?php esc_html_e( 'Create an S3 bucket in the AWS Console (or your S3-compatible provider\'s dashboard).', 'cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Create an IAM user with a policy granting s3:PutObject, s3:GetObject, and s3:DeleteObject on that bucket.', 'cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Paste the resulting access key and secret key above, along with the bucket name and region.', 'cloud-media-offload' ); ?></li>
			<li><?php esc_html_e( 'Click "Test Connection" to confirm everything works, then switch new uploads to Amazon S3 on the General tab.', 'cloud-media-offload' ); ?></li>
		</ol>
	</div>
</form>
