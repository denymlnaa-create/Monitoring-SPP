<div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50/40 p-3">
    <div class="min-w-0">
        <p id="{{ $prefix }}sp2d-info" aria-live="polite" class="text-xs font-bold text-[#0e5935]"></p>
        <p class="mt-0.5 text-[11px] text-slate-600">Tagihan − PPN − PPh</p>
    </div>
    <button id="{{ $prefix }}hitung-netto" type="button" hidden aria-controls="{{ $target }}" onclick="gunakanNetto(this)"
        class="rounded-lg border border-emerald-200 bg-white px-3 py-2 text-[11px] font-bold text-[#0e5935] hover:bg-emerald-50 focus:ring-2 focus:ring-emerald-200">
        Gunakan hasil perhitungan
    </button>
</div>
