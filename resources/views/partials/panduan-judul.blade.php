{{-- Judul bab panduan + penanda peran yang berlaku --}}
<div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <h2 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
        <span class="text-[#0e5935]">{{ $no }}.</span> {{ $judul }}
    </h2>
    <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $badge[$k][1] }}">{{ $badge[$k][0] }}</span>
</div>
