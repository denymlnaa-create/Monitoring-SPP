<!-- MODAL KONFIRMASI HAPUS BERKAS SPP -->
<div id="modal-hapus-spp" onclick="if (event.target === this) closeModalHapusSPP()" class="modal-backdrop fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="modal-card bg-white rounded-2xl max-w-sm sm:max-w-md w-full shadow-2xl p-6 text-center">
        
        <!-- Ikon Peringatan -->
        <div class="w-14 h-14 bg-rose-50 border border-rose-100 rounded-full flex items-center justify-center mx-auto mb-4 text-rose-600">
            <i class="fa-solid fa-triangle-exclamation text-2xl"></i>
        </div>

        <!-- Judul & Keterangan -->
        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mb-2">Hapus Berkas SPP?</h3>
        <p class="text-xs text-slate-500 mb-4 leading-relaxed">
            Apakah Anda yakin ingin menghapus berkas <span id="hapus-spp-nomor" class="font-bold text-slate-900 font-mono">SPP #528</span> untuk rekanan <span id="hapus-spp-supplier" class="font-semibold text-slate-800">PT. Rekanan</span>?
        </p>

        <!-- Peringatan Google Sheets -->
        <div class="p-3 bg-amber-50/80 border border-amber-200 rounded-xl text-amber-800 text-[11px] mb-5 text-left flex items-start space-x-2">
            <i class="fa-solid fa-circle-info text-amber-600 mt-0.5 text-xs shrink-0"></i>
            <span>Data baris ini akan dihapus secara permanen dari lembar Google Sheets tahun aktif dan tidak dapat dikembalikan.</span>
        </div>

        <!-- Tombol Aksi -->
        <div class="flex items-center justify-end space-x-2.5">
            <button type="button" onclick="closeModalHapusSPP()" class="w-1/2 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold rounded-xl text-xs transition">
                Batal
            </button>
            <button type="button" id="btn-confirm-hapus-spp" onclick="confirmHapusSPP()" class="w-1/2 py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs transition flex items-center justify-center space-x-1.5 shadow-xs">
                <i class="fa-regular fa-trash-can text-xs"></i>
                <span>Ya, Hapus</span>
            </button>
        </div>

    </div>
</div>
