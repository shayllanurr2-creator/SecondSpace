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
3. Salin `hosting-config.example.php` menjadi `hosting-config.php`, isi pengaturan database dan kredensial admin yang unik (password admin minimal 12 karakter). Jangan unggah file konfigurasi contoh sebagai file aktif atau commit `hosting-config.php`.
4. Unggah file aplikasi dan aset ke folder `htdocs` menggunakan FTP atau File Manager. Unggah `.htaccess` dan `hosting-config.php` juga. Jangan unggah `Dockerfile` atau `railway.toml`.
5. Buka subdomain melalui HTTPS. Aplikasi akan membuat tabel saat pertama kali terhubung; jika host database menolak perubahan skema otomatis, impor `schema.sql` melalui phpMyAdmin dari panel hosting.

`hosting-config.php` dikecualikan dari Git dan akses HTTP-nya ditolak oleh `.htaccess`. Jangan membagikan kredensial database/admin. Isi `app_url` dengan URL HTTPS situs yang benar; dashboard admin menggunakannya untuk membuat tautan reset. Admin wajib memverifikasi pemohon lewat jalur tepercaya sebelum membantu mengganti password. Buat cadangan database secara berkala dari panel hosting.

## Akun pengguna

Alamat utama (`/` atau `/index.php`) meminta pengguna masuk. Pengguna baru dapat membuat akun di `/register.php`; setelah akun terdaftar, masuk melalui `/login.php` untuk membuka marketplace. Formulir pendaftaran mengumpulkan nama, email, kampus/universitas asal, kota/area, tahun masuk, dan password. Profil di beranda dapat diedit; perubahan disimpan ke database dan digunakan untuk identitas penjual pada barang baru. Password disimpan sebagai hash, sesi memakai cookie `HttpOnly`, dan formulir menggunakan token CSRF. Password akun minimal 12 karakter (maksimal 72 byte).

Menu **Pesan** membuka halaman percakapan khusus di `/messages.php`, tempat pengguna dapat memilih chat, mengirim pesan atau foto, melaporkan akun/foto, dan menandai transaksi selesai.

Menu **Profil saya** membuka halaman `/profile.php` untuk melihat data akun, barang yang dipasang, dan riwayat transaksi, serta memperbarui informasi profil tanpa modal melayang.

Jika lupa password, pilih **Lupa password?**, kirim permintaan kepada admin menggunakan email akun (hanya untuk mencocokkan akun; tidak ada email yang dikirim), lalu simpan kode akses yang ditampilkan. Admin meninjau permintaan di dashboard dan memverifikasi identitas lewat jalur tepercaya. Setelah admin menyetujui, masukkan kode akses yang sama di halaman lupa password untuk langsung membuat password baru. Kode reset hanya aktif setelah disetujui dan berlaku 20 menit.

Filter lokasi beranda memilih salah satu dari 38 provinsi Indonesia; memilih provinsi mencakup barang dari semua kampus di provinsi tersebut. Saat memasang barang, semua kolom wajib diisi, termasuk foto, nama kampus, provinsi, dan lokasi COD. Nama kampus otomatis diisi dari profil penjual bila tersedia, dan tampil di kartu beranda serta detail barang. Formulir daftar juga menandai semua kolom wajib. Tombol **Lihat/Sembunyikan** tersedia pada password login dan pendaftaran.

Barang baru yang dipasang anggota berstatus menunggu persetujuan dan belum tampil di Jelajahi atau bisa di-chat. Admin dapat memeriksanya di **Persetujuan barang** pada dashboard, lalu menyetujui untuk menerbitkan atau menolak dengan alasan (maksimal 500 karakter). Status dan alasan penolakan ditampilkan pada profil pemilik.

Chat tersedia untuk barang yang dipasang oleh akun terdaftar setelah fitur listing aktif. Pesan teks dan foto JPEG/PNG/WebP (maksimal 2 MB) disimpan untuk pembeli dan penjual. Satu pihak dapat menandai transaksi selesai; chat untuk barang itu ditutup bagi kedua pihak, status barang menjadi terjual, dan transaksi tercatat di riwayat pembelian pembeli serta riwayat penjualan penjual. Setelah transaksi selesai, pembeli dapat memberi rating 1–5 kepada penjual melalui chat, tab **Riwayat transaksi**, atau tautan **Tambahkan ulasan** di detail barang/profil penjual; rating tampil di profil dan kartu barang. Dari profil publik penjual, pembeli dapat mengirim rating untuk transaksi selesai yang belum dinilai. Barang terjual ditandai pada daftar barang di profil penjual. Pengguna dapat melaporkan akun atau foto chat, yang bisa ditinjau admin pada bagian **Laporan keamanan**.

## Dashboard admin

