import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

// Jalankan skrip halaman asli dengan DOM minimal dan respons API yang urutannya bisa diatur.
function halaman(nama = 'dashboard') {
    const elements = {};
    const listeners = {};
    const calls = [];
    const context = vm.createContext({
        URLSearchParams, console, Event, setInterval() {},
        window: { location: { search: '' }, APP_AUTH: { canEdit: true }, addEventListener() {} },
        document: {
            addEventListener(type, fn, capture) {
                const list = listeners[type] ??= [];
                if (capture === true) list.unshift(fn);
                else list.push(fn);
            }, querySelectorAll: () => [],
            getElementById: id => elements[id] || null,
        },
    });
    const run = code => vm.runInContext(code, context);
    for (const file of ['common', ...(nama === 'dashboard' ? ['pajak-spp'] : []), nama]) {
        run(readFileSync(new URL(`../../public/js/${file}.js`, import.meta.url), 'utf8'));
    }
    context.apiFetchJson = (url, options) => new Promise((resolve, reject) => calls.push({ url, options, resolve, reject }));
    context.animateCountValue = (el, n) => { if (el) el.innerText = String(n); };
    const element = id => elements[id] = {
        id, dataset: {}, hasAttribute: () => false, addEventListener() {}, focus() {}, querySelector: () => null,
        dispatchEvent(e) { for (const fn of listeners[e.type] || []) fn({ ...e, target: this }); },
        classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, style: {},
    };
    return { context, calls, element, run };
}

test('Pajak dari nilai bruto, pembulatan, netto dan tarif nol', () => {
    const { context } = halaman();
    const input = { nilai_tagihan: 'Rp 11.100.000', tarif_ppn: '11', tarif_pph: '1.5' };
    const hitung = extra => context.hitungPajakSpp({ ...input, ...extra });
    const awal = hitung({});
    assert.equal(awal.ppn, 'Rp 1.100.000');
    assert.equal(awal.pph, 'Rp 150.000');
    assert.equal(awal.dasar, 'Rp 10.000.000');
    assert.equal(context.nilaiNettoSp2d({ ...input, ...awal, denda: '500' }), 'Rp 9.850.000');
    assert.equal(context.nilaiNettoSp2d({ ...input, ppn: '', pph: '0' }), '');
    assert.equal(context.nilaiNettoSp2d({ ...input, ppn: '0', pph: '0' }), 'Rp 11.100.000');
    assert.equal(context.nilaiNettoSp2d({ nilai_tagihan: '100,01', ppn: '10', pph: '2,50' }), 'Rp 87,51');
    assert.equal(context.nilaiNettoSp2d({ nilai_tagihan: '100', ppn: '60', pph: '41' }), '');
    assert.equal(hitung({ nilai_tagihan: '500', tarif_ppn: '0' }).pph, 'Rp 8');
    assert.equal(hitung({ nilai_tagihan: '499,99', tarif_ppn: '0' }).pph, 'Rp 7');
    assert.equal(hitung({ tarif_ppn: '', ppn: '100.000' }).pph, 'Rp 165.000');
    assert.equal(hitung({ tarif_ppn: '', ppn: '' }).field, 'ppn');
    assert.equal(hitung({ nilai_tagihan: '' }).field, 'nilai_tagihan');
    assert.equal(hitung({ tarif_pph: '0' }).pph, 'Rp 0');
    assert.equal(hitung({ tarif_pph: '', tarif_ppn: '' }).pph, undefined);
    const data = { uraian: 'Termin 2' };
    context.pisahkanPilihanPajak(data, input);
    assert.deepEqual(data, { uraian: 'Termin 2' });
    const ganti = { tarif_ppn: '0' };
    context.pisahkanPilihanPajak(ganti, { ...input, ...ganti });
    assert.equal(ganti.pajak.ppn, '0');
    assert.equal(ganti.pajak.pph, '1.5');
    assert.equal(ganti.tarif_ppn, undefined);
});

test('Batas PPN dan PPh memakai sen dan hanya memblokir perubahan terkait', () => {
    const { context } = halaman();
    const awal = { no_spp: 'A1', nilai_tagihan: 'Rp 1.000.000', ppn: '800.000', pph: '300.000', nilai_sp2d: '900.000' };
    const cek = (extra, changed = null) => context.collectSppRuleErrors({ ...awal, ...extra }, changed);
    assert.match(cek({})[0].message, /Total PPN dan PPh/);
    assert.equal(cek({ ppn: '1.000.000,01', pph: '' })[0].field, 'ppn');
    assert.equal(cek({ ppn: '', pph: '1.000.001' })[0].field, 'pph');
    assert.equal(cek({ pph: '200.000,01' }, ['pph'])[0].field, 'pph');
    assert.equal(cek({}, ['nilai_tagihan'])[0].field, 'nilai_tagihan');
    assert.equal(cek({}, ['uraian']).length, 0);
    assert.equal(cek({ ket: 'SP2D' }, ['ket'])[0].field, 'pph');
    assert.equal(cek({ ppn: '800.000,10', pph: '199.999,90' }).length, 0);
    assert.equal(cek({ nilai_tagihan: '', nilai_sp2d: '' }).length, 0);
});

test('Peringatan pajak muncul saat mengetik dan hilang setelah dikoreksi tanpa mengubah SP2D manual', () => {
    const { element } = halaman();
    const isi = (key, value) => Object.assign(element('input_' + key), { value });
    isi('tarif_ppn', '');
    isi('tarif_pph', '');
    isi('nilai_tagihan', '1.000.000');
    const ppn = isi('ppn', '800.000');
    const pph = isi('pph', '300.000');
    const netto = isi('nilai_sp2d', '900.000');
    const info = element('pajak-info');
    const hitung = element('hitung-netto');
    pph.dispatchEvent(new Event('input'));
    assert.match(info.textContent, /Total PPN dan PPh/);
    assert.equal(hitung.hidden, true);
    ppn.value = '100.000';
    ppn.dispatchEvent(new Event('input'));
    assert.doesNotMatch(info.textContent, /melebihi/);
    assert.equal(hitung.dataset.nominal, 'Rp 600.000');
    assert.equal(netto.value, '900.000');
});

