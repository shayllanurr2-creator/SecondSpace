# SecondSpace

## Menjalankan aplikasi dengan PHP

API memerlukan PHP dengan ekstensi `PDO_MySQL` aktif. Untuk menghubungkan aplikasi ke MySQL/MariaDB XAMPP:

1. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Buka `http://localhost/phpmyadmin`. Jika database `secondspace` belum ada, pilih **New** lalu buat dengan collation `utf8mb4_unicode_ci`; jika sudah ada, pilih database tersebut.
3. Pilih database `secondspace`, buka tab **Import**, pilih file `schema.sql` dari folder proyek, lalu klik **Import**.
4. Jika MySQL memakai username/password selain default XAMPP (`root` tanpa password), atur environment di `C:\xampp\apache\conf\httpd.conf`, kemudian restart Apache:

```apache
SetEnv SECONDSPACE_DB_HOST "127.0.0.1"
SetEnv SECONDSPACE_DB_PORT "3306"
SetEnv SECONDSPACE_DB_NAME "secondspace"
SetEnv SECONDSPACE_DB_USER "root"
SetEnv SECONDSPACE_DB_PASSWORD ""
```

Variabel koneksi juga dapat disetel sebagai environment Apache. Aplikasi memakai nilai di atas sebagai default; database harus sudah dibuat, sedangkan tabel akan dipastikan tersedia otomatis saat aplikasi diakses.

Kemudian, dari folder proyek, jalankan:

```powershell
.\start-secondspace.bat
```

Letakkan folder proyek sebagai `C:\xampp\htdocs\SecondSpace`, lalu jalankan Apache dari XAMPP Control Panel. Buka `http://localhost/SecondSpace/`; alamat ini tidak memakai port `8000`. Skrip `start-secondspace.bat` akan memeriksa aplikasi di alamat tersebut dan membukanya setelah Apache aktif.

## Deploy gratis di InfinityFree

InfinityFree menyediakan hosting PHP/MySQL gratis tanpa masa uji coba. Batas dan ketersediaan layanan mengikuti kebijakan InfinityFree dan dapat berubah; layanan gratis tidak menjamin uptime atau pencadangan data.

1. Buat akun hosting dan subdomain di InfinityFree, lalu aktifkan SSL untuk subdomain.
2. Buat database MySQL dari panel hosting. Catat hostname, nama database, username, dan password persis seperti yang ditampilkan panel.
3. Salin `hosting-config.example.php` menjadi `hosting-config.php`, isi pengaturan database dan kredensial admin yang unik (password admin minimal 12 karakter). Isi `app_url` dengan URL HTTPS situs untuk tautan reset yang dibuat admin. Jangan unggah file konfigurasi contoh sebagai file aktif atau commit `hosting-config.php`.
4. Unggah file aplikasi dan aset ke folder `htdocs` menggunakan FTP atau File Manager. Unggah `.htaccess` dan `hosting-config.php` juga. Jangan unggah `Dockerfile` atau `railway.toml`.
5. Buka subdomain melalui HTTPS. Aplikasi akan membuat tabel saat pertama kali terhubung; jika host database menolak perubahan skema otomatis, impor `schema.sql` melalui phpMyAdmin dari panel hosting.

`hosting-config.php` dikecualikan dari Git dan akses HTTP-nya ditolak oleh `.htaccess`. Jangan membagikan kredensial database atau admin. Buat cadangan database secara berkala dari panel hosting.

## Akun pengguna

Beranda (`/` atau `/index.php`) dan keranjang dapat digunakan tanpa masuk; isi keranjang disimpan di browser. Login diperlukan untuk checkout COD, chat, profil, dan memasang barang. Pengguna baru dapat membuat akun di `/register.php` dan masuk melalui `/login.php`. Formulir pendaftaran mengumpulkan nama, email, NIM, kampus/universitas asal, kota/area, tahun masuk, dan password. NIM disimpan sebagai pengenal unik, tidak ditampilkan ke publik, dan dapat dilihat admin. Password disimpan sebagai hash, sesi memakai cookie `HttpOnly`, dan formulir menggunakan token CSRF. Password akun minimal 12 karakter (maksimal 72 byte).

Fitur Profil dan Pesan telah dihapus dari aplikasi. Data akun yang diperlukan untuk login, pendaftaran, dan informasi kampus tetap digunakan; penghapusan fitur ini tidak menghapus data historis dari database hosting.

Jika lupa password, pilih **Lupa password?**, lalu masukkan email dan NIM yang terdaftar. Permintaan hanya masuk ke dashboard admin jika keduanya cocok. Setelah admin menyetujui permintaan, masukkan kode akses yang ditampilkan untuk membuat password baru; kode reset berlaku 20 menit setelah persetujuan. Admin perlu memverifikasi dan mengisi NIM akun lama melalui halaman **Pengguna terdaftar** sebelum pemiliknya dapat meminta reset.

Filter lokasi beranda memilih salah satu dari 38 provinsi Indonesia; memilih provinsi mencakup barang dari semua kampus di provinsi tersebut. Saat memasang barang melalui API, semua detail barang dan foto wajib disertakan. Tombol **Lihat/Sembunyikan** tersedia pada password login dan pendaftaran.

