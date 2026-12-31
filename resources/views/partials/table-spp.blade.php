<!-- ============================================================== -->
<!-- DAFTAR BERKAS SPP (TABEL UTAMA PERSIS FIGMA GAMBAR 2)           -->
<!-- ============================================================== -->
<div id="spp-table-section" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-visible dash-enter dash-enter-3 transition-shadow duration-300 hover:shadow-md scroll-mt-24">
    <!-- Peringatan nomor berkas dobel di spreadsheet (diisi dashboard.js) -->
    <div id="dobel-alert" class="hidden m-4 mb-0 p-3.5 rounded-xl border border-rose-200 bg-rose-50/70 text-xs"></div>
    <div class="p-5 border-b border-slate-200 rounded-t-2xl flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <h3 class="text-sm font-extrabold text-slate-900">Daftar berkas SPP</h3>
            <p class="text-xs text-slate-500 mt-0.5"><span id="table-showing-count">0</span> dari <span id="table-total-count">0</span> berkas sesuai filter</p>
            <!-- Penanda filter tahap aktif (dari klik pipeline) -->
            <div id="stage-filter-chip" class="hidden mt-2">
                <span class="inline-flex items-center gap-1.5 pl-2.5 pr-1 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-[#0e5935]">
                    <i class="fa-solid fa-filter text-[9px]"></i>
                    <span id="stage-filter-label">Tahap</span>
                    <button type="button" onclick="setStageFilter(null)" title="Hapus filter tahap" class="w-5 h-5 rounded-full hover:bg-emerald-100 flex items-center justify-center">
                        <i class="fa-solid fa-xmark text-[10px]"></i>
                    </button>
                </span>
            </div>
        </div>
        <div class="flex flex-col md:flex-row md:items-center gap-2.5 w-full lg:w-auto">
            <div class="relative min-w-0 md:flex-1 lg:flex-none lg:w-60">
                <input type="text" id="figma-search-input" oninput="handleFigmaSearch(this.value)" placeholder="Perusahaan / nomor SPP"
                    class="text-xs px-3.5 py-1.5 pl-8 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] w-full transition">
                <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2.5 text-slate-400 text-xs"></i>
            </div>

            <div class="relative min-w-0 md:w-52">
                <i class="fa-solid fa-file-invoice absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none" aria-hidden="true"></i>
                <select id="filter-jenis-spp" disabled aria-label="Filter jenis SPP" onchange="applyJenisSppFilter()"
                    class="w-full appearance-none truncate rounded-xl border border-slate-300 bg-white pl-8 pr-8 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs cursor-pointer hover:bg-slate-50 focus:border-[#0e5935] focus:outline-none focus:ring-1 focus:ring-[#0e5935] data-[active=true]:bg-emerald-50 data-[active=true]:border-emerald-300 data-[active=true]:text-[#0e5935]">
                    <option value="">Semua jenis SPP</option>
                </select>
                <i class="fa-solid fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-[10px] text-slate-400 pointer-events-none" aria-hidden="true"></i>
            </div>

            <!-- Laci Filter Status Dropdown -->
            <div class="relative shrink-0 flex justify-end" id="filter-drawer-wrapper">
                <button type="button" id="filter-drawer-btn" onclick="toggleFilterDrawer()" aria-expanded="false"
                    class="inline-flex w-full justify-center items-center space-x-2 px-3.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 rounded-xl text-xs transition shadow-2xs active:scale-[0.98]">
                    <i class="fa-solid fa-sliders text-[11px] text-slate-400" id="filter-drawer-icon"></i>
                    <span class="text-slate-500">Status:</span>
                    <span id="filter-active-label" class="font-bold text-slate-900">Semua</span>
                    <i id="filter-drawer-chevron" class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200"></i>
                </button>

                <!-- Panel Laci Menu -->
                <div id="filter-drawer-menu" class="filter-drawer hidden absolute top-full right-0 mt-2 w-full md:w-56 bg-white rounded-2xl border border-slate-200 shadow-xl p-1.5 z-20 origin-top-right">
                    <div class="px-2.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">
                        Filter Status Berkas
                    </div>

                    <button type="button" onclick="setFigmaFilter('all')" id="filter-opt-all"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-bold bg-emerald-50/70 text-[#0e5935] transition">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-slate-500"></span>
                            <span>Semua Status</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-all" class="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-white text-slate-600 border border-slate-200">0</span>
                            <i class="fa-solid fa-check text-[10px]" id="filter-check-all"></i>
                        </span>
                    </button>

                    <button type="button" onclick="setFigmaFilter('sp2d')" id="filter-opt-sp2d"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                            <span>SP2D Terbit</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-sp2d" class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600">0</span>
                            <i class="fa-solid fa-check text-[10px] hidden" id="filter-check-sp2d"></i>
                        </span>
                    </button>

                    <button type="button" onclick="setFigmaFilter('process')" id="filter-opt-process"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            <span>Dalam Proses</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-process" class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600">0</span>
                            <i class="fa-solid fa-check text-[10px] hidden" id="filter-check-process"></i>
                        </span>
                    </button>

                    <button type="button" onclick="setFigmaFilter('tertahan')" id="filter-opt-tertahan"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-orange-500"></span>
                            <span>Tertahan</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-tertahan" class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600">0</span>
                            <i class="fa-solid fa-check text-[10px] hidden" id="filter-check-tertahan"></i>
                        </span>
                    </button>

                    <button type="button" onclick="setFigmaFilter('belum_lengkap')" id="filter-opt-belum_lengkap"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-sky-500"></span>
                            <span>Belum Lengkap</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-belum_lengkap" class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600">0</span>
                            <i class="fa-solid fa-check text-[10px] hidden" id="filter-check-belum_lengkap"></i>
                        </span>
                    </button>

                    <button type="button" onclick="setFigmaFilter('ditolak')" id="filter-opt-ditolak"
                        class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5">
                        <span class="flex items-center space-x-2">
                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                            <span>Ditolak</span>
                        </span>
                        <span class="flex items-center space-x-1.5">
                            <span id="filter-count-ditolak" class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600">0</span>
                            <i class="fa-solid fa-check text-[10px] hidden" id="filter-check-ditolak"></i>
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="overflow-x-auto rounded-b-2xl">
        <table class="w-full text-left text-xs border-collapse">
            <thead>
                <tr class="text-slate-500 border-b border-slate-100 text-[11px] bg-slate-50/50">
                    @foreach([
                        'no_spp'   => 'No. SPP / Kontrak',
                        'supplier' => 'Supplier & alat',
                        'nilai'    => 'Nilai kontrak',
                        'progres'  => 'Progres',
                        'status'   => 'Status',
                    ] as $sortKey => $sortLabel)
                        <th class="py-2 px-5 font-semibold" aria-sort="none" data-sort-th="{{ $sortKey }}">
                            <button type="button" onclick="setTableSort('{{ $sortKey }}')" title="Urutkan berdasarkan {{ strtolower($sortLabel) }}"
                                class="inline-flex items-center gap-1.5 py-1 -mx-1 px-1 rounded-lg hover:text-slate-800 hover:bg-slate-100 transition">
                                <span>{{ $sortLabel }}</span>
                                <i class="fa-solid fa-sort text-[9px] text-slate-300" data-sort-icon="{{ $sortKey }}"></i>
                            </button>
                        </th>
                    @endforeach
                    <th class="py-3 px-5 text-right font-semibold"></th>
                </tr>
            </thead>
            <tbody id="figma-table-body" class="divide-y divide-slate-100 text-slate-700">
                @for ($s = 0; $s < 3; $s++)
                    <tr>
                        <td class="py-3.5 px-5"><div class="h-3.5 w-16 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-28 rounded-md skeleton-shimmer"></div></td>
                        <td class="py-3.5 px-5"><div class="h-3.5 w-36 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-24 rounded-md skeleton-shimmer"></div></td>
                        <td class="py-3.5 px-5"><div class="h-3.5 w-28 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-20 rounded-md skeleton-shimmer"></div></td>
                        <td class="py-3.5 px-5"><div class="h-2 w-32 rounded-full skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-16 rounded-md skeleton-shimmer"></div></td>
                        <td class="py-3.5 px-5"><div class="h-5 w-20 rounded-full skeleton-shimmer"></div></td>
                        <td class="py-3.5 px-5 text-right"><div class="h-4 w-14 rounded-md skeleton-shimmer inline-block"></div></td>
                    </tr>
                @endfor
            </tbody>
        </table>
    </div>

    <!-- Paginasi Tabel (di browser, tanpa request tambahan) -->
    <div id="table-pagination" class="hidden px-5 py-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
        <span class="text-slate-500" id="table-page-info"></span>
        <div class="flex items-center gap-1" id="table-page-buttons"></div>
    </div>
</div>
