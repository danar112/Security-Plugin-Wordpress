<?php
/**
 * Dashboard overview panel.
 *
 * @package SecurityPluginWordpress
 *
 * @var array $stats  Counter values.
 * @var array $series Seven day history.
 * @var array $recent Latest log rows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$als_cards = array(
	array(
		'key'   => 'blocked_now',
		'label' => 'Blokir Aktif',
		'icon'  => 'dashicons-shield',
		'tone'  => 'danger',
		'hint'  => 'IP sedang tidak bisa login',
	),
	array(
		'key'   => 'attempts_today',
		'label' => 'Percobaan Hari Ini',
		'icon'  => 'dashicons-visibility',
		'tone'  => 'info',
		'hint'  => 'Seluruh percobaan login',
	),
	array(
		'key'   => 'failed_today',
		'label' => 'Gagal Hari Ini',
		'icon'  => 'dashicons-warning',
		'tone'  => 'warning',
		'hint'  => 'Percobaan yang ditolak',
	),
	array(
		'key'   => 'lockouts_today',
		'label' => 'Lockout Hari Ini',
		'icon'  => 'dashicons-lock',
		'tone'  => 'critical',
		'hint'  => 'Akun atau IP dikunci',
	),
	array(
		'key'   => 'blacklist',
		'label' => 'Di Blacklist',
		'icon'  => 'dashicons-dismiss',
		'tone'  => 'neutral',
		'hint'  => 'Entri masih berlaku',
	),
	array(
		'key'   => 'whitelist',
		'label' => 'Di Whitelist',
		'icon'  => 'dashicons-yes-alt',
		'tone'  => 'success',
		'hint'  => 'IP yang selalu diizinkan',
	),
);

$als_max = 0;

foreach ( $series as $als_day ) {
	$als_max = max( $als_max, (int) $als_day['total'] );
}

$als_max = max( 1, $als_max );
?>
<div class="als-stack">
	<div class="als-cards">
		<?php foreach ( $als_cards as $als_card ) : ?>
			<article class="als-card als-card--<?php echo esc_attr( $als_card['tone'] ); ?>">
				<span class="als-card__icon dashicons <?php echo esc_attr( $als_card['icon'] ); ?>" aria-hidden="true"></span>
				<div class="als-card__body">
					<span class="als-card__label"><?php echo esc_html( $als_card['label'] ); ?></span>
					<strong class="als-card__value" data-stat="<?php echo esc_attr( $als_card['key'] ); ?>"><?php echo esc_html( number_format_i18n( (int) $stats[ $als_card['key'] ] ) ); ?></strong>
					<span class="als-card__hint"><?php echo esc_html( $als_card['hint'] ); ?></span>
				</div>
			</article>
		<?php endforeach; ?>
	</div>

	<div class="als-grid als-grid--main">
		<section class="als-box">
			<header class="als-box__head">
				<div>
					<h2>Percobaan Login 7 Hari</h2>
					<p class="als-box__sub">Batang gelap menandai percobaan gagal.</p>
				</div>
				<span class="als-legend"><i class="als-dot als-dot--soft"></i> Total <i class="als-dot als-dot--dark"></i> Gagal</span>
			</header>

			<div class="als-chart" role="img" aria-label="Grafik percobaan login tujuh hari terakhir">
				<?php foreach ( $series as $als_day ) : ?>
					<?php
					$als_total  = (int) $als_day['total'];
					$als_failed = (int) $als_day['failed'];
					$als_height = $als_total > 0 ? max( 6, round( ( $als_total / $als_max ) * 100 ) ) : 0;
					$als_fail_h = $als_total > 0 ? round( ( $als_failed / $als_total ) * 100 ) : 0;
					?>
					<div class="als-chart__col" title="<?php echo esc_attr( sprintf( '%s: %d percobaan, %d gagal', $als_day['date'], $als_total, $als_failed ) ); ?>">
						<div class="als-chart__value"><?php echo esc_html( number_format_i18n( $als_total ) ); ?></div>
						<div class="als-chart__track">
							<div class="als-chart__bar" style="height:<?php echo esc_attr( $als_height ); ?>%">
								<span class="als-chart__failed" style="height:<?php echo esc_attr( $als_fail_h ); ?>%"></span>
							</div>
						</div>
						<div class="als-chart__label"><?php echo esc_html( $als_day['label'] ); ?></div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="als-box">
			<header class="als-box__head">
				<div>
					<h2>Aktivitas Terbaru</h2>
					<p class="als-box__sub">Delapan kejadian terakhir.</p>
				</div>
				<a class="als-link" href="<?php echo esc_url( ALS_Admin::tab_url( 'logs' ) ); ?>" data-als-tab="logs">Lihat semua</a>
			</header>

			<?php if ( empty( $recent ) ) : ?>
				<p class="als-empty">Belum ada aktivitas. Semua tenang untuk saat ini.</p>
			<?php else : ?>
				<ul class="als-feed">
					<?php foreach ( $recent as $als_log ) : ?>
						<li class="als-feed__item">
							<span class="als-badge als-badge--<?php echo esc_attr( $als_log->severity ); ?>"><?php echo esc_html( ALS_Admin::event_label( $als_log->event ) ); ?></span>
							<div class="als-feed__text">
								<strong><?php echo esc_html( $als_log->ip_address ? $als_log->ip_address : 'Tanpa IP' ); ?></strong>
								<span><?php echo esc_html( $als_log->message ); ?></span>
							</div>
							<time class="als-feed__time" datetime="<?php echo esc_attr( $als_log->created_at ); ?>"><?php echo esc_html( ALS_Admin::dt( $als_log->created_at ) ); ?></time>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>

	<section class="als-box als-tips">
		<h2>Langkah cepat</h2>
		<div class="als-tips__grid">
			<a class="als-tip" href="<?php echo esc_url( ALS_Admin::tab_url( 'blocks' ) ); ?>" data-als-tab="blocks">
				<span class="dashicons dashicons-shield-alt"></span>
				<strong>Tinjau blokir aktif</strong>
				<span>Buka kembali IP yang terkunci karena salah kata sandi.</span>
			</a>
			<a class="als-tip" href="<?php echo esc_url( ALS_Admin::tab_url( 'whitelist' ) ); ?>" data-als-tab="whitelist">
				<span class="dashicons dashicons-admin-users"></span>
				<strong>Amankan IP Anda</strong>
				<span>Tambahkan IP sendiri agar tidak pernah ikut terblokir.</span>
			</a>
			<a class="als-tip" href="<?php echo esc_url( ALS_Admin::tab_url( 'settings' ) ); ?>" data-als-tab="settings">
				<span class="dashicons dashicons-admin-generic"></span>
				<strong>Sesuaikan proteksi</strong>
				<span>Atur batas percobaan, durasi lockout, dan retensi log.</span>
			</a>
		</div>
	</section>
</div>