test('Contoh 2026, tambah tarif dan kembali manual tidak mengubah denda', async () => {
    const { context, calls, element, run } = halaman();
    context.Option = class { constructor(text, value) { this.text = text; this.value = value; } };
    context.Event = Event;
    context.setTimeout = () => {};
    const bidang = (key, value = '') => Object.assign(element('input_' + key), { value });
    const tarif = (key) => {
        const el = Object.assign(bidang('tarif_' + key), { options: [], appendChild(o) { this.options.push(o); } });
        Object.defineProperty(el, 'innerHTML', { set() { this.options = []; } });
        return el;
    };
    element('pajak-info');
    const tag = bidang('nilai_tagihan', '11.100.000');
    const ppn = bidang('ppn', '777'), pph = bidang('pph', '555'), denda = bidang('denda', '600');
    const tarifPpn = tarif('ppn'), tarifPph = tarif('pph');
    const status = bidang('ket');
    const netto = bidang('nilai_sp2d');
    const info = element('sp2d-info');
    const tombol = element('hitung-netto');
    tombol.getAttribute = () => netto.id;
    run('perbaruiPajak(false)');
    assert.equal(ppn.value, '777');
    assert.equal(pph.value, '555');
    run('pakaiContohPajak()');
    assert.equal(ppn.readOnly, true);
    assert.equal(ppn.value, 'Rp 1.100.000');
    assert.equal(pph.value, 'Rp 150.000');
    assert.equal(netto.value, '');
    status.value = 'SP2D';
    status.dispatchEvent(new Event('change'));
    assert.equal(netto.value, '');
    assert.match(info.textContent, /Rp 9\.850\.000/);
    assert.equal(tombol.hidden, false);
    context.gunakanNetto(tombol);
    assert.equal(netto.value, 'Rp 9.850.000');
    assert.equal(context.memakaiEstimasi(netto), true);
    const data = { nilai_sp2d: netto.value };
    context.pisahkanPilihanPajak(data, { ...data, ket: 'SP2D', nilai_tagihan: tag.value, ppn: ppn.value, pph: pph.value });
    assert.equal(data.sp2d_otomatis, true);
    netto.value = '9.849.999';
    netto.dispatchEvent(new Event('input'));
    assert.equal(context.memakaiEstimasi(netto), false);
    element('master-add-input-pph').value = '2,25';
    const saved = run("saveMasterItem('pph')");
    assert.equal(calls[0].url, '/api/master-data/pph');
    calls[0].resolve({ success: true, nama: '2.25', created: true });
    await saved;
    assert.equal(tarifPph.value, '2.25');
    assert.equal(tarifPph.options.at(-1).text, '2,25%');
    assert.equal(pph.value, 'Rp 225.000');
    assert.equal(netto.value, '9.849.999');
    context.gunakanNetto(tombol);
    assert.equal(netto.value, 'Rp 9.775.000');
    tag.value = '22.200.000';
    tarifPpn.value = '';
    ppn.value = '2.000.000';
    run('perbaruiPajak()');
    assert.equal(ppn.readOnly, false);
    assert.equal(ppn.value, '2.000.000');
    assert.equal(pph.value, 'Rp 454.500');
    assert.equal(denda.value, '600');
    assert.equal(netto.value, 'Rp 19.745.500');
    assert.match(info.textContent, /Rp 19\.745\.500/);
    tag.value = '';
    tag.dispatchEvent(new Event('input'));
    assert.equal(netto.value, '');
    tag.value = '22.200.000';
    tag.dispatchEvent(new Event('input'));
    assert.equal(netto.value, 'Rp 19.745.500');
    netto.value = '';
    netto.dispatchEvent(new Event('input'));
    context.perbaruiPajak();
    assert.equal(netto.value, '');
    context.siapkanNominalSp2d('Rp 9.000.000');
    assert.equal(netto.value, 'Rp 9.000.000');
    assert.equal(context.memakaiEstimasi(netto), false);
    context.siapkanNominalSp2d();
    assert.equal(netto.value, '');
    ppn.value = '';
    context.perbaruiPajak();
    assert.equal(tombol.hidden, true);
    context.gunakanNetto(tombol);
    assert.equal(netto.value, '');
});

test('Tanggal pendek mengikuti urutan hari, bulan, tahun dan memeriksa kalender', () => {
    const { context } = halaman();
    for (const [raw, iso] of [
        ['17/05/26', '2026-05-17'], ['17-05-26', '2026-05-17'], ['3.4.26 13:45', '2026-04-03'],
        ['29/02/24', '2024-02-29'], ['01/01/00', '2000-01-01'], ['17 Mei 26', '2026-05-17'],
        ['21sept 2026', '2026-09-21'], ['22, Sep 2026  084849', '2026-09-22'], ['30 Nop 26', '2026-11-30'],
        ['15 December 2026', '2026-12-15'],
    ]) assert.equal(context.formatDateForInput(raw), iso, raw);
    for (const raw of ['00/01/1900', '29/02/25', '17-13-26', '12 Mareeet 26', '-', '']) {
        assert.equal(context.formatDateForInput(raw), '', raw);
    }
    assert.equal(context.tanggalDetail('17/05/26'), '17/05/26');
    assert.equal(context.tanggalDetail('00/01/1900'), '00/01/1900 (tanggal tidak terbaca)');
    assert.equal(context.tanggalDetail(''), '');
});

test('Ubah mempertahankan tanggal yang tidak terbaca kecuali diganti atau dihapus secara sengaja', () => {
    const { context } = halaman();
    const box = { dataset: { hapusTanggal: 'tgl_sp2d', asli: '00/01/1900' }, checked: false };
    const form = { querySelectorAll: () => [box] };
    context.FormData = class extends Map {
        constructor() { super([['tgl_sp2d', form.tanggal || '']]); }
    };
    const nilai = () => context.collectSppFormValues(form).tgl_sp2d;
    assert.equal(nilai(), '00/01/1900');
    assert.equal(context.collectSppRuleErrors({ ket: 'SP2D', no_sp2d: '001', tgl_sp2d: nilai() }, ['ket'])[0].field, 'tgl_sp2d');
    form.tanggal = '2026-05-17';
    assert.equal(nilai(), '2026-05-17');
    form.tanggal = '';
    assert.equal(nilai(), '00/01/1900');
    box.checked = true;
    assert.equal(nilai(), '');
});

test('SP2D Cepat memperingatkan tanggal lama yang tidak terbaca dan menunggu pilihan petugas', async () => {
    const { context, element, calls, run } = halaman();
    const field = element('quick-sp2d-tanggal');
    field.type = 'date';
    field.setAttribute = field.removeAttribute = () => {};
    let info, pesan;
    context.document.createElement = () => ({ querySelector: () => null, remove() { info = null; } });
    const cari = context.document.getElementById;
    context.document.getElementById = id => id === info?.id ? info : cari(id);
    field.insertAdjacentElement = (pos, el) => { info = el; };
    element('quick-sp2d-nilai');
    element('quick-sp2d-nomor');
    context.showToast = msg => { pesan = msg; };
    const row = { no_spp: 'A1', no_sp2d: '001', tgl_sp2d: '00/01/1900', nilai_tagihan: '500', nilai_sp2d: '450' };
    context.row = row;
    run("allSPPRows = [row]; currentDetailNoSpp = 'A1'; currentYear = '2026'");
    context.catatVersiSpp(element('modal-detail-spp'), { _versi: 'versi-awal' });
    context.siapkanSp2dCepat(row);
    assert.equal(field.value, '');
    assert.match(info.textContent, /00\/01\/1900.*tidak terbaca/);
    await context.quickMarkSP2D();
    assert.match(pesan, /Tanggal SP2D/);
    assert.equal(calls.length, 0);
    field.value = '2026-05-17';
    field.dispatchEvent(new Event('input'));
    assert.equal(info.hidden, true);
    context.siapkanSp2dCepat(row, true);
    const pending = context.quickMarkSP2D();
    assert.equal(JSON.parse(calls[0].options.body).tgl_sp2d, '2026-05-17');
    calls[0].resolve(null);
    await pending;
    context.siapkanSp2dCepat({ ...row, tgl_sp2d: '17-05-26' });
    assert.equal(field.value, '2026-05-17');
    assert.equal(info, null);
    context.siapkanSp2dCepat({ ...row, tgl_sp2d: '' });
    assert.equal(field.value, context.getLocalTodayDate());
});

