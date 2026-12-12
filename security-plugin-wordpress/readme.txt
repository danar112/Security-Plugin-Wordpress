=== Security Plugin WordPress ===
Contributors: danar112
Tags: security, login, brute force, lockout, firewall
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Perlindungan login berlapis: pembatas percobaan, lockout otomatis, blacklist dan whitelist IP, serta log aktivitas dengan dasbor yang rapi.

== Description ==

Security Plugin WordPress melindungi formulir login WordPress dari percobaan brute force dengan beberapa lapis pertahanan:

* Batas percobaan gagal per akun dan per IP dalam jendela waktu tertentu.
* Lockout otomatis dengan durasi yang bisa diatur.
* Blacklist IP permanen atau sementara.
* Whitelist IP yang selalu diizinkan (diperiksa paling awal).
* Log aktivitas dengan tingkat info, peringatan, dan kritis.
* Pembersihan data lama otomatis setiap hari.
* Notifikasi email ke admin saat terjadi lockout baru (opsional).
* Dasbor bahasa Indonesia dengan grafik tujuh hari, pencarian, filter, dan aksi AJAX.

Pesan blokir tampil sebagai kesalahan login yang ramah pada formulir login, bukan halaman error.

Dikembangkan oleh [Danar Mubarak](https://danar.id).

== Installation ==

1. Unggah folder `security-plugin-wordpress` ke `/wp-content/plugins/`, atau unggah berkas ZIP melalui menu **Plugin > Tambah Baru > Unggah Plugin**.
2. Aktifkan plugin melalui menu **Plugin**.
3. Buka menu **Login Security** di bilah admin untuk melihat dasbor.

== Frequently Asked Questions ==

= Apakah plugin ini membuat tabel baru? =

Ya. Empat tabel dibuat saat aktivasi: `{prefix}als_attempts`, `{prefix}als_blacklist`, `{prefix}als_whitelist`, dan `{prefix}als_logs`.

= Bagaimana cara membuka blokir IP saya sendiri? =

Buka tab **IP Diblokir** lalu klik **Buka blokir**. Anda juga bisa menambahkan IP sendiri ke whitelist dari tab **Whitelist**.

= Apakah plugin mendukung situs di balik proxy atau CDN? =

IP diambil dari `REMOTE_ADDR` agar tidak bisa dipalsukan. Jika situs Anda memakai proxy tepercaya, gunakan filter `als_client_ip` untuk mengembalikan alamat asli dari header proxy tersebut.

= Apa yang terjadi saat plugin dihapus? =

Menghapus plugin melalui layar Plugin akan menghapus keempat tabel, opsi pengaturan, dan jadwal pembersihan.

== Changelog ==

= 1.1.0 =
* Nama plugin menjadi Security Plugin WordPress dengan folder `security-plugin-wordpress`.
* Penulis dan tautan resmi: Danar Mubarak (https://danar.id).
* Kredit pengembang di footer dasbor dan kartu Tentang di tab Pengaturan.
* Ikon plugin SVG tersedia di folder `store-assets`.

= 1.0.1 =
* Perbaikan kompatibilitas database: sisa waktu blokir dan daftar IP diblokir kini dihitung di PHP, sehingga lockout juga bekerja pada instalasi yang memakai lapisan kompatibilitas SQLite.

= 1.0.0 =
* Rilis pertama: pembatas percobaan, lockout, blacklist, whitelist, log, statistik, dan dasbor AJAX.