Barang baru yang dipasang anggota berstatus menunggu persetujuan dan belum tampil di Jelajahi. Admin dapat memeriksanya di **Persetujuan barang** pada dashboard, lalu menyetujui untuk menerbitkan atau menolak dengan alasan (maksimal 500 karakter). Status dan alasan penolakan dapat dilihat admin di dashboard.

## Dashboard admin

Atur kredensial admin pada konfigurasi environment Apache sebelum memulai ulang Apache. Buka `C:\xampp\apache\conf\httpd.conf` dan tambahkan nilai rahasia milikmu. Di InfinityFree, atur `admin_username` dan `admin_password` di `hosting-config.php`:

```apache
SetEnv SECONDSPACE_ADMIN_USER "admin"
SetEnv SECONDSPACE_ADMIN_PASSWORD "GantiDenganPasswordKuat12!"
```

Gunakan username dan password unik milikmu; password wajib minimal 12 karakter. Mulai ulang Apache setelah mengubah kredensial, lalu buka `http://localhost/secondspace/admin.php` untuk masuk ke dashboard. Setelah masuk, navigasikan halaman **Ringkasan**, **Persetujuan barang**, **Reset password**, **Kelola barang**, **Aktivitas**, dan **Ulasan** melalui menu samping. Di **Reset password**, verifikasi identitas pemohon melalui jalur tepercaya sebelum menyetujui. Pemohon kemudian dapat menggunakan kode akses yang diberikan saat mengajukan untuk langsung mengganti password; kode hanya aktif selama 20 menit setelah persetujuan. Kartu statistik di Ringkasan dapat dibuka untuk melihat daftar barang, kategori, area COD, ulasan katalog dan transaksi, pengguna, transaksi, atau barang yang menunggu persetujuan. Halaman persetujuan menampilkan barang baru dan mewajibkan alasan saat menolak; halaman kelola barang menyediakan pencarian dan aksi hapus. Semua daftar di dashboard menampilkan seluruh entri tanpa batas jumlah baris. Waktu pada dashboard ditampilkan dalam WIB; timestamp disimpan sebagai UTC. Aktivitas menampilkan akun yang terdaftar dan transaksi COD dari pengguna. Sesi memakai cookie `HttpOnly` dan perlindungan CSRF. Untuk hosting publik, gunakan HTTPS dan tambahkan autentikasi akun admin yang sesuai sebelum membuka dashboard ke internet.

Database aktif adalah MySQL/MariaDB XAMPP yang dikonfigurasi melalui phpMyAdmin. `schema.sql` berisi skema MySQL yang dapat diimpor secara manual. Database SQLite dari versi sebelumnya tidak dipindahkan otomatis; jika ada data lama yang perlu dipertahankan, ekspor/impor data tersebut sebelum menghapus berkas database lama.

## API

- `GET /api.php?resource=health` — cek koneksi database.
- `GET /api.php?resource=products` — daftar barang katalog lama. Filter opsional: `q`, `category`, `location`, `max_price`, `sort` (`recent`, `popular`, `price_low`, `price_high`), `limit` (1–100), dan `offset`. POST ke resource ini tidak tersedia; barang pengguna harus diajukan melalui `listings` agar menunggu persetujuan admin.
- `GET /api.php?resource=products&id=1` — detail barang.
- `GET /api.php?resource=transactions` — melihat riwayat pembelian dan penjualan pengguna yang sedang masuk.
- `POST /api.php?resource=transactions` — membuat pesanan COD untuk barang marketplace yang tersedia. Kirim JSON `listing_ids` (array ID barang) dan header `X-CSRF-Token`. Barang akan dicadangkan sampai transaksi dibatalkan atau selesai.
- `PUT /api.php?resource=transactions&id=123` — kirim JSON `{"action":"confirm"}` untuk mengonfirmasi serah-terima atau `{"action":"cancel"}` untuk membatalkan pesanan. Pembeli dan penjual masing-masing harus mengonfirmasi agar transaksi selesai; pembatalan membuat barang tersedia kembali.
- `POST /api.php?resource=transaction_reviews` — pembeli dapat mengulas transaksi selesai satu kali. Kirim JSON `transaction_id`, `rating` (1–5), dan `review` (1–500 karakter), beserta header `X-CSRF-Token`. Ulasan diteruskan ke riwayat pembeli/penjual dan dashboard admin.
- `GET /api.php?resource=listings` dan `POST /api.php?resource=listings` — daftar barang anggota dan memasang barang baru (POST memerlukan sesi login dan CSRF; formulir Jual Barang meminta foto JPEG/PNG/WebP maksimal 2 MB, nama, kategori, kondisi, harga, provinsi, lokasi COD, dan deskripsi. Kampus penjual diambil dari akun yang sedang masuk. Barang baru menunggu persetujuan admin sebelum tampil).

Kategori, kondisi, dan lokasi API mengikuti pilihan yang tersedia pada aplikasi. Endpoint lama `products` belum memiliki autentikasi/otorisasi penjual; endpoint marketplace anggota menggunakan sesi login serta CSRF. Sebelum menerima data publik di produksi, tinjau seluruh endpoint lama dan tambahkan perlindungan serta moderasi yang sesuai.