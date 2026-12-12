<?php
/**
 * Active and expired blocks panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $data Paginated rows and filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_status = isset( $data['args']['status'] ) ? $data['args']['status'] : 'active';
$als_search = isset( $data['args']['search'] ) ? $data['args']['search'] : '';

$als_views = array(
	'active'  => 'Aktif',
	'expired' => 'Kedaluwarsa',
	'all'     => 'Semua',
);
?>
<div class="als-panel-head">
	<div>
		<h2>IP Diblokir</h2>
		<p class="als-panel-sub"><?php echo esc_html( number_format_i18n( (int) $data['total'] ) ); ?> entri ditemukan. Blokir otomatis dibuat saat batas percobaan tercapai.</p>
	</div>
	<div class="als-actions">
		<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Hapus semua blokir dan riwayat percobaan yang sudah kedaluwarsa?">
			<?php ALS_Admin::form_fields( 'purge_expired', 'blocks' ); ?>
			<button type="submit" class="als-btn als-btn--subtle">
				<span class="dashicons dashicons-trash" aria-hidden="true"></span> Bersihkan kedaluwarsa
			</button>
		</form>
	</div>
</div>

<div class="als-toolbar">
	<div class="als-segmented" role="group" aria-label="Filter status blokir">
		<?php foreach ( $als_views as $als_key => $als_label ) : ?>
			<a
				class="als-segmented__item<?php echo $als_status === $als_key ? ' is-active' : ''; ?>"
				href="<?php echo esc_url( ALS_Admin::panel_url( 'blocks', array( 'status' => $als_key, 'search' => $als_search ) ) ); ?>"
				data-als-filter="blocks"
				data-status="<?php echo esc_attr( $als_key ); ?>"
			><?php echo esc_html( $als_label ); ?></a>
		<?php endforeach; ?>
	</div>

	<form class="als-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-als-search="blocks">
		<input type="hidden" name="page" value="<?php echo esc_attr( ALS_Admin::SLUG ); ?>">
		<input type="hidden" name="als_tab" value="blocks">
		<input type="hidden" name="f_status" value="<?php echo esc_attr( $als_status ); ?>">
		<label class="screen-reader-text" for="als-block-search">Cari IP atau username</label>
		<input id="als-block-search" type="search" name="q" value="<?php echo esc_attr( $als_search ); ?>" placeholder="Cari IP atau username...">
		<button type="submit" class="als-btn als-btn--icon" aria-label="Cari">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
		</button>
	</form>
</div>

<?php if ( empty( $data['rows'] ) ) : ?>
	<div class="als-empty-state">
		<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
		<h3>Tidak ada blokir</h3>
		<p>Bagus! Saat ini tidak ada IP yang sedang dibatasi.</p>
	</div>
<?php else : ?>
	<div class="als-table-wrap">
		<table class="als-table">
			<thead>
				<tr>
					<th>Alamat IP</th>
					<th>Akun</th>
					<th>Jenis</th>
					<th>Status</th>
					<th>Dibuat</th>
					<th class="als-table__right">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['rows'] as $als_row ) : ?>
					<?php
					$als_active = (int) $als_row->seconds_left > 0;
					$als_scope  = 'blocked' === $als_row->status ? 'Seluruh IP' : 'Akun';
					?>
					<tr>
						<td><code class="als-code"><?php echo esc_html( $als_row->ip_address ); ?></code></td>
						<td>
							<?php if ( '' !== $als_row->username ) : ?>
								<strong><?php echo esc_html( $als_row->username ); ?></strong>
							<?php else : ?>
								<span class="als-muted">Semua akun</span>
							<?php endif; ?>
						</td>
						<td>
							<span class="als-badge als-badge--<?php echo 'blocked' === $als_row->status ? 'critical' : 'warning'; ?>">
								<?php echo esc_html( $als_scope ); ?>
							</span>
						</td>
						<td>
							<?php if ( $als_active ) : ?>
								<span class="als-status als-status--on">Aktif</span>
								<span class="als-muted">sisa <?php echo esc_html( ALS_Protection::human_left( $als_row->seconds_left ) ); ?></span>
							<?php else : ?>
								<span class="als-status als-status--off">Kedaluwarsa</span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( ALS_Admin::dt( $als_row->created_at ) ); ?></td>
						<td class="als-table__right">
							<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Buka blokir untuk IP ini?">
								<?php ALS_Admin::form_fields( 'unblock', 'blocks' ); ?>
								<input type="hidden" name="ip" value="<?php echo esc_attr( $als_row->ip_address ); ?>">
								<input type="hidden" name="username" value="<?php echo esc_attr( $als_row->username ); ?>">
								<button type="submit" class="als-btn als-btn--small als-btn--danger-ghost">
									<span class="dashicons dashicons-unlock" aria-hidden="true"></span> Buka blokir
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php ALS_Admin::pager( 'blocks', $data, array( 'status' => $als_status, 'search' => $als_search ) ); ?>
<?php endif; ?>
