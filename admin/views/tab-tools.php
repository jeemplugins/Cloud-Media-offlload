<?php
/**
 * Health & Repair tab: library status, batch tasks (offload or move, verify
 * and repair, copy back), and the activity log.
 * Expects $settings (array) from the including template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cmo_stats      = CMO_Repair::instance()->stats();
$cmo_active     = $settings['active_provider'];
$cmo_can_upload = '' !== $cmo_active && CMO_Settings::is_connected( $cmo_active );
$cmo_log        = CMO_Logger::entries( 25 );

$cmo_stat_cards = array(
	array(
		'value' => $cmo_stats['total'],
		'label' => __( 'Media files', 'loom-cloud-media-offload' ),
		'class' => '',
		'key'   => 'total',
	),
	array(
		'value' => $cmo_stats['offloaded'],
		'label' => __( 'In cloud storage', 'loom-cloud-media-offload' ),
		'class' => 'is-good',
		'key'   => 'offloaded',
	),
	array(
		'value' => $cmo_stats['local'],
		'label' => __( 'Only on this server', 'loom-cloud-media-offload' ),
		'class' => '',
		'key'   => 'local',
	),
	array(
		'value' => $cmo_stats['broken'] + $cmo_stats['pending'] + $cmo_stats['tampered'],
		'label' => __( 'Need attention', 'loom-cloud-media-offload' ),
		'class' => ( $cmo_stats['broken'] + $cmo_stats['pending'] + $cmo_stats['tampered'] ) ? 'is-warning' : '',
		'key'   => 'attention',
	),
);

$cmo_tasks = array(
	'repair'  => array(
		'title'    => __( 'Check and repair cloud files', 'loom-cloud-media-offload' ),
		'text'     => __( 'Loads every cloud file from its public link over HTTPS. Broken links are re-shared, re-uploaded from this server, or copied back here so visitors never see a missing image.', 'loom-cloud-media-offload' ),
		'button'   => __( 'Check and repair now', 'loom-cloud-media-offload' ),
		'total'    => $cmo_stats['offloaded'],
		'primary'  => true,
		'disabled' => 0 === $cmo_stats['offloaded'],
	),
	'offload' => array(
		'title'    => __( 'Offload or move media', 'loom-cloud-media-offload' ),
		'text'     => $cmo_can_upload
			/* translators: %s: provider name */
			? sprintf( __( 'Sends every file that is not yet in %s there, including files stored with another provider. Each file is verified before the site switches to it, and the old copy is removed only afterwards.', 'loom-cloud-media-offload' ), CMO_Settings::label( $cmo_active ) )
			: __( 'Choose and connect a storage provider on the General tab to use this.', 'loom-cloud-media-offload' ),
		'button'   => __( 'Start offloading', 'loom-cloud-media-offload' ),
		'total'    => $cmo_stats['total'],
		'primary'  => false,
		'disabled' => ! $cmo_can_upload,
	),
	'restore' => array(
		'title'    => __( 'Copy files back to this server', 'loom-cloud-media-offload' ),
		'text'     => __( 'Downloads cloud files that are missing on this server. Do this before deactivating or deleting the plugin if local copies were removed, so your pages keep their media.', 'loom-cloud-media-offload' ),
		'button'   => __( 'Copy files back', 'loom-cloud-media-offload' ),
		'total'    => $cmo_stats['offloaded'],
		'primary'  => false,
		'disabled' => 0 === $cmo_stats['offloaded'],
	),
);
?>
<h2 class="cmo-panel-title"><?php esc_html_e( 'Health & Repair', 'loom-cloud-media-offload' ); ?></h2>
<p class="cmo-panel-intro"><?php esc_html_e( 'See where your media lives, fix broken cloud links, and move files between storage providers without breaking your pages.', 'loom-cloud-media-offload' ); ?></p>

