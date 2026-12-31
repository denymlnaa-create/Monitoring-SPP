<div id="modal-detail-spp" onclick="if (event.target === this) closeModalDetailSPP()" class="modal-backdrop fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4">
    <div class="modal-card bg-white rounded-2xl max-w-3xl w-full shadow-2xl flex flex-col overflow-hidden max-h-[92vh]">
        
        <div class="p-5 sm:p-6 pb-4 border-b border-slate-200 flex items-start justify-between bg-slate-50/70">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-[#0e5935] flex items-center justify-center font-bold text-lg flex-shrink-0">
                    <i class="fa-regular fa-file-lines"></i>
                </div>
                <div>
                    <div class="flex items-center space-x-2">
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900" id="detail-title-spp">Detail Berkas SPP</h3>
                        <span id="detail-badge-status" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                            SP2D Terbit
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5" id="detail-subtitle-supplier">Memuat data berkas...</p>
                </div>
            </div>
            <button type="button" onclick="closeModalDetailSPP()" class="text-slate-400 hover:text-slate-600 text-lg p-1 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Isi Modal (Scrollable) -->
        <div class="p-5 sm:p-6 overflow-y-auto modal-scroll space-y-6 text-xs">

            <!-- Peringatan berkas dobel / belum punya nomor pengenal di spreadsheet -->
            <div id="detail-dobel-box" class="hidden p-3.5 rounded-xl border border-rose-300 bg-rose-50">
                <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-rose-700">
                    <i class="fa-solid fa-clone"></i>
                    <span id="detail-dobel-judul">Berkas dobel</span>
                </div>
                <p class="mt-1.5 text-slate-800 leading-relaxed" id="detail-dobel-text"></p>
            </div>

            <!-- Kolom yang masih harus dilengkapi -->
            <div id="detail-belum-lengkap-box" class="hidden p-3.5 rounded-xl border border-sky-200 bg-sky-50">
                <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-sky-700">
                    <i class="fa-regular fa-pen-to-square"></i>
                    <span>Belum lengkap</span>
                </div>
                <p class="mt-1.5 text-slate-800 leading-relaxed" id="detail-belum-lengkap-text"></p>
            </div>

            <!-- Catatan berkas (alasan ditolak / tertunda) -->
            <div id="detail-catatan-box" class="hidden p-3.5 rounded-xl border border-amber-200 bg-amber-50/60">
                <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-amber-800" id="detail-catatan-title">
                    <i class="fa-regular fa-note-sticky"></i>
                    <span>Catatan</span>
                </div>
                <p class="mt-1.5 text-slate-800 leading-relaxed whitespace-pre-line" id="detail-catatan-text"></p>
                <p class="mt-1.5 text-[10px] text-slate-500" id="detail-catatan-meta"></p>
            </div>
            
            <!-- 1. Seksi Informasi Kontrak & Pengadaan -->
            <div>
                <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-3 flex items-center space-x-1.5">
                    <i class="fa-solid fa-file-contract"></i>
                    <span>Informasi Kontrak & Rekanan</span>
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 bg-slate-50/80 p-4 rounded-xl border border-slate-200">
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">Nama Supplier / Rekanan</span>
                        <span class="font-bold text-slate-800 text-sm mt-0.5 block" id="detail-supplier">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">Nomor Kontrak</span>
                        <div class="flex items-center space-x-1.5 mt-0.5">
                            <span class="font-mono font-bold text-slate-800" id="detail-kontrak">-</span>
                            <button onclick="copyDetailKontrak()" title="Salin nomor kontrak" class="text-slate-400 hover:text-slate-700">
                                <i class="fa-regular fa-copy"></i>
                            </button>
                        </div>
                    </div>
                    <div id="detail-jenis-kontrak-field">
                        <span class="text-slate-400 font-semibold block text-[11px]">Jenis Kontrak</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block" id="detail-jenis-kontrak">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">Jenis Alat / Barang</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block" id="detail-alat">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">Masa Kontrak</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block" id="detail-masa-kontrak">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">Adendum</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block" id="detail-adendum">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block text-[11px]">No. Urut di Spreadsheet</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block" id="detail-no-urut">-</span>
                    </div>
                    <div class="sm:col-span-2 pt-2 border-t border-slate-200/60">
                        <span class="text-slate-400 font-semibold block text-[11px]">Uraian Pembayaran</span>
                        <p class="text-slate-700 mt-0.5 leading-relaxed" id="detail-uraian">-</p>
                    </div>
                </div>
            </div>

            <!-- 2. Seksi Rincian Keuangan & Anggaran -->
            <div>
                <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-3 flex items-center space-x-1.5">
                    <i class="fa-solid fa-coins"></i>
                    <span>Rincian Keuangan & Perpajakan</span>
                </h4>
                
                <!-- 3 Kartu Nilai Utama -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-3.5">
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-2xs">
                        <span class="text-[11px] text-slate-400 font-semibold block">Nilai Kontrak</span>
                        <span class="text-sm sm:text-base font-extrabold text-slate-900 mt-1 block" id="detail-nilai-kontrak">Rp 0</span>
                    </div>
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-2xs">
                        <span class="text-[11px] text-slate-400 font-semibold block">Nilai Tagihan / SPM</span>
                        <span class="text-sm sm:text-base font-extrabold text-slate-900 mt-1 block" id="detail-nilai-tagihan">Rp 0</span>
                    </div>
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-2xs">
                        <span class="text-[11px] text-slate-400 font-semibold block">Nilai SP2D</span>
                        <span class="text-sm sm:text-base font-extrabold text-[#16a34a] mt-1 block" id="detail-nilai-sp2d">Rp 0</span>
                    </div>
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-2xs">
                        <span class="text-[11px] text-slate-400 font-semibold block">Sisa Kontrak</span>
                        <span class="text-sm sm:text-base font-extrabold text-slate-700 mt-1 block" id="detail-sisa-kontrak">Rp 0</span>
                    </div>
                </div>

                <!-- Detail Pajak & Akun -->
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-50/80 p-3.5 rounded-xl border border-slate-200 text-[11px]">
                    <div>
                        <span class="text-slate-400 font-semibold block">Denda</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-denda">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">Jenis SPP</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-jenis-spp">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">PPN</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-ppn">Rp 0</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">PPH</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-pph">Rp 0</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">Sumber Dana</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-sumber">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">Kode MAK Real</span>
                        <span class="font-mono font-bold text-slate-800 mt-0.5 block truncate" id="detail-kode-mak">-</span>
                    </div>
                </div>
            </div>

            <!-- 2b. Dokumen & Tanggal Berkas -->
            <div>
                <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-3 flex items-center space-x-1.5">
                    <i class="fa-solid fa-folder-open"></i>
                    <span>Dokumen & Tanggal Berkas</span>
                </h4>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-50/80 p-3.5 rounded-xl border border-slate-200 text-[11px]">
                    <div>
                        <span class="text-slate-400 font-semibold block">No. BAP (Pembayaran)</span>
                        <span class="font-bold text-slate-800 mt-0.5 block break-words" id="detail-no-bap">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">No. BAST (Serah Terima)</span>
                        <span class="font-bold text-slate-800 mt-0.5 block break-words" id="detail-no-bast">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">No. BAPP (Pemeriksaan)</span>
                        <span class="font-bold text-slate-800 mt-0.5 block break-words" id="detail-no-bapp">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">Tanggal SPP</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-tgl-spp">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-semibold block">Tanggal SPM</span>
                        <span class="font-bold text-slate-800 mt-0.5 block" id="detail-tgl-spm">-</span>
                    </div>
                </div>
            </div>

            <!-- 3. Seksi Progres 7 Tahap Alur Berkas Menuju SP2D -->
            <div>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                    <div>
                        <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider flex items-center space-x-1.5">
                            <i class="fa-solid fa-list-check"></i>
                            <span>Progres 7 Tahap Alur Berkas</span>
                        </h4>
                        @if(auth()->user()?->isEditor())
                            <p class="text-[10px] text-slate-400 mt-0.5">Isi tanggal pada tahap yang sudah selesai, lalu klik <strong>Simpan tahapan</strong> di bawah.</p>
                        @endif
                    </div>
                    <div class="flex items-center space-x-2.5 self-start sm:self-auto">
                        <span class="text-[11px] font-bold text-slate-600 whitespace-nowrap" id="detail-progres-text">Tahap 7 dari 7 Selesai</span>
                    </div>
                </div>

                <div class="space-y-2 bg-slate-50/80 p-4 rounded-xl border border-slate-200" id="detail-milestone-list">
                    <!-- Milestone 1 s/d 7 di-generate via JavaScript -->
                </div>
                @if(auth()->user()?->isEditor())
                    <div class="flex items-center justify-end gap-3 mt-3">
                        <span class="text-[10px] text-slate-400" id="detail-milestone-hint">Belum ada perubahan</span>
                        <button type="button" id="btn-save-milestones" onclick="saveDetailMilestones()" disabled
                            class="px-3.5 py-1.5 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-lg text-[11px] transition flex items-center space-x-1.5 shadow-2xs disabled:opacity-50 disabled:cursor-not-allowed">
                            <i class="fa-solid fa-floppy-disk text-xs"></i>
                            <span>Simpan tahapan</span>
                        </button>
                    </div>
                @endif
            </div>

            <!-- 4. Informasi Penerbitan SP2D (Jika Sudah Terbit) -->
            <div id="detail-seksi-sp2d" class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/50">
                <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2 flex items-center space-x-1.5">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    <span>Informasi Penerbitan SP2D Resmi</span>
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div>
                        <span class="text-slate-400 text-[11px] font-semibold block">Nomor SP2D</span>
                        <span class="font-mono font-bold text-slate-900 mt-0.5 block" id="detail-sp2d-nomor">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 text-[11px] font-semibold block">Tanggal Terbit</span>
                        <span class="font-semibold text-slate-800 mt-0.5 block" id="detail-sp2d-tanggal">-</span>
                    </div>
                    <div>
                        <span class="text-slate-400 text-[11px] font-semibold block">Nilai Pencairan Bersih</span>
                        <span class="font-extrabold text-emerald-700 mt-0.5 block" id="detail-sp2d-nilai">-</span>
                    </div>
                </div>
            </div>

            <!-- 5. Aksi Cepat Terbitkan SP2D (Jika Status Belum SP2D) -->
            <div id="detail-quick-sp2d" class="hidden p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider flex items-center space-x-1.5">
                        <i class="fa-solid fa-award text-emerald-600"></i>
                        <span>Penerbitan SP2D Cepat</span>
                    </h4>
                    <span class="text-[10px] text-slate-500">Isi jika SP2D sudah terbit</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-600 mb-1">Nomor SP2D</label>
                        <input type="text" id="quick-sp2d-nomor" placeholder="Nomor dari KPPN" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-600 mb-1">Tanggal SP2D</label>
                        <input type="date" id="quick-sp2d-tanggal" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                    </div>
                    <div>
                        <label for="quick-sp2d-nilai" class="block text-[10px] font-semibold text-slate-600 mb-1">Nilai SP2D (netto)</label>
                        <input type="text" id="quick-sp2d-nilai" inputmode="decimal" data-terbilang placeholder="Isi sesuai dokumen" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935] font-semibold">
                    </div>
                </div>
                @include('partials.estimasi-sp2d', ['prefix' => 'quick-', 'target' => 'quick-sp2d-nilai'])
                <div class="flex justify-end">
                    <button type="button" id="btn-quick-sp2d" onclick="quickMarkSP2D()" class="px-3.5 py-1.5 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-lg text-[11px] transition flex items-center space-x-1.5 shadow-2xs">
                        <i class="fa-solid fa-circle-check text-xs"></i>
                        <span>Tandai SP2D Terbit</span>
                    </button>
                </div>
            </div>

        </div>

        <!-- Footer Modal Detail -->
        <div class="p-3 sm:p-5 border-t border-slate-200 bg-slate-50 flex items-center justify-between gap-2">
            <div class="flex items-center space-x-2">
                @if(auth()->user()?->isEditor())
                    <button type="button" onclick="hapusFromDetailModal()" class="px-3 py-2 border border-rose-200 hover:bg-rose-50 text-rose-600 font-semibold rounded-xl text-xs transition flex items-center space-x-1.5 shadow-2xs">
                        <i class="fa-regular fa-trash-can text-xs"></i>
                        <span>Hapus<span class="hidden sm:inline"> Berkas</span></span>
                    </button>
                @endif
                <span class="text-[11px] text-slate-400 hidden sm:inline">Data tersinkron otomatis</span>
            </div>
            <div class="flex items-center space-x-2">
                <button type="button" onclick="closeModalDetailSPP()" class="px-4 py-2 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold rounded-xl text-xs transition">
                    Tutup
                </button>
                @if(auth()->user()?->isEditor())
                    <button type="button" onclick="editFromDetailModal()" class="px-4 py-2 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-xl text-xs transition flex items-center space-x-1.5 shadow-xs">
                        <i class="fa-solid fa-pen text-xs"></i>
                        <span>Ubah<span class="hidden sm:inline"> Berkas</span></span>
                    </button>
                @endif
            </div>
        </div>

    </div>
</div>
