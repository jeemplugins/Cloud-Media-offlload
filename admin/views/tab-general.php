<?php
/**
 * General tab: pick the active provider, local-copy and auto-repair options.
 * Expects $settings (array) from the including template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmo-track-changes>
	<?php wp_nonce_field( 'cmo_save_settings' ); ?>
	<input type="hidden" name="action" value="cmo_save_settings">
	<input type="hidden" name="cmo_active_tab" value="general">
	<input type="hidden" name="cmo[general_form]" value="1">

	<h2 class="cmo-panel-title"><?php esc_html_e( 'General settings', 'loom-cloud-media-offload' ); ?></h2>
	<p class="cmo-panel-intro"><?php esc_html_e( 'Choose which connected storage account new uploads go to.', 'loom-cloud-media-offload' ); ?></p>

	<div class="cmo-field-row">
	<fieldset class="cmo-provider-picker">
		<legend class="screen-reader-text"><?php esc_html_e( 'Active storage provider', 'loom-cloud-media-offload' ); ?></legend>
		<?php
		$cmo_options = array( '' => __( 'None (keep uploads on this server)', 'loom-cloud-media-offload' ) );
		foreach ( CMO_Settings::PROVIDERS as $cmo_provider_key ) {
			$cmo_options[ $cmo_provider_key ] = CMO_Settings::label( $cmo_provider_key );
		}
		foreach ( $cmo_options as $cmo_value => $cmo_label ) {
			$cmo_connected = ( '' !== $cmo_value ) && CMO_Settings::is_connected( $cmo_value );
			?>
			<label class="cmo-radio-card">
				<input type="radio" name="cmo[active_provider]" value="<?php echo esc_attr( $cmo_value ); ?>" <?php checked( $settings['active_provider'], $cmo_value ); ?>>
				<span class="cmo-radio-card-label"><?php echo esc_html( $cmo_label ); ?></span>
				<?php if ( '' !== $cmo_value ) : ?>
					<span class="cmo-radio-card-status <?php echo esc_attr( $cmo_connected ? 'is-connected' : 'is-off' ); ?>">
						<?php echo $cmo_connected ? esc_html__( 'Connected', 'loom-cloud-media-offload' ) : esc_html__( 'Not connected', 'loom-cloud-media-offload' ); ?>
					</span>
				<?php endif; ?>
			</label>
			<?php
		}
		?>
	</fieldset>
	<p class="cmo-field-help">
		<?php esc_html_e( 'Connect a provider on its own tab first, then select it here. Existing media is not moved automatically: use "Offload or move media" on the Health & Repair tab. Switching provider later moves files safely: each file is copied and verified before its old copy is removed.', 'loom-cloud-media-offload' ); ?>
	</p>
	</div>

	<div class="cmo-field-row cmo-field-row-checkbox">
		<label>
			<input type="checkbox" name="cmo[delete_local]" value="1" <?php checked( ! empty( $settings['delete_local'] ) ); ?>>
			<?php esc_html_e( 'Delete the local copy after a verified upload', 'loom-cloud-media-offload' ); ?>
		</label>
		<p class="cmo-field-help"><?php esc_html_e( 'Local files are only removed once every size of the image has loaded from its cloud link over HTTPS. Leave this off at first and turn it on once pages look right.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<div class="cmo-field-row cmo-field-row-checkbox">
		<label>
			<input type="checkbox" name="cmo[auto_repair]" value="1" <?php checked( ! empty( $settings['auto_repair'] ) ); ?>>
			<?php esc_html_e( 'Check and repair cloud files automatically', 'loom-cloud-media-offload' ); ?>
		</label>
		<p class="cmo-field-help"><?php esc_html_e( 'Every hour, a few files are checked. Broken links are re-shared or re-uploaded, failed uploads are retried, and until a file is fixed visitors get the copy on this server.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<div class="cmo-field-row cmo-field-row-checkbox">
		<label>
			<input type="checkbox" name="cmo[remote_integrity]" value="1" <?php checked( ! empty( $settings['remote_integrity'] ) ); ?>>
			<?php esc_html_e( 'Compare plugin files with the checksums published on GitHub', 'loom-cloud-media-offload' ); ?>
		</label>
		<p class="cmo-field-help"><?php esc_html_e( 'The daily file check always uses the checksum list shipped with the plugin. Turn this on to also download the list attached to the official GitHub release, which someone who altered files on this server cannot change. This contacts github.com once a day; no site data is sent.', 'loom-cloud-media-offload' ); ?></p>
	</div>

	<p class="cmo-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'loom-cloud-media-offload' ); ?></button>
	</p>
</form>