test('Nomor kosong, tanda hubung dan N/A tidak bisa menerbitkan SP2D di ketiga form', async () => {
    const { context, element, calls, run } = halaman();
    const nomor = element('quick-sp2d-nomor');
    element('quick-sp2d-tanggal').value = '2026-05-17';
    element('quick-sp2d-nilai').value = '450';
    run("currentDetailNoSpp = 'A1'");
    let pesan;
    context.showToast = msg => { pesan = msg; };
    const row = { no_spp: 'A1', ket: 'SP2D', tgl_sp2d: '17/05/26', nilai_sp2d: '450',
        jenis_alat: 'DRONE', nilai_tagihan: '500', nilai_kontrak: '1000', unit: '10', uraian: 'Termin 1' };
    for (const raw of ['', '  ', '-', ' - - ', '—', '–', 'N/A', 'n/a', ' N / A ']) {
        nomor.value = row.no_sp2d = raw;
        for (const changed of [null, ['ket'], ['no_sp2d']]) {
            assert.equal(context.collectSppRuleErrors(row, changed)[0].field, 'no_sp2d');
        }
        assert.equal(context.collectSppRuleErrors(row, ['uraian']).length, 0);
        await context.quickMarkSP2D();
        assert.match(pesan, /Nomor SP2D/);
    }
    assert.equal(calls.length, 0);
    assert.equal(context.collectSppRuleErrors({ ...row, no_sp2d: 'SP2D-001/26' }, null).length, 0);
});

test('SP2D Cepat menunggu pilihan petugas, mempertahankan nominal lama dan mengirim koreksi manual', async () => {
    const { context, element, calls, run } = halaman();
    const nominal = element('quick-sp2d-nilai');
    const info = element('quick-sp2d-info');
    const tombol = element('quick-hitung-netto');
    tombol.getAttribute = () => nominal.id;
    element('quick-sp2d-nomor');
    element('quick-sp2d-tanggal');
    let pesan;
    context.showToast = msg => { pesan = msg; };
    const row = { no_spp: 'A1', no_sp2d: '0009', tgl_sp2d: '2026-01-03', nilai_tagihan: '11.100.000', ppn: '1.100.000', pph: '150.000' };
    context.row = row;
    run("allSPPRows = [row]; currentDetailNoSpp = 'A1'; currentYear = '2026'");
    context.catatVersiSpp(element('modal-detail-spp'), { _versi: 'versi-awal' });
    context.siapkanSp2dCepat(row);
    assert.equal(nominal.value, '');
    assert.match(info.textContent, /Rp 9\.850\.000/);
    await context.quickMarkSP2D();
    assert.match(pesan, /Nilai SP2D wajib/);
    assert.equal(calls.length, 0);
    row.pph = '10.000.000,01';
    await context.quickMarkSP2D();
    assert.match(pesan, /Total PPN dan PPh.*Ubah/);
    assert.equal(calls.length, 0);
    row.pph = '150.000';
    context.gunakanNetto(tombol);
    assert.equal(nominal.value, 'Rp 9.850.000');
    let pending = context.quickMarkSP2D();
    assert.equal(JSON.parse(calls[0].options.body).sp2d_otomatis, true);
    assert.equal(JSON.parse(calls[0].options.body).versi, 'versi-awal');
    calls[0].resolve(null);
    await pending;
    nominal.value = '9.849.000';
    nominal.dispatchEvent(new Event('input'));
    context.siapkanSp2dCepat(row, true);
    assert.equal(nominal.value, '9.849.000');
    pending = context.quickMarkSP2D();
    const sent = JSON.parse(calls[1].options.body);
    assert.equal(sent.sp2d_otomatis, false);
    assert.equal(sent.nilai_sp2d, '9.849.000');
    calls[1].resolve(null);
    await pending;
    context.siapkanSp2dCepat({ ...row, nilai_sp2d: '9.800.000' });
    assert.equal(nominal.value, '9.800.000');
    context.siapkanSp2dCepat({ ...row, pph: '' });
    assert.equal(nominal.value, '');
    assert.equal(tombol.hidden, true);
    assert.equal(tombol.dataset.nominal, '');
});

test('Batal dan lanjut konfirmasi untuk SP2D Cepat serta Ubah tidak mengganti berkas atau nominal', async () => {
    for (const [url, method] of [['/api/spp/milestone', 'POST'], ['/api/spp/A1', 'PUT']]) {
        const { context, calls } = halaman();
        context.showToast = () => {};
        const data = { no_sp2d: 'S1', versi: 'v1', nilai_sp2d: '10.000' };
        const warning = { success: false, perlu_konfirmasi: true, peringatan: ['Nomor SP2D sudah digunakan'] };
        context.confirm = msg => { assert.match(msg, /Nomor SP2D/); return false; };
        const batal = context.kirimPembayaran(url, method, data);
        calls[0].resolve(warning);
        assert.equal(await batal, null);
        assert.equal(calls.length, 1);
        context.confirm = () => true;
        const lanjut = context.kirimPembayaran(url, method, data);
        calls[1].resolve(warning);
        await new Promise(setImmediate);
        assert.equal(calls[2].url, url);
        assert.equal(calls[2].options.method, method);
        assert.deepEqual(JSON.parse(calls[2].options.body), { ...data, abaikan_peringatan: true });
        calls[2].resolve({ success: true });
        assert.equal((await lanjut).success, true);
    }
});

test('SP2D Cepat menanyakan isian sebelum ditutup dan membersihkan tanda merah saat berganti berkas', () => {
    const { context, element } = halaman();
    element('modal-detail-spp');
    element('detail-quick-sp2d');
    const fields = ['nomor', 'tanggal', 'nilai'].map(key => element('quick-sp2d-' + key));
    let cleared = 0;
    fields.forEach(f => { f.classList.remove = () => { cleared++; }; });
    let tutup = 0;
    context.closeSmoothModal = () => { tutup++; };
    context.confirm = msg => { assert.match(msg, /SP2D Cepat/); return false; };
    context.siapkanSp2dCepat({});
    assert.equal(context.perubahanDetailSpp(), '');
    for (const field of fields) {
        const awal = field.value;
        field.value = 'uji';
        assert.equal(context.closeModalDetailSPP(), false);
        field.value = awal;
    }
    fields[0].value = 'SP-001';
    context.siapkanSp2dCepat({}, true);
    assert.equal(context.closeModalDetailSPP(), false);
    assert.equal(tutup, 0);
    context.confirm = () => true;
    assert.equal(context.closeModalDetailSPP(), true);
    assert.equal(tutup, 1);
    cleared = 0;
    context.siapkanSp2dCepat({ no_sp2d: 'SP-002' });
    assert.equal(cleared, 3);
    assert.equal(context.perubahanDetailSpp(), '');
});

