=== Security Plugin WordPress ===
Contributors: danar112 [danar.id]
Tags: security, login, brute force, lockout, firewall, login url
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.1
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
* URL login kustom untuk mengganti `wp-login.php` dengan slug rahasia pilihan Anda.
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

= Bagaimana cara mengganti URL login? =

Buka tab **Pengaturan**, aktifkan **URL login kustom**, lalu isi slug yang Anda inginkan (misalnya `pintu-belakang`). Simpan pengaturan. Formulir login, tautan reset kata sandi, dan email WordPress akan otomatis memakai URL baru. Fitur ini memerlukan permalink cantik.

Saat fitur aktif, pengunjung anonim yang membuka `wp-login.php`, `/admin`, `/dashboard`, `/login`, atau `/wp-admin` akan mendapat halaman 404 supaya alamat login tidak mudah ditebak. Pengguna yang sudah masuk tetap bisa membuka halaman admin seperti biasa.

= Apakah saya bisa terkunci karena lupa URL login? =

Ya, jika Anda lupa slug-nya. Catat URL baru di tempat aman. Untuk memulihkan akses, nonaktifkan plugin sementara lewat FTP atau File Manager, lalu masuk melalui `wp-login.php`.

= Apakah plugin mendukung situs di balik proxy atau CDN? =

IP diambil dari `REMOTE_ADDR` agar tidak bisa dipalsukan. Jika situs Anda memakai proxy tepercaya, gunakan filter `als_client_ip` untuk mengembalikan alamat asli dari header proxy tersebut.

= Apa yang terjadi saat plugin dihapus? =

Menghapus plugin melalui layar Plugin akan menghapus keempat tabel, opsi pengaturan, dan jadwal pembersihan.

== Changelog ==

= 1.6.1 =
* Perbaikan: use static ALS_Protection::client_ip() instead of non-existent instance method for reCAPTCHA webhook payload

= 1.6.0 =
* Fitur: Perbaiki esc_csv di class-als-db.php (static method)
* Fitur: Hapus filter admin_footer_text dan update_footer
* Fitur: Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
* Fitur: Footer admin: mengganti teks default WordPress dengan Security Plugin WordPress · Dibuat oleh Danar Mubarak · danar.id

= 1.5.2 =
* Perbaikan: Hapus 'Situs pengembang' dari plugin row meta, simpan 'Repositori GitHub'
* Perbaikan: Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
* Perbaikan: Filter admin_footer_text mengganti 'Thank you for creating with WordPress...' dengan teks kustom
* Perbaikan: Filter update_footer dikosongkan untuk menghilangkan 'Version 7.2' di footer kanan

= 1.5.1 =
* Perbaikan: Hapus link 'Situs pengembang' di plugin row meta, simpan 'Repositori GitHub'
* Perbaikan: Footer dasbor: 'Danar Mubarak' jadi teks biasa, 'danar.id' tetap link
* Perbaikan: Tambah filter admin_footer untuk mengganti teks default WordPress 'Thank you for creating with WordPress.Version 7.2'
* Perbaikan: Tambah pengecekan plugin_lock_enabled pada deaktivasi agar tidak bisa dinonaktifkan jika aktif

= 1.5.0 =
* Fitur: Tambah ekspor log ke CSV/JSON via AJAX dengan download otomatis di dasbor
* Fitur: Integrasi reCAPTCHA v2 pada formulir login (site key + secret key + verifikasi server-side)
* Fitur: Geolokasi IP otomatis via ip-api.com (country/city) saat geo_lookup diaktifkan
* Fitur: Notifikasi email admin saat login berhasil (notify_success_login dengan throttle)
* Fitur: Webhook notifikasi (webhook_url) untuk kejadian kritis (login gagal/sukses, blokir, blacklist)
* Fitur: Perlindungan domain (domain_allowed + allowed_domain) mencegah aktivasi di host salah
* Fitur: Kunci plugin (plugin_lock_enabled) mencegah non-aktifan via UI
* Fitur: Tambah kolom country/city di tabel logs untuk mendukung geolokasi
* Fitur: Perbaiki verifikasi slug login dan penanganan error reCAPTCHA
* Fitur: Update UI settings.php dengan field-field baru

= 1.3.1 =
* Perbaikan: Normalisasi slug sebelum pengecekan URL terpakai agar varian tanda hubung ganda tidak menabrak halaman yang sudah ada.
* Perbaikan: Buka blokir satu akun tidak lagi ikut menghapus blokir seluruh IP, dan cache blacklist dibersihkan setelah pembersihan data.
* Perbaikan: Modal detail plugin tidak menawarkan tautan unduhan saat aset rilis tidak valid, serta cache updater dibersihkan saat uninstall.
* Perbaikan: Pencarian panel admin membatalkan timer tertunda dan mengabaikan respons lama agar data tidak tertimpa.

