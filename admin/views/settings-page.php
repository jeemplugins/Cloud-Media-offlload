<?php
/**
 * Settings screen shell: header, notices, provider overview strip, tab nav.
 * Expects $active_tab (string) and $settings (array) from CMO_Admin_Page::render().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cmo-wrap">

	<div class="cmo-header">
		<span class="cmo-header-icon dashicons dashicons-cloud"></span>
		<div>
			<h1><?php esc_html_e( 'Cloud Media Offload', 'cloud-media-offload' ); ?></h1>
			<p class="cmo-tagline"><?php esc_html_e( 'Store new media library uploads in Amazon S3, Google Drive, Dropbox, or OneDrive instead of on this server.', 'cloud-media-offload' ); ?></p>
		</div>
	</div>

	<?php
	if ( isset( $_GET['cmo_saved'] ) ) {
		echo '<div class="notice notice-success is-dismissible cmo-notice"><p>' . esc_html__( 'Settings saved.', 'cloud-media-offload' ) . '</p></div>';
	}
	if ( isset( $_GET['cmo_status'] ) ) {
		$cmo_status  = sanitize_key( wp_unslash( $_GET['cmo_status'] ) );
		$cmo_message = isset( $_GET['cmo_message'] ) ? sanitize_text_field( wp_unslash( $_GET['cmo_message'] ) ) : '';
		if ( 'connected' === $cmo_status ) {
			echo '<div class="notice notice-success is-dismissible cmo-notice"><p>' . esc_html__( 'Connected successfully.', 'cloud-media-offload' ) . '</p></div>';
		} elseif ( 'disconnected' === $cmo_status ) {
			echo '<div class="notice notice-info is-dismissible cmo-notice"><p>' . esc_html__( 'Disconnected.', 'cloud-media-offload' ) . '</p></div>';
		} elseif ( 'error' === $cmo_status ) {
			echo '<div class="notice notice-error is-dismissible cmo-notice"><p>' . esc_html( sprintf(
				/* translators: %s: error message from the storage provider */
				__( 'Connection failed: %s', 'cloud-media-offload' ),
				$cmo_message
			) ) . '</p></div>';
		}
	}
	?>

	<div class="cmo-overview">
		<?php
		$cmo_overview = array(
			's3'           => array( 'label' => __( 'Amazon S3', 'cloud-media-offload' ), 'icon' => 'dashicons-cloud-upload' ),
			'google_drive' => array( 'label' => __( 'Google Drive', 'cloud-media-offload' ), 'icon' => 'dashicons-google' ),
			'dropbox'      => array( 'label' => __( 'Dropbox', 'cloud-media-offload' ), 'icon' => 'dashicons-cloud-saved' ),
			'onedrive'     => array( 'label' => __( 'OneDrive', 'cloud-media-offload' ), 'icon' => 'dashicons-cloud' ),
		);
		foreach ( $cmo_overview as $cmo_key => $cmo_info ) {
			$cmo_connected  = CMO_Settings::is_connected( $cmo_key );
			$cmo_is_active  = ( $settings['active_provider'] === $cmo_key );
			$cmo_card_url   = add_query_arg( array( 'page' => 'cloud-media-offload', 'tab' => $cmo_key ), admin_url( 'admin.php' ) );
			$cmo_card_class = 'cmo-overview-card';
			if ( $cmo_connected ) {
				$cmo_card_class .= ' is-connected';
			}
			if ( $cmo_is_active ) {
				$cmo_card_class .= ' is-active';
			}
			?>
			<a class="<?php echo esc_attr( $cmo_card_class ); ?>" href="<?php echo esc_url( $cmo_card_url ); ?>">
				<span class="dashicons <?php echo esc_attr( $cmo_info['icon'] ); ?>"></span>
				<span class="cmo-overview-name"><?php echo esc_html( $cmo_info['label'] ); ?></span>
				<span class="cmo-overview-status">
					<?php if ( $cmo_is_active ) : ?>
						<span class="cmo-dot cmo-dot-active"></span><?php esc_html_e( 'Active', 'cloud-media-offload' ); ?>
					<?php elseif ( $cmo_connected ) : ?>
						<span class="cmo-dot cmo-dot-connected"></span><?php esc_html_e( 'Connected', 'cloud-media-offload' ); ?>
					<?php else : ?>
						<span class="cmo-dot cmo-dot-off"></span><?php esc_html_e( 'Not connected', 'cloud-media-offload' ); ?>
					<?php endif; ?>
				</span>
			</a>
			<?php
		}
		?>
	</div>

	<nav class="cmo-tabs" aria-label="<?php esc_attr_e( 'Storage provider tabs', 'cloud-media-offload' ); ?>">
		<?php
		$cmo_tab_labels = array(
			'general'      => __( 'General', 'cloud-media-offload' ),
			's3'           => __( 'Amazon S3', 'cloud-media-offload' ),
			'google_drive' => __( 'Google Drive', 'cloud-media-offload' ),
			'dropbox'      => __( 'Dropbox', 'cloud-media-offload' ),
			'onedrive'     => __( 'OneDrive', 'cloud-media-offload' ),
		);
		foreach ( $cmo_tab_labels as $cmo_key => $cmo_label ) {
			$cmo_tab_url = add_query_arg( array( 'page' => 'cloud-media-offload', 'tab' => $cmo_key ), admin_url( 'admin.php' ) );
			$cmo_class   = 'cmo-tab' . ( $active_tab === $cmo_key ? ' is-active' : '' );
			echo '<a class="' . esc_attr( $cmo_class ) . '" href="' . esc_url( $cmo_tab_url ) . '">' . esc_html( $cmo_label ) . '</a>';
		}
		?>
	</nav>

	<div class="cmo-panel">
		<?php
		if ( 'general' === $active_tab ) {
			include CMO_PLUGIN_DIR . 'admin/views/tab-general.php';
		} elseif ( 's3' === $active_tab ) {
			include CMO_PLUGIN_DIR . 'admin/views/tab-s3.php';
		} else {
			include CMO_PLUGIN_DIR . 'admin/views/tab-oauth.php';
		}
		?>
	</div>

</div>