test('Selama simpan tahap, detail terkunci sampai pemuatan ulang selesai termasuk saat gagal', async () => {
    const { context, element, run, calls } = halaman();
    const modal = element('modal-detail-spp');
    const card = element('detail-card');
    modal.querySelector = s => s === '.modal-card' ? card : null;
    context.catatVersiSpp(modal, { _versi: 'awal' });
    context.showToast = () => {};
    context.getChangedDetailMilestones = () => ({ buat_spp: '2026-01-10' });
    run("currentDetailNoSpp = 'T1'");
    let lanjut;
    context.muatDetailSetelahSimpan = () => new Promise(resolve => { lanjut = resolve; });
    const pending = context.saveDetailMilestones();
    assert.equal(card.inert, true);
    assert.equal(context.closeModalDetailSPP(), false);
    calls[0].resolve({ success: true });
    await new Promise(setImmediate);
    assert.equal(card.inert, true);
    lanjut();
    await pending;
    assert.equal(card.inert, false);
    const retry = context.saveDetailMilestones();
    calls[1].reject(new Error('Gagal'));
    await retry;
    assert.equal(card.inert, false);
});

test('Semua kolom pengenal menolak tanda hubung dan Ditolak tidak boleh memuat data SP2D', () => {
    const { context } = halaman();
    for (const field of ['no_spp', 'no_bap', 'no_bast', 'no_bapp']) {
        assert.equal(context.collectSppRuleErrors({ [field]: '-' }, null)[0].field, field);
        assert.equal(context.collectSppRuleErrors({ [field]: 'BA-001' }, null).length, 0);
    }
    for (const field of ['no_sp2d', 'tgl_sp2d', 'nilai_sp2d']) {
        const row = { ket: 'DITOLAK', no_spp: 'S1', [field]: '500' };
        assert.equal(context.collectSppRuleErrors(row, ['ket'])[0].field, field);
        assert.equal(context.collectSppRuleErrors(row, ['uraian']).length, 0);
    }
});

test('Versi diambil saat modal dibuka dan konflik mempertahankan isian sampai ditutup', async () => {
    const { context, element, calls, run } = halaman();
    const modal = element('modal-detail-spp');
    let info;
    const card = { prepend(p) { info = p; } };
    modal.querySelector = sel => sel === '.modal-card' ? card : info;
    context.document.createElement = () => ({ dataset: {}, setAttribute() {}, remove() { info = null; } });
    context.showToast = () => {};
    context.setTimeout = fn => { fn(); };
    const row = { no_spp: 'A1', _versi: 'awal' };
    context.catatVersiSpp(modal, row);
    const nilai = element('quick-sp2d-nilai');
    nilai.value = '440';
    row._versi = 'versi-baru';
    context.row = row;
    run("allSPPRows = [row]; currentDetailNoSpp = 'A1'; currentYear = '2026'");
    context.getChangedDetailMilestones = () => ({ buat_spp: '2026-10-01' });
    const pending = context.saveDetailMilestones();
    assert.equal(JSON.parse(calls[0].options.body).versi, 'awal');
    calls[0].resolve({ success: false, baris_berubah: true });
    await pending;
    assert.match(info.textContent, /belum disimpan/);
    assert.equal(nilai.value, '440');
    context.openModalEditSPP = context.openModalHapusSPP = () => assert.fail('Versi lama diteruskan ke modal lain');
    context.editFromDetailModal();
    context.hapusFromDetailModal();
    await context.saveDetailMilestones();
    assert.equal(calls.length, 1);
    let refreshed = null;
    context.loadDashboardData = year => { refreshed = year; };
    context.closeSmoothModal(modal);
    assert.equal(refreshed, '2026');
    assert.equal(info, null);
    context.catatVersiSpp(modal, row);
    assert.equal(context.refTarget('A1', modal.id).extra.versi, 'versi-baru');
});

test('Sesudah menyimpan tahapan, isian SP2D Cepat tidak terbawa ke baris pengganti', async () => {
    const { context, element, run } = halaman();
    element('modal-detail-spp');
    context.loadDashboardData = async () => true;
    run("currentDetailNoSpp = '#baris:3:awal'; allSPPRows = [{ _row_index: 3, _sidik: 'sesudah', no_spp: '001' }]");
    let konflik = 0;
    let dibuka = 0;
    context.tampilkanKonflikSpp = () => { konflik++; };
    context.openModalDetailSPP = () => { dibuka++; };
    await context.muatDetailSetelahSimpan('#baris:3:awal', 'sesudah');
    assert.equal(dibuka, 1);
    run("allSPPRows = [{ _row_index: 3, _sidik: 'pengganti', no_spp: '002' }]");
    await context.muatDetailSetelahSimpan('#baris:3:awal', 'sesudah');
    assert.equal(dibuka, 1);
    assert.equal(konflik, 1);
});

test('Ubah dan hapus juga mengirim versi untuk kunci unik maupun nomor baris', async () => {
    const { context, element, run, calls } = halaman();
    const form = element('modal-tambah-spp');
    context.catatVersiSpp(form, { _versi: 'awal' });
    assert.equal(context.refTarget('0001', form.id).extra.versi, 'awal');
    const hapus = element('modal-hapus-spp');
    context.catatVersiSpp(hapus, { _versi: 'versi-hapus' });
    context.showToast = () => {};
    run("targetHapusNoSpp = '#baris:3:sidik-lama'; currentYear = '2026'");
    const pending = context.confirmHapusSPP();
    const url = new URL(calls[0].url, 'http://localhost');
    assert.equal(url.searchParams.get('versi'), 'versi-hapus');
    assert.equal(url.searchParams.get('sidik'), 'sidik-lama');
    assert.equal(url.searchParams.get('baris'), '3');
    calls[0].resolve(null);
    await pending;
});

