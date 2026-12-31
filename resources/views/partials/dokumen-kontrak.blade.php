<section id="pdf-{{ $mode }}" data-max-mb="{{ config('spp.pdf_max_mb') }}"
    class="space-y-2 text-xs text-slate-700">
    <div class="flex items-center justify-between gap-2">
        <h4 class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-[#0e5935]">
            <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>
            Lampiran SPP
        </h4>
        <span class="text-[11px] text-slate-500">Opsional · PDF ≤ {{ config('spp.pdf_max_mb') }} MB</span>
    </div>
    <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3 space-y-2.5">
        <p class="text-[11px] leading-relaxed text-slate-500" data-pdf-note>
            Dokumen hanya terpasang pada berkas SPP ini.
        </p>
        <div data-pdf-list class="space-y-2 empty:hidden"></div>
        <div data-pdf-queue class="space-y-2 empty:hidden"></div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" data-pdf-buttons>
            @foreach(['kontrak' => 'Kontrak utama', 'adendum' => 'Adendum'] as $tipe => $nama)
                <button type="button" data-pdf-add="{{ $tipe }}" disabled
                    class="flex min-w-0 items-center justify-center gap-2 rounded-xl border border-dashed border-emerald-300 bg-white px-3 py-2.5 font-bold text-[#0e5935] transition hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fa-solid fa-arrow-up-from-bracket text-[11px]" aria-hidden="true"></i>
                    <span>{{ $nama }}</span>
                </button>
            @endforeach
        </div>
        {{-- Tanpa name agar file tidak ikut dikirim sebagai bagian dari formulir SPP atau draf. --}}
        <input type="file" hidden accept=".pdf,application/pdf" data-pdf-input aria-label="Pilih PDF">
        <div data-pdf-message role="status" class="text-[11px] font-semibold text-amber-800 empty:hidden"></div>
        @if($mode === 'detail')
            <button type="button" data-pdf-save class="hidden rounded-xl bg-[#0e5935] px-4 py-2 font-bold text-white hover:bg-[#0b4d2c] disabled:opacity-50">Simpan dokumen</button>
        @endif
    </div>
</section>