= 1.3.0 =
* Fitur: Tambahkan pemeriksa update otomatis via GitHub Releases dengan notifikasi di halaman Plugins dan dasbor plugin.
* Fitur: Tambahkan workflow GitHub Actions untuk membangun ZIP plugin dan membuat release otomatis.
* Fitur: Migrasikan skrip admin ke TypeScript dengan build tsc dan verifikasi tipe di CI.

= 1.2.2 =
* Perubahan: Tambahkan git hook dan skrip yang otomatis menaikkan versi plugin serta memperbarui CHANGELOG.md, readme.txt, header plugin, dan README.md pada setiap commit.
* Perubahan: Tambahkan validasi format Conventional Commits dan pemetaan versi otomatis untuk setiap commit.

= 1.2.1 =
* Perbaikan: pembersihan otomatis tidak lagi menghapus baris yang masih menopang blokir aktif ketika durasi lockout lebih panjang daripada retensi log.
* Perbaikan: login yang berhasil kini dicatat dan ikut dihitung pada kartu "Percobaan Hari Ini" serta grafik tujuh hari; baris penanda lockout tidak lagi dihitung sebagai percobaan login.
* Perbaikan: menambahkan IP ke whitelist sekaligus menghapus entri blacklist-nya, sehingga kedua daftar tidak lagi bertentangan. Perubahan ini dicatat di log aktivitas.
* Perbaikan: cache blacklist dibersihkan setiap kali entri ditambah atau dihapus, jadi keputusan blokir dalam satu permintaan tetap akurat.
* Perbaikan: jadwal pembersihan harian dipasang ulang otomatis bila hilang setelah migrasi atau pemulihan basis data.
* Perbaikan: percobaan login tanpa nama pengguna tidak lagi membuat baris lockout yang tidak pernah berlaku.
* Perbaikan: durasi blacklist manual dibatasi maksimal 10 tahun agar tanggal kedaluwarsa tidak meluap.
* Perbaikan: pratinjau URL login di tab Pengaturan memakai aturan slug yang sama dengan server.
* Perbaikan: kegagalan menyimpan entri blacklist kini dilaporkan sebagai pesan galat, bukan sukses palsu.

= 1.2.0 =
* Fitur baru: URL login kustom. Ganti `wp-login.php` dengan slug rahasia pilihan Anda.
* `wp-login.php` ditutup (404) untuk pengunjung anonim saat fitur aktif.
* Alias admin `/admin`, `/dashboard`, `/login`, dan `/wp-admin` juga 404 untuk pengunjung anonim agar slug tidak bocor; `/wp-admin/admin-ajax.php` dan `/wp-admin/admin-post.php` tetap terbuka.
* Tautan lama untuk reset kata sandi, pendaftaran, dan konfirmasi tetap diarahkan ke URL baru.
* Validasi slug: hanya huruf kecil, angka, dan tanda hubung; menolak kata sistem dan bentrok dengan halaman/pos yang ada.
* Perbaikan: layar login kustom tidak lagi menampilkan peringatan PHP di kolom nama pengguna, kelas `body` sudah benar, dan `action=checkemail` tanpa parameter dialihkan ke formulir login.
* Perbaikan: sisa waktu blokir tidak lagi tampil sebagai "1 jam 60 menit".
* Perbaikan: input formulir yang tidak valid (misalnya array) tidak lagi memicu peringatan PHP atau menimpa pengaturan yang tersimpan.
* Perbaikan: notifikasi email hanya ditandai terkirim setelah alamat email admin terbukti valid.
* Pengaturan URL login dicatat di log aktivitas.

= 1.1.0 =
* Nama plugin menjadi Security Plugin WordPress dengan folder `security-plugin-wordpress`.
* Penulis dan tautan resmi: Danar Mubarak (https://danar.id).
* Kredit pengembang di footer dasbor dan kartu Tentang di tab Pengaturan.
* Ikon plugin SVG tersedia di folder `store-assets`.

= 1.0.1 =
* Perbaikan kompatibilitas database: sisa waktu blokir dan daftar IP diblokir kini dihitung di PHP, sehingga lockout juga bekerja pada instalasi yang memakai lapisan kompatibilitas SQLite.

= 1.0.0 =
* Rilis pertama: pembatas percobaan, lockout, blacklist, whitelist, log, statistik, dan dasbor AJAX.
