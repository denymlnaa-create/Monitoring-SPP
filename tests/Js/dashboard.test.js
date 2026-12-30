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
            addEventListener(type, fn) { (listeners[type] ??= []).push(fn); }, querySelectorAll: () => [],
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
        id, dataset: {}, hasAttribute: () => false, addEventListener() {}, focus() {},
        dispatchEvent(e) { for (const fn of listeners[e.type] || []) fn({ target: this }); },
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
    assert.equal(netto.value, 'Rp 9.775.000');
    assert.match(info.textContent, /Rp 19\.745\.500/);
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
    context.siapkanSp2dCepat(row);
    assert.equal(nominal.value, '');
    assert.match(info.textContent, /Rp 9\.850\.000/);
    await context.quickMarkSP2D();
    assert.match(pesan, /Nilai SP2D wajib/);
    assert.equal(calls.length, 0);
    context.gunakanNetto(tombol);
    assert.equal(nominal.value, 'Rp 9.850.000');
    let pending = context.quickMarkSP2D();
    assert.equal(JSON.parse(calls[0].options.body).sp2d_otomatis, true);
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

test('Jenis kontrak dapat dicari, ditambah dari hasil parsial, dan otomatis dipilih', async () => {
    const { context, calls, element, run } = halaman();
    context.Option = class { constructor(text, value) { this.text = text; this.value = value; } };
    context.Event = Event;
    context.setTimeout = () => {};
    const events = [];
    const select = Object.assign(element('input_jenis_kontrak'), {
        options: [],
        appendChild(option) { this.options.push(option); },
        dispatchEvent(event) { events.push(event.type); },
    });
    Object.defineProperty(select, 'innerHTML', { set() { this.options = []; } });
    const list = Object.assign(element('master-search-list-kontrak'), {
        children: [],
        appendChild(child) { this.children.push(child); },
    });
    const input = element('master-search-input-kontrak');
    element('master-add-box-kontrak');
    const add = element('master-add-input-kontrak');
    context.document.createElement = () => ({
        setAttribute() {}, addEventListener(type, handler) { this[type] = handler; },
    });
    run("prepareMasterSelects('', '', 'RPATA')");
    calls[0].resolve({ success: true, kontrak: ['Reguler', 'RPATA', 'Kontrak Lainnya'] });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(select.value, 'RPATA');
    assert.deepEqual(select.options.map(o => o.value), ['', 'Reguler', 'RPATA', 'Kontrak Lainnya']);
    input.value = 'Kontrak lain';
    run("renderMasterSearch('kontrak')");
    assert.deepEqual(list.children.map(b => b.textContent), ['Kontrak Lainnya', '+ Tambah "Kontrak lain"']);
    list.children[1].click();
    assert.equal(add.value, 'Kontrak lain');
    const save = run("saveMasterItem('kontrak')");
    assert.equal(calls[1].url, '/api/master-data/kontrak');
    assert.deepEqual(JSON.parse(calls[1].options.body), { nama: 'Kontrak lain' });
    calls[1].resolve({ success: true, created: true, nama: 'Kontrak lain' });
    await save;
    assert.equal(select.value, 'Kontrak lain');
    assert.deepEqual(events, ['input', 'change']);
    assert.equal(run('masterData.alat.length'), 0);
    run("fillMasterSelect('kontrak', 'Jenis lama')");
    assert.equal(select.value, 'Jenis lama');
    run('setJenisKontrakAvailable(false)');
    assert.equal(select.disabled, true);
    run('setJenisKontrakAvailable(true)');
    assert.equal(select.disabled, false);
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
