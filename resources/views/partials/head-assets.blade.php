    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle ?? 'Monitoring SPP & SP2D - Alsintan Prapanen Ditjen PSP' }}</title>
    <link rel="icon" type="image/png" href="{{ asset('logo-kementan.png') }}?v={{ filemtime(public_path('logo-kementan.png')) }}">

    {{-- Semua aset disajikan dari server sendiri, tanpa CDN. Tailwind dikompilasi ke public/css/app.css
         (npm run build, lihat tailwind.config.js); pustaka pihak ketiga ada di public/vendor. --}}
    <link rel="preload" href="{{ asset('vendor/plus-jakarta-sans/plus-jakarta-sans-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v={{ filemtime(public_path('vendor/fontawesome/css/all.min.css')) }}">

    @if(!empty($includeChartJs))
        <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}?v={{ filemtime(public_path('vendor/chartjs/chart.umd.min.js')) }}"></script>
    @endif

    <style>
        :root {
            --ease-spring: cubic-bezier(0.16, 1, 0.3, 1);
            --ease-smooth-out: cubic-bezier(0.22, 1, 0.36, 1);
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
        }
        .live-dot {
            animation: pulse-dot 2s infinite;
        }
        @keyframes pulse-dot {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(22, 163, 74, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
        }

        /* Modal Backdrop & Spring Card Transitions */
        .modal-backdrop {
            opacity: 0;
            transition: opacity 220ms var(--ease-smooth-out);
        }
        .modal-backdrop.is-open {
            opacity: 1;
        }
        .modal-backdrop .modal-card {
            opacity: 0;
            transform: translateY(16px) scale(0.965);
            transition: transform 300ms var(--ease-spring), opacity 220ms var(--ease-smooth-out);
            will-change: transform, opacity;
        }
        .modal-backdrop.is-open .modal-card {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        /* Dashboard Section Entrance */
        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .dash-enter {
            animation: fadeSlideUp 450ms var(--ease-spring) both;
        }
        .dash-enter-1 { animation-delay: 40ms; }
        .dash-enter-2 { animation-delay: 100ms; }
        .dash-enter-3 { animation-delay: 160ms; }

        /* Wizard Tab Content & Table Row Entrance */
        @keyframes tabSlideIn {
            from {
                opacity: 0;
                transform: translateY(6px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .tab-panel-enter {
            animation: tabSlideIn 240ms var(--ease-spring) both;
        }
        .row-enter {
            animation: fadeSlideUp 320ms var(--ease-spring) both;
        }

        /* Filter Status Drawer Dropdown */
        .filter-drawer {
            opacity: 0;
            transform: translateY(-6px) scale(0.97);
            transition: opacity 180ms var(--ease-smooth-out), transform 220ms var(--ease-spring);
            will-change: transform, opacity;
        }
        .filter-drawer.is-open {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        /* Skeleton Shimmer Loader */
        @keyframes shimmerSweep {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        .skeleton-shimmer {
            background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
            background-size: 200% 100%;
            animation: shimmerSweep 1.4s ease-in-out infinite;
        }

        /* Smooth Interactive Elements */
        button, a, input, select, textarea {
            transition-timing-function: var(--ease-spring);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        .modal-scroll::-webkit-scrollbar {
            width: 5px;
        }
        .modal-scroll::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        .modal-scroll::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
        }
    </style>

    {{-- Gaya khusus satu halaman: tulis dalam @push('gaya-halaman') sebelum @include('partials.head-assets') --}}
    @stack('gaya-halaman')

    {{-- Tailwind wajib paling akhir di <head>, sama seperti play CDN dulu: kelas utilitas menang
         atas gaya kustom dan Font Awesome bila bentrok (misalnya text-xs pada ikon). --}}
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
