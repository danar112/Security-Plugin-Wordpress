<?php
/**
 * Blacklist panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $data Paginated rows and filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_search = isset( $data['args']['search'] ) ? $data['args']['search'] : '';
?>
<div class="als-panel-head">
	<div>
		<h2>Blacklist IP</h2>
		<p class="als-panel-sub">IP di daftar ini langsung ditolak sebelum kata sandi diperiksa.</p>
	</div>
	<form class="als-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-als-search="blacklist">
		<input type="hidden" name="page" value="<?php echo esc_attr( ALS_Admin::SLUG ); ?>">
		<input type="hidden" name="als_tab" value="blacklist">
		<label class="screen-reader-text" for="als-blacklist-search">Cari blacklist</label>
		<input id="als-blacklist-search" type="search" name="q" value="<?php echo esc_attr( $als_search ); ?>" placeholder="Cari IP atau alasan...">
		<button type="submit" class="als-btn als-btn--icon" aria-label="Cari">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
		</button>
	</form>
</div>

<form class="als-form-card" method="post" action="" data-als-form>
	<?php ALS_Admin::form_fields( 'blacklist_add', 'blacklist' ); ?>
	<div class="als-form-card__head">
		<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
		<div>
			<h3>Tambah IP ke blacklist</h3>
			<p>Gunakan untuk memblokir sumber serangan secara permanen atau sementara.</p>
		</div>
	</div>
	<div class="als-field-row">
		<div class="als-field">
			<label for="als-bl-ip">Alamat IP</label>
			<input id="als-bl-ip" type="text" name="ip" placeholder="Contoh: 203.0.113.24" required>
		</div>
		<div class="als-field">
			<label for="als-bl-hours">Durasi</label>
			<select id="als-bl-hours" name="hours">
				<option value="0">Permanen</option>
				<option value="24">1 hari</option>
				<option value="72">3 hari</option>
				<option value="168">7 hari</option>
				<option value="720">30 hari</option>
			</select>
		</div>
	</div>
	<div class="als-field">
		<label for="als-bl-reason">Alasan <span class="als-field__opt">(opsional)</span></label>
		<input id="als-bl-reason" type="text" name="reason" maxlength="200" placeholder="Misal: percobaan brute force berulang">
	</div>
	<div class="als-form-card__foot">
		<button type="submit" class="als-btn als-btn--primary">
			<span class="dashicons dashicons-dismiss" aria-hidden="true"></span> Tambahkan
		</button>
	</div>
</form>

<?php if ( empty( $data['rows'] ) ) : ?>
	<div class="als-empty-state">
		<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
		<h3>Blacklist kosong</h3>
		<p>Belum ada IP yang diblokir secara manual.</p>
	</div>
<?php else : ?>
	<div class="als-table-wrap">
		<table class="als-table">
			<thead>
				<tr>
					<th>Alamat IP</th>
					<th>Alasan</th>
					<th>Masa Berlaku</th>
					<th>Ditambahkan</th>
					<th class="als-table__right">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['rows'] as $als_row ) : ?>
					<?php
					$als_expired = ! $als_row->is_permanent && ! empty( $als_row->expires_at ) && strtotime( $als_row->expires_at . ' UTC' ) < time();
					?>
					<tr>
						<td><code class="als-code"><?php echo esc_html( $als_row->ip_address ); ?></code></td>
						<td>
							<?php echo esc_html( '' !== $als_row->reason ? $als_row->reason : '—' ); ?>
							<span class="als-muted als-block">oleh <?php echo esc_html( $als_row->added_by ? $als_row->added_by : 'system' ); ?></span>
						</td>
						<td>
							<?php if ( $als_row->is_permanent ) : ?>
								<span class="als-badge als-badge--critical">Permanen</span>
							<?php else : ?>
								<span class="als-badge als-badge--<?php echo $als_expired ? 'info' : 'warning'; ?>">
									<?php echo esc_html( ALS_Admin::dt( $als_row->expires_at ) ); ?>
								</span>
								<?php if ( $als_expired ) : ?>
									<span class="als-muted als-block">kedaluwarsa</span>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( ALS_Admin::dt( $als_row->created_at ) ); ?></td>
						<td class="als-table__right">
							<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Hapus IP ini dari blacklist?">
								<?php ALS_Admin::form_fields( 'blacklist_remove', 'blacklist' ); ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( $als_row->id ); ?>">
								<button type="submit" class="als-btn als-btn--small als-btn--danger-ghost">
									<span class="dashicons dashicons-trash" aria-hidden="true"></span> Hapus
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php ALS_Admin::pager( 'blacklist', $data, array( 'search' => $als_search ) ); ?>
<?php endif; ?>