test('Nomor kontrak berulang memberi informasi saat mengetik dan mengganti PT tanpa memblokir Simpan', () => {
    const { context, element, run } = halaman();
    const info = element('info-kontrak-dipakai');
    const kontrak = element('input_nomor_kontrak');
    const pt = element('input_nama_supplier');
    element('input_no_spp').value = '003T';
    element('nomor-dipakai-no_spp');
    context.collectSppFormValues = () => ({ no_spp: '003T', nomor_kontrak: kontrak.value, nama_supplier: pt.value });
    run(`allSPPRows = [
        { _row_index: 8, no_spp: '001T', nomor_kontrak: 'K-001', nama_supplier: 'PT. MAJU' },
        { _row_index: 12, no_spp: '002T', nomor_kontrak: 'k-001', nama_supplier: 'MAJU', _nama_pt: 'PT MAJU' },
        { _row_index: 13, nomor_kontrak: '-', nama_supplier: 'PT LAIN' }
    ]`);
    kontrak.value = ' k - 001 ';
    kontrak.dispatchEvent(new Event('input'));
    assert.equal(info.hidden, false);
    assert.match(info.textContent, /2 berkas.*Pilih penyedia/);

    context.pilihMaster('supplier', 'PT Maju');
    assert.match(info.textContent, /2 berkas.*baris 8 dan 12.*termin/);
    assert.equal(context.validateFigmaSppForm(), true);
    run("allSPPRows.push({ nomor_kontrak: 'K-099', nama_supplier: 'PT MAJU (CABANG)', _nama_pt: 'PT MAJU' })");
    context.pilihMaster('supplier', 'PT MAJU (CABANG)');
    assert.match(info.textContent, /2 berkas.*termin/);
    context.pilihMaster('supplier', 'CV MAJU');
    assert.match(info.textContent, /Penyedia berbeda.*PT\. MAJU.*baris 8/);
    assert.equal(context.validateFigmaSppForm(), true);
    assert.equal(kontrak.value, ' k - 001 ');

    for (const value of ['K-01', 'K001', 'K-002', '-', '']) {
        kontrak.value = value;
        kontrak.dispatchEvent(new Event('input'));
        assert.equal(info.hidden, true);
        assert.equal(info.textContent, '');
    }
});

test('Ubah mengabaikan baris sendiri dan mendahulukan peringatan PT berbeda di antara beberapa termin', () => {
    const { context, element, run } = halaman();
    const info = element('info-kontrak-dipakai');
    const edit = element('edit_original_no_spp');
    element('input_nomor_kontrak').value = 'K-1';
    element('input_nama_supplier').value = 'PT MAJU';
    run(`allSPPRows = [{ _row_index: 5, _sidik: 'abc', nomor_kontrak: 'K-1', nama_supplier: 'PT MAJU' }]`);
    edit.value = '#baris:5:abc';
    context.tampilkanInfoKontrak();
    assert.equal(info.hidden, true);
    run(`allSPPRows.push(
        { _row_index: 6, no_spp: 'T6', nomor_kontrak: 'K-1', nama_supplier: 'PT MAJU' },
        { _row_index: 7, no_spp: 'T7', nomor_kontrak: 'K-1', nama_supplier: 'PT MAJU JAYA' }
    )`);
    context.tampilkanInfoKontrak();
    assert.match(info.textContent, /Penyedia berbeda.*PT MAJU JAYA.*baris 7/);
    edit.value = 'T7';
    context.tampilkanInfoKontrak();
    assert.match(info.textContent, /2 berkas.*baris 5 dan 6/);
    run("allSPPRows[0].nama_supplier = ''");
    context.tampilkanInfoKontrak();
    assert.match(info.textContent, /baris 5.*kosong/);
});

function formSppUntukDisimpan(edit = false) {
    const { context, element, calls, run } = halaman();
    const modal = element('modal-tambah-spp');
    const card = element('card');
    modal.querySelector = selector => selector === '.modal-card' ? card : null;
    const form = element('form-figma-spp');
    const tombol = element('figma-btn-submit');
    const nomor = element('input_no_spp');
    nomor.value = 'XX001';
    element('input_sisa_kontrak').value = '0';
    element('edit_original_no_spp').value = edit ? 'XX001' : '';
    if (edit) context.catatVersiSpp(modal, { _versi: 'awal' });
    run("currentYear = '2026'; activeSheetId = 0; sppFormBaseline = {}");
    const storage = new Map();
    context.localStorage = {
        setItem: (key, value) => storage.set(key, value),
        getItem: key => storage.get(key) ?? null,
        removeItem: key => storage.delete(key),
    };
    context.showToast = context.loadDashboardData = context.clearTimeout = () => {};
    context.confirm = context.validateFigmaSppForm = () => true;
    context.collectSppFormValues = () => ({ no_spp: nomor.value, uraian: 'Termin 1' });
    context.closeSmoothModal = () => { modal.closed = true; };
    form.reset = () => { nomor.value = ''; };
    const submit = () => context.handleFigmaSubmit({ preventDefault() {} });
    return { context, calls, submit, modal, card, tombol, nomor, storage, element, run, key: context.sppDraftKey() };
}

test('Menambahkan PDF saja pada SPP bernomor SP2D tidak menawarkan perubahan status', async () => {
    const { context, calls, submit, element, run } = formSppUntukDisimpan(true);
    const ket = element('input_ket');
    ket.value = '';
    element('input_no_sp2d').value = 'P-99';
    const values = { no_spp: 'XX001', no_sp2d: 'P-99', ket: '' };
    run('editInitialValues = ' + JSON.stringify(values));
    context.collectSppFormValues = () => ({ ...values, ket: ket.value });
    let tanya = 0, dipasang = 0;
    context.confirm = () => { tanya++; return true; };
    context.window.pdfSpp = { form: {
        pending: true, validasi: () => true, tutup() {},
        setelahSimpan: async () => { dipasang++; return true; },
    } };
    await submit();
    assert.equal(tanya, 0);
    assert.equal(dipasang, 1);
    assert.equal(ket.value, '');
    assert.equal(calls.length, 0);
});

test('Pencarian nomor tunggal mengabaikan spasi dan nol di depan tanpa menghilangkan pencarian sebagian', () => {
    const { run, context } = halaman();
    run("allSPPRows = [{ no_spp:'00345 T' }, { no_spp:'0345B' }]");
    for (const q of ['00345T', '345t', '0 0345 T', '0034']) {
        context.handleFigmaSearch(q);
        assert.equal(context.getFilteredSortedRows().length, 1);
        assert.equal(context.getFilteredSortedRows()[0].no_spp, '00345 T');
    }
});

test('Gagal sinkron otomatis tetap menyimpan ID tab asal untuk validasi edit, kecuali jika tab berubah', async () => {
    const { run, calls, element } = halaman();
    const btn = element('btn-tambah-spp');
    run("currentYear = dashboardYear = '2026'; activeSheetId = 0; allSPPRows = [{ no_spp:'A' }]");
    let loading = run('loadDashboardData(currentYear, {silent:true})');
    calls[0].resolve({ success: false, message: 'Koneksi gagal' });
    await loading;
    assert.equal(run('activeSheetId'), 0);
    assert.equal(run('allSPPRows.length'), 1);
    assert.equal(btn.disabled, true);
    loading = run('loadDashboardData(currentYear, {silent:true})');
    calls[1].resolve({ success: false, tab_changed: true });
    await loading;
    assert.equal(run('activeSheetId'), null);
    assert.equal(run('allSPPRows.length'), 0);
});

