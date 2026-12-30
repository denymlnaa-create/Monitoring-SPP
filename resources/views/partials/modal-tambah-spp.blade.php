
<div id="modal-tambah-spp" class="modal-backdrop fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4">
    <div class="modal-card bg-white rounded-2xl max-w-2xl w-full shadow-2xl flex flex-col overflow-hidden max-h-[92vh]">
        
        <!-- Header Modal -->
        <div class="p-5 sm:p-6 pb-4 border-b border-slate-100 flex items-start justify-between">
            <div>
                <h3 class="text-base sm:text-lg font-extrabold text-slate-900" id="modal-spp-title">Tambah SPP baru</h3>
                <p class="text-xs text-slate-500 mt-0.5" id="modal-spp-subtitle">Cukup isi yang bertanda <span class="text-rose-600 font-bold">*</span>: Supplier, Nomor Kontrak, dan salah satu dari NO SPP / No BAP / BAST / BAPP. Kolom lain bisa dilengkapi kemudian.</p>
            </div>
            <button type="button" onclick="requestCloseModalTambahSPP()" class="text-slate-400 hover:text-slate-600 text-lg p-1">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Pemberitahuan draf yang dipulihkan -->
        <div id="spp-draft-notice" class="hidden mx-5 sm:mx-6 mt-3 px-3 py-2 rounded-xl border border-amber-200 bg-amber-50 text-xs text-amber-800 flex items-center justify-between gap-3">
            <span><i class="fa-solid fa-clock-rotate-left mr-1"></i> Isian yang belum tersimpan (<span id="spp-draft-time">sebelumnya</span>) dipulihkan.</span>
            <button type="button" onclick="discardSppDraft()" class="font-semibold text-amber-900 underline hover:no-underline whitespace-nowrap">Kosongkan form</button>
        </div>

        <div class="px-2 sm:px-6 pt-3 pb-0 border-b border-slate-200 bg-white">
            <div id="spp-form-tabs" class="grid grid-cols-[1fr_1.2fr_1.4fr_0.8fr] sm:flex items-center sm:space-x-8 text-[11px] sm:text-xs font-semibold">
                
                <!-- Tab 1: Kontrak  -->
                <button type="button" onclick="setFigmaTab(1)" id="figma-tab-btn-1" class="pb-3 border-b-2 border-[#0e5935] text-[#0e5935] font-bold flex items-center space-x-2 transition whitespace-nowrap">
                    <span class="w-5 h-5 rounded-full bg-[#0e5935] text-white flex items-center justify-center text-[11px] font-bold" id="badge-tab-1">1</span>
                    <span>Kontrak</span>
                </button>

                <!-- Tab 2: Keuangan  -->
                <button type="button" onclick="setFigmaTab(2)" id="figma-tab-btn-2" class="pb-3 border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center space-x-2 transition whitespace-nowrap">
                    <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[11px] font-bold" id="badge-tab-2">2</span>
                    <span>Keuangan</span>
                </button>

                <!-- Tab 3: Alur berkas  -->
                <button type="button" onclick="setFigmaTab(3)" id="figma-tab-btn-3" class="pb-3 border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center space-x-2 transition whitespace-nowrap">
                    <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[11px] font-bold" id="badge-tab-3">3</span>
                    <span>Alur berkas</span>
                </button>

                <!-- Tab 4: SP2D  -->
                <button type="button" onclick="setFigmaTab(4)" id="figma-tab-btn-4" class="pb-3 border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center space-x-2 transition whitespace-nowrap">
                    <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[11px] font-bold" id="badge-tab-4">4</span>
                    <span>SP2D</span>
                </button>

            </div>
        </div>

        <!-- Form Content (Scrollable) -->
        <form id="form-figma-spp" onsubmit="handleFigmaSubmit(event)" novalidate class="p-5 sm:p-6 overflow-y-auto modal-scroll space-y-4 text-xs">
            <input type="hidden" id="edit_original_no_spp" name="edit_original_no_spp" value="">
            
            <!-- TAB 1: KONTRAK -->
            <div id="figma-tab-content-1" class="space-y-4">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">
                        NO SPP / SPM <span class="text-amber-600 font-extrabold" title="Wajib, kecuali sudah ada No BAP / BAST / BAPP">*</span>
                    </label>
                    <input type="text" id="input_no_spp" name="no_spp" onblur="this.value = this.value.trim().toUpperCase()" placeholder="Contoh: 00286T"
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-1 focus:ring-[#0e5935] font-semibold text-slate-900 transition">
                    <p class="text-[11px] text-slate-400 mt-1">ID unik dokumen. Boleh dikosongkan bila NO SPP belum terbit, asal No BAP / BAST / BAPP (tab Keuangan) diisi.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Nama supplier / PT / CV <span class="text-rose-600 font-extrabold">*</span>
                        </label>
                        <div class="relative">
                        <select id="input_nama_supplier" name="nama_supplier" required
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white transition">
                            <option value="">— Pilih PT / supplier —</option>
                        </select>
                        @include('partials.master-cari', ['type' => 'supplier', 'label' => 'nama PT / supplier'])
                        </div>
                        @include('partials.master-tambah', ['type' => 'supplier', 'label' => 'PT / supplier', 'placeholder' => 'Contoh: PT MAJU JAYA'])
                    </div>
                    <div class="min-w-0">
                        <label for="input_nomor_kontrak" class="block font-semibold text-slate-700 mb-1">
                            Nomor kontrak <span class="text-rose-600 font-extrabold">*</span>
                        </label>
                        <input type="text" id="input_nomor_kontrak" name="nomor_kontrak" required aria-describedby="info-kontrak-dipakai" placeholder="Contoh: EP-01HJF..."
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] transition">
                        <p id="info-kontrak-dipakai" role="status" aria-atomic="true" hidden></p>
                    </div>
                </div>

                <div id="jenis-kontrak-field">
                    <label for="input_jenis_kontrak" class="block font-semibold text-slate-700 mb-1">
                        Jenis kontrak <span class="text-[10px] font-normal text-slate-400">(opsional)</span>
                    </label>
                    <div class="relative">
                        <select id="input_jenis_kontrak" name="jenis_kontrak"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white transition">
                            <option value="">— Pilih jenis kontrak —</option>
                        </select>
                        @include('partials.master-cari', ['type' => 'kontrak', 'label' => 'jenis kontrak'])
                    </div>
                    @include('partials.master-tambah', ['type' => 'kontrak', 'label' => 'jenis kontrak', 'placeholder' => 'Contoh: Kontrak Payung'])
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal mulai kontrak</label>
                        <input type="date" id="input_tgl_mulai" name="tgl_mulai"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal selesai kontrak</label>
                        <input type="date" id="input_tgl_selesai" name="tgl_selesai"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]">
                    </div>
                </div>

                <!-- Header Seksi: ADENDUM -->
                <div class="pt-2">
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">ADENDUM (JIKA ADA)</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-0.5">Nomor adendum</label>
                            <p class="text-[10px] text-slate-400 mb-1">Opsional</p>
                            <input type="text" id="input_nomor_adendum" name="nomor_adendum" placeholder="Jika ada..."
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-0.5">Tanggal adendum</label>
                            <p class="text-[10px] text-slate-400 mb-1">Opsional</p>
                            <input type="date" id="input_tgl_adendum" name="tgl_adendum"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]">
                        </div>
                    </div>
                </div>

                <!-- Header Seksi: BARANG & PEMBAYARAN -->
                <div class="pt-2">
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">BARANG & PEMBAYARAN</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">
                                Jenis alat / barang <span class="text-[10px] font-normal text-slate-400">(bisa menyusul)</span>
                            </label>
                            <div class="relative">
                            <select id="input_jenis_alat" name="jenis_alat"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white transition">
                                <option value="">— Pilih jenis alat / barang —</option>
                            </select>
                            @include('partials.master-cari', ['type' => 'alat', 'label' => 'jenis alat / barang'])
                            </div>
                            @include('partials.master-tambah', ['type' => 'alat', 'label' => 'jenis alat / barang', 'placeholder' => 'Contoh: COMBINE HARVESTER'])
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Jumlah unit <span class="text-[10px] font-normal text-slate-400">(bisa menyusul)</span></label>
                            <input type="text" id="input_unit" name="unit" placeholder="Contoh: 30"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]">
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="block font-semibold text-slate-700 mb-1">Uraian pembayaran <span class="text-[10px] font-normal text-slate-400">(bisa menyusul)</span></label>
                        <textarea id="input_uraian" name="uraian" rows="2" placeholder="Uraian singkat keperluan belanja / pengadaan..."
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]"></textarea>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KEUANGAN (Figma Image 4) -->
            <div id="figma-tab-content-2" class="space-y-4 hidden">
                
                <!-- Seksi 1: NILAI KONTRAK & TAGIHAN -->
                <div>
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">NILAI KONTRAK & TAGIHAN</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">
                                Nilai kontrak <span class="text-[10px] font-normal text-slate-400">(bisa menyusul)</span>
                            </label>
                            <input type="text" id="input_nilai_kontrak" name="nilai_kontrak" data-terbilang placeholder="Rp 0" oninput="hitungSisaFigma()"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] font-semibold transition">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">
                                Nilai tagihan / SPM <span class="text-[10px] font-normal text-slate-400">(bisa menyusul)</span>
                            </label>
                            <input type="text" id="input_nilai_tagihan" name="nilai_tagihan" data-terbilang placeholder="Rp 0" oninput="hitungSisaFigma()"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] font-semibold transition">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Sisa kontrak</label>
                            <div class="flex items-center space-x-1.5">
                                <input type="text" id="input_sisa_kontrak" name="sisa_kontrak" data-terbilang placeholder="Rp 0" readonly
                                    class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none font-bold text-slate-800">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Seksi 2: PAJAK & POTONGAN -->
                <div>
                    <div class="flex items-center justify-between flex-wrap gap-2 mb-2">
                        <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider">PAJAK &amp; POTONGAN</h4>
                        <button type="button" onclick="pakaiContohPajak()" class="text-[11px] font-semibold text-[#0e5935] hover:underline">
                            <i class="fa-solid fa-calculator"></i> Pakai contoh 2026 (PPN 11% dan PPh 1,5%)
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500 mb-2">Nilai tagihan sudah termasuk pajak. Isi 0 jika tidak ada potongan.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        @foreach (['ppn' => 'PPN', 'pph' => 'PPh'] as $jenis => $label)
                            <div class="min-w-0">
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <label class="font-semibold text-slate-700" for="input_{{ $jenis }}">{{ $label }}</label>
                                    <select id="input_tarif_{{ $jenis }}" name="tarif_{{ $jenis }}" aria-label="Tarif {{ $label }}"
                                        class="px-2 py-1.5 border border-slate-300 rounded-lg text-xs bg-white">
                                        <option value="">Manual</option>
                                    </select>
                                </div>
                                <input type="text" id="input_{{ $jenis }}" name="{{ $jenis }}" data-terbilang placeholder="Rp 0"
                                    class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                                <button type="button" id="master-add-btn-{{ $jenis }}" onclick="toggleMasterAdd('{{ $jenis }}', true)"
                                    class="mt-1 text-[11px] font-semibold text-[#0e5935] hover:underline">+ Tambah tarif {{ $label }}</button>
                            </div>
                        @endforeach
                        <div>
                            <div class="flex items-center justify-between mb-1 h-8">
                                <label for="input_denda" class="block font-semibold text-slate-700">Denda</label>
                                <span class="text-[10px] text-slate-400">Jika ada keterlambatan</span>
                            </div>
                            <input type="text" id="input_denda" name="denda" data-terbilang placeholder="Rp 0" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                    </div>
                    <p id="pajak-info" class="text-[11px] mt-1 text-slate-500" aria-live="polite"></p>
                    <p id="pajak-netto" class="text-xs text-[#0e5935] font-bold mt-1" aria-live="polite"></p>
                    @foreach (['ppn' => 'PPN', 'pph' => 'PPh'] as $jenis => $label)
                        <div id="master-add-box-{{ $jenis }}" class="hidden mt-1.5 p-2 bg-slate-50 border border-slate-200 rounded-xl">
                            <div class="flex flex-wrap items-center gap-2">
                                <label for="master-add-input-{{ $jenis }}" class="text-xs font-semibold">Tarif {{ $label }} baru (%)</label>
                                <input id="master-add-input-{{ $jenis }}" type="text" inputmode="decimal" maxlength="8" placeholder="Misal 2,5"
                                    onkeydown="if (event.key === 'Enter') { event.preventDefault(); saveMasterItem('{{ $jenis }}'); } else if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); toggleMasterAdd('{{ $jenis }}', false); }"
                                    class="w-24 px-2 py-1.5 border border-slate-300 rounded-lg text-xs">
                                <button type="button" id="master-add-save-{{ $jenis }}" onclick="saveMasterItem('{{ $jenis }}')"
                                    class="px-2.5 py-1.5 bg-[#0e5935] text-white rounded-lg text-[11px] font-bold">Simpan dan pakai</button>
                                <button type="button" onclick="toggleMasterAdd('{{ $jenis }}', false)" class="text-xs text-slate-500">Batal</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Seksi 3: TANGGAL BERKAS -->
                <div>
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">TANGGAL BERKAS</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tanggal SPP</label>
                            <input type="date" id="input_tgl_spp" name="tgl_spp" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tanggal SPM</label>
                            <input type="date" id="input_tgl_spm" name="tgl_spm" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                    </div>
                </div>

                <!-- Seksi 4: BERITA ACARA -->
                <div>
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">BERITA ACARA</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">NO BAP</label>
                            <input type="text" id="input_no_bap" name="no_bap" placeholder="Pembayaran" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">NO BAST</label>
                            <input type="text" id="input_no_bast" name="no_bast" placeholder="Serah terima" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">NO BAPP</label>
                            <input type="text" id="input_no_bapp" name="no_bapp" placeholder="Pemeriksaan pekerjaan" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                    </div>
                </div>

                <!-- Seksi 5: PENGANGGARAN & AKUN -->
                <div>
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">PENGANGGARAN & AKUN</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="input_jenis_spp" class="block font-semibold text-slate-700 mb-1">Jenis SPP</label>
                            <div class="relative">
                                <select id="input_jenis_spp" name="jenis_spp" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white">
                                    <option value="SPP-LS">SPP-LS</option>
                                </select>
                                @include('partials.master-cari', ['type' => 'jenis_spp', 'label' => 'jenis SPP'])
                            </div>
                            @include('partials.master-tambah', ['type' => 'jenis_spp', 'label' => 'jenis SPP', 'placeholder' => 'Jenis SPP'])
                        </div>
                        <div>
                            <label for="input_sumber" class="block font-semibold text-slate-700 mb-1">Sumber dana</label>
                            <div class="relative">
                                <select id="input_sumber" name="sumber" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] bg-white">
                                    <option value="RM">RM (Rupiah Murni)</option>
                                </select>
                                @include('partials.master-cari', ['type' => 'sumber', 'label' => 'sumber dana'])
                            </div>
                            @include('partials.master-tambah', ['type' => 'sumber', 'label' => 'sumber dana', 'placeholder' => 'Sumber dana'])
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="block font-semibold text-slate-700 mb-1">Kode MAK real</label>
                        <input type="text" id="input_kode_mak" name="kode_mak" placeholder="Contoh: 1796.RAG.001.526112.RM" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                    </div>
                </div>

            </div>

            <!-- TAB 3: ALUR BERKAS (Figma Image 5) -->
            <div id="figma-tab-content-3" class="space-y-3.5 hidden">
                
                <!-- Callout Info Figma -->
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-500 text-[11px]">
                    Tahap yang belum selesai boleh dikosongkan, dan bisa diperbarui nanti.
                </div>

                <!-- 7 Tahap Alur -->
                <div class="space-y-2.5">
                    
                    <!-- 1. Masuk berkas -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">1</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">Masuk berkas</h5>
                                <p class="text-[10px] text-slate-400">Berkas tagihan pertama kali diterima di bagian keuangan. Berkas baru: bila dikosongkan, otomatis diisi tanggal hari ini.</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_tgl_masuk_berkas" name="tgl_masuk_berkas" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 2. Cek kelengkapan -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">2</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">Cek kelengkapan</h5>
                                <p class="text-[10px] text-slate-400">Berkas dinyatakan lengkap dan sudah diverifikasi</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_cek_kelengkapan" name="cek_kelengkapan" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 3. Buat SPP -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">3</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">Buat SPP</h5>
                                <p class="text-[10px] text-slate-400">SPP dibuat di aplikasi keuangan</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_buat_spp" name="buat_spp" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 4. KTU – TTD PPK -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">4</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">KTU – TTD PPK</h5>
                                <p class="text-[10px] text-slate-400">Berkas diajukan dan ditandatangani PPK</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_ktu_ttd_ppk" name="ktu_ttd_ppk" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 5. Berkas kembali / rapikan -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">5</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">Berkas kembali / rapikan</h5>
                                <p class="text-[10px] text-slate-400">Berkas kembali dari PPK untuk dirapikan dan diarsipkan</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_berkas_kembali" name="berkas_kembali" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 6. OTP PPK -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">6</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">OTP PPK</h5>
                                <p class="text-[10px] text-slate-400">Pengesahan OTP oleh PPK di aplikasi SAKTI</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_otp_ppk" name="otp_ppk" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                    <!-- 7. Diajukan ke SPM -->
                    <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center">7</span>
                            <div>
                                <h5 class="font-bold text-slate-800 text-xs">Diajukan ke SPM</h5>
                                <p class="text-[10px] text-slate-400">Berkas final diserahkan ke bagian pengujian SPM</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-1.5">
                            <input type="date" id="input_ke_spm" name="ke_spm" class="px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935]">
                        </div>
                    </div>

                </div>

            </div>

            <!-- TAB 4: SP2D (Figma Image 6) -->
            <div id="figma-tab-content-4" class="space-y-4 hidden">
                
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Status dokumen</label>
                    <select id="input_ket" name="ket" class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none bg-white font-semibold">
                        {{-- Kolom KET: kosong = masih proses, SP2D = selesai, DITOLAK = ditolak --}}
                        <option value="" selected>Dalam proses</option>
                        <option value="SP2D">SP2D</option>
                        <option value="DITOLAK">Ditolak</option>
                    </select>
                    <p class="text-[10px] text-slate-400 mt-1">Pilih SP2D jika SP2D sudah terbit. Status ini dihitung sebagai capaian target di dashboard.</p>
                </div>

                <div>
                    <label for="input_catatan" class="block font-semibold text-slate-700 mb-1">Catatan</label>
                    <textarea id="input_catatan" name="catatan" rows="3" maxlength="1000"
                        placeholder="Mis. alasan ditolak, atau kenapa berkas tertunda..."
                        class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935]"></textarea>
                    <p class="text-[10px] text-slate-400 mt-1">Hanya disimpan di dashboard (kolom spreadsheet tidak berubah). <span class="font-semibold text-slate-500">Wajib diisi jika status Ditolak.</span></p>
                </div>

                <div class="pt-2">
                    <h4 class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider mb-2">PENCAIRAN DANA (JIKA SP2D SUDAH TERBIT)</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Nomor SP2D</label>
                            <input type="text" id="input_no_sp2d" name="no_sp2d" placeholder="Nomor SP2D"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tanggal SP2D</label>
                            <input type="date" id="input_tgl_sp2d" name="tgl_sp2d"
                                class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label for="input_nilai_sp2d" class="block mb-1 font-semibold text-slate-700">Nilai SP2D (netto)</label>
                        <input type="text" id="input_nilai_sp2d" name="nilai_sp2d" data-terbilang placeholder="Isi sesuai dokumen SP2D"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none font-semibold">
                        @include('partials.estimasi-sp2d', ['prefix' => '', 'target' => 'input_nilai_sp2d'])
                    </div>
                </div>

            </div>

            <!-- Footer Modal (Navigasi Wizard & Tombol Aksi Figma) -->
            <div class="pt-4 border-t border-slate-200 flex items-center justify-between">
                <button type="button" onclick="requestCloseModalTambahSPP()" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                    Batal
                </button>

                <div class="flex items-center space-x-2">
                    <button type="button" id="figma-btn-prev" onclick="navigateFigmaTab(-1)" class="hidden px-4 py-2 border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs transition">
                        Kembali
                    </button>

                    <button type="submit" id="figma-btn-submit" class="px-4 py-2 border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs transition">
                        Simpan SPP
                    </button>

                    <button type="button" id="figma-btn-next" onclick="navigateFigmaTab(1)" class="px-4 py-2 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-xl text-xs transition flex items-center space-x-1">
                        <span id="figma-next-label">Lanjut: Keuangan</span>
                    </button>
                </div>
            </div>

        </form>

    </div>
</div>
