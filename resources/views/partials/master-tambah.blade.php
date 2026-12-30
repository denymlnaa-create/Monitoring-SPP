{{-- Tombol dan isian untuk menambah pilihan baru ke dropdown. --}}
<div class="mt-1">
    <button type="button" id="master-add-btn-{{ $type }}" onclick="toggleMasterAdd('{{ $type }}', true)"
        class="text-[11px] font-semibold text-[#0e5935] hover:underline">
        <i class="fa-solid fa-plus text-[10px]"></i> Tambah {{ $label }} baru
    </button>
    <div id="master-add-box-{{ $type }}" class="hidden mt-1.5 p-2 bg-slate-50 border border-slate-200 rounded-xl">
        <p class="text-[10px] text-slate-500 mb-1">
            @if ($type === 'jenis_spp')
                Pilihan baru juga ditambahkan ke dropdown kolom Z di tab tahun yang sudah memakainya.
            @else
                Ketik nama {{ $label }} baru.
            @endif
        </p>
        <div class="flex items-center gap-1.5">
            <input type="text" id="master-add-input-{{ $type }}" maxlength="255" placeholder="{{ $placeholder }}"
                onkeydown="if (event.key === 'Enter') { event.preventDefault(); saveMasterItem('{{ $type }}'); } else if (event.key === 'Escape') { event.preventDefault(); toggleMasterAdd('{{ $type }}', false); }"
                class="flex-1 min-w-0 px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935] {{ $type === 'kontrak' ? '' : 'uppercase' }}">
            <button type="button" id="master-add-save-{{ $type }}" onclick="saveMasterItem('{{ $type }}')"
                class="px-2.5 py-1.5 bg-[#0e5935] hover:bg-[#0b4d2c] text-white rounded-lg text-[11px] font-bold whitespace-nowrap">Simpan</button>
            <button type="button" onclick="toggleMasterAdd('{{ $type }}', false)"
                class="px-2 py-1.5 text-slate-500 hover:text-slate-800 text-[11px] font-semibold">Batal</button>
        </div>
    </div>
</div>
