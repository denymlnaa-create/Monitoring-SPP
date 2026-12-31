// Lampiran per berkas SPP. File tidak pernah masuk JSON SPP, localStorage, atau Google Sheets.
window.pdfSpp = (() => {
    const jenis = { kontrak: 'Kontrak utama', adendum: 'Adendum' };
    const ukuran = bytes => bytes < 1048576
        ? Math.ceil(bytes / 1024) + ' KB'
        : (bytes / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB';

    async function api(path, data = null, method = 'POST', signal) {
        const multipart = data instanceof FormData;
        const result = await apiFetchJson('/api/dokumen/' + path, {
            method, signal,
            headers: multipart ? {} : { 'Content-Type': 'application/json' },
            body: multipart ? data : JSON.stringify(data),
        });
        if (!result?.success) throw new Error(result?.message || 'Permintaan dokumen gagal.');
        return result;
    }

    function pesan(error) {
        if (error instanceof TypeError) return 'Koneksi terputus. Periksa jaringan lalu lanjutkan unggahan.';
        if (error instanceof SyntaxError) return 'Server menolak unggahan. Periksa batas ukuran permintaan dan sesi login.';
        return error.message;
    }

    const nomorBerkas = ['no_spp', 'no_bap', 'no_bast', 'no_bapp'];
    function identitas(row = null) {
        const base = { year: String(currentYear), tab: activeSheetId };
        if (row) {
            const ganda = (row._dobel_baris || []).length > 1;
            return { ...base, spp_record_id: ganda ? null : row._spp_id, ganda, label: rowKeyLabel(row) };
        }
        const isi = field => document.getElementById('input_' + field).value.trim();
        const data = { ...base, baru: 1, nama_supplier: isi('nama_supplier'), nomor_kontrak: isi('nomor_kontrak') };
        // Urutan sama dengan SppKey::of. BA lain boleh dilengkapi setelah PDF dipilih.
        const field = nomorBerkas.find(nama => isi(nama));
        if (field) {
            data[field] = field === 'no_spp' ? isi(field).toUpperCase() : isi(field).replace(/\s+/g, ' ');
            data.label = SPP_NOMOR_BERKAS[field] + ' ' + data[field];
        }
        return data;
    }
    const tertunda = 'Lampiran diperbarui. Penghapusan file lama dari server tertunda dan akan dicoba lagi otomatis.';
    const kirim = (scope, ids) => api('pasang', { ...scope, ids });

    // Bila Google Sheets sudah tersimpan, coba lagi hanya untuk lampiran.
    function tunda(scope, ids, error) {
        const box = document.createElement('div');
        box.className = 'rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 space-y-2';
        box.innerHTML = '<p class="font-bold"></p><p></p><button type="button" class="font-bold underline">Coba simpan PDF lagi</button> <button type="button" class="ml-3 underline">Batalkan lampiran</button>';
        box.firstElementChild.textContent = `SPP sudah tersimpan. PDF untuk ${scope.label} (${scope.year}) belum terkonfirmasi.`;
        const status = box.children[1];
        status.textContent = pesan(error);
        const [retry, cancel] = box.querySelectorAll('button');
        retry.onclick = async () => {
            retry.disabled = cancel.disabled = true;
            status.textContent = 'Memeriksa lampiran…';
            try {
                const hasil = await kirim(scope, ids);
                box.remove();
                showToast(hasil.hapus_tertunda ? tertunda : 'Dokumen berhasil disimpan.', hasil.hapus_tertunda ? 'info' : 'success');
            } catch (err) {
                status.textContent = pesan(err);
                retry.disabled = cancel.disabled = false;
            }
        };
        cancel.onclick = () => {
            if (!confirm('Hentikan percobaan ulang? Periksa lampiran yang tersimpan di detail SPP.')) return;
            for (const id of ids) batal(id);
            box.remove();
        };
        document.getElementById('pdf-pending').appendChild(box);
        box.scrollIntoView({ block: 'center' });
    }

    function batal(id) {
        // Unggahan kedaluwarsa juga dibersihkan di server jika browser sudah terputus.
        if (id) api('unggahan/' + id, null, 'DELETE').catch(() => {});
    }

    class Panel {
        constructor(mode) {
            this.el = document.getElementById('pdf-' + mode);
            this.form = mode === 'form';
            this.queue = [];
            this.docs = [];
            this.input = this.el.querySelector('[data-pdf-input]');
            this.save = this.el.querySelector('[data-pdf-save]');
            this.msg = this.el.querySelector('[data-pdf-message]');
            this.note = this.el.querySelector('[data-pdf-note]');
            this.list = this.el.querySelector('[data-pdf-list]');
            this.items = this.el.querySelector('[data-pdf-queue]');
            this.buttons = this.el.querySelectorAll('[data-pdf-add]');
            this.buttons.forEach(btn => btn.onclick = () => this.pilih(btn.dataset.pdfAdd));
            this.input.onchange = () => {
                for (const file of this.input.files) this.tambah(file);
                this.input.value = '';
            };
            if (this.save) this.save.onclick = () => this.simpan();
        }

        get pending() { return this.queue.length > 0; }
        get ready() { return this.queue.every(item => item.siap); }

        tutup() {
            this.scope = null;
            for (const item of this.queue) {
                item.controller.abort();
                batal(item.id);
            }
            this.queue = [];
            this.docs = [];
            this.input.value = '';
        }

        bolehTutup() {
            if (this.busy) {
                showToast('Tunggu penyimpanan dokumen selesai.', 'info');
                return false;
            }
            return !this.pending || confirm('Batalkan lampiran yang belum disimpan? PDF tidak ikut tersimpan dalam draf.');
        }

        buka(row = null) {
            this.tutup();
            this.muat(identitas(row));
        }

        ubahIdentitas() {
            if (!this.scope?.baru) return;
            const next = identitas();
            if (JSON.stringify(next) === JSON.stringify(this.scope)) {
                if (this.pending) this.msg.textContent = '';
                this.refresh();
                return;
            }
            if (this.pending) {
                this.msg.textContent = 'Identitas berkas SPP berubah. Kembalikan data semula atau batalkan pilihan PDF lama.';
                this.refresh();
                return;
            }
            this.muat(next);
        }

        async muat(scope) {
            this.scope = scope;
            this.loaded = false;
            this.docs = [];
            this.list.replaceChildren();
            this.items.replaceChildren();
            this.msg.textContent = '';
            this.refresh();
            if (scope.tab == null) {
                this.note.textContent = 'Muat ulang data tahun sebelum mengunggah dokumen.';
                return;
            }
            if (scope.baru) {
                this.loaded = Boolean(scope.nama_supplier && scope.nomor_kontrak && scope.label);
                this.note.textContent = this.loaded
                    ? 'PDF hanya disimpan untuk ' + scope.label + '.'
                    : 'Isi penyedia, nomor kontrak, dan NO SPP. Jika NO SPP belum ada, isi BAP, BAST, atau BAPP di tab Keuangan.';
                this.refresh();
                return;
            }
            if (!scope.spp_record_id) {
                this.note.textContent = scope.ganda
                    ? 'Nomor berkas ganda. Perbaiki dan simpan nomornya sebelum mengelola PDF.'
                    : 'Simpan NO SPP atau nomor BAP, BAST, atau BAPP terlebih dahulu, lalu buka kembali detail SPP.';
                return;
            }
            this.note.textContent = 'Memeriksa lampiran berkas SPP…';
            try {
                const data = await api('daftar', scope);
                if (this.scope !== scope) return;
                this.loaded = true;
                this.docs = data.dokumen;
                this.note.textContent = 'PDF hanya untuk berkas ' + scope.label + '. Setiap termin memiliki lampiran sendiri.';
                this.tampilkan();
                this.refresh();
            } catch (err) {
                if (this.scope !== scope) return;
                this.note.textContent = pesan(err) + ' ';
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'font-bold underline';
                retry.textContent = 'Coba lagi';
                retry.onclick = () => this.muat({ ...scope });
                this.note.appendChild(retry);
            }
        }

        tampilkan() {
            this.list.replaceChildren();
            for (const doc of this.docs) {
                const url = '/api/dokumen/' + encodeURIComponent(doc.id);
                const baris = document.createElement('div');
                baris.className = 'flex flex-wrap items-center gap-2 p-2.5 rounded-lg bg-white border border-slate-200';
                baris.innerHTML = `
                    <i class="fa-regular fa-file-pdf text-rose-600 text-lg" aria-hidden="true"></i>
                    <div class="flex-1 min-w-0">
                        <p class="font-bold break-words sm:truncate" title="${escapeHtml(doc.nama_file)}">${escapeHtml(doc.nama_file)}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5 break-words">${jenis[doc.jenis]} · ${ukuran(doc.ukuran)} · ${escapeHtml(doc.pengunggah)} · ${escapeHtml(doc.waktu)} WIB</p>
                    </div>
                    <div class="flex w-full sm:w-auto flex-wrap items-center gap-3 text-[11px] font-bold text-[#0e5935] pl-6 sm:pl-0">
                        <a href="${url}" target="_blank" rel="noopener" class="hover:underline">Lihat</a>
                        <a href="${url}?unduh=1" class="hover:underline">Unduh</a>
                        <button type="button" data-replace class="hover:underline disabled:opacity-50">Ganti</button>
                        ${!this.form && isAdminUser() ? '<button type="button" data-pdf-delete class="text-rose-700 hover:underline">Hapus</button>' : ''}
                    </div>`;
                const replace = baris.querySelector('[data-replace]');
                replace.dataset.replace = doc.id;
                replace.onclick = () => {
                    if (confirm(`Ganti "${doc.nama_file}" di berkas SPP ini? Setelah PDF baru tersimpan, file lama akan dihapus permanen dan tidak dapat dikembalikan.`)) this.pilih(doc.jenis, doc.id);
                };
                const hapus = baris.querySelector('[data-pdf-delete]');
                if (hapus) hapus.onclick = () => this.hapus(doc);
                this.list.appendChild(baris);
            }
        }

        cocok() {
            return this.scope?.year === String(currentYear) && this.scope.tab === activeSheetId
                && (!this.scope.baru || JSON.stringify(identitas()) === JSON.stringify(this.scope));
        }

        refresh() {
            const disabled = !this.loaded || this.busy || !this.cocok();
            const tersimpan = this.docs.some(d => d.jenis === 'kontrak');
            const utama = tersimpan || this.queue.some(d => d.jenis === 'kontrak');
            for (const btn of this.buttons) {
                btn.disabled = disabled || (btn.dataset.pdfAdd === 'kontrak' && utama);
                if (btn.dataset.pdfAdd === 'kontrak') btn.querySelector('span').textContent = tersimpan ? 'Kontrak tersedia' : utama ? 'Kontrak dipilih' : 'Kontrak utama';
            }
            for (const btn of this.list.querySelectorAll('[data-replace]')) {
                btn.disabled = disabled || this.queue.some(item => item.ganti_id === btn.dataset.replace);
            }
            for (const btn of this.list.querySelectorAll('[data-pdf-delete]')) btn.disabled = disabled || this.pending;
            if (this.save) {
                this.save.classList.toggle('hidden', !this.pending);
                this.save.disabled = this.busy || !this.ready;
            }
        }

        pilih(tipe, ganti = null) {
            this.pilihan = { jenis: tipe, ganti_id: ganti };
            this.input.multiple = tipe === 'adendum' && !ganti;
            this.input.click();
        }

        tambah(file) {
            const limit = Number(this.el.dataset.maxMb);
            if (!/\.pdf$/i.test(file.name) || !file.size || file.size > limit * 1048576) {
                this.msg.textContent = `Pilih PDF yang tidak kosong dengan ukuran maksimal ${limit} MB.`;
                return;
            }
            if (this.queue.some(q => q.file.name === file.name && q.file.size === file.size && q.file.lastModified === file.lastModified)) {
                this.msg.textContent = 'File ini sudah dipilih.';
                return;
            }
            const node = document.createElement('div');
            node.className = 'bg-white border border-slate-200 p-2.5 rounded-lg space-y-1.5';
            const item = { ...this.pilihan, file, node, controller: new AbortController(), offset: 0 };
            node.innerHTML = `<div class="flex gap-2 items-center">
                <i class="fa-regular fa-file-pdf text-rose-600" aria-hidden="true"></i>
                <span class="font-bold truncate flex-1" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</span>
                <span class="text-[11px] text-slate-500">${ukuran(file.size)}</span>
                <button type="button" data-cancel class="text-[11px] font-bold text-rose-700">Batal</button></div>
                <progress class="w-full block h-1.5 accent-[#0e5935]" aria-label="Progres unggah PDF" value="0" max="100"></progress>
                <p class="text-[11px] text-slate-600"></p>
                <button type="button" data-retry class="hidden font-bold text-[#0e5935] underline">Lanjutkan</button>`;
            this.items.appendChild(node);
            this.queue.push(item);
            this.msg.textContent = '';
            this.refresh();
            node.querySelector('[data-cancel]').onclick = () => {
                if (this.busy || sppSavePending) return;
                item.controller.abort();
                this.queue = this.queue.filter(other => other !== item);
                node.remove();
                batal(item.id);
                this.msg.textContent = '';
                this.refresh();
                if (this.form) this.ubahIdentitas();
            };
            node.querySelector('[data-retry]').onclick = () => this.antre(item);
            this.antre(item);
        }

        antre(item) {
            // Kirim bergantian agar beberapa adendum besar tidak berebut koneksi.
            item.node.querySelector('[data-retry]').classList.add('hidden');
            item.node.querySelector('p').textContent = jenis[item.jenis] + ' · Menunggu unggahan…';
            this.urutan = (this.urutan || Promise.resolve()).then(() => this.upload(item));
        }

        async upload(item) {
            const { file, node, controller: { signal } } = item;
            if (signal.aborted) return;
            const status = node.querySelector('p');
            try {
                if (!item.id) {
                    const start = await api('unggahan', {
                        ...this.scope, jenis: item.jenis, ganti_id: item.ganti_id,
                        nama_file: file.name, ukuran: file.size,
                    }, 'POST', signal);
                    item.id = start.id;
                    item.chunk = start.chunk;
                }
                while (!signal.aborted && item.offset < file.size) {
                    const data = new FormData();
                    data.append('offset', String(item.offset));
                    data.append('bagian', file.slice(item.offset, item.offset + item.chunk), 'bagian.bin');
                    status.textContent = `${jenis[item.jenis]} · Mengunggah ${Math.floor(item.offset * 100 / file.size)}%`;
                    const result = await api('unggahan/' + item.id, data, 'POST', signal);
                    if (result.diterima <= item.offset) throw new Error('Posisi unggahan tidak berubah. Coba lagi.');
                    item.offset = result.diterima;
                    item.siap = result.siap;
                    node.querySelector('progress').value = Math.floor(item.offset * 100 / file.size);
                }
                status.textContent = `${jenis[item.jenis]} · 100% · ${this.form ? 'Siap disimpan bersama SPP' : 'Klik Simpan dokumen untuk memasang PDF'}`;
                this.refresh();
            } catch (err) {
                if (signal.aborted) return;
                status.textContent = pesan(err);
                node.querySelector('[data-retry]').classList.remove('hidden');
            }
        }

        async hapus(doc) {
            if (this.busy || this.pending || !confirm(`Hapus permanen "${doc.nama_file}" dari berkas ${this.scope.label}?\n\nFile di server akan dihapus dan tidak dapat dikembalikan. Data SPP tetap ada.`)) return;
            this.busy = true;
            this.refresh();
            try {
                const hasil = await api(doc.id, { hapus_permanen: true, spp_record_id: this.scope.spp_record_id }, 'DELETE');
                showToast(hasil.hapus_tertunda ? tertunda : 'PDF dihapus permanen.', hasil.hapus_tertunda ? 'info' : 'success');
                this.muat({ ...this.scope });
            } catch (err) {
                this.msg.textContent = pesan(err);
            } finally {
                this.busy = false;
                this.refresh();
            }
        }

        async simpan() {
            if (this.busy || !this.pending || !this.ready) return;
            this.busy = true;
            this.refresh();
            try {
                const hasil = await kirim(this.scope, this.queue.map(q => q.id));
                this.queue = [];
                showToast(hasil.hapus_tertunda ? tertunda : 'Dokumen tersimpan untuk berkas SPP ini.', hasil.hapus_tertunda ? 'info' : 'success');
                this.muat({ ...this.scope });
            } catch (err) {
                this.msg.textContent = pesan(err);
            } finally {
                this.busy = false;
                this.refresh();
            }
        }

        validasi() {
            if (!this.pending || (this.cocok() && this.ready)) return true;
            setFigmaTab(1);
            this.el.scrollIntoView({ block: 'center' });
            showToast(this.cocok() ? 'Selesaikan atau batalkan unggahan PDF sebelum menyimpan.' : 'Periksa kembali identitas berkas SPP untuk PDF yang dipilih.', 'error');
            return false;
        }

        async setelahSimpan() {
            if (!this.pending) return true;
            const ids = this.queue.map(q => q.id);
            this.queue = [];
            try {
                const hasil = await kirim(this.scope, ids);
                return hasil.hapus_tertunda ? { peringatan: tertunda } : true;
            } catch (err) {
                tunda(this.scope, ids, err);
                return false;
            }
        }
    }

    const form = new Panel('form');
    const detail = new Panel('detail');
    for (const nama of ['nama_supplier', 'nomor_kontrak', ...nomorBerkas]) {
        const field = document.getElementById('input_' + nama);
        field.addEventListener('input', () => form.ubahIdentitas());
        field.addEventListener('change', () => form.ubahIdentitas());
    }
    window.addEventListener('beforeunload', event => {
        if (form.pending || detail.pending || detail.busy || document.getElementById('pdf-pending').childElementCount) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    return { form, detail };
})();
