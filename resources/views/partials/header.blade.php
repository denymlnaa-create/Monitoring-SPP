<!-- ========================================== -->
<!-- 1. HEADER (SESUAI DESAIN FIGMA)            -->
<!-- ========================================== -->
<header class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-y-2.5 gap-x-3 py-3 md:min-h-[80px]">
            
            <!-- Logo Kementan & Identitas -->
            <a id="nav-logo-dashboard" href="{{ route('dashboard') }}" class="flex items-center space-x-3 sm:space-x-3.5 min-w-0 hover:opacity-90 transition">
                <img src="{{ asset('logo-kementan.png') }}?v={{ filemtime(public_path('logo-kementan.png')) }}" alt="Logo Kementerian Pertanian" class="w-9 h-9 sm:w-10 sm:h-10 object-contain flex-shrink-0 drop-shadow-xs">
                <div class="min-w-0">
                    <h1 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight leading-tight truncate">Monitoring SPP & SP2D</h1>
                    <p class="text-[11px] sm:text-xs text-slate-500 font-medium truncate">Alsintan Prapanen &bull; Ditjen PSP, Kementan</p>
                </div>
            </a>

            <!-- Navigasi Kanan: Tahun, Status Live, Tombol Tambah SPP & Akun -->
            <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-3 w-full md:w-auto md:ml-auto">
                
                <!-- Dropdown Switcher Tahun Anggaran -->
                <div class="relative shrink-0" id="year-drawer-wrapper">
                    <button type="button" id="year-drawer-btn" onclick="toggleYearDrawer()"
                        aria-haspopup="true" aria-expanded="false"
                        class="inline-flex items-center space-x-2 px-3 py-2 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 transition-all active:scale-95">
                        <i class="fa-regular fa-calendar text-[#0e5935]"></i>
                        <span class="text-slate-500 font-semibold">Tahun:</span>
                        <span id="year-active-label" class="font-extrabold text-slate-900">…</span>
                        <i id="year-drawer-chevron" class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200"></i>
                    </button>

                    <!-- Panel Laci Dropdown Tahun -->
                    <div id="year-drawer-menu"
                        class="filter-drawer hidden absolute left-0 md:left-auto md:right-0 mt-2 w-48 origin-top-left md:origin-top-right bg-white border border-slate-200 rounded-2xl shadow-xl p-1.5 z-40">
                        <div class="px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                            Pilih Tahun Anggaran
                        </div>
                        <div id="year-dropdown-list" class="space-y-0.5 text-xs text-slate-500">Memuat tahun…</div>
                        <button type="button" id="year-more" class="hidden w-full px-3 py-2 text-left text-xs font-semibold text-[#0e5935] hover:bg-emerald-50 rounded-xl"
                            aria-expanded="false" aria-controls="year-older" onclick="toggleOlderYears()">Tahun lainnya</button>
                        <div id="year-older" class="hidden">
                            <input type="search" inputmode="numeric" maxlength="4" id="year-search" aria-label="Cari tahun anggaran lainnya" placeholder="Cari tahun…"
                                oninput="renderOlderYears()" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs">
                            <div id="year-old-list" class="max-h-40 overflow-y-auto mt-1"></div>
                        </div>
                        @if(auth()->user()?->isAdmin())
                            <div class="mt-1.5 pt-1.5 border-t border-slate-100">
                                <button type="button" onclick="closeYearDrawer(); promptCreateNewYear()"
                                    class="w-full flex items-center space-x-2 px-3 py-2 rounded-xl text-xs font-bold text-[#0e5935] hover:bg-emerald-50 transition-all">
                                    <i class="fa-solid fa-plus text-[11px]"></i>
                                    <span>Tambah Tahun Baru</span>
                                </button>
                            </div>
                        @endif
                    </div>
                </div>

                @php($inRekapPage = (bool) ($isRekapPage ?? request()->routeIs('rekap-sp2d')))
                @php($inRiwayatPage = request()->routeIs('riwayat-aktivitas'))
                @php($inPanduanPage = request()->routeIs('panduan'))
                @php($inSubPage = $inRekapPage || $inRiwayatPage || $inPanduanPage)

                <!-- Navigasi Antar Halaman: Nilai SP2D / Riwayat / Panduan -> Dashboard -->
                @if($inSubPage)
                    <a href="{{ route('dashboard') }}" id="nav-back-dashboard-btn"
                        class="inline-flex items-center space-x-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200/80 border border-slate-200 text-slate-800 font-bold rounded-xl text-xs transition-all active:scale-95 shrink-0">
                        <i class="fa-solid fa-house text-[11px] text-[#0e5935]"></i>
                        <span>Dashboard</span>
                    </a>
                @else
                    <a href="{{ route('rekap-sp2d') }}" id="nav-rekap-sp2d-btn"
                        class="inline-flex items-center space-x-1.5 px-3 py-2 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-[#0e5935] font-bold rounded-xl text-xs transition-all active:scale-95 shrink-0">
                        <i class="fa-solid fa-coins text-[11px]"></i>
                        <span>Nilai SP2D</span>
                    </a>
                @endif

                @if(!$inPanduanPage)
                    <button type="button" id="refresh-data-btn" class="inline-flex items-center gap-2 py-2 px-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100 shrink-0" onclick="refreshData()" title="Muat ulang data">
                        <span id="live-status-text" aria-live="polite">{{ $inRiwayatPage ? 'Segarkan' : 'Memuat' }}</span>
                        <i class="fa-solid fa-arrows-rotate text-xs" id="refresh-icon"></i>
                    </button>
                @endif

                <!-- Tombol Utama: + Tambah SPP (Khusus Role Admin & Editor di Dashboard) -->
                @if(!$inSubPage && auth()->user()?->canEdit())
                    <button id="btn-tambah-spp" disabled onclick="openModalTambahSPP()" class="inline-flex items-center space-x-1.5 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold px-3 sm:px-4 py-2 rounded-xl text-xs shadow-sm transition active:scale-95 shrink-0 disabled:opacity-50">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Tambah SPP</span>
                    </button>
                @endif

                <!-- Info Akun, Kelola Pengguna (Admin di Dashboard) & Tombol Keluar -->
                @auth
                    <div class="flex items-center space-x-2 pl-2 border-l border-slate-200 shrink-0">
                        <div class="hidden sm:flex flex-col items-end leading-tight">
                            <span class="text-[11px] font-bold text-slate-800 max-w-[100px] lg:max-w-[120px] truncate" title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</span>
                            {{-- Peran hanya ditampilkan untuk akun yang bisa mengubah data (Admin & Editor) --}}
                            @if(auth()->user()->canEdit())
                                <span class="text-[10px] font-semibold {{ auth()->user()->isAdmin() ? 'text-[#0e5935]' : 'text-emerald-700' }}">
                                    {{ auth()->user()->roleLabel() }}
                                </span>
                            @endif
                        </div>
                        @if(!$inPanduanPage)
                            <a href="{{ route('panduan') }}" id="nav-panduan-btn" title="Panduan penggunaan" class="w-8 h-8 rounded-xl border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-[#0e5935] flex items-center justify-center text-xs transition">
                                <i class="fa-solid fa-circle-question"></i>
                            </a>
                        @endif
                        @if(!$inRiwayatPage && auth()->user()->isAdmin())
                            <a href="{{ route('riwayat-aktivitas') }}" id="nav-riwayat-btn" title="Riwayat Aktivitas" class="w-8 h-8 rounded-xl border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-[#0e5935] flex items-center justify-center text-xs transition">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </a>
                        @endif
                        @if(!$inSubPage && auth()->user()->isAdmin())
                            <button type="button" onclick="openModalUsers()" title="Kelola Akun Pengguna" class="w-8 h-8 rounded-xl border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-[#0e5935] flex items-center justify-center text-xs transition">
                                <i class="fa-solid fa-users-gear"></i>
                            </button>
                        @endif
                        <button type="button" onclick="openModalPassword()" id="nav-password-btn" title="Ganti password" class="w-8 h-8 rounded-xl border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-[#0e5935] flex items-center justify-center text-xs transition">
                            <i class="fa-solid fa-key"></i>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" title="Keluar dari akun" class="w-8 h-8 rounded-xl border border-slate-200 hover:border-rose-200 hover:bg-rose-50 text-slate-500 hover:text-rose-600 flex items-center justify-center text-xs transition">
                                <i class="fa-solid fa-right-from-bracket"></i>
                            </button>
                        </form>
                    </div>
                @endauth

            </div>

        </div>
    </div>
</header>

@auth
    @include('partials.modal-ganti-password')
@endauth
