{{-- Pencarian sesudah <select> di dalam pembungkus "relative". --}}
<button type="button" tabindex="-1" aria-hidden="true" onclick="toggleMasterSearch('{{ $type }}')"
    class="absolute inset-x-0 top-0 w-full h-full cursor-pointer"></button>
<div id="master-search-panel-{{ $type }}" class="hidden absolute left-0 right-0 {{ in_array($type, ['jenis_spp', 'sumber'], true) ? 'bottom-full mb-1' : 'top-full mt-1' }} z-30 bg-white border border-slate-200 rounded-xl shadow-xl p-1.5">
    <div class="relative">
        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2.5 text-slate-400 text-xs"></i>
        <input type="text" id="master-search-input-{{ $type }}" autocomplete="off" placeholder="Cari {{ $label }}..."
            role="combobox" aria-label="Cari {{ $label }}" aria-expanded="true" aria-controls="master-search-list-{{ $type }}"
            class="w-full pl-8 pr-3 py-2 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
    </div>
    <div id="master-search-list-{{ $type }}" role="listbox" class="mt-1 max-h-52 overflow-y-auto modal-scroll"></div>
</div>
