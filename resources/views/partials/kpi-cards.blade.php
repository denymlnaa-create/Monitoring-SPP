<!-- 5 KARTU RINGKASAN METRIK -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 sm:gap-5 dash-enter dash-enter-1">

    <!-- Kartu 1: Total Berkas SPP (klik = tampilkan semua) -->
    <button type="button" id="kpi-total-card" data-kpi-filter="all" onclick="showFilterInTable('all')" title="Tampilkan semua berkas"
        class="text-left bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between transition-all duration-300 hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
        <div>
            <p class="text-xs font-semibold text-slate-600">Total berkas SPP</p>
            <h3 class="text-3xl font-extrabold text-slate-900 mt-2 tabular-nums" id="kpi-total-berkas">0</h3>
        </div>
        <p class="text-xs text-slate-500 mt-4">Tahun <span class="active-year-label">2026</span></p>
    </button>

    <!-- Kartu 2: Dalam Proses -->
    <button type="button" id="kpi-process-card" data-kpi-filter="process" onclick="showFilterInTable('process')" title="Tampilkan berkas dalam proses"
        class="text-left bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between transition-all duration-300 hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
        <div>
            <p class="text-xs font-semibold text-slate-600">Dalam proses</p>
            <h3 class="text-3xl font-extrabold text-slate-900 mt-2 tabular-nums" id="kpi-process-count">0</h3>
        </div>
        <p class="text-xs text-slate-500 mt-4">Tahap 1 sampai 7</p>
    </button>

    <!-- Kartu 3: Tertahan (klik untuk menyaring tabel) -->
    <button type="button" id="kpi-tertahan-card" data-kpi-filter="tertahan" onclick="showFilterInTable('tertahan')" title="Tampilkan berkas tertahan"
        class="text-left bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between transition-all duration-300 hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
        <div>
            <p class="text-xs font-semibold text-slate-600" id="kpi-tertahan-label">Tertahan</p>
            <h3 class="text-3xl font-extrabold text-slate-900 mt-2 tabular-nums" id="kpi-tertahan-count">0</h3>
        </div>
        <p class="text-xs text-slate-500 mt-4" id="kpi-tertahan-subtext">Lebih dari 3 hari di satu tahap</p>
    </button>

    <!-- Kartu 4: Ditolak (merah hanya bila ada berkas ditolak) -->
    <button type="button" id="kpi-ditolak-card" data-kpi-filter="ditolak" onclick="showFilterInTable('ditolak')" title="Tampilkan berkas ditolak"
        class="text-left bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between transition-all duration-300 hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
        <div>
            <p class="text-xs font-semibold text-slate-600" id="kpi-ditolak-label">Ditolak</p>
            <h3 class="text-3xl font-extrabold text-slate-900 mt-2 tabular-nums" id="kpi-ditolak-count">0</h3>
        </div>
        <p class="text-xs text-slate-500 mt-4" id="kpi-ditolak-subtext">Tidak ada berkas ditolak</p>
    </button>

    <!-- Kartu 5: SP2D Terbit -->
    <button type="button" id="kpi-sp2d-card" data-kpi-filter="sp2d" onclick="showFilterInTable('sp2d')" title="Tampilkan berkas SP2D terbit"
        class="text-left bg-white rounded-2xl p-5 border-2 border-[#16a34a] shadow-xs flex flex-col justify-between transition-all duration-300 hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
        <div>
            <p class="text-xs font-bold text-[#15803d]">SP2D terbit</p>
            <h3 class="text-3xl font-extrabold text-[#15803d] mt-2 tabular-nums" id="kpi-goals-count">0</h3>
        </div>
        <p class="text-xs text-slate-500 mt-4" id="kpi-sp2d-subtext">Selesai</p>
    </button>

</div>
