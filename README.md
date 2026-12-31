# Dashboard Monitoring SPP & SP2D

Aplikasi internal **Alsintan Prapanen** di Direktorat Jenderal Prasarana dan Sarana Pertanian (Ditjen PSP), Kementerian Pertanian. Petugas dapat melacak berkas dari pengajuan SPP hingga pencairan SP2D, memeriksa pembayaran per termin, dan melihat total pencairan tiap penyedia.

Data berkas tetap berada di **Google Sheets**. Petugas dapat bekerja melalui aplikasi atau langsung di spreadsheet yang sama.

[Instalasi lokal](#instalasi-lokal) · [Format spreadsheet](#format-spreadsheet) · [Pengujian](#pengujian) · [Penerapan di server](#penerapan-di-server)

## Fitur utama

- **Dashboard** menampilkan jumlah berkas dalam proses, tertahan, ditolak, dan sudah terbit SP2D. Pilih tahun, jenis SPP, tahap, atau status untuk menelusuri berkas yang membentuk angka tersebut.
- **Pencatatan berkas** mendukung draf otomatis, format rupiah saat mengetik, terbilang, dan peringatan jika nomor kontrak sudah digunakan.
- **SP2D Cepat** menampilkan estimasi pencairan. Petugas dapat memakai hasil perhitungan atau mengisi nominal sesuai dokumen SP2D.
- **Rekap per penyedia** menampilkan nilai kontrak, tagihan, pencairan, dan persentase realisasi beserta rincian berkasnya.
- **Riwayat aktivitas** membantu Admin menelusuri perubahan dari aplikasi maupun Google Sheets.

### Alur berkas

Masuk berkas → Cek kelengkapan → Buat SPP → Tanda tangan PPK → Berkas kembali → OTP PPK → Ke SPM.

Setelah SP2D terbit, petugas mencatat nomor, tanggal, dan nilai pencairan. Petunjuk tiap langkah tersedia di menu **Panduan** (`/panduan`) setelah masuk.

### Hak akses

| Peran | Akun awal | Kewenangan |
| --- | --- | --- |
| Read Only | `viewer` | Melihat dashboard, detail berkas, rekap, dan panduan. |
| Editor | `editor` | Melihat, menambah, mengubah, dan menghapus berkas, memperbarui tahap, serta menambah pilihan formulir. |
| Admin | `admin` | Semua akses Editor, ditambah pengelolaan akun, pembuatan tab tahun, dan akses ke riwayat aktivitas. |

## Instalasi lokal

Siapkan **PHP 8.2+**, **Composer**, dan **MySQL 8**. Aplikasi memakai Laravel 12, Blade, JavaScript, dan Tailwind CSS 3. CSS siap pakai sudah tersedia di repositori. Node.js 18+ hanya diperlukan untuk membangun ulang CSS atau menjalankan tes JavaScript.

### 1. Unduh proyek

Jalankan perintah berikut di PowerShell untuk instalasi baru.

```powershell
git clone https://github.com/denymlnaa-create/Monitoring-SPP.git
cd Monitoring-SPP
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Di Linux atau macOS, gunakan `cp .env.example .env` sebagai pengganti `Copy-Item`.

### 2. Siapkan MySQL dan Google Sheets

1. Buat basis data MySQL bernama `dashboard_spp` dan berikan akses kepada pengguna aplikasi.
2. Aktifkan Google Sheets API di proyek Google Cloud dan siapkan akun layanan (*service account*).
3. Simpan kunci JSON akun layanan di `storage/app/credentials.json`.
4. Bagikan spreadsheet kepada alamat `client_email` dari berkas JSON dengan akses **Editor**.

Edit `.env` yang disalin dari [`.env.example`](.env.example). Ganti kredensial MySQL dan isi `SPREADSHEET_ID` dengan bagian URL spreadsheet di antara `/d/` dan `/edit`.

```dotenv
APP_NAME="Dashboard SPP"
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dashboard_spp
DB_USERNAME=nama_pengguna_mysql
DB_PASSWORD=kata_sandi_mysql

SPREADSHEET_ID=id_spreadsheet
GOOGLE_APPLICATION_CREDENTIALS=storage/app/credentials.json
```

Secara bawaan, dashboard menandai berkas yang tertahan lebih dari tiga hari pada tahap aktif. Ubah `SPP_BATAS_TERTAHAN_HARI` di `.env` untuk menyesuaikan batas ini.

> **Jaga kerahasiaan akses.** Simpan `.env` dan kunci JSON di luar direktori `public/`. Keduanya sudah tercantum di [`.gitignore`](.gitignore) dan harus tetap di luar Git.

### 3. Buat tabel dan akun awal

```bash
php artisan migrate --seed
```

[Seeder](database/seeders/DatabaseSeeder.php) membuat tiga akun pada tabel [Hak akses](#hak-akses). Jika `SEED_ADMIN_PASSWORD`, `SEED_EDITOR_PASSWORD`, atau `SEED_VIEWER_PASSWORD` kosong, seeder membuat kata sandi acak untuk akun tersebut dan menampilkannya **sekali di terminal**. Catat kata sandi dan ganti setelah masuk. Seeder melewati akun yang sudah ada.

### 4. Jalankan dan periksa koneksi

```bash
php artisan serve
```

Buka [dashboard lokal](http://127.0.0.1:8000), masuk sebagai Admin, lalu pilih tahun anggaran. Jika spreadsheet masih kosong, gunakan **Tahun → Tambah Tahun Baru** untuk membuat tab beserta judul kolomnya.

Untuk memeriksa koneksi, buka `/api/status` setelah masuk. Respons `Connected` menunjukkan aplikasi dapat membaca daftar tab. Buka tahun yang dipilih di dashboard untuk memeriksa isi berkas. Rute khusus Admin `/test-connection` membaca tab `2026` secara spesifik.

## Format spreadsheet

**Google Sheets** menyimpan data berkas per tahun anggaran. **MySQL** menyimpan salinan berkas, akun pengguna, catatan, riwayat aktivitas, dan pilihan formulir seperti penyedia, jenis SPP, sumber dana, serta tarif pajak.

Gunakan satu tab untuk setiap tahun anggaran, misalnya `2026`. Baris pertama memuat judul dan data dimulai dari baris kedua. Aplikasi memeriksa urutan judul **B sampai AJ** sesuai [pemetaan kolom](app/Services/GoogleSheetsService.php).

| Kolom | Isi |
| --- | --- |
| A–G | Nomor urut, penyedia, nomor kontrak, masa kontrak, dan adendum |
| H–J | Nilai kontrak, tagihan/SPM, dan sisa kontrak |
| K–L | Jenis alat dan jumlah unit |
| M–Q | Nomor SPP/SPM, tanggal SPP dan SPM, nomor serta tanggal SP2D |
| R–U | Nominal PPN, PPh, denda, dan nilai SP2D |
| V–X | Nomor BAP, BAST, dan BAPP |
| Y–AB | Uraian, jenis SPP, sumber dana, dan kode MAK REAL |
| AC–AI | Tanggal untuk masing-masing tahap berkas |
| AJ | Status `KET`. Kosong jika masih diproses, `SP2D` jika terbit, atau `DITOLAK` jika ditolak |

Filter **Jenis SPP** mengikuti isi kolom Z pada tahun aktif. Opsi **Belum diisi** menampilkan baris dengan kolom Z kosong. Aplikasi hanya membaca dan menulis data berkas di A–AJ.

### Pengenal berkas dan pembayaran termin

Aplikasi [mengenali berkas](app/Support/SppKey.php) dari nomor SPP/SPM. Jika belum ada, aplikasi memeriksa nomor BAP, BAST, lalu BAPP secara berurutan. Nomor kontrak yang sama dapat dipakai untuk beberapa termin. Petugas dapat melanjutkan penyimpanan setelah memeriksa peringatan.

Dalam satu tahun, [rekap kontrak](app/Support/RekapKontrak.php) mengelompokkan termin berdasarkan penyedia dan nomor kontrak. Jika nilai kontrak yang sama berulang, rekap menghitungnya sekali. Jika nilai positifnya berbeda, rekap menjumlahkan nilai tiap baris dan menandainya untuk diperiksa.

### Pajak dan estimasi SP2D

Nilai tagihan/SPM sudah termasuk pajak. Petugas dapat memilih tarif atau mengisi nominal secara manual. Kolom R dan S menyimpan nominal pajak. Aplikasi menyimpan pilihan tarif untuk berkas dengan pengenal unik.

Untuk tagihan **Rp11.100.000**, pilihan **Pakai format 2026** menghasilkan estimasi berikut.

| Komponen | Perhitungan | Hasil |
| --- | --- | ---: |
| PPN 11% | 11.100.000 × 11 ÷ 111 | Rp1.100.000 |
| PPh 1,5% | (11.100.000 − 1.100.000) × 1,5% | Rp150.000 |
| **Estimasi SP2D** | 11.100.000 − 1.100.000 − 150.000 | **Rp9.850.000** |

Denda dicatat terpisah. Tombol **Gunakan hasil perhitungan** menyalin estimasi ke formulir. Petugas tetap perlu mencocokkan nilai akhir dengan dokumen SP2D.

### Sinkronisasi dan pergantian akun layanan

Perubahan langsung di spreadsheet muncul dalam riwayat saat aplikasi [menyinkronkan data](app/Services/SppSyncService.php). Dashboard memeriksa pembaruan setiap 60 detik ketika tab aktif. Pemeriksaan ditunda saat formulir atau jendela detail terbuka.

Untuk mengganti akun layanan, bagikan spreadsheet ke akun baru dan perbarui kunci JSON. Jika file spreadsheet juga berganti, sesuaikan `SPREADSHEET_ID`. Jalankan `php artisan config:clear` lalu periksa kembali koneksi dan daftar tahun. Jika identitas spreadsheet atau tab berubah, aplikasi memisahkan catatan lama agar tidak melekat pada berkas baru dengan nomor yang sama.

## PDF kontrak dan adendum

Isi penyedia, nomor kontrak, dan NO SPP. Jika NO SPP belum ada, isi nomor BAP, BAST, atau BAPP di tab **Keuangan**. Di tab **Kontrak → Lampiran SPP**, pilih satu PDF utama (misalnya bundel SPP, Karwas, dan kontrak) dan satu atau beberapa PDF adendum bila ada. Tunggu transfer selesai lalu simpan SPP. Untuk berkas lama, buka **Detail → Lampiran SPP → Simpan dokumen**. Lampiran bersifat opsional.

- Admin dan Editor dapat melihat, mengunduh, mengunggah, dan mengganti dokumen. Hanya Admin dapat menghapus lampiran secara permanen lewat **Detail → Lampiran SPP → Hapus**. Data SPP tetap ada. Akun Read Only tidak memiliki akses ke PDF.
- Setiap SPP memiliki lampiran sendiri, termasuk ketika tahun, penyedia, dan nomor kontrak sama. PDF mengikuti ID berkas saat posisi baris bergeser atau nomor SPP dilengkapi lewat aplikasi. Jika nomor berkas ganda, perbaiki dulu nomornya lalu buka kembali detail.
- Jika SPP dihapus, file tetap di storage dan tidak ikut ke SPP baru yang memakai nomor lama. Dokumen dari versi lama tanpa pemilik SPP juga tidak ditampilkan otomatis.
- Setelah seluruh PDF pengganti berhasil disimpan, file lama beserta data dokumennya dihapus permanen. Penggantian dan penghapusan tercatat di Riwayat Aktivitas. Jika server gagal menghapus file, aplikasi menampilkan pemberitahuan. Tugas terjadwal mencoba lagi setiap jam dan membersihkan unggahan sementara yang tidak aktif selama 24 jam.
- Tombol **Lanjutkan** melanjutkan transfer selama jendela masih terbuka. Jika penyimpanan SPP berhasil dan lampiran gagal, gunakan **Coba simpan PDF lagi** agar SPP tidak dikirim dua kali.

### Penyimpanan di server

Jalankan migrasi pembuatan tabel `dokumen_kontrak` dan pemisahan lampiran per SPP. File disimpan di disk Laravel `local` pada `storage/app/private/dokumen-spp/{tahun}/` dengan nama acak. Pertahankan direktori ini saat deploy, batasi akses ke proses aplikasi, dan cadangkan bersama MySQL. Semua proses PHP harus mengakses lokasi yang sama. Jangan arahkan tautan publik ke direktori privat.

| Variabel di `.env` | Bawaan | Fungsi |
| --- | ---: | --- |
| `SPP_PDF_MAX_MB` | 500 | Batas ukuran per PDF dalam MiB |
| `SPP_PDF_CHUNK_KB` | 1024 | Ukuran potongan dalam KiB, rentang 128–8192 |

Batas permintaan web server, proxy, `upload_max_filesize`, dan `post_max_size` perlu cukup untuk satu potongan beserta data formulir. Untuk potongan 1 MiB, sediakan minimal 2 MiB per permintaan. Pastikan PHP memiliki ekstensi `fileinfo`. Setelah mengganti konfigurasi, muat ulang cache konfigurasi Laravel.

Jalankan scheduler Laravel (`php artisan schedule:run` setiap menit) agar pembersihan berjalan setiap jam. Perintah `php artisan dokumen:bersihkan` juga dapat dijalankan manual. Uji unggah, buka, dan unduh PDF dari server tujuan sebelum digunakan oleh petugas.

## Pengembangan

### Pengujian

Jalankan dari direktori proyek setelah `composer install`. Tes PHP memakai SQLite dalam memori sesuai [`phpunit.xml`](phpunit.xml) dan layanan Google Sheets tiruan. Pastikan ekstensi PHP `pdo_sqlite` aktif.

```bash
composer test
node --test tests/Js/dashboard.test.js
```

### Mengubah tampilan

Jalankan `npm ci` untuk memasang dependensi. Gunakan `npm run dev` untuk memantau perubahan atau `npm run build` untuk membangun ulang CSS satu kali.

- Tulis kelas Tailwind secara lengkap di Blade dan JavaScript agar terdeteksi saat kompilasi.
- Jika kelas berubah, sertakan hasil kompilasi [`public/css/app.css`](public/css/app.css) dalam commit. Sumbernya ada di [`resources/css/app.css`](resources/css/app.css) dan [`tailwind.config.js`](tailwind.config.js).
- Simpan aset pihak ketiga beserta lisensinya di [`public/vendor/`](public/vendor/). Aplikasi memuat Chart.js, Font Awesome, html2pdf.js, dan Plus Jakarta Sans dari server sendiri.

## Penerapan di server

Arahkan direktori situs ke `public/`, aktifkan HTTPS, dan beri proses PHP akses tulis ke `storage/` serta `bootstrap/cache/`. Siapkan `.env` dengan `APP_ENV=production`, `APP_DEBUG=false`, URL aplikasi, dan akun MySQL khusus aplikasi. Pertahankan `APP_KEY` saat memperbarui instalasi yang sudah berjalan.

### Instalasi pertama

Siapkan kredensial Google dan basis data seperti pada [instalasi lokal](#instalasi-lokal). Jalankan `key:generate` hanya jika `APP_KEY` masih kosong. Jalankan seeder sebelum `optimize` agar nilai `SEED_*_PASSWORD` dari `.env` terbaca.

```bash
composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan key:generate
php artisan migrate --seed --force
php artisan optimize
```

### Pembaruan rutin

```bash
composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan migrate --force
php artisan optimize
```

Setelah penerapan, periksa akses tiap peran, coba baca dan tulis pada tab uji, serta pastikan pencadangan basis data berjalan.

## Pengembang

**Andika Deny Maulana** · D-3 Sistem Informasi, UPN “Veteran” Jakarta

Proyek magang di Ditjen PSP, Kementerian Pertanian, 2026.
