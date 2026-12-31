<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head-assets', [
        'pageTitle' => 'Monitoring SPP & SP2D - Alsintan Prapanen Ditjen PSP',
        'includeChartJs' => true,
    ])
</head>
<body class="min-h-screen text-slate-800 antialiased flex flex-col bg-[#f8fafc]">

    <!-- 1. Header Navbar -->
    @include('partials.header', ['isRekapPage' => false])

    <!-- 2. Konten Utama Dashboard -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-7">
        <!-- 4 Kartu KPI Ringkasan Metrik -->
        @include('partials.kpi-cards')

        <!-- Pipeline 7 Tahap & Capaian Target -->
        @include('partials.pipeline-target')

        @if(auth()->user()?->canEdit())
            <div id="pdf-pending" class="space-y-2 empty:hidden" role="alert"></div>
        @endif

        <!-- Tabel Daftar Berkas SPP -->
        @include('partials.table-spp')
    </main>

    @if(auth()->user()?->canEdit())
        <!-- 3. Modal Form Wizard Tambah SPP Baru -->
        @include('partials.modal-tambah-spp')

        <!-- 5. Modal Konfirmasi Hapus Berkas SPP -->
        @include('partials.modal-hapus-spp')
    @endif

    @if(auth()->user()?->isAdmin())
        <!-- 6. Modal Kelola Akun Pengguna -->
        @include('partials.modal-kelola-user')
    @endif

    <!-- 4. Modal Detail Berkas SPP -->
    @include('partials.modal-detail-spp')

    <!-- 7. Global Toast Notifikasi -->
    @include('partials.toast')

    <!-- 8. Konfigurasi Autentikasi & Logika JavaScript Dashboard -->
    @include('partials.auth-config')
    <script src="{{ asset('js/common.js') }}?v={{ filemtime(public_path('js/common.js')) }}"></script>
    <script src="{{ asset('js/pajak-spp.js') }}?v={{ filemtime(public_path('js/pajak-spp.js')) }}"></script>
    <script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
    @if(auth()->user()?->canEdit())
        <script src="{{ asset('js/dokumen-spp.js') }}?v={{ filemtime(public_path('js/dokumen-spp.js')) }}"></script>
    @endif
</body>
</html>
