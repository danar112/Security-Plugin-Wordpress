# Security Plugin WordPress

Plugin keamanan login untuk WordPress: pembatas percobaan, lockout otomatis, blacklist & whitelist IP, serta log aktivitas dengan dasbor berbahasa Indonesia.

Dikembangkan oleh **Danar Mubarak** — (danar.id)[https://danar.id].

## Fitur

- Batas percobaan gagal per akun dan per IP dalam jendela waktu tertentu.
- Lockout otomatis dengan durasi yang dapat diatur.
- Blacklist IP permanen atau sementara.
- Whitelist IP yang selalu diizinkan (diperiksa paling awal).
- Log aktivitas dengan tingkat info, peringatan, dan kritis.
- Statistik harian dan grafik tujuh hari yang menghitung percobaan gagal maupun berhasil.
- Pembersihan data lama otomatis setiap hari.
- Notifikasi email ke admin saat terjadi lockout baru (opsional).
- URL login kustom untuk mengganti `wp-login.php` dengan slug rahasia (perlu permalink cantik). Saat aktif, `wp-login.php`, `/admin`, `/dashboard`, `/login`, dan `/wp-admin` menjadi 404 untuk pengunjung anonim.
- Dasbor dengan grafik tujuh hari, pencarian, filter status, dan aksi AJAX.
- Pesan blokir tampil sebagai kesalahan login yang ramah, bukan halaman error.

## Persyaratan

- WordPress 6.0 atau lebih baru (diuji hingga 7.2)
- PHP 7.4 atau lebih baru

## Instalasi

### Dari berkas ZIP

1. Unduh atau buat arsip `security-plugin-wordpress.zip`.
2. Buka **Plugin > Tambah Baru > Unggah Plugin** di WordPress.
3. Pilih berkas ZIP, klik **Instal Sekarang**, lalu **Aktifkan**.
4. Buka menu **Login Security** di bilah admin.

### Manual

1. Salin folder `security-plugin-wordpress` ke `wp-content/plugins/`.
2. Aktifkan plugin melalui menu **Plugin**.
3. Buka menu **Login Security**.

## Struktur repositori

```
security-plugin-wordpress/   Kode plugin (isi ZIP distribusi)
store-assets/                Ikon WordPress.org (SVG + PNG 128/256)
CHANGELOG.md                 Riwayat perubahan tiap versi
LICENSE                      GNU GPL v2
```

Folder `store-assets/` dan `CHANGELOG.md` tidak disertakan dalam ZIP plugin.

## Changelog

Riwayat perubahan lengkap ada di [CHANGELOG.md](CHANGELOG.md). Versi terbaru:
**1.3.0**.

## Catatan kompatibilitas

Sisa waktu blokir dan daftar IP yang diblokir dihitung di PHP, sehingga lockout tetap bekerja pada instalasi yang memakai lapisan kompatibilitas SQLite (misalnya `WP_MySQL_On_SQLite`).

IP klien diambil dari `REMOTE_ADDR` agar tidak mudah dipalsukan. Untuk situs di balik proxy tepercaya, gunakan filter `als_client_ip`.

## Lisensi

GPL-2.0-or-later. Lihat [LICENSE](LICENSE).
