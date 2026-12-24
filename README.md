# PixelKit

PixelKit adalah starter kit Laravel 13 untuk PHP 8.3 ke atas. Buat menu beserta tabelnya, atur hak akses hingga tingkat kolom, dan terbitkan halaman dari data yang sama melalui panel admin.

Antarmuka berbahasa Indonesia menggunakan Blade, Tailwind CSS 4, Vite, Font Awesome Free 7, dan Plus Jakarta Sans. Semua aset tampilan disajikan secara lokal.

[Instalasi Windows](#memulai-proyek-di-windows) · [Instalasi Composer](#memulai-dengan-composer) · [Demo PixelKit](#demo-pixelkit) · [Galeri fitur](#galeri-fitur) · [Panduan penggunaan](#akses-dan-pengaturan)

[![Dashboard PixelKit menampilkan jumlah pengguna, role, administrator, pengguna terbaru, dan status situs](resources/screenshots/dashboard.png)](resources/screenshots/dashboard.png)

## Memulai proyek di Windows

Buka PowerShell di folder proyek yang berisi `artisan`. Pastikan PHP 8.3+, Node.js 24, dan npm tersedia di PATH. Proses pertama memerlukan internet untuk mengunduh paket.

```powershell
.\local.cmd setup
.\local.cmd admin:create admin@example.test --generate
.\local.cmd
```

Ganti alamat email dengan alamat yang diinginkan. Perintah kedua menampilkan kata sandi acak satu kali. Simpan kata sandi, masuk lewat [halaman login](http://127.0.0.1:8013/login), lalu ubah di **Profil saya**. Untuk menentukan kata sandi di terminal, hilangkan opsi `--generate`. Perintah ini hanya bisa membuat akun baru.

Buka [beranda](http://127.0.0.1:8013). Selanjutnya, cukup jalankan `.\local.cmd`. Tekan Ctrl+C untuk menghentikan server. Jika port dipakai proyek lain, jalankan `.\local.cmd serve --port=8014`.

`local.cmd` mengaktifkan PDO SQLite untuk proses ini jika ekstensi sudah terpasang tetapi belum aktif. Perintah setup memakai Composer di `storage/framework/composer.phar` bila tersedia dalam paket ZIP. Jika tidak ada, perintah tersebut menggunakan Composer 2 dari PATH. File konfigurasi dan akun dari salinan lokal tidak disertakan dalam template.

## Memulai dengan Composer

Gunakan Composer 2 terkini, Node.js 24, dan PHP dengan dukungan PDO SQLite. Jika proyek memakai MySQL, salin `.env.example` menjadi `.env` dan isi konfigurasi DB sebelum menjalankan setup. Siapkan database kosong terlebih dahulu.

```sh
composer run setup
php artisan admin:create admin@example.test --generate
php artisan serve --port=8013
```

Setup memasang paket PHP, menyalin contoh konfigurasi bila perlu, membuat kunci jika kosong, menjalankan migrasi, menginstal paket npm, dan membangun aset. Migrasi menyediakan role dan pengaturan awal.

## Membuat admin lewat seeder

`DatabaseSeeder` menjalankan `AdminSeeder`. Setelah migrasi, jalankan `.\local.cmd db:seed` di Windows atau `php artisan db:seed`. Untuk menjalankan seeder admin saja, gunakan `php artisan db:seed --class=AdminSeeder`.

Di lingkungan lokal yang belum memiliki admin, seeder memakai `admin@example.test` dan menampilkan kata sandi acak satu kali di terminal. Untuk memilih akun sendiri, isi `ADMIN_NAME`, `ADMIN_EMAIL`, dan `ADMIN_PASSWORD` di `.env`. Terapkan ulang cache konfigurasi jika digunakan. Di luar lingkungan lokal dan pengujian, email serta kata sandi wajib diatur untuk membuat admin baru. Gunakan kata sandi khusus instalasi sepanjang 8–72 karakter.

Menjalankan ulang seeder tidak mengganti nama atau kata sandi admin yang sudah terdaftar. Jika email belum diatur dan sudah ada admin, seeder melewati pembuatan akun. Email milik pengguna non-admin akan ditolak. Hapus kata sandi awal dari konfigurasi setelah akun aktif.

## Demo PixelKit

Untuk mencoba aplikasi dengan data yang sama seperti di galeri, jalankan perintah berikut setelah setup di Windows.

```powershell
.\local.cmd demo
```

Pintasan ini membuat database SQLite terpisah di `database/pixelkit-demo.sqlite`, menjalankan migrasi dan `DemoSeeder`, lalu membuka server lokal di port 8014. Konfigurasi `.env` project utama tetap sama. Buka [halaman masuk](http://127.0.0.1:8014/login) untuk mencoba panel atau [Katalog kelas](http://127.0.0.1:8014/p/katalog-kelas) untuk melihat halaman publik.

**Simpan kata sandi saat pertama kali menjalankan demo.** Terminal menampilkan satu akun per role dengan kata sandi acak. Gunakan akun Dara Putri untuk melihat dashboard seperti di galeri.

| Role | Nama | Email |
| --- | --- | --- |
| Admin | Dara Putri | `dara.putri@example.test` |
| Member | Aditya Wijaya | `aditya.wijaya@example.test` |
| Editor | Sinta Laras | `sinta.laras@example.test` |
| Kontributor | Rama Saputra | `rama.saputra@example.test` |

Demo berisi 18 pengguna, 4 role, menu Kelas, Kategori, dan Artikel, 5 kategori, 8 kelas, dan 4 halaman. Katalog menampilkan 6 kelas berstatus Terbit. Dua kelas lainnya tetap berupa draf. Menjalankan ulang demo mempertahankan data dan kata sandi.

Untuk menjalankan seeder langsung dengan Artisan, gunakan database demo kosong yang sudah dimigrasikan. Jalankan sebelum membuat akun atau menjalankan `AdminSeeder`. Seeder memeriksa data yang sudah ada untuk mencegah pencampuran data demo dengan data project.

```sh
php artisan db:seed --class=DemoSeeder
```

## Galeri fitur

Gambar berikut memakai data [demo PixelKit](#demo-pixelkit). Klik gambar untuk melihat ukuran penuh.

### Pengguna dan hak akses

Admin dapat mencari pengguna, menyaring daftar berdasarkan role, dan menentukan siapa yang boleh melihat, menambah, mengedit, atau menghapus data. Pada contoh ini, Member dapat melihat semua kelas dan hanya dapat mengedit kelas miliknya.

| Manajemen pengguna | Hak akses per menu |
| --- | --- |
| [![Daftar pengguna dengan pencarian dan filter role](resources/screenshots/pengguna.png)](resources/screenshots/pengguna.png) | [![Izin Member untuk setiap menu dengan cakupan Semua data dan Data sendiri](resources/screenshots/hak-akses-role.png)](resources/screenshots/hak-akses-role.png) |

### Menu dan data

Menambahkan menu Kelas membuat tabel untuk menyimpan data kelas. Kolom Kategori dan Pengajar mengambil nilai dari relasi sehingga daftar menampilkan nama yang mudah dibaca.

| Manajemen menu | Data kelas |
| --- | --- |
| [![Pengaturan urutan, ikon, alamat, dan status menu di panel admin](resources/screenshots/manajemen-menu.png)](resources/screenshots/manajemen-menu.png) | [![Daftar kelas dengan kategori, level, durasi, pengajar, dan status publikasi](resources/screenshots/data-kelas.png)](resources/screenshots/data-kelas.png) |

### Struktur tabel dan izin kolom

Kolom berlabel **Kategori** disimpan sebagai `category_id` dan terhubung ke menu Kategori. Pada role Member, kolom **Pengajar** hanya bisa dibaca dan **Catatan internal** disembunyikan.

| Pengaturan tabel | Hak akses per kolom |
| --- | --- |
| [![Pengaturan nama tabel courses, label kolom, nama kolom database, dan sumber relasi Kategori](resources/screenshots/pengaturan-tabel.png)](resources/screenshots/pengaturan-tabel.png) | [![Pilihan Lihat dan edit, Hanya lihat, atau Sembunyikan untuk tiap kolom menu Kelas](resources/screenshots/hak-akses-kolom.png)](resources/screenshots/hak-akses-kolom.png) |

### Dari Page Generator ke katalog publik

Pilih menu Kelas sebagai sumber, susun urutan kolom, lalu batasi hasil ke kelas berstatus **Terbit**. Katalog menampilkan tiga kartu per halaman, pencarian, dan tombol untuk membuka detail kelas.

| Editor Page Generator | Hasil halaman publik |
| --- | --- |
| [![Editor halaman dengan sumber data Kelas, tata letak kartu, dan pilihan kolom](resources/screenshots/page-generator.png)](resources/screenshots/page-generator.png) | [![Katalog kelas dengan pencarian, kartu kelas, tombol Lihat kelas, dan navigasi halaman](resources/screenshots/katalog-kelas.png)](resources/screenshots/katalog-kelas.png) |

### Identitas dan beranda

Ubah nama, logo, favicon, dan warna utama di Pengaturan situs. Pada contoh ini, beranda bawaan tetap aktif dan pengunjung dapat membuka katalog melalui navigasi utama.

| Pengaturan situs | Beranda PixelKit |
| --- | --- |
| [![Pengaturan identitas PixelKit, pendaftaran akun, dan landing page](resources/screenshots/pengaturan-situs.png)](resources/screenshots/pengaturan-situs.png) | [![Beranda PixelKit dengan navigasi Katalog kelas dan tombol Masuk serta Daftar](resources/screenshots/beranda.png)](resources/screenshots/beranda.png) |

## Akses dan pengaturan

| Menu | Fungsi |
| --- | --- |
| Dashboard | Ringkasan jumlah pengguna, role, admin, dan status situs untuk Admin. Pengguna lain melihat ringkasan akun pribadi. |
| Pengguna | Cari berdasarkan nama atau email, filter role, tambah, ubah, dan hapus akun. |
| Role & akses | Tambah, edit, hapus role dan atur izin tiap menu. |
| Manajemen menu | Kelola navigasi, ikon Font Awesome, pengaturan tabel, dan izin tiap role. |
| Page Generator | Susun halaman dari teks dan data menu. Simpan sebagai draf, lihat pratinjau, atau terbitkan. |
| Pengaturan situs | Atur identitas, akses, beranda, kontak, footer, dan pengindeksan situs. |
| Profil saya | Lihat profil dan ubah kata sandi menggunakan kata sandi lama. |

- **Admin** memiliki akses penuh yang terkunci. Setiap pengguna dilarang menghapus akunnya sendiri atau mengubah role sendiri.
- **Member** diberikan otomatis untuk setiap pendaftaran publik. Hanya Admin yang dapat mengatur izin Member. Kedua role bawaan tidak dapat dihapus atau diganti namanya. Pindahkan semua pengguna dari role tambahan sebelum menghapusnya.
- Pendaftaran dan landing page aktif secara default. Saat pendaftaran ditutup, GET dan POST ke `/register` menghasilkan 404 bagi tamu. Admin tetap dapat membuat akun.
- Saat landing page dimatikan, `/` mengarahkan tamu ke `/login` dan pengguna yang sudah masuk ke Dashboard atau menu pertama yang diizinkan. Jika semua akses dicabut, pengguna tetap bisa keluar dari halaman **Belum ada akses**.

### Membuat halaman

1. Buka **Page Generator → Buat halaman**. Isi judul, alamat, dan ringkasan. Halaman baru dimulai sebagai draf untuk pengguna yang sudah masuk.
2. Pilih tema, posisi judul, lebar konten, dan warna aksen. Kolom warna yang kosong mengikuti warna situs. Untuk menambahkan tombol, isi teks dan alamat tujuan seperti `/p/kontak` atau tautan HTTPS.
3. Tambahkan hingga 12 bagian. Gunakan **Tambah teks** untuk menulis dengan editor atau **Tambah data menu** untuk memilih sebuah tabel. Gunakan panah untuk mengubah urutan bagian dan kolom.
4. Untuk katalog, misalnya, pilih menu Produk, centang foto, nama dan harga jual, lalu pilih **Kartu**. Pilihan lain adalah daftar dan tabel. Atur urutan dan jumlah data dari 1 hingga 60 per bagian. **Pilih data** menyediakan pencarian berdasarkan kolom utama. Kosongkan daftar ID agar data baru ikut tampil sesuai urutan dan batas jumlah.
5. Tekan **Pratinjau** untuk melihat perubahan sebelum menyimpan. Pilih **Terbit** lalu **Simpan halaman** agar alamat seperti `/p/katalog` bisa dibuka. Centang opsi navigasi jika tautannya perlu muncul di header situs.

Halaman untuk pengguna yang sudah masuk memeriksa izin menu, kolom, relasi dan cakupan **Data sendiri** setiap kali dibuka. Teks yang ditulis langsung pada halaman bisa dilihat oleh seluruh audiens halaman tersebut.

Hanya Admin dapat mengelola halaman **Publik**. Dengan menerbitkannya, Admin mengizinkan siapa saja melihat data dan gambar yang dipilih dari semua pemilik. Batasi ID untuk kurasi manual. Generator mengecualikan kolom khusus Admin, kolom yang disembunyikan dari satu role atau lebih, email, `user_id` dan relasi ke akun pengguna. Dokumen baru dapat diunduh setelah kolomnya dipilih di **Tombol aksi**. Tautan detail, gambar dan unduhan memeriksa kembali cakupan data saat dibuka.

#### Pengaturan lanjutan Page Generator

- **Urutan dan tata letak**. Seret pegangan di kiri atas bagian atau gunakan panah. Pada **Tampilan data**, atur jumlah kolom kartu, jarak, ukuran gambar, dan posisi konten. Jumlah kolom menyesuaikan lebar layar.
- **Filter, pencarian & halaman**. Tambahkan hingga tiga syarat yang harus terpenuhi bersama, misalnya Status sama dengan `published`. Pencarian mengikuti kolom daftar selain file dan relasi. Jika pembagian halaman dimatikan, batas jumlah menentukan seluruh data yang bisa dibuka. Jika diaktifkan, semua hasil yang sesuai bisa dibuka dan batas berlaku per halaman.
- **Halaman detail**. Pilih ID atau kolom teks berisi slug, misalnya `/p/artikel/berita-hari-ini`. Slug kosong, ganda atau tidak valid menggunakan bentuk `id-123`. Jika beberapa bagian memiliki detail, gunakan awalan unik seperti `produk` dan `artikel`. Pilih kolom detail secara terpisah atau biarkan kosong agar mengikuti daftar.
- **Tombol aksi**. Isi nomor WhatsApp dengan kode negara. Pesan mendukung `{judul}`, `{id}`, dan `{url}`. Tautan lain bisa memakai `{id}`, misalnya `/pesan/{id}`. Mengaktifkan unduhan memberikan akses ke semua lampiran dalam kolom yang dipilih pada baris yang memenuhi syarat.
- **SEO & pratinjau tautan**. Judul, deskripsi, dan gambar digunakan untuk metadata Open Graph dan kartu media sosial pada halaman publik. Gambar disimpan di `storage/app/private/page-covers`. Pratinjau interaktif perubahan yang belum disimpan tersedia selama 15 menit untuk akun pembuatnya.
- **Duplikat**. Tekan ikon salin di daftar halaman untuk membuat draf dengan alamat dan salinan gambar sendiri. Navigasi dinonaktifkan untuk salinan. Kedua halaman membaca sumber data menu yang sama.

Konfigurasi tersimpan di `site_pages`. Data tetap dibaca dari tabel menu, termasuk setelah nama tabel atau kolom database berubah. Untuk membuat contoh draf **Tentang kami**, jalankan `php artisan db:seed --class=SitePageSeeder` atau `.\local.cmd db:seed --class=SitePageSeeder` di Windows.

### Mengatur situs

Di **Pengaturan situs**, sesuaikan nama, tagline, warna utama, logo dan favicon. Gambar identitas disimpan pada disk lokal di `storage/app/private/site`. Isi kontak, tautan media sosial dan footer yang perlu tampil pada halaman situs. Pengaturan SEO mengontrol deskripsi dan petunjuk pengindeksan untuk mesin pencari.

Pada bagian **Beranda**, pilih halaman publik yang sudah terbit atau sesuaikan judul, teks pengantar, tombol, fitur dan FAQ beranda bawaan. Tekan **Simpan perubahan**. Jika halaman utama dihapus, dijadikan draf atau dibatasi ke pengguna yang masuk, situs kembali memakai beranda bawaan. Menonaktifkan landing page hanya mengubah perilaku `/`. Untuk menutup tautan `/p/...`, ubah status halaman menjadi **Draf**.

### Menambahkan menu

1. Buka **Manajemen menu → Tambah menu**. Isi nama, kelompok, urutan, dan ikon. Biarkan alamat kosong untuk membuatnya dari nama, misalnya **Daftar Inventaris** menjadi `/menu/daftar-inventaris`.
2. Di **Pengaturan tabel**, sesuaikan kolom utama, tambahkan kolom lain, lalu pilih urutan data dan jumlah baris per halaman. Contohnya, ubah Judul menjadi Nama barang, tambahkan Stok bertipe Angka, lalu buat Status bertipe Pilihan dengan opsi `Tersedia, Dipinjam`.
3. Di **Hak akses role**, centang tindakan yang boleh dilakukan oleh setiap role. Admin selalu mendapat akses penuh. Role lain belum mendapat akses sampai diberi izin. Pengaturan ini juga bisa diubah dari **Role & akses → Atur akses**.
4. Tekan **Tambah menu** atau **Simpan perubahan** untuk menyimpan semuanya. Pengguna dengan izin **Lihat** dapat membuka menu aktif dari navigasi. Izin **Tambah**, **Edit**, dan **Hapus** di menu tersebut berlaku untuk datanya. Izin pada baris **Manajemen menu** mengatur daftar menu itu sendiri.

Perubahan nama dan alamat mempertahankan data dan izin karena setiap izin mengacu pada ID menu. Menonaktifkan menu menyembunyikannya dan menutup akses langsung, termasuk untuk Admin. Kosongkan data sebelum menghapus menu. Penghapusan juga membersihkan izin terkait. Hanya Admin yang dapat menyesuaikan tampilan menu bawaan. Tujuan halaman bawaan tetap dan menunya selalu aktif.

### Menyesuaikan tabel menu

Gunakan ikon tabel pada daftar menu atau tombol **Pengaturan tabel** di halaman datanya. Pengaturan kolom tersedia untuk menu tambahan. Halaman bawaan seperti Pengguna dan Pengaturan situs tetap memakai struktur masing-masing.

- Tiap menu mendukung hingga 24 kolom. Tipe yang tersedia meliputi teks, teks panjang, editor teks, file, angka, tanggal, email, pilihan, dan relasi. Kolom pertama berupa teks dan menjadi acuan pencarian. Jika role boleh mengosongkannya, daftar pilihan relasi menggunakan nomor data sebagai pengganti judul kosong.
- Gunakan panah untuk mengatur urutan kolom sekaligus urutan isian formulir. **Wajib** mengatur validasi. **Tampil** mengatur visibilitas di tabel. Kolom tersembunyi tetap tersedia di formulir tambah dan edit.
- Mengubah nama atau urutan kolom mempertahankan nilainya. Kolom berisi data perlu dikosongkan sebelum dihapus atau diganti tipenya. Opsi yang masih digunakan juga dilindungi.
- Bila tabel sudah terisi, tambahkan kolom baru sebagai opsional. Isi baris lama sebelum mengaktifkan **Wajib**. Perubahan yang berisiko menghapus isi kolom akan ditolak.

### File dan editor teks

- Di **Pengaturan tabel**, pilih tipe **File**. Di bagian **Pengaturan file**, isi ekstensi yang diperbolehkan dan ukuran maksimal dalam MB untuk setiap file. Contoh untuk Thumbnail adalah `jpg, jpeg, png, webp` dengan batas 2 MB. Kolom lama tetap menerima satu file hingga 10 MB dengan format PDF, JPG, JPEG, PNG, WebP, DOCX, XLSX, dan TXT sampai pengaturannya diubah.
- Ekstensi boleh diawali titik dan tidak membedakan huruf besar atau kecil. Server memeriksa ekstensi dan jenis isi file. Gunakan ekstensi yang dikenali oleh pustaka MIME. Aplikasi menolak format tertentu seperti PHP, HTML, JS, SVG, dan EXE. Perubahan ekstensi dan ukuran hanya berlaku untuk unggahan baru.
- Aktifkan **Izinkan unggah lebih dari satu file** agar pengguna bisa memilih beberapa lampiran sekaligus. Unggahan berikutnya ditambahkan ke lampiran lama. Centang **Hapus** pada lampiran tertentu untuk menghapusnya saat menyimpan. Jika kolom wajib diisi untuk role Anda, setidaknya satu file harus tersisa. Sebelum beralih kembali ke mode satu file, sisakan paling banyak satu lampiran per baris.
- Seret file ke area unggahan atau klik **pilih file**. Dalam mode beberapa file, setiap pilihan baru ditambahkan ke daftar. Klik **×** pada gambar atau dokumen untuk membatalkan pilihan itu sebelum menyimpan. Lampiran yang sudah tersimpan tetap utuh.
- Gambar yang dipilih di formulir tambah atau edit dapat dilihat sebelum menyimpan. Klik gambar kecil di formulir atau tabel untuk memperbesarnya, lalu klik lagi untuk memperbesar detail. Gunakan panah untuk berpindah gambar dan Esc untuk menutup. Klik nama file untuk mengunduh. Pratinjau gambar tersimpan mengikuti izin unduh dan menggunakan GD bila tersedia untuk memperkecil tampilan daftar.
- Dalam mode satu file, memilih file baru mengganti file lama. Biarkan input kosong untuk mempertahankan file. Lampiran opsional bisa dihapus melalui **Hapus file saat disimpan**. Penggantian dan penghapusan baru membersihkan file lama setelah transaksi berhasil.
- Aktifkan ekstensi Fileinfo di PHP. Batas ukuran dan jumlah unggahan mengikuti `upload_max_filesize`, `post_max_size`, dan `max_file_uploads` di server. Jumlah file baru dihitung untuk seluruh formulir.
- Unduhan mengikuti izin Lihat pada menu, cakupan baris, dan akses kolom. Cadangkan direktori privat `storage/app/private/menu-files` bersama database. Kolom di tabel hanya menyimpan ID file dan nama yang ditampilkan.
- Pilih **Editor teks** untuk menulis subjudul, paragraf, kutipan, daftar, serta teks tebal, miring, dan bergaris bawah. Tempelan masuk sebagai teks biasa. Server memakai ekstensi PHP DOM untuk menyaring HTML dan membatasi panjang isi termasuk format hingga 50.000 karakter.

### Penyimpanan di database

Setiap menu tambahan otomatis memiliki tabel fisik di SQLite atau MySQL 8. Di **Pengaturan tabel**, isi **Nama tabel database** dengan nama persis yang diinginkan, misalnya `articles`. Jika dikosongkan saat membuat menu, alamat `products` menghasilkan `data_products`. Jika nama otomatis sudah terpakai, aplikasi menambahkan nomor urut.

Gunakan **Label tampilan** untuk judul kolom di formulir dan daftar data. Isi **Nama kolom database** untuk menentukan nama fisiknya, misalnya label **Judul artikel** dengan kolom `title`. Saat menambah kolom, nama kosong mengikuti label. Contohnya, **Harga beli** menjadi `harga_beli`, relasi **Kategori** menjadi `kategori_id`, dan relasi ke Pengguna menjadi `user_id`.

Nama tabel dan kolom diawali huruf kecil, panjangnya maksimal 63 karakter, dan hanya boleh memuat huruf kecil, angka, dan garis bawah. Nama tabel yang sudah terpakai serta kolom bawaan seperti `id`, `menu_id`, `created_at` dan `updated_at` dilindungi. Nama yang tersimpan tetap digunakan saat isian dikosongkan, nama menu atau alamat berubah, atau label tampilan diganti. Isi nama database baru untuk mengganti nama fisik. Perbarui juga kueri SQL atau integrasi eksternal yang masih memakai nama lama.

Tabel `menus` menyimpan nama tabel di `table_name` dan definisi kolom, termasuk `column_name`, di `table_columns`. Setiap tabel data memiliki `id`, `menu_id`, kolom yang dipilih, `created_at`, dan `updated_at`. ID baris berlaku di dalam tabelnya masing-masing.

Saat pengaturan disimpan, aplikasi mencocokkan kolom lama dan baru berdasarkan penanda tetap. Urutan, nama, tipe, serta aturan wajib di database mengikuti pengaturan. **Tampil** hanya mengatur tampilan. Penghapusan menu juga menghapus tabelnya dan hanya diizinkan bila tabel kosong dan tidak menjadi sumber relasi.

SQLite menyalin baris ke tabel pengganti dan memeriksa relasi dalam satu transaksi. MySQL 8 menerapkan perubahan kolom melalui satu perintah `ALTER TABLE`. Akun database aplikasi memerlukan izin untuk membuat, mengubah dan menghapus tabel serta membuat indeks dan foreign key. Di MySQL, perubahan struktur berada di luar transaksi pengaturan menu dan izin role.

Untuk instalasi lama, hentikan sementara penulisan data dan cadangkan database sebelum menjalankan `.\local.cmd migrate`. Migrasi memindahkan nilai dari `menu_items` dan `menu_item_links` ke tabel masing-masing, memeriksa jumlah data dan relasi, lalu menghapus tabel penyimpanan lama. Jika ada nilai wajib yang belum terisi, kolom itu sementara menerima nilai kosong di database. Isi semua baris lama sebelum perubahan struktur berikutnya. Saat rollback ke format lama, ID baris yang sama di tabel berbeda dapat berubah. Referensi antarbaris dipetakan ulang.

### Menghubungkan data antar-menu

1. Buat menu **Kategori** dan isi kolom utamanya dengan nama kategori, misalnya Elektronik dan Peralatan kantor.
2. Buka **Manajemen menu → Produk → Pengaturan tabel**. Tambahkan kolom **Kategori**, pilih tipe **Relasi**, lalu pilih **Kategori** sebagai **Menu sumber**. Atur **Wajib** dan **Tampil** sesuai kebutuhan, kemudian simpan.
3. Di **Role & akses**, aktifkan **Lihat** untuk Kategori pada role yang perlu membaca atau memilih kategori. Izin mengubah data Produk dan Kategori tetap terpisah.
4. Di formulir Produk, pilih satu kategori dari daftar. Nama di tabel mengikuti kolom utama data sumber. Jika nama kategori berubah, tampilan produk otomatis mengikuti tanpa perlu memilih ulang.

Menu tambahan yang menjadi sumber harus aktif dan dapat dilihat oleh pengelola. Jika sumber dinonaktifkan atau izin Lihat dicabut, nama pilihan disembunyikan dan relasi lama dipertahankan. Kolom wajib yang perlu dipilih secara manual memerlukan pilihan yang tersedia sebelum data baru bisa disimpan.

Hubungan antarbaris tersimpan sebagai foreign key di tabel pemilik kolom relasi. Sebelum menghapus kategori, pindahkan produk terkait ke kategori lain atau kosongkan pilihan jika kolom opsional. Untuk mengganti menu sumber atau menghapus kolom relasi, kosongkan seluruh relasi di kolom tersebut terlebih dahulu.

### Menghubungkan artikel atau produk dengan pengguna

1. Di **Pengaturan tabel**, tambahkan kolom **Penulis** atau **Pemilik**. Isi **Nama kolom database** dengan `user_id`.
2. Pilih tipe **Relasi** dan **Menu sumber → Pengguna · Nama pengguna**. Kolom akan merujuk ke `users.id`. Untuk relasi kedua, gunakan nama berbeda seperti `editor_id`.
3. Untuk memilih pengguna secara manual, biarkan **Isi otomatis** tidak dicentang. Role harus memiliki izin **Lihat** di Pengguna untuk melihat nama dan memilih akun.
4. Untuk mencatat pembuat, centang **Isi otomatis**. Server mengisi ID akun yang sedang masuk saat data dibuat dan mempertahankannya saat data diedit. Pengisian otomatis tetap berfungsi tanpa izin Lihat Pengguna. Nama pengguna tetap disembunyikan bagi role tersebut.

Jika ada baris lama, tambahkan relasi sebagai opsional dengan pilihan manual. Lengkapi pengguna untuk setiap baris, kemudian aktifkan **Wajib** atau **Isi otomatis** bila diperlukan. Pengisian otomatis hanya berlaku untuk data baru. Akun yang masih dirujuk tidak bisa dihapus. Ganti penanggung jawab atau kosongkan relasinya terlebih dahulu melalui mode manual. Pengaturan akses per baris tersedia di bagian **Hak akses role**.

### Mengatur hak akses

Buka **Role & akses → Atur akses** pada kartu role, atau pilih **Tambah role**. Centang hak yang diperlukan, lalu simpan. Perubahan berlaku pada permintaan berikutnya untuk semua pengguna dengan role tersebut. Perhatikan bahwa izin Member juga berlaku bagi pendaftar baru.

| Menu | Lihat | Tambah | Edit | Hapus |
| --- | :---: | :---: | :---: | :---: |
| Dashboard | ✓ | — | — | — |
| Pengguna | ✓ | ✓ | ✓ | ✓ |
| Role & akses | ✓ | ✓ | ✓ | ✓ |
| Manajemen menu | ✓ | ✓ | ✓ | ✓ |
| Page Generator | ✓ | ✓ | ✓ | ✓ |
| Setiap menu baru | ✓ | ✓ | ✓ | ✓ |
| Pengaturan situs | ✓ | — | ✓ | — |
| Profil saya | ✓ | — | ✓ | — |

- Tanda **—** berarti menu tersebut tidak menyediakan tindakan itu. Pengeditan profil mencakup perubahan kata sandi pribadi.
- Memilih Tambah, Edit, atau Hapus juga mengaktifkan Lihat. Menonaktifkan Lihat menghapus izin lain pada baris tersebut. **Pilih semua** berlaku untuk seluruh izin yang bisa diberikan.
- Pengelola non-admin hanya bisa memberikan izin yang mereka miliki. Mereka tidak dapat mengubah role sendiri, mengatur akun Admin, atau mengelola akun dan role dengan izin di luar kewenangannya.
- Laravel memeriksa izin setiap rute. Jika pengguna mencoba mengakses tindakan yang tidak diizinkan secara langsung, server mengembalikan HTTP 403.

Untuk memperbarui instalasi lama, jalankan `.\local.cmd migrate` dan `npm run build`. Migrasi mempertahankan akses lama ke dashboard dan profil serta pilihan izin baca yang sudah disimpan.

### Membatasi akses ke data sendiri

1. Di **Pengaturan tabel**, gunakan kolom database `user_id` bertipe **Relasi** ke **Pengguna**. Label tampilannya bebas, misalnya Penulis atau Pemilik. Kolom lain seperti `editor_id` tetap menjadi relasi biasa.
2. Buka **Manajemen menu → Hak akses role** atau **Role & akses → Atur akses**. Centang tindakan yang diizinkan dan tentukan cakupan untuk Lihat, Edit, dan Hapus. Simpan perubahan.
3. Untuk penulis yang boleh membaca seluruh artikel tetapi hanya mengubah dan menghapus artikelnya sendiri, pilih **Lihat → Semua data**, **Edit → Data sendiri**, dan **Hapus → Data sendiri**.

| Pengaturan | Dampak |
| --- | --- |
| Tindakan tidak dicentang | Tindakan tersebut tidak tersedia, termasuk untuk data milik sendiri. |
| Semua data | Izin berlaku pada semua baris menu, termasuk yang belum memiliki pemilik. |
| Data sendiri | Izin hanya berlaku jika nilai `user_id` sama dengan ID akun yang masuk. Baris tanpa pemilik tidak termasuk. |

Jika Lihat dibatasi, Edit dan Hapus mengikuti batas itu. Pencarian, jumlah hasil, halaman data, dan pilihan relasi di menu lain juga mengikuti cakupan Lihat. Izin Tambah tetap berupa centang. Bila salah satu tindakan dibatasi, server mengisi `user_id` dengan ID pembuat saat menambah data dan mencegah role tersebut memindahkan kepemilikan saat mengedit.

Admin tetap memiliki akses penuh. Izin lama tetap mencakup semua data hingga cakupannya diubah. Batas disimpan per menu di `roles.data_scopes`. Sebelum mengganti nama atau menghapus kolom `user_id`, ubah semua cakupan Data sendiri pada menu itu atau cabut izin terkait, lalu simpan.

### Mengatur akses per kolom

Admin dapat membuka **Manajemen menu → Edit menu → Pengaturan tabel** lalu memilih **Hak akses kolom** di bawah kolom yang diinginkan. Untuk membatasi **Harga beli** pada menu Produk, centang **Hanya Admin** dan simpan. Pembatasan ini berlaku untuk semua role lain, termasuk role yang dibuat kemudian. Matikan **Hanya Admin** untuk kembali memakai pengaturan per role.

Untuk mengatur beberapa kolom dari sisi satu role, buka **Role & akses → Atur akses** dan perluas **Hak akses kolom** di bawah menu terkait. Kedua halaman memakai pengaturan yang sama.

| Pilihan | Yang diperbolehkan |
| --- | --- |
| Lihat & edit | Membaca serta mengisi nilai saat menambah atau mengedit data sesuai izin menu dan cakupan baris. |
| Hanya lihat | Membaca nilai tanpa dapat mengubah atau mengisi kolom. |
| Sembunyikan | Kolom tidak ditampilkan di tabel dan formulir. Server menolak perubahan nilai dari role tersebut. |

Kolom baru mengikuti izin menu sampai diberi batasan. Mengedit kolom lain mempertahankan isi kolom yang dilindungi.

### Wajib diisi per role

Di **Manajemen menu → Pengaturan tabel → Hak akses kolom dan wajib isi**, pilih aturan untuk setiap role, termasuk Admin. **Ikuti kolom** mengikuti centang **Wajib**. **Wajib** dan **Opsional** mengganti aturan tersebut untuk role yang dipilih, saat menambah maupun mengedit data. Role baru mengikuti centang kolom.

Contoh untuk **Harga beli** di menu Produk

1. Matikan centang **Wajib** pada kolom agar role baru juga bisa melewati harga beli.
2. Pilih **Wajib** untuk Admin dan **Opsional** untuk Member. Aktifkan **Hanya Admin** jika harga harus dirahasiakan.
3. Pastikan Member mempunyai izin **Lihat** dan **Tambah** untuk Produk, lalu simpan.

Role yang tidak bisa mengisi kolom wajib tidak bisa menambah data, kecuali jika nilainya diisi otomatis. Pengaturan per role tersimpan di `menus.table_columns` sebagai `required_roles`. Database menerima `NULL` jika aturan umum opsional atau ada pengecualian opsional untuk role tertentu. Formulir dan server tetap memeriksa kewajiban role yang sedang masuk. Lengkapi baris kosong sebelum mewajibkan kolom untuk semua role.

Pengaturan **Tampil** berlaku untuk tampilan daftar semua role. Hak akses kolom berlaku juga di formulir. Jika kolom utama disembunyikan, pencarian judul dan pilihan relasi yang memakai judul tersebut ikut dibatasi. Perubahan nama tampilan, nama database, atau urutan kolom tidak mengubah pembatasan karena izin disimpan berdasarkan kunci kolom di `roles.column_access`. Opsi **Hanya Admin** disimpan pada definisi kolom di `menus.table_columns`.

## Menyesuaikan template

| Perubahan | Lokasi |
| --- | --- |
| Nama dan zona waktu | **Pengaturan situs → Identitas**, `APP_NAME` sebagai nama bawaan dan `APP_TIMEZONE` dalam `.env` |
| Warna dan font | **Pengaturan situs → Identitas** dan bagian `@theme` di `resources/css/app.css` |
| Logo dan ilustrasi | **Pengaturan situs → Identitas**, `public/pixelkit.svg`, `public/stack.svg`, dan komponen `brand` serta `stack` |
| Page Generator | `resources/views/pages`, `resources/css/pages.css` dan `resources/js/page-builder.js` |
| Beranda dan FAQ | `resources/views/welcome.blade.php` dan `resources/css/landing.css` |
| Navigasi panel | **Manajemen menu**, `app/Models/Menu.php`, `resources/views/components/panel.blade.php` dan `resources/css/panel.css` |
| Halaman data menu baru | `app/Http/Controllers/MenuItemController.php` dan `resources/views/menu-items` |
| Komponen formulir | `resources/views/components` |
| Daftar izin dan pemeriksaan akses | `app/Models/Role.php`, `app/Providers/AppServiceProvider.php`, dan `routes/web.php` |

Saat mengubah CSS atau JavaScript, jalankan `npm run dev` di terminal kedua untuk pratinjau langsung, atau `npm run build` untuk memperbarui aset statis. Gunakan nama aplikasi berbeda untuk setiap proyek yang berjalan bersamaan agar cookie sesi terpisah.

## Verifikasi

Jalankan `.\local.cmd test --compact` di Windows atau `php artisan test --compact` jika driver PDO SQLite sudah aktif. Pengujian memakai SQLite di memori. Untuk instalasi produksi, gunakan kunci dan akun admin khusus instalasi tersebut, set `APP_ENV=production`, `APP_DEBUG=false`, dan arahkan document root ke folder `public`.

Ikon menggunakan [Font Awesome Free](https://fontawesome.com/license/free). Lisensi framework tersedia di [Laravel](https://github.com/laravel/framework/blob/13.x/LICENSE.md).
