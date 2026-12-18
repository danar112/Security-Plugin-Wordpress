<?php
/**
 * Activity log panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $data Paginated rows and filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_search   = isset( $data['args']['search'] ) ? $data['args']['search'] : '';
$als_severity = isset( $data['args']['severity'] ) ? $data['args']['severity'] : '';

$als_levels = array(
	''         => 'Semua',
	'info'     => 'Info',
	'warning'  => 'Peringatan',
	'critical' => 'Kritis',
);
?>
<div class="als-panel-head">
	<div>
		<h2>Log Aktivitas</h2>
		<p class="als-panel-sub"><?php echo esc_html( number_format_i18n( (int) $data['total'] ) ); ?> kejadian tercatat. Log lama dibersihkan otomatis sesuai retensi.</p>
	</div>
	<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Hapus seluruh log aktivitas? Tindakan ini tidak bisa dibatalkan.">
		<?php ALS_Admin::form_fields( 'logs_clear', 'logs' ); ?>
		<button type="submit" class="als-btn als-btn--danger-ghost">
			<span class="dashicons dashicons-trash" aria-hidden="true"></span> Bersihkan log
		</button>
	</form>
</div>

<div class="als-toolbar">
	<div class="als-segmented" role="group" aria-label="Filter tingkat log">
		<?php foreach ( $als_levels as $als_key => $als_label ) : ?>
			<a
				class="als-segmented__item<?php echo $als_severity === $als_key ? ' is-active' : ''; ?>"
				href="<?php echo esc_url( ALS_Admin::panel_url( 'logs', array( 'severity' => $als_key, 'search' => $als_search ) ) ); ?>"
				data-als-filter="logs"
				data-severity="<?php echo esc_attr( $als_key ); ?>"
			><?php echo esc_html( $als_label ); ?></a>
		<?php endforeach; ?>
	</div>

	<form class="als-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-als-search="logs">
		<input type="hidden" name="page" value="<?php echo esc_attr( ALS_Admin::SLUG ); ?>">
		<input type="hidden" name="als_tab" value="logs">
		<input type="hidden" name="f_sev" value="<?php echo esc_attr( $als_severity ); ?>">
		<label class="screen-reader-text" for="als-log-search">Cari log</label>
		<input id="als-log-search" type="search" name="q" value="<?php echo esc_attr( $als_search ); ?>" placeholder="Cari IP, pengguna, keterangan...">
		<button type="submit" class="als-btn als-btn--icon" aria-label="Cari">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
		</button>
	</form>
</div>

<!-- Export Logs Button -->
<form method="post" action="" class="als-export-form" data-als-form style="margin-top: 10px;">
	<?php ALS_Admin::form_fields( 'export_logs', 'logs' ); ?>
	<input type="hidden" name="export_format" value="csv">
	<button type="submit" class="als-btn als-btn--export">
		<span class="dashicons dashicons-download" aria-hidden="true"></span> Ekspor Log
	</button>
</form>
<?php if ( empty( $data['rows'] ) ) : ?>
	<div class="als-empty-state">
		<span class="dashicons dashicons-list-view" aria-hidden="true"></span>
		<h3>Belum ada log</h3>
		<p>Kejadian keamanan akan muncul di sini secara otomatis.</p>
	</div>
<?php else : ?>
	<div class="als-table-wrap">
		<table class="als-table als-table--logs">
			<thead>
				<tr>
					<th>Kejadian</th>
					<th>IP</th>
					<th>Pengguna</th>
					<th>Keterangan</th>
					<th>Waktu</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['rows'] as $als_row ) : ?>
					<tr>
						<td>
							<span class="als-badge als-badge--<?php echo esc_attr( $als_row->severity ); ?>">
								<?php echo esc_html( ALS_Admin::event_label( $als_row->event ) ); ?>
							</span>
						</td>
						<td>
							<?php if ( '' !== $als_row->ip_address ) : ?>
								<code class="als-code"><?php echo esc_html( $als_row->ip_address ); ?></code>
							<?php else : ?>
								<span class="als-muted">—</span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( '' !== $als_row->username ? $als_row->username : '—' ); ?></td>
						<td class="als-table__message"><?php echo esc_html( '' !== $als_row->message ? $als_row->message : '—' ); ?></td>
						<td class="als-nowrap"><?php echo esc_html( ALS_Admin::dt( $als_row->created_at ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php ALS_Admin::pager( 'logs', $data, array( 'severity' => $als_severity, 'search' => $als_search ) ); ?>
<?php endif; ?>