test('Simpan lambat mengunci form, mencegah kirim ganda dan mempertahankan draf jika koneksi gagal', async () => {
    const { context, calls, submit, modal, card, tombol, nomor, storage, key } = formSppUntukDisimpan();
    const pending = submit();
    assert.equal(card.inert, true);
    assert.equal(tombol.disabled, true);
    assert.equal(JSON.parse(storage.get(key)).values.no_spp, 'XX001');
    context.requestCloseModalTambahSPP();
    context.openModalTambahSPP();
    context.discardSppDraft();
    await submit();
    assert.equal(calls.length, 1);
    assert.ok(!modal.closed);
    calls[0].reject(new Error('Koneksi terputus'));
    await pending;
    assert.equal(card.inert, false);
    assert.equal(tombol.disabled, false);
    assert.equal(nomor.value, 'XX001');
    assert.equal(JSON.parse(storage.get(key)).values.no_spp, 'XX001');

    const ulang = submit();
    calls[1].resolve({ success: true });
    await ulang;
    assert.ok(modal.closed);
    assert.equal(storage.has(key), false);
    assert.equal(nomor.value, '');
});

test('Batal konfirmasi membuka kembali form, respons simpan berikutnya tidak menghapus draf tab lain', async () => {
    const { context, calls, submit, card, nomor, storage, key } = formSppUntukDisimpan();
    context.confirm = () => false;
    const batal = submit();
    calls[0].resolve({ success: false, perlu_konfirmasi: true });
    await batal;
    assert.equal(card.inert, false);
    assert.equal(nomor.value, 'XX001');
    assert.ok(storage.has(key));

    context.confirm = () => true;
    const ulang = submit();
    calls[1].resolve({ success: false, perlu_konfirmasi: true });
    await new Promise(setImmediate);
    assert.equal(card.inert, true);
    assert.equal(JSON.parse(calls[2].options.body).abaikan_peringatan, true);
    const drafLain = JSON.stringify({ values: { no_spp: 'XX002' } });
    storage.set(key, drafLain);
    calls[2].resolve({ success: true });
    await ulang;
    assert.equal(storage.get(key), drafLain);
    assert.equal(card.inert, false);
});

test('Ubah SPP juga dikunci dan tidak menimpa draf Tambah SPP', async () => {
    const { calls, submit, card, nomor, storage, key } = formSppUntukDisimpan(true);
    storage.set(key, 'draf tambah');
    const pending = submit();
    assert.equal(card.inert, true);
    assert.equal(calls[0].options.method, 'PUT');
    calls[0].resolve({ success: false, message: 'Gagal menyimpan' });
    await pending;
    assert.equal(card.inert, false);
    assert.equal(nomor.value, 'XX001');
    assert.equal(storage.get(key), 'draf tambah');
});

test('Jenis SPP dan sumber dana bisa dicari, ditambah, dikosongkan, dan dipulihkan tanpa duplikasi', async () => {
    const { context, calls, element, run } = halaman();
    context.setTimeout = () => {};
    context.Option = class { constructor(text, value) { this.text = text; this.value = value; } };
    context.document.createElement = () => ({
        setAttribute() {}, addEventListener(type, handler) { this[type] = handler; },
    });
    const field = type => {
        const select = Object.assign(element('input_' + type), {
            options: [], appendChild(o) { this.options.push(o); }, dispatchEvent() {},
        });
        const list = Object.assign(element('master-search-list-' + type), {
            children: [], appendChild(b) { this.children.push(b); },
        });
        Object.defineProperty(select, 'innerHTML', { set() { this.options = []; } });
        Object.defineProperty(list, 'innerHTML', { set() { this.children = []; } });
        const input = element('master-search-input-' + type);
        element('master-add-box-' + type);
        element('master-add-input-' + type);
        return { select, search(query) {
            input.value = query;
            context.renderMasterSearch(type);
            return list.children;
        } };
    };
    const jenis = field('jenis_spp');
    const sumber = field('sumber');
    const load = async row => {
        context.prepareMasterSelects(row);
        calls.at(-1).resolve({ success: true, jenis_spp: ['SPP-LS', 'KONTRAKTUAL'], sumber: ['RM', 'RK', 'PNBP', 'PHLN'] });
        await new Promise(resolve => setImmediate(resolve));
    };
    await load();
    assert.equal(jenis.select.value, 'SPP-LS');
    assert.equal(sumber.select.value, 'RM');
    assert.deepEqual(jenis.search('SPP- LS').map(b => b.textContent), ['SPP-LS']);
    assert.equal(sumber.search('rupiah')[0].textContent, 'RM (Rupiah Murni)');
    sumber.search('')[0].click();
    assert.equal(sumber.select.value, '');
    for (const [type, control, nama] of [['jenis_spp', jenis, 'SPP-UJI'], ['sumber', sumber, 'UJI']]) {
        control.search(nama.toLowerCase()).at(-1).click();
        const pending = context.saveMasterItem(type);
        const post = calls.at(-1);
        assert.equal(post.url, '/api/master-data/' + type);
        assert.deepEqual(JSON.parse(post.options.body), { nama });
        post.resolve({ success: true, created: true, nama });
        await pending;
        assert.equal(control.select.value, nama);
    }
    await load({ jenis_spp: 'SPP LS', sumber: 'Data lama' });
    assert.equal(jenis.select.value, 'SPP-LS');
    assert.equal(sumber.select.value, 'Data lama');
    assert.equal(run("masterData.sumber.includes('Data lama')"), false);
    await load({ jenis_spp: '', sumber: null });
    assert.equal(jenis.select.value, '');
    assert.equal(sumber.select.value, '');
    context.localStorage = { getItem: () => JSON.stringify({ values: { jenis_spp: 'SPP- LS', sumber: 'PHLN' } }) };
    context.restoreSppDraft({});
    assert.equal(jenis.select.value, 'SPP-LS');
    assert.equal(sumber.select.value, 'PHLN');
    calls.at(-1).resolve({ success: true, jenis_spp: ['SPP-LS'], sumber: ['RM', 'PHLN'] });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(sumber.select.value, 'PHLN');
});