<div class="cmo-stats">
	<?php foreach ( $cmo_stat_cards as $cmo_card ) : ?>
		<div class="<?php echo esc_attr( trim( 'cmo-stat ' . $cmo_card['class'] ) ); ?>">
			<span class="cmo-stat-value" data-cmo-stat="<?php echo esc_attr( $cmo_card['key'] ); ?>"><?php echo esc_html( number_format_i18n( $cmo_card['value'] ) ); ?></span>
			<span class="cmo-stat-label"><?php echo esc_html( $cmo_card['label'] ); ?></span>
		</div>
	<?php endforeach; ?>
</div>

<?php if ( empty( $settings['auto_repair'] ) ) : ?>
	<div class="cmo-status-banner is-warning">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<span class="cmo-status-text"><?php esc_html_e( 'Automatic checks are off. Turn them on on the General tab so broken links are found and fixed without you.', 'loom-cloud-media-offload' ); ?></span>
	</div>
<?php endif; ?>

<div class="cmo-tasks">
	<?php foreach ( $cmo_tasks as $cmo_task_key => $cmo_task ) : ?>
		<div class="cmo-task">
			<div class="cmo-task-text">
				<h3><?php echo esc_html( $cmo_task['title'] ); ?></h3>
				<p><?php echo esc_html( $cmo_task['text'] ); ?></p>
			</div>
			<button type="button"
				class="<?php echo esc_attr( $cmo_task['primary'] ? 'button button-primary cmo-run-task' : 'button cmo-run-task' ); ?>"
				data-cmo-task="<?php echo esc_attr( $cmo_task_key ); ?>"
				data-cmo-total="<?php echo esc_attr( (string) (int) $cmo_task['total'] ); ?>"
				<?php disabled( $cmo_task['disabled'] ); ?>>
				<?php echo esc_html( $cmo_task['button'] ); ?>
			</button>
		</div>
	<?php endforeach; ?>
</div>

<div class="cmo-progress" hidden>
	<div class="cmo-progress-head">
		<p class="cmo-progress-text" role="status" aria-live="polite"></p>
		<button type="button" class="button cmo-stop-task"><?php esc_html_e( 'Stop', 'loom-cloud-media-offload' ); ?></button>
	</div>
	<progress class="cmo-progress-bar" max="100" value="0"></progress>
	<ul class="cmo-progress-messages" role="log" aria-live="polite"></ul>
</div>

