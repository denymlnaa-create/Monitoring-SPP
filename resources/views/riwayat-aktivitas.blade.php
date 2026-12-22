<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head-assets', [
        'pageTitle' => 'Riwayat Aktivitas - Monitoring SPP & SP2D Ditjen PSP',
        'includeChartJs' => false,
    ])
</head>
<body class="min-h-screen text-slate-800 antialiased flex flex-col bg-[#f8fafc]">

    @include('partials.header')

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Judul Halaman -->
        <div class="dash-enter dash-enter-1">
            <nav class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-400 mb-1.5" aria-label="Lokasi halaman">
                    <a href="{{ route('dashboard') }}" id="rekap-back-link" class="inline-flex items-center gap-1 text-[#0e5935] hover:underline">
                        <i class="fa-solid fa-house text-[10px]"></i><span>Dashboard</span>
                    </a>
                    <i class="fa-solid fa-chevron-right text-[8px]"></i>
                    <span class="text-slate-500">Riwayat Aktivitas</span>
                </nav>
            <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">Riwayat Aktivitas</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Catatan siapa mengubah apa dan kapan, baik lewat web maupun langsung di Google Sheets
                (Tahun <span class="active-year-label font-semibold text-slate-700">2026</span>, plus aktivitas akun &amp; login)
            </p>
        </div>

        <!-- Keterangan sumber perubahan -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 dash-enter dash-enter-2">
            <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-start space-x-3">
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-[#0e5935] flex items-center justify-center text-xs shrink-0"><i class="fa-solid fa-globe"></i></span>
                <div>
                    <p class="text-xs font-extrabold text-slate-900">Web</p>
                    <p class="text-[11px] text-slate-500 mt-0.5">Perubahan lewat dashboard. Nama pengguna yang login tercatat.</p>
                </div>
            </div>
            <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-start space-x-3">
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs shrink-0"><i class="fa-solid fa-table"></i></span>
                <div>
                    <p class="text-xs font-extrabold text-slate-900">Spreadsheet</p>
                    <p class="text-[11px] text-slate-500 mt-0.5">Diedit langsung di Google Sheets. Pengedit tidak diketahui; waktu = saat terdeteksi.</p>
                </div>
            </div>
            <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-start space-x-3">
                <span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-500 flex items-center justify-center text-xs shrink-0"><i class="fa-solid fa-gear"></i></span>
                <div>
                    <p class="text-xs font-extrabold text-slate-900">Sistem</p>
                    <p class="text-[11px] text-slate-500 mt-0.5">Proses otomatis, misalnya sinkron awal data ke database.</p>
                </div>
            </div>
        </div>

        <!-- Tabel Riwayat -->
        <section class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden dash-enter dash-enter-3">
            <div class="p-5 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Daftar Aktivitas</h3>
                    <p class="text-xs text-slate-400 mt-0.5" id="log-summary">Memuat...</p>
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full lg:w-auto">
                    <!-- Filter Sumber -->
                    <div class="inline-flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200 shrink-0" id="log-source-filter">
                        <button type="button" data-source="" class="log-source-btn px-3 py-1 rounded-lg text-[11px] font-bold bg-white text-slate-900 shadow-2xs transition">Semua</button>
                        <button type="button" data-source="web" class="log-source-btn px-3 py-1 rounded-lg text-[11px] font-semibold text-slate-600 hover:text-slate-900 transition">Web</button>
                        <button type="button" data-source="spreadsheet" class="log-source-btn px-3 py-1 rounded-lg text-[11px] font-semibold text-slate-600 hover:text-slate-900 transition">Spreadsheet</button>
                    </div>

                    <!-- Filter Kategori -->
                    <select id="log-category" class="text-xs px-3 py-1.5 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white shrink-0">
                        <option value="">Semua aktivitas</option>
                        <option value="spp">Data SPP</option>
                        <option value="akun">Kelola akun</option>
                        <option value="login">Login / logout</option>
                    </select>

                    <!-- Pencarian -->
                    <div class="relative flex-1 sm:flex-initial sm:w-60">
                        <input type="text" id="log-search" placeholder="Cari NO SPP, nama, keterangan..."
                            class="text-xs px-3.5 py-1.5 pl-8 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] w-full transition">
                        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2.5 text-slate-400 text-xs"></i>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50/90 text-slate-400 border-b border-slate-200 text-[11px]">
                        <tr>
                            <th class="py-3 px-5 font-semibold whitespace-nowrap">Waktu</th>
                            <th class="py-3 px-4 font-semibold whitespace-nowrap">Pengguna</th>
                            <th class="py-3 px-4 font-semibold whitespace-nowrap">Aktivitas</th>
                            <th class="py-3 px-4 font-semibold">Keterangan</th>
                            <th class="py-3 px-4 font-semibold whitespace-nowrap">Sumber</th>
                            <th class="py-3 px-4 font-semibold text-right whitespace-nowrap">Rincian</th>
                        </tr>
                    </thead>
                    <tbody id="log-table-body" class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-400">
                                <i class="fa-solid fa-spinner fa-spin text-emerald-600 mr-1.5"></i> Memuat riwayat aktivitas...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginasi -->
            <div class="px-5 py-3 border-t border-slate-200 flex items-center justify-between gap-3 text-xs">
                <span class="text-slate-400" id="log-page-info"></span>
                <div class="flex items-center gap-2">
                    <button type="button" id="log-prev" class="px-3 py-1.5 rounded-xl border border-slate-200 font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                        <i class="fa-solid fa-chevron-left text-[10px] mr-1"></i> Sebelumnya
                    </button>
                    <button type="button" id="log-next" class="px-3 py-1.5 rounded-xl border border-slate-200 font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                        Berikutnya <i class="fa-solid fa-chevron-right text-[10px] ml-1"></i>
                    </button>
                </div>
            </div>
        </section>
    </main>

    @include('partials.toast')

    @include('partials.auth-config')
    <script src="{{ asset('js/common.js') }}?v={{ filemtime(public_path('js/common.js')) }}"></script>
    <script src="{{ asset('js/riwayat-aktivitas.js') }}?v={{ filemtime(public_path('js/riwayat-aktivitas.js')) }}"></script>
</body>
</html>
