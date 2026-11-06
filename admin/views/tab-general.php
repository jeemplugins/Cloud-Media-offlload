<?php
/**
 * General tab: pick the active provider, and the delete-local-copy option.
 * Expects $settings (array) from the including template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'cmo_save_settings' ); ?>
	<input type="hidden" name="action" value="cmo_save_settings">
	<input type="hidden" name="cmo_active_tab" value="general">

	<h2 class="cmo-panel-title"><?php esc_html_e( 'General settings', 'cloud-media-offload' ); ?></h2>
	<p class="cmo-panel-intro"><?php esc_html_e( 'Choose which connected storage account new uploads go to.', 'cloud-media-offload' ); ?></p>

	<fieldset class="cmo-provider-picker">
		<legend class="screen-reader-text"><?php esc_html_e( 'Active storage provider', 'cloud-media-offload' ); ?></legend>
		<?php
		$cmo_options = array(
			''             => __( 'None (keep uploads on this server)', 'cloud-media-offload' ),
			's3'           => __( 'Amazon S3', 'cloud-media-offload' ),
			'google_drive' => __( 'Google Drive', 'cloud-media-offload' ),
			'dropbox'      => __( 'Dropbox', 'cloud-media-offload' ),
			'onedrive'     => __( 'OneDrive', 'cloud-media-offload' ),
		);
		foreach ( $cmo_options as $cmo_value => $cmo_label ) {
			$cmo_connected = ( '' !== $cmo_value ) && CMO_Settings::is_connected( $cmo_value );
			?>
			<label class="cmo-radio-card">
				<input type="radio" name="cmo[active_provider]" value="<?php echo esc_attr( $cmo_value ); ?>" <?php checked( $settings['active_provider'], $cmo_value ); ?>>
				<span class="cmo-radio-card-label"><?php echo esc_html( $cmo_label ); ?></span>
				<?php if ( '' !== $cmo_value ) : ?>
					<span class="cmo-radio-card-status <?php echo $cmo_connected ? 'is-connected' : 'is-off'; ?>">
						<?php echo $cmo_connected ? esc_html__( 'Connected', 'cloud-media-offload' ) : esc_html__( 'Not connected yet', 'cloud-media-offload' ); ?>
					</span>
				<?php endif; ?>
			</label>
			<?php
		}
		?>
	</fieldset>
	<p class="cmo-field-help"><?php esc_html_e( 'Connect a provider on its own tab first, then select it here. Media already in the library is not moved automatically - use the "Offload to cloud storage" bulk action on the Media Library screen to migrate it.', 'cloud-media-offload' ); ?></p>

	<div class="cmo-field-row cmo-field-row-checkbox">
		<label>
			<input type="checkbox" name="cmo[delete_local]" value="1" <?php checked( ! empty( $settings['delete_local'] ) ); ?>>
			<?php esc_html_e( 'Delete the local copy after a successful upload', 'cloud-media-offload' ); ?>
		</label>
		<p class="cmo-field-help"><?php esc_html_e( 'Leave this off at first. Local files are your safety net; turn this on once you have confirmed uploads and page rendering both work correctly.', 'cloud-media-offload' ); ?></p>
	</div>

	<p class="cmo-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'cloud-media-offload' ); ?></button>
	</p>
</form>
