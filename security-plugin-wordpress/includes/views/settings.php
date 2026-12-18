<?php
/**
 * Settings panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $settings Current settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="als-panel-head">
	<div>
		<h2>Pengaturan Proteksi</h2>
		<p class="als-panel-sub">Sesuaikan seberapa ketat login dijaga. Perubahan berlaku segera setelah disimpan.</p>
	</div>
</div>

<form class="als-settings" method="post" action="" data-als-form>
	<?php ALS_Admin::form_fields( 'settings_save', 'settings' ); ?>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>Batas Percobaan &amp; Lockout</h3>
				<p class="als-box__sub">Semakin kecil angkanya, semakin ketat proteksi.</p>
			</div>
			<span class="als-badge als-badge--info">Inti proteksi</span>
		</header>

		<div class="als-field-grid">
			<div class="als-field">
				<label for="als-set-max">Maks. gagal per akun</label>
				<input id="als-set-max" type="number" name="max_attempts" min="1" max="20" step="1" value="<?php echo esc_attr( (int) $settings['max_attempts'] ); ?>" required>
				<p class="als-help">Jumlah percobaan salah untuk satu username dari satu IP sebelum akun dikunci.</p>
			</div>

			<div class="als-field">
				<label for="als-set-ipmax">Maks. gagal per IP</label>
				<input id="als-set-ipmax" type="number" name="ip_max_attempts" min="2" max="500" step="1" value="<?php echo esc_attr( (int) $settings['ip_max_attempts'] ); ?>" required>
				<p class="als-help">Total percobaan salah dari satu IP, termasuk ke banyak username sekaligus.</p>
			</div>

			<div class="als-field">
				<label for="als-set-window">Jendela waktu (menit)</label>
				<input id="als-set-window" type="number" name="window_minutes" min="1" max="1440" step="1" value="<?php echo esc_attr( (int) $settings['window_minutes'] ); ?>" required>
				<p class="als-help">Percobaan yang lebih lama dari ini tidak dihitung lagi.</p>
			</div>

			<div class="als-field">
				<label for="als-set-lockout">Durasi lockout (menit)</label>
				<input id="als-set-lockout" type="number" name="lockout_minutes" min="1" max="43200" step="1" value="<?php echo esc_attr( (int) $settings['lockout_minutes'] ); ?>" required>
				<p class="als-help">Lama blokir setiap kali batas tercapai. 1440 menit = 1 hari.</p>
			</div>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>URL Login Kustom</h3>
				<p class="als-box__sub">Sembunyikan <code>wp-login.php</code> dan gunakan alamat rahasia pilihan Anda.</p>
			</div>
			<span class="als-badge als-badge--info">Anti-bot</span>
		</header>

		<?php if ( '' === (string) get_option( 'permalink_structure' ) ) : ?>
			<div class="als-callout">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p>Fitur ini memerlukan <strong>permalink cantik</strong>. Aktifkan dulu di <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>">Pengaturan &rsaquo; Permalink</a>, lalu kembali ke halaman ini.</p>
			</div>
		<?php endif; ?>

		<div class="als-field">
			<span class="als-field__label">Aktifkan URL login kustom</span>
			<label class="als-toggle" for="als-set-slug-enabled">
				<input id="als-set-slug-enabled" type="checkbox" name="login_slug_enabled" value="1" data-als-slug-toggle <?php checked( 1, (int) $settings['login_slug_enabled'] ); ?>>
				<span class="als-toggle__track" aria-hidden="true"></span>
				<span class="als-toggle__text">Tutup <code>wp-login.php</code> untuk pengunjung</span>
			</label>
			<p class="als-help">Saat aktif, pengunjung anonim yang membuka <code>wp-login.php</code>, <code>/admin</code>, <code>/dashboard</code>, <code>/login</code>, atau <code>/wp-admin</code> akan mendapat halaman 404. Admin yang sudah masuk tetap bisa membukanya.</p>
		</div>

		<?php
		$als_slug_url = '' !== (string) $settings['login_slug']
			? home_url( $settings['login_slug'] )
			: untrailingslashit( home_url() ) . '/';
		?>
		<div class="als-field">
			<label for="als-set-slug">Slug URL login</label>
			<div class="als-url-field">
				<span class="als-url-field__prefix"><?php echo esc_html( untrailingslashit( home_url() ) . '/' ); ?></span>
				<input id="als-set-slug" type="text" name="login_slug" value="<?php echo esc_attr( $settings['login_slug'] ); ?>" placeholder="pintu-belakang" pattern="[a-z0-9-]+" minlength="3" maxlength="60" autocomplete="off" spellcheck="false" data-als-slug-input>
			</div>
			<p class="als-help">Huruf kecil, angka, dan tanda hubung. Minimal 3 karakter, tanpa spasi.</p>
			<p class="als-slug-preview">URL login <?php echo ALS_Login_Slug::enabled() ? 'aktif' : 'kustom'; ?>: <a href="<?php echo esc_url( $als_slug_url ); ?>" target="_blank" rel="noopener noreferrer" data-als-slug-preview data-als-slug-base="<?php echo esc_attr( untrailingslashit( home_url() ) . '/' ); ?>"><?php echo esc_html( $als_slug_url ); ?></a></p>
			<p class="als-help">Simpan URL ini di tempat aman. Jika lupa, nonaktifkan plugin sementara lewat FTP atau File Manager, lalu masuk melalui <code>wp-login.php</code>.</p>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>Notifikasi &amp; Penyimpanan</h3>
				<p class="als-box__sub">Kendali atas email peringatan dan data historis.</p>
			</div>
		</header>

		<div class="als-field-grid">
			<div class="als-field">
				<label for="als-set-retention">Retensi log (hari)</label>
				<input id="als-set-retention" type="number" name="log_retention" min="1" max="365" step="1" value="<?php echo esc_attr( (int) $settings['log_retention'] ); ?>" required>
				<p class="als-help">Log dan riwayat percobaan lebih lama dari ini dihapus otomatis setiap hari.</p>
			</div>

			<div class="als-field">
				<span class="als-field__label">Email ke admin</span>
				<label class="als-toggle" for="als-set-notify">
					<input id="als-set-notify" type="checkbox" name="notify_admin" value="1" <?php checked( 1, (int) $settings['notify_admin'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Kirim email saat ada lockout baru</span>
				</label>
				<p class="als-help">Maksimal satu email per jam agar kotak masuk tidak dibanjiri.</p>
			</div>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>Pesan Blokir</h3>
				<p class="als-box__sub">Ditampilkan pada formulir login saat akses ditolak.</p>
			</div>
		</header>

		<div class="als-field">
			<label for="als-set-message">Pesan untuk pengunjung</label>
			<textarea id="als-set-message" name="blocked_message" rows="3" maxlength="300"><?php echo esc_textarea( $settings['blocked_message'] ); ?></textarea>
			<p class="als-help">Sisa waktu blokir ditambahkan otomatis di belakang pesan ini.</p>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>reCAPTCHA Login</h3>
				<p class="als-box__sub">Tambahkan verifikasi reCAPTCHA pada formulir login untuk mencegah bot.</p>
			</div>
			<span class="als-badge als-badge--info">Anti-bot</span>
		</header>

		<div class="als-field-grid">
			<div class="als-field">
				<span class="als-field__label">Aktifkan reCAPTCHA</span>
				<label class="als-toggle" for="als-set-recaptcha-enabled">
					<input id="als-set-recaptcha-enabled" type="checkbox" name="recaptcha_enabled" value="1" <?php checked( 1, (int) $settings['recaptcha_enabled'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Tampilkan verifikasi reCAPTCHA di formulir login</span>
				</label>
				<p class="als-help">Butuh Site key dan Secret key dari <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer">Google reCAPTCHA admin console</a>.</p>
			</div>
		</div>

		<div class="als-field-grid">
			<div class="als-field">
				<label for="als-set-recaptcha-key">Site key</label>
				<input id="als-set-recaptcha-key" type="text" name="recaptcha_key" value="<?php echo esc_attr( $settings['recaptcha_key'] ); ?>" placeholder="Site key reCAPTCHA">
				<p class="als-help">Kunci publik untuk widget reCAPTCHA.</p>
			</div>
			<div class="als-field">
				<label for="als-set-recaptcha-secret">Secret key</label>
				<input id="als-set-recaptcha-secret" type="password" name="recaptcha_secret" value="<?php echo esc_attr( $settings['recaptcha_secret'] ); ?>" placeholder="Secret key reCAPTCHA">
				<p class="als-help">Kunci rahasia untuk verifikasi token server-side.</p>
			</div>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>Notifikasi &amp; Geolokasi</h3>
				<p class="als-box__sub">Email dan lokasi untuk kepentingan keamanan.</p>
			</div>
			<span class="als-badge als-badge--info">Notifikasi</span>
		</header>

		<div class="als-field-grid">
			<div class="als-field">
				<span class="als-field__label">Email saat login berhasil</span>
				<label class="als-toggle" for="als-set-notify-success-login">
					<input id="als-set-notify-success-login" type="checkbox" name="notify_success_login" value="1" <?php checked( 1, (int) $settings['notify_success_login'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Kirim email setiap kali ada login berhasil</span>
				</label>
				<p class="als-help">Maksimal satu email per jam agar kotak masuk tidak dibanjiri.</p>
			</div>
			<div class="als-field">
				<span class="als-field__label">Geolokasi IP</span>
				<label class="als-toggle" for="als-set-geo-lookup">
					<input id="als-set-geo-lookup" type="checkbox" name="geo_lookup" value="1" <?php checked( 1, (int) $settings['geo_lookup'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Ambil negara/kota dari IP pengguna saat log aktivitas</span>
				</label>
				<p class="als-help">Menggunakan layanan publik ip-api.com. Data lokasi ditambahkan ke log aktivitas.</p>
			</div>
		</div>
	</section>

	<section class="als-box">
		<header class="als-box__head">
			<div>
				<h3>Webhook &amp; Proteksi Domain</h3>
				<p class="als-box__sub">Integrasi eksternal dan pembatasan domain aktif.</p>
			</div>
			<span class="als-badge als-badge--info">Integrasi</span>
		</header>

		<div class="als-field">
			<label for="als-set-webhook">Webhook URL</label>
			<input id="als-set-webhook" type="url" name="webhook_url" value="<?php echo esc_attr( $settings['webhook_url'] ); ?>" placeholder="https://hook.us2.make.com/xxx">
			<p class="als-help">Diteruskan saat ada lockout baru atau login gagal berulang.</p>
		</div>

		<div class="als-field-grid">
			<div class="als-field">
				<span class="als-field__label">Proteksi domain</span>
				<label class="als-toggle" for="als-set-domain-allowed">
					<input id="als-set-domain-allowed" type="checkbox" name="domain_allowed" value="1" <?php checked( 1, (int) $settings['domain_allowed'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Hanya izinkan plugin aktif pada domain saat ini</span>
				</label>
				<p class="als-help">Saat aktif, plugin akan menonaktifkan diri jika dipindah ke domain lain.</p>
			</div>
			<div class="als-field">
				<span class="als-field__label">Plugin lock</span>
				<label class="als-toggle" for="als-set-plugin-lock">
					<input id="als-set-plugin-lock" type="checkbox" name="plugin_lock_enabled" value="1" <?php checked( 1, (int) $settings['plugin_lock_enabled'] ); ?>>
					<span class="als-toggle__track" aria-hidden="true"></span>
					<span class="als-toggle__text">Tegakan plugin tetap aktif saat ada lockout aktif</span>
				</label>
				<p class="als-help">Mencegah plugin di-deactivate/di-delete sementara ada IP yang terkunci.</p>
			</div>
		</div>
	</section>

	<div class="als-form-card__foot als-form-card__foot--sticky">
		<button type="submit" class="als-btn als-btn--primary als-btn--large">
			<span class="dashicons dashicons-saved" aria-hidden="true"></span> Simpan pengaturan
		</button>
	</div>
</form>

<div class="als-grid als-grid--info">
	<section class="als-box">
		<h3>Urutan pemeriksaan</h3>
		<ol class="als-steps">
			<li><strong>Whitelist</strong> — IP tepercaya langsung diizinkan.</li>
			<li><strong>Blacklist</strong> — IP terlarang langsung ditolak.</li>
			<li><strong>Lockout</strong> — blokir aktif menghentikan login lebih awal.</li>
			<li><strong>Percobaan</strong> — kegagalan dihitung per akun dan per IP.</li>
		</ol>
	</section>

	<section class="als-box">
		<h3>Butuh bantuan?</h3>
		<p class="als-help">Jika Anda terkunci di situs sendiri, akses melalui FTP lalu kosongkan tabel <code>wp_als_attempts</code>, atau tunggu durasi lockout berakhir.</p>
		<p class="als-help">Semua waktu disimpan dalam UTC dan ditampilkan mengikuti zona waktu situs.</p>
	</section>
</div>

<section class="als-box als-about">
	<header class="als-box__head">
		<div>
			<h3>Tentang plugin</h3>
			<p class="als-box__sub">Security Plugin WordPress melindungi formulir login dari percobaan brute force.</p>
		</div>
		<span class="als-badge als-badge--info">Versi <?php echo esc_html( ALS_VERSION ); ?></span>
	</header>

	<dl class="als-about__meta">
		<div>
			<dt>Pengembang</dt>
			<dd>Danar Mubarak</dd>
		</div>
		<div>
			<dt>Situs web</dt>
			<dd><a href="https://danar.id" target="_blank" rel="noopener noreferrer">danar.id</a></dd>
		</div>
		<div>
			<dt>Repositori</dt>
			<dd><a href="https://github.com/danar112/Security-Plugin-Wordpress" target="_blank" rel="noopener noreferrer">github.com/danar112</a></dd>
		</div>
		<div>
			<dt>Lisensi</dt>
			<dd>GPL-2.0-or-later</dd>
		</div>
	</dl>
</section>
