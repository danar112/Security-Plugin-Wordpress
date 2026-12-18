<?php
/**
 * Perbarui versi plugin dan changelog secara otomatis dari pesan commit.
 *
 * Pemakaian:
 *   php scripts/update-changelog.php /path/ke/COMMIT_EDITMSG
 *
 * Format pesan commit wajib mengikuti Conventional Commits:
 *   feat: ...      -> naik MINOR, masuk bagian Fitur
 *   fix: ...       -> naik PATCH, masuk bagian Perbaikan
 *   feat!: ...     -> naik MAJOR, masuk bagian Perubahan
 *   tipe lain: ... -> naik PATCH, masuk bagian Perubahan
 *
 * Baris bullet ("- ..." atau "* ...") di body commit dipakai sebagai poin
 * changelog. Jika tidak ada bullet, deskripsi subjek commit yang dipakai.
 *
 * @package SecurityPluginWordpress
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$validate_only = false;
if ( isset( $argv[1] ) && '--validate' === $argv[1] ) {
	$validate_only = true;
	$message_file  = isset( $argv[2] ) ? $argv[2] : '';
} else {
	$message_file = isset( $argv[1] ) ? $argv[1] : '';
}

if ( '' === $message_file ) {
	fwrite( STDERR, "Pemakaian: php scripts/update-changelog.php [--validate] <file-pesan-commit>\n" );
	exit( 1 );
}

if ( ! is_readable( $message_file ) ) {
	fwrite( STDERR, "File pesan commit tidak dapat dibaca: {$message_file}\n" );
	exit( 1 );
}

$root         = dirname( __DIR__ );
$changelog    = $root . '/CHANGELOG.md';
$readme       = $root . '/README.md';
$plugin_readme = $root . '/security-plugin-wordpress/readme.txt';
$plugin_main   = $root . '/security-plugin-wordpress/security-plugin-wordpress.php';

$raw = file_get_contents( $message_file );
if ( false === $raw ) {
	fwrite( STDERR, "Gagal membaca file pesan commit.\n" );
	exit( 1 );
}

// Buang komentar Git dan baris kosong di awal.
$lines = array();
foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
	if ( preg_match( '/^\s*#/', $line ) ) {
		continue;
	}
	$lines[] = rtrim( $line );
}

while ( ! empty( $lines ) && '' === trim( $lines[0] ) ) {
	array_shift( $lines );
}

if ( empty( $lines ) ) {
	fwrite( STDERR, "Pesan commit kosong. Gunakan format Conventional Commits, misalnya: fix: perbaikan bug\n" );
	exit( 1 );
}

$subject = trim( array_shift( $lines ) );

$allowed_types = array( 'feat', 'fix', 'docs', 'style', 'refactor', 'perf', 'test', 'build', 'ci', 'chore', 'revert' );
$pattern       = '/^(?<type>[a-z]+)(?:\((?<scope>[^)]+)\))?(?<breaking>!)?:\s+(?<desc>.+)$/';

if ( ! preg_match( $pattern, $subject, $matches ) || ! in_array( $matches['type'], $allowed_types, true ) ) {
	fwrite(
		STDERR,
		"Format pesan commit tidak valid.\n" .
		"Gunakan Conventional Commits, contoh:\n" .
		"  feat: tambah fitur baru\n" .
		"  fix: perbaiki bug login\n" .
		"  chore: perbarui dokumentasi\n" .
		"Tipe yang diizinkan: " . implode( ', ', $allowed_types ) . "\n"
	);
	exit( 1 );
}

$type        = $matches['type'];
$description = trim( $matches['desc'] );
$breaking    = ! empty( $matches['breaking'] );

if ( $validate_only ) {
	exit( 0 );
}

$body_text = trim( implode( "\n", $lines ) );
if ( preg_match( '/^BREAKING[ -]CHANGE:/m', $body_text ) ) {
	$breaking = true;
}

// Kumpulkan poin changelog dari bullet body, fallback ke deskripsi subjek.
$entries = array();
foreach ( $lines as $line ) {
	if ( preg_match( '/^\s*[-*]\s+(.+)$/', $line, $bullet ) ) {
		$entry = trim( $bullet[1] );
		if ( '' !== $entry ) {
			$entries[] = $entry;
		}
	}
}
if ( empty( $entries ) ) {
	$entries = array( $description );
}

if ( $breaking ) {
	$section   = 'Perubahan';
	$readme_tag = 'Perubahan';
} elseif ( 'feat' === $type ) {
	$section   = 'Fitur';
	$readme_tag = 'Fitur';
} elseif ( 'fix' === $type ) {
	$section   = 'Perbaikan';
	$readme_tag = 'Perbaikan';
} else {
	$section   = 'Perubahan';
	$readme_tag = 'Perubahan';
}

// Baca versi saat ini dari header plugin.
$plugin_source = file_get_contents( $plugin_main );
if ( false === $plugin_source || ! preg_match( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/m', $plugin_source, $ver_match ) ) {
	fwrite( STDERR, "Tidak dapat menemukan versi plugin di {$plugin_main}\n" );
	exit( 1 );
}

$current = $ver_match[1];
$parts   = array_map( 'intval', explode( '.', $current ) );
while ( count( $parts ) < 3 ) {
	$parts[] = 0;
}

if ( $breaking ) {
	$parts[0]++;
	$parts[1] = 0;
	$parts[2] = 0;
} elseif ( 'feat' === $type ) {
	$parts[1]++;
	$parts[2] = 0;
} else {
	$parts[2]++;
}

$version = implode( '.', $parts );
$date    = date( 'Y-m-d' );

// 1) CHANGELOG.md.
$changelog_source = file_get_contents( $changelog );
if ( false === $changelog_source ) {
	fwrite( STDERR, "Gagal membaca {$changelog}\n" );
	exit( 1 );
}

$entry_lines = '';
foreach ( $entries as $entry ) {
	$entry_lines .= '- ' . $entry . "\n";
}
$new_section = "## [{$version}] - {$date}\n\n### {$section}\n\n{$entry_lines}\n";

$inserted = preg_replace_callback(
	'/^## \[/m',
	function () use ( $new_section ) {
		return $new_section . '## [';
	},
	$changelog_source,
	1,
	$count
);
if ( ! $count || null === $inserted ) {
	$inserted = rtrim( $changelog_source ) . "\n\n" . $new_section;
}
file_put_contents( $changelog, $inserted );

// 2) security-plugin-wordpress/readme.txt.
$plugin_readme_source = file_get_contents( $plugin_readme );
if ( false === $plugin_readme_source ) {
	fwrite( STDERR, "Gagal membaca {$plugin_readme}\n" );
	exit( 1 );
}

$plugin_readme_source = preg_replace( '/^Stable tag:\s*.*$/m', 'Stable tag: ' . $version, $plugin_readme_source, 1 );

$readme_block = "= {$version} =\n";
foreach ( $entries as $entry ) {
	$readme_block .= '* ' . $readme_tag . ': ' . $entry . "\n";
}
$readme_block .= "\n";

$inserted = preg_replace_callback(
	'/(== Changelog ==\r?\n\r?\n)/',
	function ( $m ) use ( $readme_block ) {
		return $m[1] . $readme_block;
	},
	$plugin_readme_source,
	1,
	$count
);
if ( ! $count || null === $inserted ) {
	$inserted = rtrim( $plugin_readme_source ) . "\n\n== Changelog ==\n\n" . $readme_block;
}
file_put_contents( $plugin_readme, $inserted );

// 3) security-plugin-wordpress/security-plugin-wordpress.php.
$plugin_source = preg_replace( '/^(\s*\*\s*Version:\s*)\S+/m', '${1}' . $version, $plugin_source, 1 );
$plugin_source = preg_replace( "/(define\(\s*'ALS_VERSION',\s*')[^']+(')/", '${1}' . $version . '${2}', $plugin_source, 1 );
file_put_contents( $plugin_main, $plugin_source );

// 4) README.md (versi terbaru).
$readme_source = file_get_contents( $readme );
if ( false !== $readme_source ) {
	$updated_readme = preg_replace( '/(Versi terbaru:\s*\r?\n\*\*)[^*]+(\*\*)/', '${1}' . $version . '${2}', $readme_source, 1 );
	if ( null !== $updated_readme ) {
		file_put_contents( $readme, $updated_readme );
	}
}

fwrite( STDOUT, "Versi plugin diperbarui: {$current} -> {$version} ({$section})\n" );
exit( 0 );
