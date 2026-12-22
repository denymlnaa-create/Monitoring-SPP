# Dashboard Monitoring SPP & SP2D — Alsintan Prapanen

Aplikasi web untuk memantau alur berkas pembayaran kontrak **SPP/SPM sampai terbit SP2D** pada kegiatan Alsintan Prapanen, Direktorat Jenderal Prasarana dan Sarana Pertanian (Ditjen PSP), Kementerian Pertanian.

Data berkas SPP tetap disimpan di **Google Sheets** (satu tab per tahun anggaran), sehingga staf masih bisa bekerja di spreadsheet seperti biasa. Aplikasi ini membaca dan menulis ke spreadsheet tersebut, lalu menampilkannya sebagai dashboard.

## Fitur

- **Dashboard** berisi kartu ringkasan (total berkas, dalam proses, SP2D terbit, ditolak, tertahan) dan grafik capaian.
- **Pipeline 7 tahap**: Masuk Berkas → Cek Kelengkapan → Buat SPP → TTD PPK → Berkas Kembali → OTP PPK → Ke SPM, sampai SP2D atau Ditolak.
- **Tambah, ubah, dan hapus berkas SPP** dengan validasi isian, peringatan data ganda, nilai terbilang, dan draf otomatis supaya isian tidak hilang saat form tertutup.
- **Rekap nilai SP2D per perusahaan.**
- **Master data** penyedia (PT/CV) dan jenis alat untuk pilihan dropdown.
- **Riwayat aktivitas** (khusus Admin): perubahan lewat web langsung tercatat. Perubahan yang diketik langsung di spreadsheet ikut tercatat saat aplikasi memuat data (sinkron), jadi tidak seketika.
- **Kelola pengguna** dengan tiga peran: Admin, Editor, dan Read Only.
- **Login** dengan CAPTCHA hitungan.
- **Panduan pengguna** di dalam aplikasi (`/panduan`).

## Teknologi

| Bagian | Yang dipakai |
|---|---|
| Backend | Laravel 12, PHP 8.2+ |
| Database | MySQL 8 (pengguna, riwayat aktivitas, master data, salinan data SPP) |
| Sumber data SPP | Google Sheets API v4 lewat *service account* |
| Tampilan | Blade, Tailwind (CDN), Chart.js, Font Awesome, JavaScript biasa di `public/js/` |

## Persiapan

Yang dibutuhkan:

- PHP 8.2 atau lebih baru, beserta Composer
- MySQL 8
- Akun Google Cloud dengan **Google Sheets API** aktif dan satu *service account*
- Spreadsheet Google yang di-*share* ke email service account sebagai **Editor**

> Untuk pengembangan di Windows, [Laragon](https://laragon.org) sudah menyediakan PHP, MySQL, dan Composer.

## Instalasi

```bash
git clone <url-repo>
cd dashboard-spp-laravel
composer install
cp .env.example .env
php artisan key:generate
```

### 1. Atur `.env`

```env
APP_NAME="Dashboard SPP"
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dashboard_spp
DB_USERNAME=...
DB_PASSWORD=...

SPREADSHEET_ID=          # ID dari URL spreadsheet: .../spreadsheets/d/<ID>/edit
GOOGLE_APPLICATION_CREDENTIALS=storage/app/credentials.json
```

### 2. Pasang kredensial Google

1. Di Google Cloud Console, buka service account lalu pilih **Keys → Add key → JSON**.
2. Simpan file yang diunduh sebagai `storage/app/credentials.json`.
3. *Share* spreadsheet ke alamat `client_email` yang ada di file tersebut, dengan akses **Editor**.

> ⚠️ `credentials.json` dan `.env` bersifat **rahasia**. Keduanya sudah diabaikan oleh `.gitignore`, jadi jangan pernah di-commit atau dikirim lewat chat.

### 3. Buat tabel dan akun awal

```bash
php artisan migrate --seed
```

Seeder membuat tiga akun: `admin`, `editor`, dan `viewer`.

- Password awal diambil dari `SEED_ADMIN_PASSWORD`, `SEED_EDITOR_PASSWORD`, dan `SEED_VIEWER_PASSWORD` di `.env`.
- Kalau dikosongkan, password dibuat acak dan **ditampilkan sekali** di terminal. Segera ganti setelah login.
- Seeder tidak menimpa akun yang sudah ada, jadi aman dijalankan ulang.

### 4. Jalankan

```bash
php artisan serve
```

Buka `http://localhost:8000`, login sebagai admin, lalu buka `/test-connection` untuk memastikan spreadsheet bisa diakses.

## Format spreadsheet

- **Satu tab per tahun anggaran**, dengan nama tab berupa angka tahun saja: `2026`, `2027`, dan seterusnya.
- Setiap tab memakai **36 kolom tetap (A sampai AJ)** dengan urutan header yang sama persis seperti di `GoogleSheetsService::HEADERS`. Jika header tidak cocok, aplikasi menolak membaca tab tersebut supaya data tidak tertukar kolom.
- Setiap berkas dikenali dari kolom **NO SPP/SPM** (kolom M).
- Kolom **KET** berisi `SP2D` jika sudah selesai, `DITOLAK` jika ditolak, atau kosong jika masih diproses.
- Tab tahun baru dibuat Admin dari aplikasi, bukan dibuat otomatis.

Lihat [CLAUDE.md](CLAUDE.md) untuk catatan arsitektur yang lebih rinci.

## Peran pengguna

| Peran | Hak akses |
|---|---|
| **Admin** | Semua akses, termasuk kelola pengguna, riwayat aktivitas, dan buat tab tahun |
| **Editor** | Lihat data, tambah/ubah/hapus berkas, update tahap, tambah master data |
| **Read Only** | Hanya melihat dashboard dan rekap |

## Mengganti spreadsheet atau service account

Kode tidak perlu diubah. Cukup:

1. Ganti `SPREADSHEET_ID` di `.env`, atau timpa `storage/app/credentials.json`.
2. Pastikan spreadsheet sudah di-*share* ke email service account yang dipakai.
3. Jalankan `php artisan config:clear`, lalu cek lewat `/test-connection`.

Jika berpindah ke spreadsheet dengan isi yang berbeda, kosongkan tabel `spp_records` terlebih dahulu. Tujuannya agar riwayat aktivitas tidak penuh dengan catatan hapus/tambah palsu.

## Pengujian

```bash
php artisan test
```

Tes memakai SQLite in-memory dan **tidak menyentuh Google Sheets asli**, karena layanan spreadsheet di-*mock*.

## Sebelum dipakai di server (produksi)

- [ ] `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] Akun MySQL khusus aplikasi, bukan `root` tanpa password
- [ ] HTTPS aktif
- [ ] Semua password akun awal sudah diganti
- [ ] Urutan: `composer install --no-dev` → `php artisan migrate --seed` → `php artisan optimize`. Seed harus **sebelum** `optimize`, karena setelah config di-cache isi `SEED_*_PASSWORD` di `.env` tidak terbaca lagi dan password awal akan dibuat acak.
- [ ] Backup database terjadwal

## Pengembang

Dibuat oleh Andika Deny Maulana (D-3 Sistem Informasi, UPN "Veteran" Jakarta) sebagai proyek magang di Ditjen PSP, Kementerian Pertanian, 2026.
