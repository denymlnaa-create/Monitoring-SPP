<!DOCTYPE html>
<html lang="id">
<head>
    {{-- Di-push sebelum head-assets, supaya Tailwind tetap dimuat paling akhir --}}
    @push('gaya-halaman')
    <style>
        .panduan h2 { scroll-margin-top: 90px; }
        .panduan h3 { scroll-margin-top: 90px; }
        .panduan p, .panduan li { line-height: 1.7; }
        .langkah { counter-reset: langkah; }
        .langkah > li { counter-increment: langkah; position: relative; padding-left: 2.25rem; }
        .langkah > li::before {
            content: counter(langkah); position: absolute; left: 0; top: 0.1rem;
            width: 1.5rem; height: 1.5rem; border-radius: 9999px; background: #e7f3ec; color: #0e5935;
            font-size: 11px; font-weight: 800; display: flex; align-items: center; justify-content: center;
        }
        .toc a.aktif { color: #0e5935; font-weight: 700; background: #ecfdf3; }

        @media print {
            @page { size: A4; margin: 16mm 14mm; }
            body { background: #fff !important; }
            body * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            header, .no-print, #toast-container { display: none !important; }
            .print-only { display: block !important; }
            main { max-width: none !important; padding: 0 !important; }
            .panduan-grid { display: block !important; }
            .panduan section { break-inside: auto; box-shadow: none !important; border-color: #e2e8f0 !important; }
            .panduan section { margin-bottom: 10px; padding: 14px 16px !important; }
            .panduan #tambah, .panduan #akun { break-before: page; }
            .panduan h2, .panduan h3 { break-after: avoid; }
            .panduan table, .panduan figure, .panduan .kotak { break-inside: avoid; }
            .panduan a { color: inherit !important; text-decoration: none !important; }
        }

        /* Salinan halaman yang diubah menjadi file PDF (lebar isi A4) */
        .mode-pdf { max-width: none !important; padding: 0 !important; background: #fff; }
        .mode-pdf .no-print { display: none !important; }
        .mode-pdf .print-only { display: block !important; }
        .mode-pdf .panduan-grid { display: block !important; }
        .mode-pdf .space-y-6 { padding-right: 4px; }
        .mode-pdf .space-y-6 > * + * { margin-top: 10px !important; }
        .mode-pdf section { padding: 14px 16px !important; box-shadow: none !important; }
        #pdf-tirai { position: fixed; inset: 0; z-index: 9999; background: rgba(248, 250, 252, 0.97); display: flex; align-items: center; justify-content: center; }
    </style>
    @endpush
    @include('partials.head-assets', [
        'pageTitle' => 'Panduan Penggunaan - Monitoring SPP & SP2D Ditjen PSP',
        'includeChartJs' => false,
    ])
</head>
<body class="min-h-screen text-slate-800 antialiased flex flex-col bg-[#f8fafc]">

    @include('partials.header')

    @php
        $user = auth()->user();
        $peran = $user->isAdmin() ? 'admin' : ($user->canEdit() ? 'editor' : 'viewer');
        $badge = [
            'semua'  => ['Semua peran', 'bg-slate-100 text-slate-600 border-slate-200'],
            'editor' => ['Editor & Admin', 'bg-sky-50 text-sky-700 border-sky-200'],
            'admin'  => ['Khusus Admin', 'bg-amber-50 text-amber-700 border-amber-200'],
        ];
        $bab = [
            ['tentang', 'Tentang aplikasi', 'semua'],
            ['peran', 'Peran & hak akses', 'semua'],
            ['masuk', 'Masuk & keluar', 'semua'],
            ['dashboard', 'Membaca dashboard', 'semua'],
            ['alur', 'Alur berkas & status', 'semua'],
            ['detail', 'Melihat detail berkas', 'semua'],
            ['rekap', 'Rekap nilai SP2D per PT', 'semua'],
            ['tambah', 'Menambah berkas baru', 'editor'],
            ['perbarui', 'Memperbarui berkas', 'editor'],
            ['spreadsheet', 'Mengubah langsung di spreadsheet', 'editor'],
            ['akun', 'Kelola akun pengguna', 'admin'],
            ['tahun', 'Menambah tahun anggaran', 'admin'],
            ['riwayat', 'Riwayat aktivitas', 'admin'],
            ['tanya', 'Tanya jawab', 'semua'],
        ];
        $untukSaya = fn ($k) => $k === 'semua' || ($k === 'editor' && $peran !== 'viewer') || ($k === 'admin' && $peran === 'admin');
    @endphp

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7 panduan">

        {{-- Sampul (khusus cetak / PDF) --}}
        <div class="print-only hidden mb-8">
            <div class="flex items-center gap-3 border-b-2 border-[#0e5935] pb-4">
                <img src="{{ asset('logo-kementan.png') }}" alt="" class="w-12 h-12 object-contain">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Kementerian Pertanian &middot; Ditjen Prasarana dan Sarana Pertanian</p>
                    <h1 class="text-2xl font-extrabold text-slate-900">Panduan Penggunaan</h1>
                    <p class="text-sm text-slate-600">Monitoring SPP &amp; SP2D Alsintan Prapanen &middot; untuk pengguna satker</p>
                </div>
            </div>
            <p class="text-[11px] text-slate-400 mt-2">Dicetak {{ now()->locale('id')->translatedFormat('d F Y') }} dari halaman Panduan di aplikasi. Versi terbaru selalu ada di menu ? pada aplikasi.</p>
        </div>

        {{-- Judul --}}
        <div class="no-print mb-6">
            <nav class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-400 mb-1.5" aria-label="Lokasi halaman">
                    <a href="{{ route('dashboard') }}" id="rekap-back-link" class="inline-flex items-center gap-1 text-[#0e5935] hover:underline">
                        <i class="fa-solid fa-house text-[10px]"></i><span>Dashboard</span>
                    </a>
                    <i class="fa-solid fa-chevron-right text-[8px]"></i>
                    <span class="text-slate-500">Panduan Penggunaan</span>
                </nav>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">Panduan Penggunaan</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Cara memakai Monitoring SPP &amp; SP2D, dari masuk sampai memantau berkas.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="window.print()" title="Cetak ke printer" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-bold transition">
                        <i class="fa-solid fa-print"></i> Cetak
                    </button>
                    <button type="button" id="btn-unduh-pdf" onclick="unduhPanduanPdf()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#0e5935] hover:bg-[#0b4d2c] disabled:opacity-60 text-white text-xs font-bold transition">
                        <i class="fa-solid fa-file-arrow-down"></i> <span>Unduh PDF</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="panduan-grid lg:grid lg:grid-cols-[230px_1fr] lg:gap-7">

            {{-- Daftar isi --}}
            <nav class="no-print toc hidden lg:block">
                <div class="sticky top-24 bg-white border border-slate-200 rounded-2xl p-3 text-xs">
                    <p class="px-2 pb-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Daftar isi</p>
                    @foreach ($bab as $i => [$id, $judul, $k])
                        <a href="#{{ $id }}" class="flex items-center justify-between gap-2 px-2 py-1.5 rounded-lg text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition {{ $untukSaya($k) ? '' : 'opacity-50' }}">
                            <span>{{ $i + 1 }}. {{ $judul }}</span>
                            @if ($k !== 'semua')
                                <span class="w-1.5 h-1.5 rounded-full {{ $k === 'admin' ? 'bg-amber-400' : 'bg-sky-400' }} shrink-0"></span>
                            @endif
                        </a>
                    @endforeach
                    <div class="mt-2 pt-2 border-t border-slate-100 px-2 space-y-1 text-[10px] text-slate-400">
                        <p><span class="inline-block w-1.5 h-1.5 rounded-full bg-sky-400 mr-1"></span>Editor &amp; Admin</p>
                        <p><span class="inline-block w-1.5 h-1.5 rounded-full bg-amber-400 mr-1"></span>Khusus Admin</p>
                    </div>
                </div>
            </nav>

            <div class="space-y-6 min-w-0">

                {{-- Kartu peran pengguna --}}
                <div class="no-print kotak bg-gradient-to-r from-[#0e5935] to-[#16754a] text-white rounded-2xl p-5">
                    <p class="text-[11px] uppercase tracking-wider font-bold text-emerald-100/80">Peran Anda</p>
                    <p class="text-lg font-extrabold mt-0.5">{{ $user->roleLabel() }}</p>
                    <p class="text-xs text-emerald-50/90 mt-1">
                        @if ($peran === 'admin')
                            Anda dapat membaca semua bab. Bab bertanda <b>Editor &amp; Admin</b> dan <b>Khusus Admin</b> berlaku untuk Anda.
                        @elseif ($peran === 'editor')
                            Baca bab untuk semua peran, lalu bab bertanda <b>Editor &amp; Admin</b>. Bab <b>Khusus Admin</b> tidak berlaku untuk Anda.
                        @else
                            Anda dapat melihat dan memantau semua berkas. Cukup baca bab untuk <b>Semua peran</b>; bab lain untuk staf yang mengelola data.
                        @endif
                    </p>
                </div>

                {{-- ===================== 1. TENTANG ===================== --}}
                <section id="tentang" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 1, 'judul' => 'Tentang aplikasi', 'k' => 'semua', 'badge' => $badge])
                    <p class="text-sm text-slate-600">
                        <b>Monitoring SPP &amp; SP2D Alsintan Prapanen</b> dipakai untuk memantau berkas pembayaran kontrak
                        bantuan alat dan mesin pertanian prapanen, mulai dari berkas masuk sampai <b>SP2D terbit</b>.
                    </p>
                    <ul class="mt-3 text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Data berkas tersimpan di <b>Google Sheets</b> milik bagian keuangan. Dashboard membaca dan menulis ke spreadsheet tersebut, jadi isinya selalu sama.</li>
                        <li>Dashboard memeriksa data setiap <b>1 menit</b> saat halaman aktif dan formulir tertutup. Klik tombol segarkan untuk memuat ulang. Jika tertulis <b>Gagal sinkron</b>, data yang terlihat mungkin belum terbaru.</li>
                        <li>Menu <b>Tahun</b> menampilkan tiga tahun terbaru. Pilih <b>Tahun lainnya</b> untuk mencari tahun lama. Bila tab aktif hilang, periksa tahun pengganti sebelum mengisi berkas.</li>
                    </ul>
                </section>

                {{-- ===================== 2. PERAN ===================== --}}
                <section id="peran" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 2, 'judul' => 'Peran & hak akses', 'k' => 'semua', 'badge' => $badge])
                    <p class="text-sm text-slate-600 mb-3">Setiap akun punya satu peran. Peran ditentukan oleh admin. Untuk Admin dan Editor, nama perannya tampil di pojok kanan atas, di bawah nama Anda.</p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs border border-slate-200 rounded-xl overflow-hidden">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="text-left p-2.5 font-bold">Yang bisa dilakukan</th>
                                    <th class="p-2.5 font-bold">Read Only</th>
                                    <th class="p-2.5 font-bold">Editor</th>
                                    <th class="p-2.5 font-bold">Admin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                @foreach ([
                                    ['Melihat dashboard, tabel, detail berkas, rekap SP2D', 1, 1, 1],
                                    ['Menambah, mengubah, dan menghapus berkas', 0, 1, 1],
                                    ['Memperbarui tahapan & menandai SP2D terbit / ditolak', 0, 1, 1],
                                    ['Menulis catatan berkas', 0, 1, 1],
                                    ['Mengelola akun pengguna', 0, 0, 1],
                                    ['Menambah tahun anggaran baru', 0, 0, 1],
                                    ['Melihat riwayat aktivitas', 0, 0, 1],
                                ] as [$apa, $v, $e, $a])
                                    <tr>
                                        <td class="p-2.5">{{ $apa }}</td>
                                        @foreach ([$v, $e, $a] as $boleh)
                                            <td class="p-2.5 text-center">{!! $boleh ? '<i class="fa-solid fa-check text-emerald-600"></i>' : '<span class="text-slate-300">&ndash;</span>' !!}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-2">Butuh peran lain? Hubungi admin aplikasi.</p>
                </section>

                {{-- ===================== 3. MASUK ===================== --}}
                <section id="masuk" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 3, 'judul' => 'Masuk & keluar', 'k' => 'semua', 'badge' => $badge])
                    <h3 class="text-sm font-extrabold text-slate-800 mb-2">Masuk</h3>
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Buka alamat aplikasi di browser (Chrome, Edge, atau Firefox).</li>
                        <li>Klik tombol <b>Masuk ke dasbor</b> (atau <b>Masuk</b> di pojok kanan atas). Panel login muncul dari kanan.</li>
                        <li>Isi <b>Username</b> dan <b>Password</b> yang diberikan admin.</li>
                        <li>Jawab soal penjumlahan pada gambar <b>CAPTCHA</b>, misalnya <i>6 + 4 = ?</i> dijawab <b>10</b>. Gambar sulit dibaca? Klik tombol <i class="fa-solid fa-arrows-rotate text-xs"></i> untuk soal baru.</li>
                        <li>Klik <b>Masuk</b>. Dashboard akan terbuka.</li>
                    </ol>
                    <div class="kotak mt-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                        <b>Lupa password atau akun belum ada?</b> Hubungi admin aplikasi. Demi keamanan, jangan meminjamkan akun kepada orang lain: semua perubahan tercatat atas nama akun yang dipakai.
                        Setelah 5 kali salah password atau CAPTCHA, login dikunci sementara selama 1 menit.
                    </div>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">Ganti password</h3>
                    <p class="text-sm text-slate-600">
                        Klik ikon <i class="fa-solid fa-key text-xs"></i> di pojok kanan atas, isi password lama, lalu password baru dua kali.
                        Password baru minimal 8 karakter dan berisi huruf serta angka. Segera ganti password yang diberikan admin saat pertama kali masuk.
                    </p>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">Keluar</h3>
                    <p class="text-sm text-slate-600">
                        Klik ikon <i class="fa-solid fa-right-from-bracket text-xs"></i> di pojok kanan atas. Biasakan keluar bila memakai komputer bersama.
                        Bila halaman dibiarkan terlalu lama, Anda akan diminta masuk lagi.
                    </p>
                </section>

                {{-- ===================== 4. DASHBOARD ===================== --}}
                <section id="dashboard" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 4, 'judul' => 'Membaca dashboard', 'k' => 'semua', 'badge' => $badge])
                    <p class="text-sm text-slate-600">Dashboard terdiri dari empat bagian, dari atas ke bawah.</p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">a. Bilah atas</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li><b>Tahun</b>: memilih tahun anggaran yang ditampilkan.</li>
                        <li><b>Nilai SP2D</b>: membuka halaman rekap nilai SP2D per perusahaan (bab 7).</li>
                        <li><b>Tersinkron</b> (dengan Google Sheets): klik untuk memuat ulang data.</li>
                        <li>Ikon <i class="fa-solid fa-circle-question text-xs"></i> membuka panduan ini; ikon <i class="fa-solid fa-right-from-bracket text-xs"></i> untuk keluar.</li>
                    </ul>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">b. Kartu ringkasan</h3>
                    <figure class="grid grid-cols-2 sm:grid-cols-5 gap-2 my-3">
                        @foreach ([
                            ['Total berkas SPP', 'Semua berkas di tahun terpilih', 'text-slate-800'],
                            ['Dalam proses', 'Masih di tahap 1 sampai 7', 'text-sky-700'],
                            ['Tertahan', 'Lebih dari 3 hari di satu tahap', 'text-amber-600'],
                            ['Ditolak', 'Berkas yang dikembalikan', 'text-rose-600'],
                            ['SP2D terbit', 'SP2D sudah terbit', 'text-emerald-700'],
                        ] as [$nama, $arti, $warna])
                            <div class="border border-slate-200 rounded-xl p-2.5">
                                <p class="text-[10px] font-bold text-slate-500">{{ $nama }}</p>
                                <p class="text-lg font-extrabold {{ $warna }}">123</p>
                                <p class="text-[10px] text-slate-400 leading-snug">{{ $arti }}</p>
                            </div>
                        @endforeach
                        <figcaption class="col-span-full text-[10px] text-slate-400">Contoh tampilan kartu (angka hanya ilustrasi).</figcaption>
                    </figure>
                    <p class="text-sm text-slate-600"><b>Klik salah satu kartu</b> untuk langsung menampilkan berkas dengan status itu di tabel.</p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">c. Pipeline 7 tahap &amp; capaian target</h3>
                    <p class="text-sm text-slate-600">
                        Menunjukkan <b>jumlah berkas di setiap tahap</b>. Setiap berkas hanya dihitung di tahap terjauh yang sudah dicapainya.
                        <b>Klik salah satu tahap</b> untuk melihat berkas-berkasnya di tabel. Grafik <b>Capaian target</b> membandingkan berkas SP2D terbit dengan total berkas.
                    </p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">d. Daftar berkas SPP</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li><b>Cari</b>: ketik nama perusahaan, NO SPP, nomor kontrak, jenis alat, atau No BAP/BAST/BAPP.</li>
                        <li>Gunakan filter <b>Jenis SPP</b> untuk menyaring berkas menurut isi kolom Z pada tahun aktif. Pilih <b>Belum diisi</b> untuk melihat berkas tanpa jenis SPP atau <b>Semua jenis SPP</b> untuk melepas filter.</li>
                        <li><b>Status</b>: saring berkas menurut status (Semua, SP2D Terbit, Dalam Proses, Tertahan, Belum Lengkap, Ditolak).</li>
                        <li><b>Urutkan</b>: klik judul kolom (No. SPP, Supplier, Nilai kontrak, Progres, Status). Bawaannya, berkas terbaru tampil paling atas.</li>
                        <li>Tabel menampilkan <b>10 berkas per halaman</b>; gunakan tombol halaman di bawah tabel.</li>
                        <li><b>Klik baris berkas</b> untuk membuka detail lengkapnya (bab 6).</li>
                        <li>Berkas yang <b>belum punya NO SPP</b> ditampilkan sebagai <span class="text-amber-700 font-bold">Belum ada NO SPP</span> beserta No BAP-nya, misalnya <i>BAP: 03/BAP/2026</i>.</li>
                    </ul>
                </section>

                {{-- ===================== 5. ALUR ===================== --}}
                <section id="alur" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 5, 'judul' => 'Alur berkas & status', 'k' => 'semua', 'badge' => $badge])
                    <p class="text-sm text-slate-600 mb-4">Setiap berkas melewati 7 tahap sebelum SP2D terbit. Tahap dianggap selesai bila tanggalnya sudah diisi.</p>
                    <figure class="flex flex-wrap items-center gap-y-2 mb-4">
                        @foreach (['Masuk Berkas', 'Cek Kelengkapan', 'Buat SPP', 'KTU–TTD PPK', 'Berkas Kembali', 'OTP PPK', 'Ke SPM'] as $i => $t)
                            <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-full bg-emerald-50 border border-emerald-100 text-[11px] font-semibold text-[#0e5935]">
                                <span class="w-4 h-4 rounded-full bg-[#0e5935] text-white text-[9px] font-extrabold flex items-center justify-center">{{ $i + 1 }}</span>{{ $t }}
                            </span>
                            <i class="fa-solid fa-chevron-right text-[9px] text-slate-300 mx-1"></i>
                        @endforeach
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-[#0e5935] text-white text-[11px] font-bold"><i class="fa-solid fa-check text-[9px]"></i> SP2D Terbit</span>
                    </figure>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs border border-slate-200">
                            <thead class="bg-slate-50 text-slate-600"><tr><th class="text-left p-2.5">Status</th><th class="text-left p-2.5">Artinya</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr><td class="p-2.5"><span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 font-bold">Dalam proses</span></td><td class="p-2.5">Berkas sedang berjalan di salah satu dari 7 tahap.</td></tr>
                                <tr><td class="p-2.5"><span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold">Tertahan</span></td><td class="p-2.5">Berkas dalam proses yang sudah <b>lebih dari 3 hari</b> berada di tahap yang sama. Perlu ditindaklanjuti.</td></tr>
                                <tr><td class="p-2.5"><span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 font-bold">Belum lengkap</span></td><td class="p-2.5">Berkas dalam proses yang nilai kontrak, nilai tagihan, jenis alat, jumlah unit, atau uraiannya masih kosong. Arahkan kursor ke tandanya atau buka detail berkas untuk melihat kolom yang kurang.</td></tr>
                                <tr><td class="p-2.5"><span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">SP2D terbit</span></td><td class="p-2.5">SP2D sudah terbit. Berkas selesai.</td></tr>
                                <tr><td class="p-2.5"><span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 font-bold">Ditolak</span></td><td class="p-2.5">Berkas dikembalikan atau tidak dapat diproses.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- ===================== 6. DETAIL ===================== --}}
                <section id="detail" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 6, 'judul' => 'Melihat detail berkas', 'k' => 'semua', 'badge' => $badge])
                    <p class="text-sm text-slate-600">Klik baris berkas di tabel (atau ikon <i class="fa-regular fa-eye text-xs"></i>). Jendela detail berisi:</p>
                    <ul class="mt-2 text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li><b>Informasi kontrak &amp; rekanan</b>: supplier, nomor kontrak, jenis alat, masa kontrak, adendum, uraian pembayaran.</li>
                        <li><b>Rincian keuangan &amp; perpajakan</b>: nilai kontrak, tagihan, SP2D, sisa kontrak, PPN, PPH, denda, sumber dana, kode MAK.</li>
                        <li><b>Dokumen &amp; tanggal berkas</b>: No BAP, BAST, BAPP, tanggal SPP dan SPM.</li>
                        <li><b>Progres 7 tahap</b>: tanggal setiap tahap yang sudah selesai.</li>
                        <li><b>Informasi SP2D</b>: nomor, tanggal, dan nilai pencairan bila sudah terbit.</li>
                        <li><b>Catatan</b>: keterangan tambahan dari staf keuangan, bila ada.</li>
                    </ul>
                    <p class="text-sm text-slate-600 mt-2">Tutup dengan tombol <b>Tutup</b> atau tombol Esc.</p>
                </section>

                {{-- ===================== 7. REKAP ===================== --}}
                <section id="rekap" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 7, 'judul' => 'Rekap nilai SP2D per PT', 'k' => 'semua', 'badge' => $badge])
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Klik tombol <b>Nilai SP2D</b> di bilah atas.</li>
                        <li>Bagian atas menampilkan <b>total nilai SP2D</b>, <b>total nilai kontrak</b>, dan <b>persentase realisasi</b> pada tahun terpilih.</li>
                        <li>Nama seperti "PT. ABC", "ABC", dan "PT ABC TUNDA BAYAR" digabung. CV ABC tetap terpisah dari PT ABC.</li>
                        <li>Jika satu penyedia mencantumkan nomor dan nilai kontrak yang sama di beberapa berkas, rekap menghitung nilai kontrak sekali. Tagihan dan pencairan tetap dihitung per berkas. Periksa angka pembanding di <b>Rekap sementara</b> bila tiap baris berisi porsi termin.</li>
                        <li>Jika nominal untuk nomor kontrak yang sama berbeda, rekap menjumlahkan nominal tiap baris dan menandai penyedia untuk diperiksa. Cocokkan dengan kontrak dan adendum sebelum menggunakan angka realisasi.</li>
                        <li>Berkas berstatus SP2D tanpa nominal pencairan yang valid tetap dihitung sebagai berkas terbit. Total pencairan hanya menjumlahkan nilai SP2D yang valid. Periksa peringatan di bawah kartu ringkasan.</li>
                        <li>Tabel di bawahnya berisi daftar perusahaan. Gunakan kotak <b>Cari nama PT</b> atau tombol <b>Terbesar / Terkecil</b> untuk mengurutkan.</li>
                        <li><b>Klik nama perusahaan</b> untuk melihat rincian berkas SPP dan SP2D perusahaan itu.</li>
                        <li>Klik <b>Dashboard</b> di bilah atas untuk kembali.</li>
                    </ol>
                </section>

                {{-- ===================== 8. TAMBAH ===================== --}}
                <section id="tambah" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 8, 'judul' => 'Menambah berkas baru', 'k' => 'editor', 'badge' => $badge])
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Pastikan <b>tahun</b> di bilah atas sudah benar, lalu klik <b>+ Tambah SPP</b>.</li>
                        <li>Isi formulir yang terdiri dari 4 tab: <b>Kontrak</b>, <b>Keuangan</b>, <b>Alur berkas</b>, dan <b>SP2D</b>. Pindah tab dengan tombol <b>Lanjut</b> atau klik nama tabnya.</li>
                        <li>Untuk <b>nama PT</b>, <b>jenis alat</b>, <b>jenis SPP</b>, dan <b>sumber dana</b>, klik kolom lalu ketik sebagian nama untuk mencari. Untuk menambahkan pilihan baru, klik <b>Tambah</b> lalu <b>Simpan</b>. Pilihan baru langsung terpilih dan bisa dipakai lagi.</li>
                        <li>Berkas baru memakai <b>SPP-LS</b> dan <b>RM</b>. Keduanya bisa diganti atau dikosongkan. Jenis SPP baru juga ditambahkan ke dropdown yang sudah ada di kolom Z. Sumber dana masuk ke kolom AA saat berkas disimpan.</li>
                        <li>Di tab <b>Keuangan</b>, isi <b>Nilai tagihan / SPM</b> untuk satu pembayaran. Jika sesuai dengan dokumen, klik <b>Pakai contoh 2026</b> untuk menghitung PPN 11% yang sudah termasuk dalam tagihan dan PPh 1,5% dari nilai setelah PPN dikurangi.</li>
                        <li>Tagihan sudah termasuk pajak. Pilih tarif PPN dan PPh yang sesuai atau klik <b>Tambah tarif</b>. Nominal otomatis dibulatkan ke rupiah terdekat. Isi 0 jika tidak ada pajak. Total PPN dan PPh tidak boleh melebihi nilai tagihan.</li>
                        <li>Estimasi SP2D dihitung dari tagihan dikurangi PPN dan PPh. Isi nilai sesuai dokumen atau klik <b>Gunakan hasil perhitungan</b> untuk menyalin estimasi. Angka yang disalin bisa diedit. Jika pajak berubah, cek kembali nominal sebelum menyimpan.</li>
                        <li>Periksa nominal sebelum menyimpan. Pilih <b>Manual</b> jika nominal pada dokumen berbeda. PPN masuk ke kolom R dan PPh ke kolom S. Denda tetap diisi manual.</li>
                        <li>Klik <b>Simpan SPP</b>. Berkas langsung tersimpan ke spreadsheet dan muncul paling atas di tabel.</li>
                    </ol>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">PDF kontrak dan adendum</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Isi penyedia, nomor kontrak, dan NO SPP, lalu buka <b>Lampiran SPP</b> di tab Kontrak. Jika NO SPP belum ada, isi nomor BAP, BAST, atau BAPP di tab Keuangan. Admin dan Editor dapat mengunggah satu PDF utama dan beberapa PDF adendum. Batas tiap file {{ config('spp.pdf_max_mb') }} MB.</li>
                        <li>Setiap SPP memiliki lampiran sendiri, meski penyedia dan nomor kontraknya sama. Berkas utama bisa berisi satu bundel SPP, Karwas, dan kontrak. Klik <b>Lihat</b> atau <b>Unduh</b> untuk membuka PDF. Jika nomor berkas ganda, perbaiki dulu nomornya dan buka kembali detail.</li>
                        <li>Di formulir Tambah atau Ubah, tunggu progres 100% lalu simpan SPP. Untuk melengkapi berkas lama, buka detail SPP, pilih PDF lalu klik <b>Simpan dokumen</b>. Isian nomor dan tanggal adendum di spreadsheet tetap diisi terpisah.</li>
                        <li>Jika transfer terputus, klik <b>Lanjutkan</b> sebelum menutup jendela. PDF tidak tersimpan dalam draf. Jika SPP sudah tersimpan tetapi PDF belum terkonfirmasi, gunakan <b>Coba simpan PDF lagi</b> di atas tabel.</li>
                        <li><b>Ganti</b> menghapus file lama secara permanen setelah PDF baru berhasil disimpan. Hanya Admin dapat memilih <b>Hapus</b> di detail SPP. Periksa nama file sebelum mengonfirmasi. Penghapusan PDF tidak dapat dibatalkan dan tidak menghapus data SPP.</li>
                    </ul>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">Kolom wajib (bertanda <span class="text-rose-600">*</span>)</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Nama supplier dan nomor kontrak.</li>
                        <li><b>NO SPP</b> boleh kosong bila nomornya belum terbit, <b>asal No BAP, BAST, atau BAPP</b> (tab Keuangan) sudah diisi. Nomor itu dipakai sebagai pengenal berkas sampai NO SPP diisi.</li>
                    </ul>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">Kolom yang bisa menyusul</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Nilai kontrak, nilai tagihan, jenis alat, jumlah unit, dan uraian pembayaran boleh dikosongkan saat input awal, lalu dilengkapi kemudian (juga oleh Editor lain) lewat tombol <b>Ubah</b>.</li>
                        <li>Selama masih ada yang kosong, berkas diberi tanda <b>Belum lengkap</b>. Untuk melihat semuanya, pilih <b>Status: Belum Lengkap</b> di atas tabel.</li>
                        <li>Kelima kolom itu <b>wajib terisi sebelum berkas ditandai SP2D</b>.</li>
                    </ul>
                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">Aturan pengisian</h3>
                    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Nilai uang ditulis angka, misalnya <b>Rp 1.500.000</b> atau <b>1500000</b>. Di bawah kolom akan muncul tulisan terbilang (mis. <i>satu juta lima ratus ribu rupiah</i>) untuk memastikan jumlah nolnya benar.</li>
                        <li>Jumlah unit berupa angka bulat, misalnya <b>30</b>.</li>
                        <li><b>Tanggal masuk berkas</b> (tab Alur berkas) yang dikosongkan otomatis diisi tanggal hari ini, sehingga berkas langsung tercatat di tahap 1.</li>
                        <li>Nilai tagihan tidak boleh melebihi nilai kontrak; nilai SP2D tidak boleh melebihi nilai tagihan.</li>
                        <li>Tanggal selesai kontrak tidak boleh sebelum tanggal mulai. Nomor dan tanggal adendum diisi berpasangan.</li>
                        <li>NO SPP tidak boleh sama dengan berkas lain di tahun yang sama, begitu juga No BAP/BAST/BAPP yang menjadi pengenal berkas. Begitu diketik, muncul tulisan merah <b>telah dipakai</b> dan berkas tidak bisa disimpan. Bila itu berkas yang sama, lengkapi lewat tombol <b>Ubah</b>.</li>
                        <li>Status <b>SP2D</b> hanya bisa dipilih bila nomor, tanggal, dan nilai SP2D sudah diisi dan berkas sudah lengkap.</li>
                    </ul>
                    <div class="kotak mt-4 p-3 rounded-xl bg-sky-50 border border-sky-200 text-xs text-sky-800">
                        Bila ada isian yang kurang atau salah, kolomnya ditandai merah dan muncul pesan di bagian bawah. Perbaiki kolom tersebut lalu simpan lagi.
                    </div>
                </section>

                {{-- ===================== 9. PERBARUI ===================== --}}
                <section id="perbarui" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 9, 'judul' => 'Memperbarui berkas', 'k' => 'editor', 'badge' => $badge])

                    <h3 class="text-sm font-extrabold text-slate-800 mb-2">a. Mengisi tahapan</h3>
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Buka detail berkas (klik barisnya di tabel).</li>
                        <li>Di bagian <b>Progres 7 Tahap Alur Berkas</b>, isi tanggal pada tahap yang sudah selesai. Kosongkan tanggal untuk membatalkan tahap.</li>
                        <li>Klik <b>Simpan tahapan</b>. Bila jendela ditutup sebelum disimpan, Anda akan diingatkan.</li>
                    </ol>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">b. Menandai SP2D terbit</h3>
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Buka detail berkas dalam proses. Lengkapi nomor SPP atau nomor BA dan kolom yang masih kosong lewat <b>Ubah</b>. Bila Anda mengubah tanggal tahapan, klik <b>Simpan tahapan</b> terlebih dahulu.</li>
                        <li>Di bagian <b>Penerbitan SP2D Cepat</b>, periksa nomor, tanggal dan nilai SP2D. Nominal yang sudah tersimpan tetap tampil. Jika kolom kosong, ketik nilai resmi atau klik <b>Gunakan hasil perhitungan</b> bila estimasinya sesuai.</li>
                        <li>Klik <b>Tandai SP2D Terbit</b>. Status berkas berubah menjadi SP2D terbit.</li>
                    </ol>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">c. Mengubah data berkas</h3>
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Buka detail berkas, lalu klik <b>Ubah Berkas</b> (atau ikon <i class="fa-solid fa-pen text-xs"></i> di tabel).</li>
                        <li>Ubah isian yang perlu, lalu klik <b>Perbarui SPP</b>. Hanya kolom yang diubah yang dikirim ke spreadsheet.</li>
                    </ol>
                    <p class="text-sm text-slate-600 mt-2">Bila NO SPP baru terbit untuk berkas yang sebelumnya dikenali lewat No BAP, cukup isi kolom <b>NO SPP</b>. Catatan berkas ikut pindah otomatis.</p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">d. Menandai berkas ditolak</h3>
                    <p class="text-sm text-slate-600">Klik <b>Ubah Berkas</b> &rarr; tab <b>SP2D</b> &rarr; pada <b>Status dokumen</b> pilih <b>Ditolak</b> &rarr; tulis alasannya di <b>Catatan</b> &rarr; <b>Perbarui SPP</b>.</p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">e. Catatan berkas</h3>
                    <p class="text-sm text-slate-600">Kolom <b>Catatan</b> (tab SP2D pada formulir) untuk keterangan tambahan, misalnya kekurangan dokumen. Catatan tampil di detail berkas dan bisa dicari dari kotak cari di tabel.</p>

                    <h3 class="text-sm font-extrabold text-slate-800 mt-5 mb-2">f. Menghapus berkas</h3>
                    <p class="text-sm text-slate-600">Buka detail berkas &rarr; <b>Hapus Berkas</b> &rarr; konfirmasi. Baris akan dihapus dari spreadsheet, jadi <b>pastikan berkasnya benar</b>. Bila salah hapus, minta admin memulihkannya dari riwayat versi Google Sheets.</p>
                </section>

                {{-- ===================== 10. SPREADSHEET ===================== --}}
                <section id="spreadsheet" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 10, 'judul' => 'Mengubah langsung di spreadsheet', 'k' => 'editor', 'badge' => $badge])
                    <p class="text-sm text-slate-600">Staf yang punya akses ke Google Sheets boleh mengisi data langsung di sana. Perubahan muncul di dashboard dalam sekitar 1 menit. Agar dashboard tetap membaca data dengan benar:</p>
                    <ul class="mt-2 text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li><b>Jangan mengubah, menyisipkan, atau menghapus kolom</b>, termasuk baris judul. Tab yang susunannya berubah tidak akan bisa dibuka di dashboard.</li>
                        <li>Jangan mengganti nama tab tahun (mis. <b>2026</b>).</li>
                        <li>Kolom <b>KET</b> hanya diisi <b>SP2D</b>, <b>DITOLAK</b>, atau dikosongkan (masih proses). Keterangan lain sebaiknya ditulis di Catatan lewat dashboard.</li>
                        <li>Setiap berkas harus punya <b>NO SPP</b>, atau No BAP/BAST/BAPP bila NO SPP belum ada, dan nomor itu tidak boleh dobel.</li>
                        <li>Perubahan langsung di spreadsheet tercatat di riwayat dengan sumber <b>Spreadsheet</b>, tanpa nama pengedit.</li>
                    </ul>
                </section>

                {{-- ===================== 11. AKUN ===================== --}}
                <section id="akun" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 11, 'judul' => 'Kelola akun pengguna', 'k' => 'admin', 'badge' => $badge])
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Di dashboard, klik ikon <i class="fa-solid fa-users-gear text-xs"></i> <b>Kelola Akun Pengguna</b> di pojok kanan atas.</li>
                        <li>Untuk akun baru: isi <b>Nama Lengkap</b>, <b>Username</b>, pilih <b>Hak Akses</b> (Read Only, Editor, atau Admin), isi <b>Password</b> (minimal 8 karakter, berisi huruf dan angka), lalu <b>Simpan Akun</b>.</li>
                        <li>Untuk mengubah peran atau mengatur ulang password: klik tombol ubah pada daftar akun, ubah isiannya, lalu simpan. Kosongkan password bila tidak ingin mengubahnya.</li>
                        <li>Sampaikan username dan password kepada pengguna secara pribadi, bukan di grup, dan minta pengguna segera menggantinya lewat ikon <i class="fa-solid fa-key text-xs"></i>.</li>
                    </ol>
                    <ul class="mt-3 text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li>Buat <b>satu akun untuk satu orang</b>, supaya riwayat aktivitas jelas.</li>
                        <li>Berikan peran <b>Editor</b> hanya kepada staf yang memproses berkas; selebihnya cukup <b>Read Only</b>.</li>
                        <li>Hapus atau turunkan peran akun staf yang sudah pindah tugas.</li>
                    </ul>
                </section>

                {{-- ===================== 12. TAHUN ===================== --}}
                <section id="tahun" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 12, 'judul' => 'Menambah tahun anggaran', 'k' => 'admin', 'badge' => $badge])
                    <ol class="langkah space-y-2 text-sm text-slate-600">
                        <li>Klik tombol <b>Tahun</b> di bilah atas.</li>
                        <li>Klik <b>Tambah Tahun Baru</b>, isi tahunnya (4 angka, misalnya 2027), lalu konfirmasi.</li>
                        <li>Tab baru dengan format kolom yang benar akan dibuat di spreadsheet dan bisa langsung dipilih.</li>
                    </ol>
                    <p class="text-sm text-slate-600 mt-2">Tab tahun hanya dibuat lewat tombol ini. Tab yang dibuat sendiri di spreadsheet harus memakai judul kolom yang sama persis dengan tab tahun lain.</p>
                </section>

                {{-- ===================== 13. RIWAYAT ===================== --}}
                <section id="riwayat" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 13, 'judul' => 'Riwayat aktivitas', 'k' => 'admin', 'badge' => $badge])
                    <p class="text-sm text-slate-600">Klik ikon <i class="fa-solid fa-clock-rotate-left text-xs"></i> di pojok kanan atas. Halaman ini mencatat siapa mengubah apa dan kapan.</p>
                    <ul class="mt-2 text-sm text-slate-600 list-disc pl-5 space-y-1">
                        <li><b>Web</b>: perubahan lewat dashboard, lengkap dengan nama pengguna.</li>
                        <li><b>Spreadsheet</b>: perubahan langsung di Google Sheets. Nama pengedit tidak diketahui; waktu yang tercatat adalah saat perubahan terdeteksi.</li>
                        <li><b>Sistem</b>: proses otomatis, misalnya sinkron awal data.</li>
                    </ul>
                    <p class="text-sm text-slate-600 mt-2">Gunakan saringan sumber, jenis aktivitas, dan kotak cari (NO SPP, nama, keterangan). Klik <b>Rincian</b> untuk melihat nilai sebelum dan sesudah diubah.</p>
                </section>

                {{-- ===================== 14. TANYA JAWAB ===================== --}}
                <section id="tanya" class="bab bg-white border border-slate-200 rounded-2xl p-5 sm:p-7">
                    @include('partials.panduan-judul', ['no' => 14, 'judul' => 'Tanya jawab', 'k' => 'semua', 'badge' => $badge])
                    <div class="divide-y divide-slate-100 text-sm">
                        @foreach ([
                            ['Data tidak muncul atau muncul pesan "Gagal memuat data".', 'Periksa koneksi internet, lalu klik tanda "Tersinkron" atau tombol Coba Lagi. Bila tetap gagal, hubungi admin.'],
                            ['Muncul pesan "Tab ... belum sesuai format 36 kolom".', 'Tab tahun tersebut di spreadsheet masih memakai susunan lama, sehingga belum bisa ditampilkan agar datanya tidak salah baca. Pilih tahun lain atau hubungi admin.'],
                            ['Muncul pesan "Data tahun ... belum ada di spreadsheet".', 'Tab untuk tahun itu belum dibuat. Admin dapat menambahkannya lewat menu Tambah Tahun Baru.'],
                            ['Kenapa saya tidak melihat tombol Tambah SPP / Ubah / Hapus?', 'Akun Anda berperan Read Only. Hubungi admin bila tugas Anda memerlukan peran Editor.'],
                            ['Berkas yang baru diisi di spreadsheet belum tampil.', 'Tunggu sekitar 1 menit atau klik tanda "Tersinkron". Pastikan barisnya punya NO SPP atau No BAP/BAST/BAPP.'],
                            ['Muncul peringatan data berkas sudah berubah.', 'Salin isian yang masih diperlukan sebelum menutup jendela. Setelah daftar diperbarui, buka kembali berkas dan periksa perubahan petugas lain sebelum mengisi ulang.'],
                            ['Saat menyimpan muncul pesan berwarna merah.', 'Baca pesannya: biasanya ada kolom wajib yang kosong, format angka salah, atau nomor sudah dipakai berkas lain. Kolom yang bermasalah ditandai merah.'],
                            ['Muncul pesan "Berkas tidak ditemukan".', 'Berkas mungkin baru dihapus atau nomornya diubah oleh orang lain. Muat ulang halaman.'],
                            ['Diminta login ulang padahal tidak keluar.', 'Sesi berakhir karena halaman terlalu lama dibiarkan. Masuk kembali seperti biasa.'],
                            ['Siapa yang bisa saya hubungi?', 'Admin aplikasi monitoring SPP Ditjen PSP.'],
                        ] as [$tanya, $jawab])
                            <div class="py-3">
                                <p class="font-bold text-slate-800">{{ $tanya }}</p>
                                <p class="text-slate-600 mt-0.5">{{ $jawab }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>

                <p class="text-[11px] text-slate-400 text-center pb-4">Panduan ini mengikuti versi aplikasi yang sedang berjalan.</p>
            </div>
        </div>
    </main>

    @include('partials.toast')

    @include('partials.auth-config')
    <script src="{{ asset('js/common.js') }}?v={{ filemtime(public_path('js/common.js')) }}"></script>
    <script>
        // Unduh PDF langsung (tanpa jendela cetak / printer): salin isi panduan, ubah ke PDF di browser
        function muatHtml2Pdf() {
            if (window.html2pdf) return Promise.resolve();
            return new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = @json(asset('vendor/html2pdf/html2pdf.bundle.min.js').'?v='.filemtime(public_path('vendor/html2pdf/html2pdf.bundle.min.js')));
                s.onload = resolve;
                s.onerror = () => reject(new Error('Pustaka PDF gagal dimuat. Muat ulang halaman lalu coba lagi.'));
                document.head.appendChild(s);
            });
        }

        async function unduhPanduanPdf() {
            const btn = document.getElementById('btn-unduh-pdf');
            if (!btn || btn.disabled) return;
            btn.disabled = true;

            const tirai = document.createElement('div');
            tirai.id = 'pdf-tirai';
            tirai.innerHTML = '<div class="text-center text-sm text-slate-600"><i class="fa-solid fa-spinner fa-spin text-2xl text-[#0e5935] mb-3"></i><p class="font-bold">Menyiapkan PDF...</p><p class="text-xs text-slate-400 mt-1">Tunggu sebentar, file akan terunduh otomatis.</p></div>';
            const salinan = document.querySelector('main.panduan').cloneNode(true);
            salinan.classList.add('mode-pdf');
            // id di salinan diberi awalan supaya tidak bentrok dengan halaman asli
            salinan.querySelectorAll('[id]').forEach(el => { el.id = 'pdf-' + el.id; });
            document.body.appendChild(tirai);

            try {
                await muatHtml2Pdf();
                await html2pdf().set({
                    margin: [12, 12, 14, 12],
                    filename: 'Panduan Monitoring SPP & SP2D.pdf',
                    image: { type: 'jpeg', quality: 0.95 },
                    html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['css', 'legacy'], before: ['#pdf-tambah', '#pdf-akun'], avoid: ['tr', 'figure', '.kotak', 'h2', 'h3', 'li', '.py-3'] },
                }).from(salinan).save();
                showToast('PDF panduan berhasil diunduh.', 'success');
            } catch (err) {
                console.error(err);
                showToast(err.message || 'Gagal membuat PDF. Coba lagi atau gunakan tombol Cetak.', 'error');
            } finally {
                tirai.remove();
                btn.disabled = false;
            }
        }

        // Sorot bab yang sedang dibaca di daftar isi
        (function () {
            const links = Array.from(document.querySelectorAll('.toc a[href^="#"]'));
            if (!links.length || !('IntersectionObserver' in window)) return;
            const byId = Object.fromEntries(links.map(a => [a.getAttribute('href').slice(1), a]));
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    links.forEach(a => a.classList.remove('aktif'));
                    byId[entry.target.id]?.classList.add('aktif');
                });
            }, { rootMargin: '-30% 0px -60% 0px' });
            document.querySelectorAll('.panduan section[id]').forEach(s => observer.observe(s));
        })();
    </script>
</body>
</html>
