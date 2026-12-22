<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Monitoring SPP & SP2D Alsintan Prapanen</title>
    <link rel="icon" type="image/png" href="{{ asset('logo-kementan.png') }}?v={{ filemtime(public_path('logo-kementan.png')) }}">

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }

        @keyframes loginFadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .login-enter { animation: loginFadeUp 620ms cubic-bezier(0.16, 1, 0.3, 1) both; }
        .login-enter-delay-1 { animation-delay: 90ms; }
        .login-enter-delay-2 { animation-delay: 180ms; }
        .login-enter-delay-3 { animation-delay: 270ms; }

        /* Ilustrasi: awan bergeser pelan, cahaya matahari berdenyut halus */
        @keyframes cloudDrift { from { transform: translateX(0); } to { transform: translateX(-160px); } }
        @keyframes sunGlow { 0%, 100% { opacity: .16; } 50% { opacity: .28; } }
        .hero-cloud { animation: cloudDrift 38s ease-in-out infinite alternate; }
        .hero-cloud-slow { animation: cloudDrift 60s ease-in-out infinite alternate-reverse; }
        .hero-sun-glow { animation: sunGlow 6s ease-in-out infinite; }

        /* Panel login meluncur dari kanan */
        #login-panel { transition: transform 420ms cubic-bezier(0.16, 1, 0.3, 1); }
        #login-backdrop { transition: opacity 320ms ease; }
        body.panel-open #login-panel { transform: translateX(0); }
        body.panel-open #login-backdrop { opacity: 1; pointer-events: auto; }

        @media (prefers-reduced-motion: reduce) {
            .login-enter, .hero-cloud, .hero-cloud-slow, .hero-sun-glow { animation: none !important; }
            #login-panel, #login-backdrop { transition: none !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-[#062817] text-white antialiased overflow-x-hidden {{ $errors->any() ? 'panel-open overflow-hidden' : '' }}">

    {{-- ================= HALAMAN PEMBUKA ================= --}}
    <main class="relative min-h-screen flex flex-col overflow-hidden">

        {{-- Ilustrasi sawah & traktor (SVG buatan sendiri, tanpa foto) --}}
        <svg class="absolute inset-0 w-full h-full" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
            <defs>
                <linearGradient id="langit" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#062817"/>
                    <stop offset="0.45" stop-color="#0f4a2c"/>
                    <stop offset="0.72" stop-color="#2f7a46"/>
                    <stop offset="0.8" stop-color="#a7cf7e"/>
                </linearGradient>
                <radialGradient id="cahaya" cx="0.5" cy="0.5" r="0.5">
                    <stop offset="0" stop-color="#fff6c4"/>
                    <stop offset="1" stop-color="#fff6c4" stop-opacity="0"/>
                </radialGradient>
                <filter id="buram" x="-20%" y="-50%" width="140%" height="200%"><feGaussianBlur stdDeviation="14"/></filter>
                <linearGradient id="sawah" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#4d9a52"/>
                    <stop offset="1" stop-color="#1c5a33"/>
                </linearGradient>
            </defs>

            {{-- Langit & matahari --}}
            <rect width="1440" height="900" fill="url(#langit)"/>
            <circle class="hero-sun-glow" cx="1080" cy="500" r="260" fill="url(#cahaya)"/>
            <circle cx="1080" cy="520" r="62" fill="#fbf1b8" opacity="0.92"/>

            {{-- Awan --}}
            <g class="hero-cloud" fill="#ffffff" opacity="0.06" filter="url(#buram)">
                <ellipse cx="820" cy="250" rx="140" ry="26"/>
                <ellipse cx="900" cy="232" rx="90" ry="24"/>
                <ellipse cx="1320" cy="330" rx="120" ry="20"/>
            </g>
            <g class="hero-cloud-slow" fill="#ffffff" opacity="0.045" filter="url(#buram)">
                <ellipse cx="1180" cy="170" rx="170" ry="28"/>
                <ellipse cx="560" cy="360" rx="120" ry="18"/>
            </g>

            {{-- Burung --}}
            <g fill="none" stroke="#062817" stroke-width="2.4" stroke-linecap="round" opacity="0.55">
                <path d="M930 380 q8 -8 16 0 q8 -8 16 0"/>
                <path d="M968 360 q6 -6 12 0 q6 -6 12 0"/>
                <path d="M1210 410 q7 -7 14 0 q7 -7 14 0"/>
            </g>

            {{-- Perbukitan --}}
            <path d="M0 560 C180 500 330 520 470 548 C640 580 760 500 930 520 C1100 540 1240 488 1440 530 L1440 600 L0 600 Z" fill="#1f6a3f" opacity="0.9"/>
            <path d="M0 585 C220 548 420 590 620 572 C820 554 1000 600 1200 574 C1310 560 1390 566 1440 572 L1440 610 L0 610 Z" fill="#185a35"/>

            {{-- Petak sawah (garis tanam mengarah ke titik hilang) --}}
            <rect x="0" y="596" width="1440" height="304" fill="url(#sawah)"/>
            @php
                $vx = 1080; $vy = 596;
                $xs = range(-1800, 3600, 180);
            @endphp
            <g>
                @foreach ($xs as $i => $x)
                    @if (isset($xs[$i + 1]) && $i % 2 === 0)
                        <polygon points="{{ $vx }},{{ $vy }} {{ $x }},900 {{ $xs[$i + 1] }},900" fill="#0f3f24" opacity="0.16"/>
                    @endif
                @endforeach
            </g>
            {{-- Pematang melintang --}}
            <g stroke="#a9d48a" stroke-opacity="0.18" stroke-width="2">
                <line x1="0" y1="628" x2="1440" y2="628"/>
                <line x1="0" y1="682" x2="1440" y2="682"/>
                <line x1="0" y1="770" x2="1440" y2="770"/>
            </g>

            {{-- Traktor (siluet) --}}
            <g transform="translate(760 588) scale(1.05)" fill="#082a18">
                <rect x="-46" y="42" width="52" height="26" rx="5"/>
                <rect x="-6" y="30" width="112" height="38" rx="7"/>
                <path d="M46 32 L56 -22 L112 -22 L118 32 Z"/>
                <path d="M62 -14 L106 -14 L110 22 L58 22 Z" fill="#cfe8b0" opacity="0.28"/>
                <rect x="-30" y="8" width="6" height="34" rx="2"/>
                <rect x="44" y="-28" width="76" height="8" rx="3"/>
                <circle cx="92" cy="74" r="40"/>
                <circle cx="92" cy="74" r="15" fill="#2f7a46"/>
                <circle cx="-22" cy="84" r="24"/>
                <circle cx="-22" cy="84" r="9" fill="#2f7a46"/>
            </g>
            {{-- Jejak bajak di belakang traktor --}}
            <g stroke="#0b3520" stroke-opacity="0.35" stroke-width="3" stroke-linecap="round">
                <line x1="900" y1="672" x2="1030" y2="664"/>
                <line x1="900" y1="682" x2="1060" y2="672"/>
            </g>

            {{-- Rumpun padi latar depan --}}
            @php
                $rumpun = function (float $x, float $y, float $s) {
                    return "M{$x} {$y} q" . (-6 * $s) . ' ' . (-30 * $s) . ' ' . (-16 * $s) . ' ' . (-52 * $s)
                        . " M{$x} {$y} q" . (1 * $s) . ' ' . (-34 * $s) . ' ' . (3 * $s) . ' ' . (-62 * $s)
                        . " M{$x} {$y} q" . (7 * $s) . ' ' . (-28 * $s) . ' ' . (18 * $s) . ' ' . (-48 * $s);
                };
            @endphp
            <g fill="none" stroke="#174d2d" stroke-width="3" stroke-linecap="round" opacity="0.9">
                @for ($i = 0; $i < 34; $i++)
                    <path d="{{ $rumpun($i * 44 + 10, 862, 0.75) }}"/>
                @endfor
            </g>
            <g fill="none" stroke="#0a2f1b" stroke-width="4" stroke-linecap="round">
                @for ($i = 0; $i < 26; $i++)
                    <path d="{{ $rumpun($i * 58 + 30, 905, 1.05) }}"/>
                @endfor
            </g>
        </svg>

        {{-- Lapisan gelap supaya teks terbaca --}}
        <div class="absolute inset-0 pointer-events-none bg-[#062817]/65 lg:bg-transparent lg:bg-[linear-gradient(90deg,rgba(6,40,24,0.95)_0%,rgba(6,40,24,0.78)_32%,rgba(6,40,24,0.15)_58%,rgba(6,40,24,0)_70%)]"></div>
        <div class="absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-[#062817]/80 to-transparent pointer-events-none"></div>

        {{-- Bilah atas --}}
        <header class="relative z-10 flex items-center justify-between px-6 sm:px-10 lg:px-14 pt-6 login-enter">
            <div class="flex items-center gap-3">
                <img src="{{ asset('logo-kementan.png') }}?v={{ filemtime(public_path('logo-kementan.png')) }}" alt="Logo Kementerian Pertanian" class="w-10 h-10 sm:w-11 sm:h-11 object-contain">
                <div class="leading-tight">
                    <p class="text-[11px] sm:text-xs font-bold tracking-wide uppercase text-white">Kementerian Pertanian</p>
                    <p class="text-[10px] sm:text-[11px] text-emerald-100/75">Direktorat Jenderal Prasarana dan Sarana Pertanian</p>
                </div>
            </div>
            <button type="button" onclick="openLoginPanel()"
                class="hidden sm:inline-flex items-center gap-2 px-4 py-2 rounded-full border border-white/30 bg-white/10 hover:bg-white/20 text-xs font-bold backdrop-blur-sm transition">
                <i class="fa-solid fa-right-to-bracket"></i> Masuk
            </button>
        </header>

        {{-- Judul utama --}}
        <section class="relative z-10 flex-1 flex items-center px-6 sm:px-10 lg:px-14 py-16">
            <div class="w-full min-w-0 max-w-xl">
                <p class="inline-flex items-center gap-2 text-[10px] sm:text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-200/90 login-enter login-enter-delay-1">
                    <span class="w-6 h-px bg-emerald-300/70"></span> Portal monitoring internal
                </p>
                <h1 class="mt-4 text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-[1.05] login-enter login-enter-delay-1">
                    Monitoring<br>SPP &amp; SP2D
                    <span class="block text-[#a7d98b]">Alsintan Prapanen</span>
                </h1>
                <div class="mt-6 flex gap-4 login-enter login-enter-delay-2">
                    <span class="w-1 rounded-full bg-[#a7d98b] shrink-0"></span>
                    <p class="text-sm sm:text-base text-emerald-50/85 leading-relaxed">
                        Pantau berkas pembayaran kontrak alsintan prapanen, dari berkas masuk sampai SP2D terbit, dalam satu dasbor.
                    </p>
                </div>

                <div class="mt-9 flex flex-wrap items-center gap-4 login-enter login-enter-delay-3">
                    <button type="button" onclick="openLoginPanel()"
                        class="inline-flex items-center gap-2.5 px-6 py-3 rounded-xl bg-white text-[#0e5935] hover:bg-emerald-50 font-extrabold text-sm shadow-lg shadow-black/20 transition active:scale-[0.98]">
                        Masuk ke dasbor <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                    <p class="text-[11px] text-emerald-100/70">Akun dibuat oleh admin.</p>
                </div>

                {{-- Alur 7 tahap --}}
                <div class="mt-12 login-enter login-enter-delay-3">
                    <p class="text-[10px] uppercase tracking-[0.16em] text-emerald-200/70 font-bold mb-3">Alur 7 tahap berkas</p>
                    <div class="flex items-center flex-wrap gap-y-3">
                        @for ($step = 1; $step <= 7; $step++)
                            <span class="w-7 h-7 rounded-full border border-white/30 bg-white/5 text-white/85 text-[11px] font-semibold flex items-center justify-center shrink-0">{{ $step }}</span>
                            <span class="w-2.5 sm:w-5 h-px bg-white/25 shrink-0"></span>
                        @endfor
                        <span class="h-7 px-2.5 rounded-full bg-[#a7d98b] text-[#062817] text-[11px] font-extrabold flex items-center gap-1.5 shrink-0">
                            <i class="fa-solid fa-check"></i> SP2D
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <footer class="relative z-10 px-6 sm:px-10 lg:px-14 pb-6 text-[10px] sm:text-[11px] text-emerald-100/60">
            &copy; {{ date('Y') }} Direktorat Jenderal Prasarana dan Sarana Pertanian &middot; Kementerian Pertanian
        </footer>
    </main>

    {{-- ================= PANEL LOGIN ================= --}}
    <div id="login-backdrop" onclick="closeLoginPanel()" class="fixed inset-0 z-40 bg-[#021a0e]/55 backdrop-blur-[2px] opacity-0 pointer-events-none"></div>

    <aside id="login-panel" role="dialog" aria-modal="true" aria-labelledby="login-title"
        class="fixed inset-y-0 right-0 z-50 w-full sm:max-w-md bg-white text-slate-900 shadow-2xl translate-x-full flex flex-col overflow-y-auto">

        <div class="flex items-center justify-between px-7 sm:px-9 pt-7">
            <div class="flex items-center gap-2.5">
                <img src="{{ asset('logo-kementan.png') }}?v={{ filemtime(public_path('logo-kementan.png')) }}" alt="" class="w-8 h-8 object-contain">
                <span class="text-xs font-bold text-slate-700 leading-tight">Monitoring SPP &amp; SP2D<br><span class="font-medium text-slate-500">Alsintan Prapanen</span></span>
            </div>
            <button type="button" onclick="closeLoginPanel()" title="Tutup" class="w-9 h-9 rounded-full hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="flex-1 flex items-center px-7 sm:px-9 py-10">
            <div class="w-full">
                <div class="mb-6">
                    <h2 id="login-title" class="text-2xl font-extrabold text-slate-900 tracking-tight">Masuk</h2>
                    <p class="text-xs text-slate-500 mt-1.5">Gunakan akun yang sudah didaftarkan oleh admin.</p>
                </div>

                @if ($errors->any())
                    <div class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start space-x-2">
                        <i class="fa-solid fa-circle-exclamation mt-0.5 shrink-0"></i>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.post') }}" class="space-y-4">
                    @csrf

                    <!-- Username -->
                    <div>
                        <label for="username" class="block text-xs font-bold text-slate-700 mb-1.5">Username</label>
                        <input type="text" id="username" name="username" value="{{ old('username') }}" required autocomplete="username"
                            placeholder="Masukkan username"
                            class="w-full px-3.5 py-2.5 text-xs border border-slate-300 rounded-lg outline-none focus:border-[#115333] focus:ring-1 focus:ring-[#115333] text-slate-900 placeholder:text-slate-400 transition">
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="login-password" class="block text-xs font-bold text-slate-700 mb-1.5">Password</label>
                        <div class="relative">
                            <input type="password" id="login-password" name="password" required autocomplete="current-password"
                                placeholder="Masukkan password"
                                class="w-full px-3.5 py-2.5 pr-10 text-xs border border-slate-300 rounded-lg outline-none focus:border-[#115333] focus:ring-1 focus:ring-[#115333] text-slate-900 placeholder:text-slate-400 transition">
                            <button type="button" onclick="togglePasswordVisibility()" title="Tampilkan / sembunyikan password"
                                class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-600 transition">
                                <i id="password-eye-icon" class="fa-regular fa-eye text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- CAPTCHA Gambar Penjumlahan -->
                    <div>
                        <label for="captcha_answer" class="block text-xs font-bold text-slate-700 mb-1.5">Verifikasi Keamanan (CAPTCHA)</label>
                        <div class="flex items-center space-x-2">
                            <div class="inline-flex items-center bg-white border border-slate-300 rounded-lg overflow-hidden shrink-0">
                                <img id="captcha-image" src="{{ route('captcha.image') }}?v={{ uniqid() }}" alt="Gambar CAPTCHA Penjumlahan"
                                    width="176" height="46" class="h-[42px] w-auto object-contain select-none block">
                                <button type="button" onclick="refreshMathCaptcha()" title="Muat ulang gambar CAPTCHA"
                                    class="h-[42px] px-2.5 border-l border-slate-200 bg-slate-50 hover:bg-emerald-50 text-slate-500 hover:text-[#115333] flex items-center justify-center transition">
                                    <i id="captcha-refresh-icon" class="fa-solid fa-arrows-rotate text-xs"></i>
                                </button>
                            </div>
                            <input type="number" inputmode="numeric" id="captcha_answer" name="captcha_answer" required autocomplete="off"
                                placeholder="Jawaban..."
                                class="w-full px-3.5 py-2.5 text-xs border {{ $errors->has('captcha_answer') ? 'border-rose-400 ring-1 ring-rose-200' : 'border-slate-300' }} rounded-lg outline-none focus:border-[#115333] focus:ring-1 focus:ring-[#115333] text-slate-900 placeholder:text-slate-400 font-semibold tabular-nums transition">
                        </div>
                    </div>

                    <!-- Tombol Masuk -->
                    <div class="pt-1">
                        <button type="submit" class="w-full py-2.5 px-4 bg-[#115333] hover:bg-[#0d4229] text-white font-bold text-xs rounded-lg transition active:scale-[0.99]">
                            Masuk
                        </button>
                    </div>
                </form>

                <div class="mt-5 text-[11px] text-slate-400 leading-relaxed space-y-1">
                    <p>Hak akses mengikuti peran akun Anda: <span class="text-slate-600 font-medium">Admin</span>, <span class="text-slate-600 font-medium">Editor</span>, atau <span class="text-slate-600 font-medium">Read Only</span>.</p>
                    <p>Belum punya akun? <span class="font-bold text-slate-700">Hubungi admin.</span></p>
                </div>
            </div>
        </div>
    </aside>

    <script>
        function openLoginPanel() {
            document.body.classList.add('panel-open', 'overflow-hidden');
            // Fokus ke isian pertama yang masih kosong setelah panel selesai meluncur
            setTimeout(() => {
                const user = document.getElementById('username');
                const target = user && user.value ? document.getElementById('login-password') : user;
                if (target) target.focus();
            }, 260);
        }

        function closeLoginPanel() {
            document.body.classList.remove('panel-open', 'overflow-hidden');
        }

        if (location.hash === '#masuk') document.addEventListener('DOMContentLoaded', openLoginPanel);

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && document.body.classList.contains('panel-open')) closeLoginPanel();
        });

        // Login gagal: panel sudah terbuka dari server, fokus ke isian yang perlu diperbaiki
        @if ($errors->any())
            document.addEventListener('DOMContentLoaded', () => {
                const target = document.getElementById(@json($errors->has('captcha_answer') ? 'captcha_answer' : 'login-password'));
                if (target) target.focus();
            });
        @endif

        function togglePasswordVisibility() {
            const input = document.getElementById('login-password');
            const icon = document.getElementById('password-eye-icon');
            if (!input || !icon) return;

            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'fa-regular fa-eye-slash text-xs';
            } else {
                input.type = 'password';
                icon.className = 'fa-regular fa-eye text-xs';
            }
        }

        function refreshMathCaptcha() {
            const img = document.getElementById('captcha-image');
            const icon = document.getElementById('captcha-refresh-icon');
            const ansEl = document.getElementById('captcha_answer');
            if (!img) return;

            if (icon) icon.classList.add('fa-spin');
            img.onload = () => { if (icon) icon.classList.remove('fa-spin'); };
            img.onerror = () => { if (icon) icon.classList.remove('fa-spin'); };
            img.src = `{{ route('captcha.image') }}?refresh=1&t=${Date.now()}`;
            if (ansEl) {
                ansEl.value = '';
                ansEl.focus();
            }
        }

        // Jaga agar CSRF token form login selalu segar walau tab ditinggal lama / laptop sleep
        async function refreshLoginCsrfToken() {
            try {
                const res = await fetch('{{ route('csrf.refresh') }}', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store'
                });
                if (!res.ok) return;
                const data = await res.json();
                const tokenInput = document.querySelector('form input[name="_token"]');
                if (tokenInput && data.token) {
                    tokenInput.value = data.token;
                }
            } catch (_) {
                // Abaikan bila offline sementara
            }
        }

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                refreshLoginCsrfToken();
            }
        });

        setInterval(refreshLoginCsrfToken, 20 * 60 * 1000);
    </script>

</body>
</html>