test('Filter jenis SPP mengikuti kolom Z, pencarian, status, dan perubahan tahun', () => {
    const { context, run, element } = halaman();
    context.Option = class { constructor(text, value) { this.text = text; this.value = value; } };
    const filter = Object.assign(element('filter-jenis-spp'), {
        value: '',
        replaceChildren(...options) { this.options = options; this.value = options[0].value; },
    });
    Object.defineProperty(filter, 'selectedOptions', { get() { return this.options.filter(o => o.value === this.value); } });
    const jumlah = element('filter-count-sp2d');
    run(`allSPPRows = [
        { no_spp: 'A', jenis_spp: 'SPP- LS', ket: 'SP2D', jenis_kontrak: 'Reguler' },
        { no_spp: 'B', jenis_spp: ' spp ls ', ket: '', _tahap_aktif: 'tahap_1' },
        { no_spp: 'C', jenis_spp: 'KONTRAKTUAL', ket: 'SP2D' },
        { no_spp: 'D', jenis_spp: '', jenis_kontrak: 'RPATA' },
    ]; refreshJenisSppFilter()`);
    assert.deepEqual(filter.options.map(o => o.text), ['Semua jenis SPP', 'Belum diisi (1)', 'KONTRAKTUAL (1)', 'SPP-LS (2)']);
    const hasil = () => run('getFilteredSortedRows().map(row => row.no_spp).join(",")');
    filter.value = 'jenis:spp-ls';
    run('tablePage = 3; applyJenisSppFilter()');
    assert.equal(run('tablePage'), 1);
    assert.equal(jumlah.innerText, 1);
    assert.equal(hasil(), 'B,A');
    run("setFigmaFilter('sp2d'); refreshJenisSppFilter()");
    assert.equal(hasil(), 'A');
    run("setStageFilter('tahap_1'); handleFigmaSearch('SPP-LS')");
    assert.equal(hasil(), 'B');
    run("setStageFilter(null); handleFigmaSearch('')");
    filter.value = 'jenis:';
    run('applyJenisSppFilter()');
    assert.equal(hasil(), 'D');
    run("cariBerkasDobel('A')");
    assert.equal(filter.value, '');
    filter.value = 'jenis:spp-ls';
    run("handleFigmaSearch(''); allSPPRows = [{ no_spp: 'E', jenis_spp: 'BARU' }]; refreshJenisSppFilter()");
    assert.equal(filter.value, '');
    assert.equal(hasil(), 'E');
    run('resetDashboardNumbers()');
    assert.equal(filter.disabled, true);
});

test('Respons tahun lama dan kegagalan permintaan lama tidak mengganti data terbaru', async () => {
    const { run, calls, element } = halaman();
    const count = element('kpi-ditolak-count');
    const old = run('loadDashboardData(currentYear)');
    const middle = run("currentYear = '2027'; loadDashboardData(currentYear)");
    const latest = run("currentYear = '2026'; loadDashboardData(currentYear)");
    calls[2].resolve({ success: true, data: [{ no_spp: 'BARU', ket: ' DITOLAK ' }], metrics: { ditolak_count: 1 } });
    await latest;
    calls[1].reject(new Error('koneksi gagal'));
    calls[0].resolve({ success: true, data: [{ no_spp: 'LAMA' }], metrics: {} });
    await Promise.all([old, middle]);
    assert.equal(run('allSPPRows[0].no_spp'), 'BARU');
    assert.equal(count.innerText, '1');
    const missing = run("currentYear = '2028'; loadDashboardData(currentYear)");
    assert.equal(run('allSPPRows.length'), 0);
    assert.equal(count.innerText, '0');
    calls[3].resolve({ success: false });
    await missing;
    assert.equal(run('isDashboardLoading'), false);
});

test('Rekap membersihkan kartu, bar, rincian, dan total saat tahun tidak tersedia', async () => {
    const { run, calls, element } = halaman('rekap-sp2d');
    const body = element('rekap-pt-table-body');
    const footer = element('rekap-pt-footer-kontrak');
    const total = element('sp2d-summary-total');
    const bar = element('sp2d-summary-bar');
    const info = element('rekap-warning');
    const old = run('loadRekapSp2dData(currentYear)');
    const latest = run("currentYear = '2027'; loadRekapSp2dData(currentYear)");
    calls[1].resolve({ success: true, metrics: {
        total_nilai_sp2d_rp: 'Rp 400', realisasi_sp2d_pct: 40,
        kontrak_berulang: 1, kontrak_per_baris_rp: 'Rp 2.000', realisasi_per_baris_pct: 20,
        rekap_sp2d_pt: [{ nama_supplier: 'PT MAJU', total_nilai_kontrak: 1000 }],
    } });
    await latest;
    calls[0].resolve({ success: false });
    await old;
    assert.equal(total.innerText, 'Rp 400');
    assert.equal(footer.innerText, 'Rp 1.000');
    assert.match(info.textContent, /Rp 2\.000 dan realisasi 20%/);
    const missing = run("currentYear = '2028'; loadRekapSp2dData(currentYear)");
    assert.equal(footer.innerText, 'Rp 0');
    calls[2].resolve({ success: false, message: 'Tab belum tersedia' });
    await missing;
    assert.match(body.innerHTML, /Tab belum tersedia/);
    assert.equal(total.innerText, 'Rp 0');
    assert.equal(bar.style.width, '0%');
    assert.equal(info.textContent, '');
    assert.equal(run('allRekapPt.length'), 0);
});

test('Tiga tahun terkini dan pencarian tahun lainnya mengikuti tab sheet', () => {
    const { run, element } = halaman();
    const newest = element('year-dropdown-list');
    const rest = element('year-old-list');
    const input = element('year-search');
    input.value = '2023';
    run("renderYearSwitcher(['2024','2026','2025','Rekap','2023','2027','2025'])");
    assert.equal((newest.innerHTML.match(/tab-year-/g) || []).length, 3);
    assert.match(newest.innerHTML, /tab-year-2027[\s\S]+tab-year-2026[\s\S]+tab-year-2025/);
    assert.doesNotMatch(newest.innerHTML, /2024|2023|Rekap/);
    assert.match(rest.innerHTML, /tab-year-2023/);
    assert.doesNotMatch(rest.innerHTML, /2024/);
    run('renderYearSwitcher([])');
    assert.match(newest.innerHTML, /Belum ada tab/);
});

test('Bila tab tahun aktif terhapus, data usang hilang dan dashboard beralih secara aman', async () => {
    const { run, calls, element, context } = halaman();
    const status = element('live-status-text');
    const btn = element('btn-tambah-spp');
    context.window.history = { replaceState() {} };
    const load = run("currentYear = dashboardYear = '2028'; allSPPRows = [{no_spp:'LAMA'}]; loadDashboardData(currentYear,{silent:true})");
    calls[0].resolve({ success: false, year_missing: true });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(run('allSPPRows.length'), 0);
    assert.equal(btn.disabled, true);
    assert.equal(calls[1].url, '/api/status');
    calls[1].resolve({ success: true, years: ['2026','2027'] });
    await load;
    assert.equal(calls[2].url, '/api/spp?year=2027');
    calls[2].resolve({ success: true, years: ['2026','2027'], sheet_id: 0, data: [{ no_spp: 'BARU' }], metrics: {} });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(run('currentYear'), '2027');
    assert.equal(run('allSPPRows[0].no_spp'), 'BARU');
    assert.equal(status.textContent, 'Tersinkron');
    assert.equal(btn.disabled, false);
    const fail = run('loadDashboardData(currentYear,{silent:true})');
    calls[3].resolve({ success: false, message: 'Koneksi gagal' });
    await fail;
    assert.equal(status.textContent, 'Gagal sinkron');
    assert.equal(btn.disabled, true);
    assert.equal(run('currentYear'), '2027');
});