<?php
$cmo_integrity = get_option( CMO_Integrity::OPTION, array() );
$cmo_integrity = is_array( $cmo_integrity ) && ! empty( $cmo_integrity['status'] ) ? $cmo_integrity : array();
$cmo_file_state = $cmo_integrity ? $cmo_integrity['status'] : 'unchecked';
$cmo_file_badges = array(
	'ok'          => array( 'info', __( 'Unchanged', 'loom-cloud-media-offload' ) ),
	'tampered'    => array( 'error', __( 'Modified', 'loom-cloud-media-offload' ) ),
	'unavailable' => array( 'local', __( 'Not available', 'loom-cloud-media-offload' ) ),
	'unchecked'   => array( 'local', __( 'Not checked yet', 'loom-cloud-media-offload' ) ),
);
?>
<?php
$cmo_backup = CMO_Backup::get_job();
?>
<div class="cmo-security" id="cmo-backup">
	<h3><?php esc_html_e( 'Download a backup', 'loom-cloud-media-offload' ); ?></h3>
	<div class="cmo-tasks">
		<div class="cmo-task cmo-backup">
			<div class="cmo-task-text">
				<p><?php esc_html_e( 'Builds a zip file you can save to your computer. Files that are only in the cloud are fetched for it. Secret keys and sign-in tokens are never included. The zip is deleted automatically after 24 hours.', 'loom-cloud-media-offload' ); ?></p>
				<fieldset class="cmo-backup-parts">
					<legend class="screen-reader-text"><?php esc_html_e( 'What to include', 'loom-cloud-media-offload' ); ?></legend>
					<label><input type="checkbox" name="cmo_backup_media" value="1" checked> <?php esc_html_e( 'Media library (every file and image size)', 'loom-cloud-media-offload' ); ?></label>
					<label>
						<input type="checkbox" name="cmo_backup_theme" value="1">
						<?php
						$cmo_theme = wp_get_theme();
						if ( $cmo_theme->get_template() !== $cmo_theme->get_stylesheet() ) {
							/* translators: 1: active (child) theme name, 2: parent theme name */
							echo esc_html( sprintf( __( 'Active theme: %1$s (with its parent theme, %2$s)', 'loom-cloud-media-offload' ), $cmo_theme->get( 'Name' ), $cmo_theme->parent() ? $cmo_theme->parent()->get( 'Name' ) : $cmo_theme->get_template() ) );
						} else {
							/* translators: %s: theme name */
							echo esc_html( sprintf( __( 'Active theme: %s', 'loom-cloud-media-offload' ), $cmo_theme->get( 'Name' ) ) );
						}
						?>
					</label>
					<label><input type="checkbox" name="cmo_backup_settings" value="1"> <?php esc_html_e( 'Plugin settings (without secret keys)', 'loom-cloud-media-offload' ); ?></label>
				</fieldset>

				<?php if ( $cmo_backup && 'done' === $cmo_backup['status'] ) : ?>
					<div class="cmo-status-banner is-connected cmo-backup-ready">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<span class="cmo-status-text">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: file size, 2: number of files, 3: human time difference */
									__( 'Backup ready: %1$s, %2$d files, created %3$s ago.', 'loom-cloud-media-offload' ),
									size_format( isset( $cmo_backup['size'] ) ? (int) $cmo_backup['size'] : 0 ),
									(int) $cmo_backup['files'],
									human_time_diff( (int) $cmo_backup['finished'] )
								)
							);
							if ( $cmo_backup['missing_n'] ) {
								/* translators: %d: number of files */
								echo ' ' . esc_html( sprintf( _n( '%d media file could not be added; the reason is in backup-info.json.', '%d media files could not be added; the reasons are in backup-info.json.', (int) $cmo_backup['missing_n'], 'loom-cloud-media-offload' ), (int) $cmo_backup['missing_n'] ) );
							}
							?>
						</span>
					</div>
					<p class="cmo-actions">
						<?php
						$cmo_zip_count = count( $cmo_backup['zips'] );
						foreach ( array_keys( $cmo_backup['zips'] ) as $cmo_part ) :
							$cmo_label = 1 === $cmo_zip_count
								? __( 'Download backup', 'loom-cloud-media-offload' )
								/* translators: 1: part number, 2: number of parts */
								: sprintf( __( 'Download part %1$d of %2$d', 'loom-cloud-media-offload' ), $cmo_part + 1, $cmo_zip_count );
							?>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cmo_backup_download&part=' . $cmo_part ), 'cmo_backup_download' ) ); ?>"><?php echo esc_html( $cmo_label ); ?></a>
						<?php endforeach; ?>
						<a class="button-link cmo-backup-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cmo_backup_delete' ), 'cmo_backup_delete' ) ); ?>" data-cmo-confirm="<?php esc_attr_e( 'Delete this backup from the server?', 'loom-cloud-media-offload' ); ?>"><?php esc_html_e( 'Delete backup', 'loom-cloud-media-offload' ); ?></a>
					</p>
				<?php elseif ( $cmo_backup && 'running' === $cmo_backup['status'] ) : ?>
					<p class="cmo-field-help"><?php esc_html_e( 'A backup was started but not finished (the page was probably closed). Continue it, or create a new one.', 'loom-cloud-media-offload' ); ?></p>
				<?php elseif ( $cmo_backup && 'failed' === $cmo_backup['status'] ) : ?>
					<p class="cmo-test-result is-error"><?php echo esc_html( $cmo_backup['error'] ); ?></p>
				<?php endif; ?>

				<div class="cmo-backup-progress" hidden>
					<p class="cmo-progress-text" role="status" aria-live="polite"></p>
					<progress class="cmo-progress-bar" max="100" value="0"></progress>
				</div>
			</div>
			<div class="cmo-backup-buttons">
				<?php if ( $cmo_backup && 'running' === $cmo_backup['status'] ) : ?>
					<button type="button" class="button cmo-backup-continue"><?php esc_html_e( 'Continue backup', 'loom-cloud-media-offload' ); ?></button>
				<?php endif; ?>
				<button type="button" class="button cmo-backup-start"><?php esc_html_e( 'Create backup', 'loom-cloud-media-offload' ); ?></button>
			</div>
		</div>
	</div>
