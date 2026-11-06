<?php
/**
 * Settings screen shell: header, notices, provider overview strip, tab nav.
 * Expects $active_tab (string), $settings (array) and $notices (array) from
 * CMO_Admin_Page::render().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cmo_page_url = admin_url( 'admin.php' );
?>
<div class="wrap cmo-wrap">

	<div class="cmo-header">
		<span class="cmo-header-icon dashicons dashicons-cloud" aria-hidden="true"></span>
		<div class="cmo-header-text">
			<h1><?php esc_html_e( 'Loom Cloud Media Offload', 'loom-cloud-media-offload' ); ?></h1>
			<p class="cmo-tagline"><?php esc_html_e( 'Store media library files in Amazon S3, Google Drive, Dropbox, or OneDrive instead of on this server.', 'loom-cloud-media-offload' ); ?></p>
		</div>
		<span class="cmo-pill cmo-pill-secure">
			<span class="dashicons dashicons-lock" aria-hidden="true"></span>
			<?php esc_html_e( 'HTTPS-only connections', 'loom-cloud-media-offload' ); ?>
		</span>
	</div>

	<?php
	// WordPress moves notices to just below the first heading; the class keeps them styled consistently.
	foreach ( $notices as $cmo_notice ) {
		printf(
			'<div class="notice notice-%1$s is-dismissible cmo-notice"><p>%2$s</p></div>',
			esc_attr( $cmo_notice['type'] ),
			esc_html( $cmo_notice['message'] )
		);
	}
	?>

	<div class="cmo-overview">
		<?php
		$cmo_overview = array(
			's3'           => 'dashicons-cloud-upload',
			'google_drive' => 'dashicons-google',
			'dropbox'      => 'dashicons-cloud-saved',
			'onedrive'     => 'dashicons-cloud',
		);
		foreach ( $cmo_overview as $cmo_key => $cmo_icon ) {
			$cmo_connected  = CMO_Settings::is_connected( $cmo_key );
			$cmo_is_active  = ( $settings['active_provider'] === $cmo_key );
			$cmo_card_class = 'cmo-overview-card' . ( $cmo_connected ? ' is-connected' : '' ) . ( $cmo_is_active ? ' is-active' : '' );
			$cmo_card_url   = add_query_arg(
				array(
					'page' => CMO_Admin_Page::PAGE_SLUG,
					'tab'  => $cmo_key,
				),
				$cmo_page_url
			);
			?>
			<a class="<?php echo esc_attr( $cmo_card_class ); ?>" href="<?php echo esc_url( $cmo_card_url ); ?>">
				<span class="dashicons <?php echo esc_attr( $cmo_icon ); ?>" aria-hidden="true"></span>
				<span class="cmo-overview-name"><?php echo esc_html( CMO_Settings::label( $cmo_key ) ); ?></span>
				<span class="cmo-overview-status">
					<?php if ( $cmo_is_active && $cmo_connected ) : ?>
						<span class="cmo-dot cmo-dot-active" aria-hidden="true"></span><?php esc_html_e( 'Active', 'loom-cloud-media-offload' ); ?>
					<?php elseif ( $cmo_is_active ) : ?>
						<span class="cmo-dot cmo-dot-warning" aria-hidden="true"></span><?php esc_html_e( 'Selected, not connected', 'loom-cloud-media-offload' ); ?>
					<?php elseif ( $cmo_connected ) : ?>
						<span class="cmo-dot cmo-dot-connected" aria-hidden="true"></span><?php esc_html_e( 'Connected', 'loom-cloud-media-offload' ); ?>
					<?php else : ?>
						<span class="cmo-dot cmo-dot-off" aria-hidden="true"></span><?php esc_html_e( 'Not connected', 'loom-cloud-media-offload' ); ?>
					<?php endif; ?>
				</span>
			</a>
			<?php
		}
		?>
	</div>

	<nav class="cmo-tabs" aria-label="<?php esc_attr_e( 'Loom Cloud Media Offload sections', 'loom-cloud-media-offload' ); ?>">
		<?php
		$cmo_tab_labels = array(
			'general'      => __( 'General', 'loom-cloud-media-offload' ),
			's3'           => CMO_Settings::label( 's3' ),
			'google_drive' => CMO_Settings::label( 'google_drive' ),
			'dropbox'      => CMO_Settings::label( 'dropbox' ),
			'onedrive'     => CMO_Settings::label( 'onedrive' ),
			'tools'        => __( 'Health & Repair', 'loom-cloud-media-offload' ),
		);
		foreach ( $cmo_tab_labels as $cmo_key => $cmo_label ) {
			$cmo_tab_url = add_query_arg(
				array(
					'page' => CMO_Admin_Page::PAGE_SLUG,
					'tab'  => $cmo_key,
				),
				$cmo_page_url
			);
			printf(
				'<a class="%1$s" href="%2$s"%3$s>%4$s</a>',
				esc_attr( 'cmo-tab' . ( $active_tab === $cmo_key ? ' is-active' : '' ) ),
				esc_url( $cmo_tab_url ),
				$active_tab === $cmo_key ? ' aria-current="page"' : '',
				esc_html( $cmo_label )
			);
		}
		?>
	</nav>

	<div class="cmo-panel">
		<?php
		if ( 'general' === $active_tab ) {
			include CMO_PLUGIN_DIR . 'admin/views/tab-general.php';
		} elseif ( 's3' === $active_tab ) {
			include CMO_PLUGIN_DIR . 'admin/views/tab-s3.php';
		} elseif ( 'tools' === $active_tab ) {
			include CMO_PLUGIN_DIR . 'admin/views/tab-tools.php';
		} else {
			include CMO_PLUGIN_DIR . 'admin/views/tab-oauth.php';
		}
		?>
	</div>

</div>
