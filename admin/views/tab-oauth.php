<?php
/**
 * Shared tab template for the three OAuth-based providers: Google Drive,
 * Dropbox, and OneDrive. Expects $settings (array) and $active_tab (string,
 * one of google_drive|dropbox|onedrive) from the including template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cmo_provider = $active_tab;

$cmo_provider_config = array(
	'google_drive' => array(
		'label'        => CMO_Settings::label( 'google_drive' ),
		'id_field'     => 'client_id',
		'secret_field' => 'client_secret',
		'id_label'     => __( 'Client ID', 'loom-cloud-media-offload' ),
		'secret_label' => __( 'Client Secret', 'loom-cloud-media-offload' ),
		'intro'        => __( 'Files are uploaded to a folder in your Google Drive and shared as "anyone with the link". Best suited to smaller sites or archival media; for high-traffic sites prefer Amazon S3.', 'loom-cloud-media-offload' ),
		'setup_steps'  => array(
			__( 'Go to the Google Cloud Console and create a project (or use an existing one).', 'loom-cloud-media-offload' ),
			__( 'Enable the "Google Drive API" for that project.', 'loom-cloud-media-offload' ),
			__( 'Configure the OAuth consent screen (External is fine) and add your Google account as a test user.', 'loom-cloud-media-offload' ),
			__( 'Create OAuth 2.0 credentials of type "Web application".', 'loom-cloud-media-offload' ),
			__( 'Add the redirect URI shown above to "Authorized redirect URIs".', 'loom-cloud-media-offload' ),
			__( 'Paste the Client ID and Client Secret above, save, then click Connect.', 'loom-cloud-media-offload' ),
		),
	),
	'dropbox'      => array(
		'label'        => CMO_Settings::label( 'dropbox' ),
		'id_field'     => 'app_key',
		'secret_field' => 'app_secret',
		'id_label'     => __( 'App Key', 'loom-cloud-media-offload' ),
		'secret_label' => __( 'App Secret', 'loom-cloud-media-offload' ),
		'intro'        => __( 'Files are uploaded to a folder in your Dropbox and shared with a direct link.', 'loom-cloud-media-offload' ),
		'setup_steps'  => array(
			__( 'Go to the Dropbox App Console and click "Create app".', 'loom-cloud-media-offload' ),
			__( 'Choose "Scoped access" and either "Full Dropbox" or "App folder" access.', 'loom-cloud-media-offload' ),
			__( 'On the Permissions tab, enable files.content.write, files.content.read, and sharing.write, then submit.', 'loom-cloud-media-offload' ),
			__( 'On the Settings tab, add the redirect URI shown above under "OAuth 2 > Redirect URIs".', 'loom-cloud-media-offload' ),
			__( 'Copy the App key and App secret from the Settings tab, paste them above, save, then click Connect.', 'loom-cloud-media-offload' ),
		),
	),
	'onedrive'     => array(
		'label'        => CMO_Settings::label( 'onedrive' ),
		'id_field'     => 'client_id',
		'secret_field' => 'client_secret',
		'id_label'     => __( 'Application (client) ID', 'loom-cloud-media-offload' ),
		'secret_label' => __( 'Client Secret', 'loom-cloud-media-offload' ),
		'intro'        => __( 'Files are uploaded to a folder in your OneDrive and shared with an anonymous link that serves the file itself. Each link is checked after upload; if your account type only offers preview pages, the file keeps being served from this server. Suits smaller sites and documents better than high-traffic image hosting.', 'loom-cloud-media-offload' ),
		'setup_steps'  => array(
			__( 'Go to the Azure Portal > App registrations and click "New registration".', 'loom-cloud-media-offload' ),
			__( 'Under "Redirect URI", choose "Web" and paste the redirect URI shown above.', 'loom-cloud-media-offload' ),
			__( 'After creating the app, go to "Certificates & secrets" and create a new client secret. Copy its value immediately - it is hidden afterwards.', 'loom-cloud-media-offload' ),
			__( 'Go to "API permissions" and add the Microsoft Graph delegated permissions Files.ReadWrite, User.Read and offline_access.', 'loom-cloud-media-offload' ),
			__( 'Copy the Application (client) ID from the app Overview page, paste it and the client secret above, save, then click Connect.', 'loom-cloud-media-offload' ),
		),
	),
);

if ( ! isset( $cmo_provider_config[ $cmo_provider ] ) ) {
	return;
}

$cmo_config    = $cmo_provider_config[ $cmo_provider ];
$cmo_settings  = $settings[ $cmo_provider ];
$cmo_connected = CMO_Settings::is_connected( $cmo_provider );
$cmo_has_secret = '' !== $cmo_settings[ $cmo_config['secret_field'] ];
$cmo_redirect_uri = CMO_OAuth_Handler::redirect_uri();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmo-track-changes>
	<?php wp_nonce_field( 'cmo_save_settings' ); ?>
	<input type="hidden" name="action" value="cmo_save_settings">
	<input type="hidden" name="cmo_active_tab" value="<?php echo esc_attr( $cmo_provider ); ?>">

	<h2 class="cmo-panel-title"><?php echo esc_html( $cmo_config['label'] ); ?></h2>
	<p class="cmo-panel-intro"><?php echo esc_html( $cmo_config['intro'] ); ?></p>

	<?php if ( ! is_ssl() ) : ?>
		<div class="cmo-status-banner is-warning">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<span class="cmo-status-text"><?php esc_html_e( 'This admin screen is not using HTTPS. The redirect URI below is HTTPS-only, so the connection will only complete once your site has a working SSL certificate.', 'loom-cloud-media-offload' ); ?></span>
		</div>
	<?php endif; ?>

	<div class="cmo-status-banner <?php echo esc_attr( $cmo_connected ? 'is-connected' : 'is-off' ); ?>">
		<?php if ( $cmo_connected ) : ?>
			<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<span class="cmo-status-text">
				<?php
				if ( ! empty( $cmo_settings['account_email'] ) ) {
					echo esc_html( sprintf(
						/* translators: %s: connected account email */
						__( 'Connected as %s', 'loom-cloud-media-offload' ),
						$cmo_settings['account_email']
					) );
				} else {
					esc_html_e( 'Connected', 'loom-cloud-media-offload' );
				}
				?>
			</span>
			<a class="button cmo-disconnect-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cmo_oauth_disconnect&provider=' . $cmo_provider ), 'cmo_oauth_disconnect_' . $cmo_provider ) ); ?>" data-cmo-confirm="<?php esc_attr_e( 'Disconnect this account? Files already uploaded keep their links, but new uploads stop going here and broken links can no longer be repaired until you reconnect.', 'loom-cloud-media-offload' ); ?>">
				<?php esc_html_e( 'Disconnect', 'loom-cloud-media-offload' ); ?>
			</a>
		<?php else : ?>
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<span class="cmo-status-text"><?php esc_html_e( 'Not connected', 'loom-cloud-media-offload' ); ?></span>
		<?php endif; ?>
	</div>

	<div class="cmo-field-row">
		<label for="cmo_<?php echo esc_attr( $cmo_provider ); ?>_id"><?php echo esc_html( $cmo_config['id_label'] ); ?></label>
		<input type="text" id="cmo_<?php echo esc_attr( $cmo_provider ); ?>_id" name="cmo[<?php echo esc_attr( $cmo_provider ); ?>][<?php echo esc_attr( $cmo_config['id_field'] ); ?>]" value="<?php echo esc_attr( $cmo_settings[ $cmo_config['id_field'] ] ); ?>" autocomplete="off" spellcheck="false" class="regular-text">
	</div>

	<div class="cmo-field-row">
		<label for="cmo_<?php echo esc_attr( $cmo_provider ); ?>_secret"><?php echo esc_html( $cmo_config['secret_label'] ); ?></label>
		<div class="cmo-secret-input">
			<input type="password" id="cmo_<?php echo esc_attr( $cmo_provider ); ?>_secret" name="cmo[<?php echo esc_attr( $cmo_provider ); ?>][<?php echo esc_attr( $cmo_config['secret_field'] ); ?>]" value="" autocomplete="new-password" spellcheck="false" class="regular-text" placeholder="<?php echo $cmo_has_secret ? esc_attr__( 'Saved - leave blank to keep it', 'loom-cloud-media-offload' ) : ''; ?>">
			<button type="button" class="button cmo-toggle-visibility" data-target="cmo_<?php echo esc_attr( $cmo_provider ); ?>_secret" aria-controls="cmo_<?php echo esc_attr( $cmo_provider ); ?>_secret" aria-pressed="false"><?php esc_html_e( 'Show', 'loom-cloud-media-offload' ); ?></button>
		</div>
	</div>

	<?php if ( 'google_drive' === $cmo_provider ) : ?>
		<div class="cmo-field-row">
			<label for="cmo_gdrive_folder"><?php esc_html_e( 'Destination folder ID (optional)', 'loom-cloud-media-offload' ); ?></label>
			<input type="text" id="cmo_gdrive_folder" name="cmo[google_drive][folder_id]" value="<?php echo esc_attr( $cmo_settings['folder_id'] ); ?>" class="regular-text" spellcheck="false" pattern="[A-Za-z0-9_\-]{5,}">
			<p class="cmo-field-help"><?php esc_html_e( 'The destination folder: the long ID from the folder\'s URL in Google Drive. Leave blank to upload to the root of My Drive. Changing it only affects files uploaded afterwards.', 'loom-cloud-media-offload' ); ?></p>
		</div>
	<?php elseif ( 'dropbox' === $cmo_provider ) : ?>
		<div class="cmo-field-row">
			<label for="cmo_dropbox_folder"><?php esc_html_e( 'Destination folder', 'loom-cloud-media-offload' ); ?></label>
			<input type="text" id="cmo_dropbox_folder" name="cmo[dropbox][folder_path]" value="<?php echo esc_attr( $cmo_settings['folder_path'] ); ?>" class="regular-text" placeholder="wp-media" spellcheck="false">
			<p class="cmo-field-help"><?php esc_html_e( 'Destination folder inside your Dropbox (or app folder). Changing it only affects files uploaded afterwards.', 'loom-cloud-media-offload' ); ?></p>
		</div>
	<?php elseif ( 'onedrive' === $cmo_provider ) : ?>
		<div class="cmo-field-row">
			<label for="cmo_onedrive_tenant"><?php esc_html_e( 'Tenant', 'loom-cloud-media-offload' ); ?></label>
			<input type="text" id="cmo_onedrive_tenant" name="cmo[onedrive][tenant]" value="<?php echo esc_attr( $cmo_settings['tenant'] ); ?>" class="regular-text" placeholder="common" spellcheck="false">
			<p class="cmo-field-help"><?php esc_html_e( '"common" works for personal Microsoft accounts and most work/school accounts. Use your specific tenant ID if your Azure app is restricted to a single organization.', 'loom-cloud-media-offload' ); ?></p>
		</div>
		<div class="cmo-field-row">
			<label for="cmo_onedrive_folder"><?php esc_html_e( 'Destination folder', 'loom-cloud-media-offload' ); ?></label>
			<input type="text" id="cmo_onedrive_folder" name="cmo[onedrive][folder_path]" value="<?php echo esc_attr( $cmo_settings['folder_path'] ); ?>" class="regular-text" placeholder="wp-media" spellcheck="false">
			<p class="cmo-field-help"><?php esc_html_e( 'Destination folder inside your OneDrive. Changing it only affects files uploaded afterwards.', 'loom-cloud-media-offload' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="cmo-field-row">
		<label for="cmo_<?php echo esc_attr( $cmo_provider ); ?>_redirect"><?php esc_html_e( 'Redirect URI', 'loom-cloud-media-offload' ); ?></label>
		<div class="cmo-copy-input">
			<input type="text" id="cmo_<?php echo esc_attr( $cmo_provider ); ?>_redirect" value="<?php echo esc_attr( $cmo_redirect_uri ); ?>" readonly class="regular-text cmo-select-on-focus">
			<button type="button" class="button cmo-copy-btn" data-copy-target="cmo_<?php echo esc_attr( $cmo_provider ); ?>_redirect"><?php esc_html_e( 'Copy', 'loom-cloud-media-offload' ); ?></button>
		</div>
		<p class="cmo-field-help"><?php esc_html_e( 'Paste this exact URL into the redirect/callback URI field of your app settings.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<p class="cmo-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'loom-cloud-media-offload' ); ?></button>
		<?php if ( '' !== $cmo_settings[ $cmo_config['id_field'] ] ) : ?>
			<a class="button cmo-connect-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cmo_oauth_connect&provider=' . $cmo_provider ), 'cmo_oauth_connect_' . $cmo_provider ) ); ?>">
				<?php echo $cmo_connected ? esc_html__( 'Reconnect', 'loom-cloud-media-offload' ) : esc_html__( 'Connect', 'loom-cloud-media-offload' ); ?>
			</a>
		<?php endif; ?>
		<?php if ( $cmo_connected ) : ?>
			<button type="button" class="button cmo-test-connection" data-provider="<?php echo esc_attr( $cmo_provider ); ?>"><?php esc_html_e( 'Test Connection', 'loom-cloud-media-offload' ); ?></button>
		<?php endif; ?>
		<span class="cmo-test-result" role="status" aria-live="polite"></span>
	</p>

	<div class="cmo-setup-help">
		<h3><?php esc_html_e( 'Setup steps', 'loom-cloud-media-offload' ); ?></h3>
		<ol>
			<?php foreach ( $cmo_config['setup_steps'] as $cmo_step ) : ?>
				<li><?php echo esc_html( $cmo_step ); ?></li>
			<?php endforeach; ?>
		</ol>
	</div>
</form>
