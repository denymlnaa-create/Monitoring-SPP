<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head-assets', [
        'pageTitle' => 'Rekap Nilai SP2D per Perusahaan - Alsintan Prapanen Ditjen PSP',
        'includeChartJs' => false,
    ])
</head>
<body class="min-h-screen text-slate-800 antialiased flex flex-col bg-[#f8fafc]">

    <!-- 1. Header Navbar -->
    @include('partials.header', ['isRekapPage' => true])

    <!-- 2. Konten Utama Halaman Rekap Nilai SP2D -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Breadcrumb & Judul Halaman -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 dash-enter dash-enter-1">
            <div>
                <nav class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-400 mb-1.5" aria-label="Lokasi halaman">
                    <a href="{{ route('dashboard') }}" id="rekap-back-link" class="inline-flex items-center gap-1 text-[#0e5935] hover:underline">
                        <i class="fa-solid fa-house text-[10px]"></i><span>Dashboard</span>
                    </a>
                    <i class="fa-solid fa-chevron-right text-[8px]"></i>
                    <span class="text-slate-500">Nilai SP2D</span>
                </nav>
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                    Rekapitulasi Nilai SP2D per Perusahaan
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Total pencairan SP2D Tahun <span class="active-year-label font-semibold text-slate-700">2026</span> secara keseluruhan dan per PT penyedia barang
                </p>
            </div>
        </div>

        <!-- 3 Kartu Ringkasan Nominal Keseluruhan -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 dash-enter dash-enter-2">
            <!-- Total Keseluruhan Nilai SP2D -->
            <div class="bg-emerald-50/80 border-2 border-emerald-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                <p class="text-[11px] font-bold text-[#0e5935] uppercase tracking-wider">Total nilai SP2D keseluruhan</p>
                <h3 class="text-2xl sm:text-3xl font-extrabold text-[#0e5935] mt-2 tabular-nums tracking-tight" id="sp2d-summary-total">
                    Rp 0
                </h3>
                <p class="text-xs text-emerald-800/80 font-medium mt-3" id="sp2d-summary-sub">
                    0 berkas SP2D cair &bull; 0 perusahaan
                </p>
            </div>

            <!-- Total Nilai Kontrak -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total nilai kontrak</p>
                <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-2 tabular-nums tracking-tight" id="sp2d-summary-kontrak">
                    Rp 0
                </h3>
                <p class="text-xs text-slate-400 font-medium mt-3" id="sp2d-summary-tagihan">
                    Tagihan / SPM: Rp 0
                </p>
            </div>

            <!-- Realisasi Pencairan SP2D -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Realisasi SP2D</p>
                    <span class="text-sm font-extrabold text-[#0e5935] tabular-nums" id="sp2d-summary-pct">0%</span>
                </div>
                <div class="my-3">
                    <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                        <div id="sp2d-summary-bar" class="bg-[#0e5935] h-2.5 rounded-full transition-all duration-700 ease-out" style="width: 0%"></div>
                    </div>
                </div>
                <p class="text-xs text-slate-400 font-medium" id="sp2d-summary-pt-count">
                    0 dari 0 perusahaan telah SP2D
                </p>
            </div>
        </div>

        <p id="rekap-warning" role="status" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800"></p>

        <!-- Tabel Rekapitulasi per Perusahaan (PT) -->
        <section id="rekap-sp2d-section"
            class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden dash-enter dash-enter-3 transition-shadow duration-300 hover:shadow-md">

            <!-- Kontrol Pencarian & Filter PT -->
            <div class="p-5 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Daftar Nilai SP2D per PT / Penyedia</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Klik salah satu perusahaan untuk melihat rincian berkas SPP &amp; SP2D</p>
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full lg:w-auto">
                    <!-- Urutkan Nilai SP2D: Terbesar / Terkecil -->
                    <div class="inline-flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200 shrink-0">
                        <button type="button" id="rekap-pt-sort-desc" onclick="setRekapPtSort('desc')"
                            class="inline-flex items-center space-x-1 px-3 py-1 rounded-lg text-[11px] font-bold bg-white text-slate-900 shadow-2xs transition">
                            <i class="fa-solid fa-arrow-down-wide-short text-[10px] text-[#0e5935]"></i>
                            <span>Terbesar</span>
                        </button>
                        <button type="button" id="rekap-pt-sort-asc" onclick="setRekapPtSort('asc')"
                            class="inline-flex items-center space-x-1 px-3 py-1 rounded-lg text-[11px] font-semibold text-slate-600 hover:text-slate-900 transition">
                            <i class="fa-solid fa-arrow-up-short-wide text-[10px] text-slate-400"></i>
                            <span>Terkecil</span>
                        </button>
                    </div>

                    <!-- Search Nama PT -->
                    <div class="relative flex-1 sm:flex-initial sm:w-64">
                        <input type="text" id="rekap-pt-search" oninput="handleRekapPtSearch(this.value)"
                            placeholder="Cari nama PT / penyedia..."
                            class="text-xs px-3.5 py-1.5 pl-8 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] w-full transition">
                        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2.5 text-slate-400 text-xs"></i>
                    </div>
                </div>
            </div>

            <!-- Tabel Penuh per Perusahaan -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50/90 text-slate-400 font-bold border-b border-slate-200 text-[11px]">
                        <tr>
                            <th class="py-3 px-5 font-semibold">Perusahaan / PT</th>
                            <th class="py-3 px-4 font-semibold text-center whitespace-nowrap">Berkas SP2D</th>
                            <th class="py-3 px-4 font-semibold text-right whitespace-nowrap">Total Nilai Kontrak</th>
                            <th class="py-3 px-5 font-semibold text-right whitespace-nowrap">Total Nilai SP2D</th>
                            <th class="py-3 px-4 text-right font-semibold whitespace-nowrap">Rincian</th>
                        </tr>
                    </thead>
                    <tbody id="rekap-pt-table-body" class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td colspan="5" class="text-center py-10 text-slate-400">
                                <i class="fa-solid fa-spinner fa-spin text-emerald-600 mr-1.5"></i> Memuat rekapitulasi nilai SP2D...
                            </td>
                        </tr>
                    </tbody>
                    <tfoot id="rekap-pt-table-footer" class="bg-emerald-50/90 border-t-2 border-emerald-200 text-xs font-extrabold text-slate-900">
                        <tr>
                            <td class="py-3.5 px-5">
                                <span id="rekap-pt-footer-label">Total Keseluruhan (0 Perusahaan)</span>
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap" id="rekap-pt-footer-berkas">0 / 0</td>
                            <td class="py-3.5 px-4 text-right tabular-nums whitespace-nowrap" id="rekap-pt-footer-kontrak">Rp 0</td>
                            <td class="py-3.5 px-5 text-right tabular-nums whitespace-nowrap text-[#0e5935]" id="rekap-pt-footer-sp2d">Rp 0</td>
                            <td class="py-3.5 px-4"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </main>

    <!-- Global Toast Notifikasi -->
    @include('partials.toast')

    @include('partials.auth-config')
    <script src="{{ asset('js/common.js') }}?v={{ filemtime(public_path('js/common.js')) }}"></script>
    <script src="{{ asset('js/rekap-sp2d.js') }}?v={{ filemtime(public_path('js/rekap-sp2d.js')) }}"></script>
</body>
</html>