</div>

<div class="cmo-security" id="cmo-security">
	<h3><?php esc_html_e( 'Security', 'loom-cloud-media-offload' ); ?></h3>
	<div class="cmo-tasks">
		<div class="cmo-task">
			<div class="cmo-task-text">
				<h3>
					<?php esc_html_e( 'Plugin files', 'loom-cloud-media-offload' ); ?>
					<span class="cmo-badge cmo-badge-<?php echo esc_attr( $cmo_file_badges[ $cmo_file_state ][0] ); ?>"><?php echo esc_html( $cmo_file_badges[ $cmo_file_state ][1] ); ?></span>
				</h3>
				<p>
					<?php
					if ( $cmo_integrity ) {
						echo esc_html( CMO_Integrity::summary( $cmo_integrity ) . ' ' );
						/* translators: %s: human time difference */
						echo esc_html( sprintf( __( 'Last checked %s ago.', 'loom-cloud-media-offload' ), human_time_diff( (int) $cmo_integrity['checked'] ) ) );
						if ( '' !== $cmo_integrity['remote_error'] ) {
							/* translators: %s: error message */
							echo ' ' . esc_html( sprintf( __( 'The GitHub comparison could not run: %s', 'loom-cloud-media-offload' ), $cmo_integrity['remote_error'] ) );
						}
					} else {
						esc_html_e( 'Every plugin file is compared with the checksum list from its release, once a day, to detect injected or altered code.', 'loom-cloud-media-offload' );
					}
					?>
				</p>
				<?php if ( 'tampered' === $cmo_file_state && ( $cmo_integrity['changed'] || $cmo_integrity['extra'] || $cmo_integrity['missing'] ) ) : ?>
					<details class="cmo-file-list">
						<summary><?php esc_html_e( 'Show affected files', 'loom-cloud-media-offload' ); ?></summary>
						<?php
						$cmo_groups = array(
							'extra'   => __( 'Unexpected files (not part of the release)', 'loom-cloud-media-offload' ),
							'changed' => __( 'Changed files', 'loom-cloud-media-offload' ),
							'missing' => __( 'Missing files', 'loom-cloud-media-offload' ),
						);
						foreach ( $cmo_groups as $cmo_key => $cmo_label ) :
							if ( empty( $cmo_integrity[ $cmo_key ] ) ) {
								continue;
							}
							?>
							<p><strong><?php echo esc_html( $cmo_label ); ?></strong></p>
							<ul>
								<?php foreach ( $cmo_integrity[ $cmo_key ] as $cmo_file ) : ?>
									<li><code><?php echo esc_html( $cmo_file ); ?></code></li>
								<?php endforeach; ?>
							</ul>
						<?php endforeach; ?>
					</details>
				<?php endif; ?>
				<p class="cmo-test-result" role="status" aria-live="polite"></p>
			</div>
			<button type="button" class="button cmo-run-integrity" data-cmo-status="<?php echo esc_attr( $cmo_file_state ); ?>"><?php esc_html_e( 'Check plugin files now', 'loom-cloud-media-offload' ); ?></button>
		</div>

		<div class="cmo-task">
			<div class="cmo-task-text">
				<h3>
					<?php esc_html_e( 'Media records', 'loom-cloud-media-offload' ); ?>
					<?php if ( $cmo_stats['tampered'] ) : ?>
						<span class="cmo-badge cmo-badge-error"><?php esc_html_e( 'Modified', 'loom-cloud-media-offload' ); ?></span>
					<?php else : ?>
						<span class="cmo-badge cmo-badge-info"><?php esc_html_e( 'Signed', 'loom-cloud-media-offload' ); ?></span>
					<?php endif; ?>
				</h3>
				<p>
					<?php
					if ( $cmo_stats['tampered'] ) {
						echo esc_html(
							sprintf(
								/* translators: %d: number of media files */
								_n(
									'%d media file has a storage record that was changed outside the plugin. It is served from this server and will not be deleted from the cloud. If you changed wp-config.php salts or edited records on purpose, check them and then trust the current records.',
									'%d media files have storage records that were changed outside the plugin. They are served from this server and will not be deleted from the cloud. If you changed wp-config.php salts or edited records on purpose, check them and then trust the current records.',
									$cmo_stats['tampered'],
									'loom-cloud-media-offload'
								),
								$cmo_stats['tampered']
							)
						);
					} else {
						esc_html_e( 'Every stored cloud address is signed with a key from wp-config.php. If someone edits a record in the database, the plugin ignores it and serves the local copy.', 'loom-cloud-media-offload' );
					}
					?>
				</p>
			</div>
			<?php if ( $cmo_stats['tampered'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'cmo_trust_records' ); ?>
					<input type="hidden" name="action" value="cmo_trust_records">
					<button type="submit" class="button" data-cmo-confirm="<?php esc_attr_e( 'Trust and re-sign every media record exactly as it is stored now? Only do this after checking that the addresses are correct, for example after you changed the wp-config.php salts.', 'loom-cloud-media-offload' ); ?>"><?php esc_html_e( 'Trust current records', 'loom-cloud-media-offload' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>

<div class="cmo-setup-help cmo-log">
	<div class="cmo-log-head">
		<h3><?php esc_html_e( 'Activity log', 'loom-cloud-media-offload' ); ?></h3>
		<?php if ( $cmo_log ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'cmo_clear_log' ); ?>
				<input type="hidden" name="action" value="cmo_clear_log">
				<button type="submit" class="button-link" data-cmo-confirm="<?php esc_attr_e( 'Clear the activity log? This cannot be undone.', 'loom-cloud-media-offload' ); ?>"><?php esc_html_e( 'Clear log', 'loom-cloud-media-offload' ); ?></button>
			</form>
		<?php endif; ?>
	</div>

	<?php if ( ! $cmo_log ) : ?>
		<p class="cmo-field-help"><?php esc_html_e( 'Nothing has happened yet. Uploads, repairs and errors will be listed here.', 'loom-cloud-media-offload' ); ?></p>
	<?php else : ?>
		<table class="widefat striped cmo-log-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'loom-cloud-media-offload' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'loom-cloud-media-offload' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Media', 'loom-cloud-media-offload' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'loom-cloud-media-offload' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$cmo_level_labels = array(
					'info'    => __( 'Done', 'loom-cloud-media-offload' ),
					'warning' => __( 'Warning', 'loom-cloud-media-offload' ),
					'error'   => __( 'Error', 'loom-cloud-media-offload' ),
				);
				foreach ( $cmo_log as $cmo_entry ) :
					$cmo_level = isset( $cmo_level_labels[ $cmo_entry['level'] ] ) ? $cmo_entry['level'] : 'info';
					?>
					<tr>
						<td><?php echo esc_html( sprintf( /* translators: %s: human time difference */ __( '%s ago', 'loom-cloud-media-offload' ), human_time_diff( (int) $cmo_entry['time'] ) ) ); ?></td>
						<td><span class="cmo-badge cmo-badge-<?php echo esc_attr( $cmo_level ); ?>"><?php echo esc_html( $cmo_level_labels[ $cmo_level ] ); ?></span></td>
						<td>
							<?php
							if ( $cmo_entry['attachment_id'] && get_post( $cmo_entry['attachment_id'] ) ) {
								printf( '<a href="%1$s">%2$s</a>', esc_url( get_edit_post_link( $cmo_entry['attachment_id'] ) ), esc_html( get_the_title( $cmo_entry['attachment_id'] ) ) );
							} elseif ( $cmo_entry['attachment_id'] ) {
								echo esc_html( '#' . (int) $cmo_entry['attachment_id'] );
							} else {
								echo '&mdash;';
							}
							?>
						</td>
						<td><?php echo esc_html( $cmo_entry['message'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