Atur kredensial admin pada konfigurasi environment Apache sebelum memulai ulang Apache. Buka `C:\xampp\apache\conf\httpd.conf` dan tambahkan nilai rahasia milikmu. Di InfinityFree, atur `admin_username` dan `admin_password` di `hosting-config.php`:

```apache
SetEnv SECONDSPACE_ADMIN_USER "admin"
SetEnv SECONDSPACE_ADMIN_PASSWORD "GantiDenganPasswordKuat12!"
```

Gunakan username dan password unik milikmu; password wajib minimal 12 karakter. Mulai ulang Apache setelah mengubah kredensial, lalu buka `http://localhost/secondspace/admin.php` untuk masuk ke dashboard. Setelah masuk, navigasikan halaman **Ringkasan**, **Persetujuan barang**, **Reset password**, **Kelola barang**, **Aktivitas**, dan **Laporan keamanan** melalui menu samping. Di **Reset password**, verifikasi identitas pemohon lewat jalur tepercaya sebelum menyetujui. Pemohon kemudian dapat menggunakan kode akses yang diberikan saat mengajukan untuk langsung mengganti password; kode hanya aktif selama 20 menit setelah persetujuan. Setiap kartu statistik di Ringkasan juga dapat dibuka untuk melihat daftar barang, kategori, area COD, ulasan barang dan penjual, pengguna, transaksi, laporan keamanan, atau barang yang menunggu persetujuan. Halaman persetujuan menampilkan barang baru dan mewajibkan alasan saat menolak; halaman kelola barang menyediakan pencarian dan aksi hapus. Daftar barang, pengguna, dan transaksi dibatasi hingga 200 entri terbaru; semua ulasan ditampilkan, sementara kategori dan area menampilkan agregat yang tersedia. Waktu pada dashboard dan profil ditampilkan dalam WIB, sementara waktu pesan mengikuti zona waktu perangkat pengguna; timestamp disimpan sebagai UTC. Aktivitas menampilkan akun yang terdaftar dan laporan transaksi dari pengguna. Pengguna dapat melaporkan transaksi selesai lewat tombol di chat barang; laporan ini adalah klaim pengguna, bukan konfirmasi pembayaran otomatis. Sesi memakai cookie `HttpOnly` dan perlindungan CSRF. Untuk hosting publik, gunakan HTTPS dan tambahkan autentikasi akun admin yang sesuai sebelum membuka dashboard ke internet.

Database aktif adalah MySQL/MariaDB XAMPP yang dikonfigurasi melalui phpMyAdmin. `schema.sql` berisi skema MySQL yang dapat diimpor secara manual. Database SQLite dari versi sebelumnya tidak dipindahkan otomatis; jika ada data lama yang perlu dipertahankan, ekspor/impor data tersebut sebelum menghapus berkas database lama.

## API

- `GET /api.php?resource=health` — cek koneksi database.
- `GET /api.php?resource=products` — daftar barang katalog lama. Filter opsional: `q`, `category`, `location`, `max_price`, `sort` (`recent`, `popular`, `price_low`, `price_high`), `limit` (1–100), dan `offset`. POST ke resource ini tidak tersedia; barang pengguna harus diajukan melalui `listings` agar menunggu persetujuan admin.
- `GET /api.php?resource=products&id=1` — detail barang.
- `POST /api.php?resource=transactions` — mencatat laporan transaksi selesai untuk pengguna yang sedang masuk. Kirim JSON `product_name`, `seller`, `amount`, dan `location` serta header `X-CSRF-Token` dari sesi. Catatan tersimpan di MySQL/MariaDB dan tampil pada aktivitas dashboard admin.
- `GET /api.php?resource=listings` dan `POST /api.php?resource=listings` — daftar barang anggota dan memasang barang baru (POST memerlukan sesi login, CSRF, semua detail barang serta foto JPEG/PNG/WebP maksimal 2 MB).
- `GET/POST /api.php?resource=conversations` — melihat inbox atau memulai chat menggunakan `listing_id`. POST dengan `action: "complete"` dan `conversation_id` menutup semua chat untuk barang tersebut.
- `GET/POST /api.php?resource=messages&conversation_id=ID` — mengambil dan mengirim pesan untuk peserta chat. Foto dikirim sebagai data URL.
- `POST /api.php?resource=reports` — melaporkan akun atau foto dalam percakapan; laporan ditinjau di dashboard admin.

Kategori, kondisi, dan lokasi API mengikuti pilihan yang tersedia pada formulir aplikasi. Endpoint lama `products` belum memiliki autentikasi/otorisasi penjual; endpoint marketplace anggota, chat, dan laporan menggunakan sesi login serta CSRF. Sebelum menerima data publik di produksi, tinjau seluruh endpoint lama dan tambahkan perlindungan serta moderasi yang sesuai.