test('Tab terakhir hilang atau form terbuka tidak memindahkan isian ke tahun lain', async () => {
    const { run, calls, element } = halaman();
    const first = run("currentYear = '2028'; resolveMissingYear('2028')");
    calls[0].resolve({ success: true, years: [] });
    await first;
    assert.equal(run('activeSheetId'), null);
    element('modal-tambah-spp');
    const next = run("resolveMissingYear('2028')");
    calls[1].resolve({ success: true, years: ['2027'] });
    await next;
    assert.equal(run('currentYear'), '2028');
    assert.equal(run('activeSheetId'), null);
    assert.equal(calls.length, 2);
});

test('Filter status dan tahap tidak saling mengunci', () => {
    const { run } = halaman();
    run("allSPPRows = [{ ket: 'SP2D', _tahap_aktif: 'sp2d' }, { ket: '', _tahap_aktif: 'tahap_2' }]");
    run("showFilterInTable('sp2d'); setStageFilter('tahap_2')");
    assert.equal(run('getFilteredSortedRows()[0].ket'), '');
    run("setFigmaFilter('sp2d')");
    assert.equal(run('getFilteredSortedRows()[0].ket'), 'SP2D');
});

test('Nominal mengikuti ketikan, posisi kursor dan penghapusan di sekitar titik ribuan', () => {
    const { context, element } = halaman();
    const input = Object.assign(element('input_nilai_kontrak'), {
        value: '', selectionStart: 0, selectionEnd: 0,
        matches: selector => selector === 'input[data-terbilang]',
        hasAttribute: name => name === 'data-terbilang',
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; },
        _terbilangHint: element('hint'),
    });
    const edit = (data, inputType = 'insertText') => {
        input.dispatchEvent({ type: 'beforeinput', data, inputType });
        let { selectionStart: start, selectionEnd: end } = input;
        if (start === end && inputType === 'deleteContentBackward') start--;
        input.value = input.value.slice(0, start) + data + input.value.slice(end);
        input.setSelectionRange(start + data.length, start + data.length);
        input.dispatchEvent({ type: 'input', inputType, data });
    };
    for (const digit of '222222') edit(digit);
    assert.equal(input.value, 'Rp 222.222');
    assert.equal(input._terbilangHint.textContent, 'dua ratus dua puluh dua ribu dua ratus dua puluh dua rupiah');
    input.setSelectionRange(5, 5);
    edit('9');
    assert.equal(input.value, 'Rp 2.292.222');
    assert.equal(input.selectionStart, 7);
    input.setSelectionRange(5, 5);
    edit('', 'deleteContentBackward');
    assert.equal(input.value, 'Rp 292.222');
    assert.equal(input.selectionStart, 3);
    input.setSelectionRange(0, input.value.length);
    edit('0');
    assert.equal(input.value, 'Rp 0');
    edit('', 'deleteContentBackward');
    assert.equal(input.value, '');
    context.setInputValue(input.id, '1234567,50');
    assert.equal(input.value, 'Rp 1.234.567,50');
});

test('Nominal yang ditempel mempertahankan sen dan tidak menebak format yang salah', () => {
    const { context } = halaman();
    const field = { setSelectionRange() {} };
    const paste = value => {
        field.value = value;
        field.selectionStart = value.length;
        context.isiRupiah(field, value, { inputType: 'insertFromPaste' });
        return field.value;
    };
    assert.equal(paste('11100000'), 'Rp 11.100.000');
    assert.equal(paste('Rp 1 500 000,05'), 'Rp 1.500.000,05');
    assert.equal(paste('1.500.00'), '1.500.00');
    assert.equal(paste('Rp 1.500.00'), 'Rp 1.500.00');
    assert.equal(paste('Rp -13.000'), 'Rp -13.000');
    assert.equal(paste(''), '');
    for (const data of '1500,50') {
        field.value += data;
        field.selectionStart = field.value.length;
        context.isiRupiah(field, field.value, { inputType: 'insertText', data });
    }
    assert.equal(field.value, 'Rp 1.500,50');
    assert.equal(context.senPajak(field.value), 150050n);
});

test('Nominal salah format ditolak dan terbilang negatif mempertahankan sen', () => {
    const { run } = halaman();
    assert.equal(run("SPP_CURRENCY_PATTERN.test('Rp 1.500.00')"), false);
    assert.equal(run("parseCurrencyClient('Rp 1.500.00')"), 0);
    assert.equal(run("parseCurrencyClient('Rp 1 500 000,25')"), 1500000.25);
    assert.equal(run("terbilangRupiah('-Rp 500.000,50')"), 'minus lima ratus ribu rupiah lima puluh sen');
});

test('Batal menutup detail menghentikan Ubah, Hapus dan tidak membuang tanggal lewat SP2D cepat', async () => {
    const { run, context, calls, element } = halaman();
    element('modal-detail-spp');
    context.confirm = () => false;
    context.getChangedDetailMilestones = () => ({ buat_spp: '2026-01-10' });
    context.openModalEditSPP = context.openModalHapusSPP = () => assert.fail('Modal kedua terbuka');
    let message;
    context.showToast = text => { message = text; };
    run("currentDetailNoSpp = '01'; editFromDetailModal(); hapusFromDetailModal()");
    await run('quickMarkSP2D()');
    assert.match(message, /Simpan perubahan tahapan/);
    assert.equal(calls.length, 0);
});

test('Dari rekap hanya tampil nama kelompok PT yang tepat sampai pengguna mengetik pencarian sendiri', async () => {
    const rekap = halaman('rekap-sp2d');
    rekap.run("currentYear = '2026'; allRekapPt = [{nama_supplier:'PT MAJU'}]; goToDashboardWithPt(0)");
    const { run, context, element } = halaman();
    context.window.location.search = new URL(rekap.context.window.location.href, 'http://localhost').search;
    context.loadDashboardData = async () => true;
    const input = element('figma-search-input');
    run(`allSPPRows = [
        {no_spp:'01', nama_supplier:'MAJU', _nama_pt:'PT MAJU'},
        {no_spp:'02', nama_supplier:'PT MAJU JAYA'},
        {no_spp:'03', nama_supplier:'PT LAIN', _catatan:'PT MAJU'}
    ]`);
    await context.window.onPageReady();
    assert.equal(input.value, 'PT MAJU');
    assert.equal(run('getFilteredSortedRows().length'), 1);
    assert.equal(run('getFilteredSortedRows()[0].no_spp'), '01');
    context.handleFigmaSearch('PT MAJU');
    assert.equal(run('getFilteredSortedRows().length'), 3);
});

test('Tautan rekap kedaluwarsa tidak membuka berkas lain dengan nomor yang sama', async () => {
    const { run, context } = halaman();
    context.window.location.search = '?spp=01&baris=3:lama';
    run("allSPPRows = [{no_spp:'01',_row_index:2,_sidik:'a'}, {no_spp:'01',_row_index:3,_sidik:'b'}]");
    context.loadDashboardData = async () => true;
    context.openModalDetailSPP = () => assert.fail('Salah membuka berkas');
    let message;
    context.showToast = text => { message = text; };
    await context.window.onPageReady();
    assert.match(message, /sudah berubah/);
});
