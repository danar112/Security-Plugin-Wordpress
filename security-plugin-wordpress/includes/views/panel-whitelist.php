<?php
/**
 * Whitelist panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $data Paginated rows and filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_search = isset( $data['args']['search'] ) ? $data['args']['search'] : '';
$als_ip     = ALS_Protection::client_ip();
?>
<div class="als-panel-head">
	<div>
		<h2>Whitelist IP</h2>
		<p class="als-panel-sub">IP di sini tidak pernah dihitung, dikunci, atau diblokir.</p>
	</div>
	<form class="als-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-als-search="whitelist">
		<input type="hidden" name="page" value="<?php echo esc_attr( ALS_Admin::SLUG ); ?>">
		<input type="hidden" name="als_tab" value="whitelist">
		<label class="screen-reader-text" for="als-whitelist-search">Cari whitelist</label>
		<input id="als-whitelist-search" type="search" name="q" value="<?php echo esc_attr( $als_search ); ?>" placeholder="Cari IP atau label...">
		<button type="submit" class="als-btn als-btn--icon" aria-label="Cari">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
		</button>
	</form>
</div>

<div class="als-form-card">
	<div class="als-form-card__head">
		<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<div>
			<h3>Tambah IP tepercaya</h3>
			<p>Gunakan untuk kantor, server monitoring, atau IP pribadi Anda.</p>
		</div>
		<?php if ( '' !== $als_ip ) : ?>
			<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Tambahkan IP Anda (<?php echo esc_attr( $als_ip ); ?>) ke whitelist?">
				<?php ALS_Admin::form_fields( 'whitelist_me', 'whitelist' ); ?>
				<button type="submit" class="als-btn als-btn--subtle">
					<span class="dashicons dashicons-admin-users" aria-hidden="true"></span> Whitelist IP saya
				</button>
			</form>
		<?php endif; ?>
	</div>
	<form method="post" action="" data-als-form>
		<?php ALS_Admin::form_fields( 'whitelist_add', 'whitelist' ); ?>
		<div class="als-field-row">
			<div class="als-field">
				<label for="als-wl-ip">Alamat IP</label>
				<input id="als-wl-ip" type="text" name="ip" placeholder="Contoh: 198.51.100.10" required>
			</div>
			<div class="als-field">
				<label for="als-wl-label">Label <span class="als-field__opt">(opsional)</span></label>
				<input id="als-wl-label" type="text" name="label" maxlength="120" placeholder="Misal: Kantor Jakarta">
			</div>
		</div>
		<div class="als-form-card__foot">
			<button type="submit" class="als-btn als-btn--primary">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> Tambahkan
			</button>
		</div>
	</form>
</div>

<?php if ( empty( $data['rows'] ) ) : ?>
	<div class="als-empty-state">
		<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<h3>Whitelist kosong</h3>
		<p>Tambahkan IP tepercaya agar tidak pernah terkena lockout.</p>
	</div>
<?php else : ?>
	<div class="als-table-wrap">
		<table class="als-table">
			<thead>
				<tr>
					<th>Alamat IP</th>
					<th>Label</th>
					<th>Ditambahkan</th>
					<th class="als-table__right">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['rows'] as $als_row ) : ?>
					<tr>
						<td>
							<code class="als-code"><?php echo esc_html( $als_row->ip_address ); ?></code>
							<?php if ( $als_row->ip_address === $als_ip ) : ?>
								<span class="als-badge als-badge--success">IP Anda</span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( '' !== $als_row->label ? $als_row->label : '—' ); ?></td>
						<td>
							<?php echo esc_html( ALS_Admin::dt( $als_row->created_at ) ); ?>
							<span class="als-muted als-block">oleh <?php echo esc_html( $als_row->added_by ? $als_row->added_by : 'system' ); ?></span>
						</td>
						<td class="als-table__right">
							<form class="als-inline" method="post" action="" data-als-form data-als-confirm="Hapus IP ini dari whitelist?">
								<?php ALS_Admin::form_fields( 'whitelist_remove', 'whitelist' ); ?>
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

	<?php ALS_Admin::pager( 'whitelist', $data, array( 'search' => $als_search ) ); ?>
<?php endif; ?>
