<!-- ============================================================== -->
<!-- PIPELINE 7 TAHAP & CAPAIAN TARGET (PERSIS FIGMA GAMBAR 2)      -->
<!-- ============================================================== -->
@php
    $pipelineStages = [
        ['key' => 'tahap_1', 'no' => 1, 'label' => 'Masuk Berkas'],
        ['key' => 'tahap_2', 'no' => 2, 'label' => 'Cek Kelengkapan'],
        ['key' => 'tahap_3', 'no' => 3, 'label' => 'Buat SPP'],
        ['key' => 'tahap_4', 'no' => 4, 'label' => 'KTU–TTD PPK'],
        ['key' => 'tahap_5', 'no' => 5, 'label' => 'Berkas Kembali'],
        ['key' => 'tahap_6', 'no' => 6, 'label' => 'OTP PPK'],
        ['key' => 'tahap_7', 'no' => 7, 'label' => 'Ke SPM'],
    ];
@endphp
<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 dash-enter dash-enter-2">

    <!-- Kiri: Pipeline 7 Tahap menuju SP2D (8 Kolom) -->
    <div class="lg:col-span-8 bg-white rounded-2xl p-6 border border-slate-200 shadow-xs transition-shadow duration-300 hover:shadow-md">
        <div class="mb-4">
            <h3 class="text-sm font-extrabold text-slate-900">Pipeline 7 tahap menuju SP2D</h3>
            <p class="text-xs text-slate-500 mt-0.5">Jumlah berkas di setiap tahap &bull; klik salah satu tahap untuk melihat berkasnya di tabel</p>
        </div>

        <div class="space-y-1 text-xs">
            @foreach($pipelineStages as $stage)
                <button type="button" data-stage="{{ $stage['key'] }}" onclick="setStageFilter('{{ $stage['key'] }}')"
                    title="Tampilkan berkas di tahap {{ $stage['label'] }}"
                    class="pipe-row w-full flex items-center justify-between text-slate-700 px-2 py-1.5 -mx-2 rounded-xl hover:bg-slate-50 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-200">
                    <span class="w-5 text-left text-slate-500 font-semibold text-[11px]">{{ $stage['no'] }}</span>
                    <span class="w-36 text-left font-semibold truncate">{{ $stage['label'] }}</span>
                    <span class="flex-1 mx-4 bg-slate-100 rounded-full h-2 overflow-hidden">
                        <span class="block bg-emerald-600 h-2 rounded-full transition-all duration-700 ease-out" id="pipe-tahap-{{ $stage['no'] }}" style="width: 0%"></span>
                    </span>
                    <span class="w-8 text-right font-bold text-slate-800 text-xs tabular-nums" id="pipe-count-{{ $stage['no'] }}">0</span>
                </button>
            @endforeach

            <!-- ★ SP2D Terbit -->
            <button type="button" data-stage="sp2d" onclick="setStageFilter('sp2d')" title="Tampilkan berkas SP2D Terbit"
                class="pipe-row w-full flex items-center justify-between text-[#0e5935] px-2 py-1.5 -mx-2 rounded-xl hover:bg-emerald-50/60 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-200">
                <span class="w-5 text-left text-emerald-600 font-bold text-[11px]"><i class="fa-solid fa-star text-[10px]"></i></span>
                <span class="w-36 text-left font-extrabold truncate">SP2D Terbit</span>
                <span class="flex-1 mx-4 bg-slate-100 rounded-full h-2.5 overflow-hidden">
                    <span class="block bg-[#0e5935] h-2.5 rounded-full transition-all duration-700 ease-out" id="pipe-tahap-sp2d" style="width: 0%"></span>
                </span>
                <span class="w-8 text-right font-extrabold text-[#0e5935] text-xs tabular-nums" id="pipe-count-sp2d">0</span>
            </button>
        </div>
    </div>

    <!-- Kanan: Capaian Target (4 Kolom) -->
    <div class="lg:col-span-4 bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col justify-between transition-shadow duration-300 hover:shadow-md">
        <div>
            <h3 class="text-sm font-extrabold text-slate-900">Capaian target</h3>
            <p class="text-xs text-slate-500 mt-0.5">SP2D terbit dibanding total berkas</p>
        </div>

        <!-- Donut Chart Container -->
        <div class="relative flex items-center justify-center my-4">
            <div class="w-40 h-40 relative flex items-center justify-center">
                <canvas id="capaianDoughnutChart"></canvas>
                <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                    <span class="text-2xl font-black text-slate-900" id="doughnut-pct-center">100%</span>
                    <span class="text-[11px] font-semibold text-slate-500">Selesai</span>
                </div>
            </div>
        </div>

        <!-- Legend Sesuai Figma -->
        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-[11px] text-slate-600 pt-3 border-t border-slate-100">
            <span class="inline-flex items-center space-x-1.5">
                <span class="w-2 h-2 rounded-full bg-red-500"></span>
                <span>Ditolak</span>
            </span>
            <span class="inline-flex items-center space-x-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                <span class="font-bold text-slate-800">SP2D Terbit &bull; <span id="legend-sp2d-count">1</span></span>
            </span>
            <span class="inline-flex items-center space-x-1.5">
                <span class="w-2 h-2 rounded-full bg-slate-300"></span>
                <span>Dalam Proses &bull; <span id="legend-process-count">0</span></span>
            </span>
        </div>
    </div>

</div>
