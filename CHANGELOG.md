# Changelog

Semua perubahan penting pada plugin ini dicatat di sini. Versi mengikuti
[Semantic Versioning](https://semver.org/lang/id/) dan riwayat lengkap juga
tersedia di `security-plugin-wordpress/readme.txt` untuk WordPress.org.

## [1.6.1] - 2026-12-18

### Perbaikan

- use static ALS_Protection::client_ip() instead of non-existent instance method for reCAPTCHA webhook payload

## [1.6.0] - 2026-12-18

### Fitur

- Perbaiki esc_csv di class-als-db.php (static method)
- Hapus filter admin_footer_text dan update_footer
- Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
- Footer admin: mengganti teks default WordPress dengan Security Plugin WordPress · Dibuat oleh Danar Mubarak · danar.id

## [1.5.2] - 2026-12-18

### Perbaikan

- Hapus 'Situs pengembang' dari plugin row meta, simpan 'Repositori GitHub'
- Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
- Filter admin_footer_text mengganti 'Thank you for creating with WordPress...' dengan teks kustom
- Filter update_footer dikosongkan untuk menghilangkan 'Version 7.2' di footer kanan

## [1.5.1] - 2026-12-18

### Perbaikan

- Hapus link 'Situs pengembang' di plugin row meta, simpan 'Repositori GitHub'
- Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
- Tambah filter admin_footer untuk mengganti teks default WordPress 'Thank you for creating with WordPress.Version 7.2'
- Tambah pengecekan plugin_lock_enabled pada deaktivasi agar tidak bisa dinonaktifkan jika aktif

## [1.5.0] - 2026-12-18

### Fitur

- Tambah ekspor log ke CSV/JSON via AJAX dengan download otomatis di dasbor
- Integrasi reCAPTCHA v2 pada formulir login (site key + secret key + verifikasi server-side)
- Geolokasi IP otomatis via ip-api.com (country/city) saat geo_lookup diaktifkan
- Notifikasi email admin saat login berhasil (notify_success_login dengan throttle)
- Webhook notifikasi (webhook_url) untuk kejadian kritis (login gagal/sukses, blokir, blacklist)
- Perlindungan domain (domain_allowed + allowed_domain) mencegah aktivasi di host salah
- Kunci plugin (plugin_lock_enabled) mencegah non-aktifan via UI
- Tambah kolom country/city di tabel logs untuk mendukung geolokasi
- Perbaiki verifikasi slug login dan penanganan error reCAPTCHA
- Update UI settings.php dengan field-field baru

## [1.3.1] - 2026-12-18

### Perbaikan

- Normalisasi slug sebelum pengecekan URL terpakai agar varian tanda hubung ganda tidak menabrak halaman yang sudah ada.
- Buka blokir satu akun tidak lagi ikut menghapus blokir seluruh IP, dan cache blacklist dibersihkan setelah pembersihan data.
- Modal detail plugin tidak menawarkan tautan unduhan saat aset rilis tidak valid, serta cache updater dibersihkan saat uninstall.
- Pencarian panel admin membatalkan timer tertunda dan mengabaikan respons lama agar data tidak tertimpa.

## [1.3.0] - 2026-12-18

### Fitur

- Tambahkan pemeriksa update otomatis via GitHub Releases dengan notifikasi di halaman Plugins dan dasbor plugin.
- Tambahkan workflow GitHub Actions untuk membangun ZIP plugin dan membuat release otomatis.
- Migrasikan skrip admin ke TypeScript dengan build tsc dan verifikasi tipe di CI.

## [1.2.2] - 2026-12-18

### Perubahan

- Tambahkan git hook dan skrip yang otomatis menaikkan versi plugin serta memperbarui CHANGELOG.md, readme.txt, header plugin, dan README.md pada setiap commit.
- Tambahkan validasi format Conventional Commits dan pemetaan versi otomatis untuk setiap commit.

## [1.2.1]

### Perbaikan

- Pembersihan retensi tidak lagi menghapus baris yang masih menopang blokir
  aktif. Sebelumnya, bila durasi lockout lebih panjang daripada retensi log,
  blokir ikut terhapus sebelum waktunya.
- Login yang berhasil kini dicatat di tabel percobaan dan ikut dihitung pada
  kartu **Percobaan Hari Ini** serta grafik tujuh hari. Baris penanda lockout
  tidak lagi dihitung sebagai percobaan login.
- Menambahkan IP ke whitelist sekarang sekaligus menghapus entri blacklist
  untuk IP tersebut, sehingga kedua daftar tidak lagi bertentangan. Perubahan
  dicatat di log aktivitas.
- Cache blacklist dibersihkan setiap kali entri ditambah atau dihapus.
- Jadwal pembersihan harian dipasang ulang otomatis bila hilang setelah
  migrasi atau pemulihan basis data.
- Percobaan login tanpa nama pengguna tidak lagi membuat baris lockout yang
  tidak pernah berlaku.
- Durasi blacklist manual dibatasi maksimal 10 tahun agar tanggal kedaluwarsa
  tidak meluap.
- Pratinjau URL login di tab Pengaturan memakai aturan slug yang sama dengan
  validasi server.
- Kegagalan menyimpan entri blacklist kini dilaporkan sebagai pesan galat,
  bukan sukses palsu.

## [1.2.0]

### Fitur

- URL login kustom: `wp-login.php` diganti dengan slug rahasia pilihan sendiri.
- Selama URL login kustom aktif, `wp-login.php`, `/admin`, `/dashboard`,
  `/login`, dan `/wp-admin` mengembalikan 404 untuk pengunjung anonim.
  `admin-ajax.php` dan `admin-post.php` tetap dapat diakses.
- Tautan lama untuk reset kata sandi, pendaftaran, dan konfirmasi tetap
  diarahkan ke URL baru.
- Validasi slug: huruf kecil, angka, dan tanda hubung saja; menolak kata
  sistem dan bentrok dengan halaman, pos, kategori, atau tag yang ada.
- Pengaturan URL login dicatat di log aktivitas.

### Perbaikan

- Layar login kustom tidak lagi menampilkan peringatan PHP di kolom nama
  pengguna dan kelas `body` kembali benar.
- Permintaan `action=checkemail` tanpa parameter dialihkan ke formulir login.
- Sisa waktu blokir tidak lagi tampil sebagai "1 jam 60 menit".
- Input formulir yang tidak valid (misalnya array) tidak lagi memicu
  peringatan PHP atau menimpa pengaturan yang tersimpan.
- Notifikasi email hanya ditandai terkirim setelah alamat email admin valid.

## [1.1.0]

- Nama plugin menjadi Security Plugin WordPress dengan folder
  `security-plugin-wordpress`.
- Penulis dan tautan resmi: Danar Mubarak (https://danar.id).
- Kredit pengembang di footer dasbor dan kartu Tentang di tab Pengaturan.
- Ikon plugin SVG tersedia di folder `store-assets`.

## [1.0.1]

- Perbaikan kompatibilitas database: sisa waktu blokir dan daftar IP yang
  diblokir dihitung di PHP, sehingga lockout tetap bekerja pada instalasi
  dengan lapisan kompatibilitas SQLite (misalnya `WP_MySQL_On_SQLite`).

## [1.0.0]

- Rilis pertama: pembatas percobaan, lockout, blacklist, whitelist, log,
  statistik, dan dasbor AJAX.
