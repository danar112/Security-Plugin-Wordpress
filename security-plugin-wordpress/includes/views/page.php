<?php
/**
 * Main admin screen.
 *
 * @package SecurityPluginWordpress
 *
 * @var string $tab            Current tab.
 * @var array  $stats          Dashboard counters.
 * @var string $current_ip     Visitor IP.
 * @var bool   $is_whitelisted Whether the visitor IP is whitelisted.
 * @var string $dashboard      Dashboard panel markup.
 * @var array  $panels         Pre-rendered list panels.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_tabs     = ALS_Admin::tabs();
$settings     = ALS_Settings::all();
?>
<div class="wrap als-wrap">
	<header class="als-hero">
		<div class="als-hero__main">
			<span class="als-hero__eyebrow">
				<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
				Security Plugin WordPress
			</span>
			<h1>Dasbor Keamanan Login</h1>
			<p>Pantau percobaan masuk, tangani blokir, dan atur proteksi akun dari satu tempat.</p>
		</div>

		<div class="als-hero__side">
			<div class="als-ipchip <?php echo $is_whitelisted ? 'is-safe' : ( '' === $current_ip ? 'is-unknown' : '' ); ?>">
				<span class="dashicons <?php echo $is_whitelisted ? 'dashicons-yes-alt' : 'dashicons-admin-site-alt3'; ?>" aria-hidden="true"></span>
				<div>
					<span class="als-ipchip__label">IP Anda</span>
					<strong><?php echo esc_html( '' !== $current_ip ? $current_ip : 'Tidak terdeteksi' ); ?></strong>
				</div>
				<?php if ( $is_whitelisted ) : ?>
					<span class="als-badge als-badge--success">Aman</span>
				<?php elseif ( '' !== $current_ip ) : ?>
					<span class="als-badge als-badge--warning">Tidak di whitelist</span>
				<?php endif; ?>
			</div>
			<a class="als-btn als-btn--ghost" href="<?php echo esc_url( ALS_Admin::tab_url( 'settings' ) ); ?>" data-als-tab="settings">
				<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> Pengaturan
			</a>
		</div>
	</header>

	<nav class="als-tabs" aria-label="Navigasi dasbor keamanan">
		<?php
		$group_labels = array(
			'monitoring' => 'Monitoring',
			'proteksi'   => 'Proteksi',
			'konfigurasi'=> 'Konfigurasi',
		);
		$grouped = array();
		foreach ( $als_tabs as $als_key => $als_meta ) {
			$grouped[ $als_meta['group'] ][] = $als_key;
		}
		foreach ( $grouped as $group_key => $keys ) :
			echo '<div class="als-group">';
			echo '<h3 class="als-group__title">' . esc_html( $group_labels[ $group_key ] ) . '</h3>';
			foreach ( $keys as $als_key ) :
				$als_meta = $als_tabs[ $als_key ];
				?>
					<a
						class="als-tab<?php echo $tab === $als_key ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( ALS_Admin::tab_url( $als_key ) ); ?>"
						data-als-tab="<?php echo esc_attr( $als_key ); ?>"
						<?php echo $tab === $als_key ? 'aria-current="page"' : ''; ?>
					>
						<span class="dashicons <?php echo esc_attr( $als_meta['icon'] ); ?>" aria-hidden="true"></span>
						<?php echo esc_html( $als_meta['label'] ); ?>
					</a>
				<?php
			endforeach;
			echo '</div>';
		endforeach;
		?>
	</nav>

	<main class="als-panels">
		<section class="als-panel<?php echo 'dashboard' === $tab ? ' is-active' : ''; ?>" data-als-panel="dashboard" <?php echo 'dashboard' === $tab ? '' : 'hidden'; ?>>
			<?php echo $dashboard; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</section>

		<?php foreach ( array( 'blocks', 'blacklist', 'whitelist', 'logs' ) as $als_panel ) : ?>
			<section class="als-panel<?php echo $tab === $als_panel ? ' is-active' : ''; ?>" data-als-panel="<?php echo esc_attr( $als_panel ); ?>" <?php echo $tab === $als_panel ? '' : 'hidden'; ?>>
				<?php echo isset( $panels[ $als_panel ] ) ? $panels[ $als_panel ] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</section>
		<?php endforeach; ?>

		<section class="als-panel<?php echo 'settings' === $tab ? ' is-active' : ''; ?>" data-als-panel="settings" <?php echo 'settings' === $tab ? '' : 'hidden'; ?>>
			<?php include ALS_DIR . 'includes/views/settings.php'; ?>
		</section>
	</main>

	<div class="als-toasts" id="als-toasts" role="status" aria-live="polite"></div>

	<div class="als-modal" id="als-modal" hidden>
		<div class="als-modal__backdrop" data-als-modal-close></div>
		<div class="als-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="als-modal-title">
			<h3 id="als-modal-title">Konfirmasi</h3>
			<p data-als-modal-text>Lanjutkan tindakan ini?</p>
			<div class="als-modal__actions">
				<button type="button" class="als-btn als-btn--subtle" data-als-modal-close>Batal</button>
				<button type="button" class="als-btn als-btn--danger" data-als-modal-confirm>Ya, lanjutkan</button>
			</div>
		</div>
	</div>

	<footer class="als-footer">
		<p>
			<strong>Security Plugin WordPress</strong>
			<span class="als-footer__sep" aria-hidden="true">·</span>
			Dibuat oleh Danar Mubarak
			<span class="als-footer__sep" aria-hidden="true">·</span>
			<a href="https://danar.id" target="_blank" rel="noopener noreferrer">danar.id</a>
		</p>
	</footer>
</div>
