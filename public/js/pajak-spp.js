// Tarif tanpa tanda % memakai titik desimal di API. Nilai uang mengikuti format Indonesia.
const JENIS_PAJAK = ['ppn', 'pph'];

function senPajak(raw) {
    let text = String(raw ?? '').trim();
    if (SPP_CURRENCY_PATTERN.test(text)) {
        text = text.replace(/^rp\.?\s*/i, '').replace(/[. ]/g, '').replace(',', '.');
    } else if (!/^\d+\.\d{1,2}$/.test(text)) {
        return null;
    }
    const [bulat, sen = ''] = text.split('.');
    return BigInt(bulat + sen.padEnd(2, '0'));
}

// Hitung dengan bilangan bulat agar pembulatan tepat setengah rupiah konsisten dengan server.
function hitungPajakSpp(values) {
    const ppnAuto = Boolean(values.tarif_ppn);
    const pphAuto = Boolean(values.tarif_pph);
    const out = { otomatis: { ppn: ppnAuto, pph: pphAuto }, error: '', dasar: '' };
    if (!ppnAuto && !pphAuto) return out;
    const tagihan = senPajak(values.nilai_tagihan);
    if (!tagihan) {
        out.error = 'Isi nilai tagihan untuk menghitung pajak otomatis atau pilih Manual.';
        out.field = 'nilai_tagihan';
        return out;
    }
    const hitung = (sen, tarif, sudahTermasuk) => {
        const skala = BigInt(Math.round(Number(tarif) * 10000));
        const bagi = 100n * (1000000n + (sudahTermasuk ? skala : 0n));
        return (sen * skala + bagi / 2n) / bagi;
    };
    let ppn = senPajak(values.ppn);
    if (ppnAuto) {
        const nominal = hitung(tagihan, values.tarif_ppn, true);
        out.ppn = 'Rp ' + nominal.toLocaleString('id-ID');
        ppn = nominal * 100n;
    }
    if (pphAuto) {
        if (ppn === null || ppn > tagihan) {
            out.error = 'Isi PPN antara Rp 0 dan nilai tagihan untuk menghitung PPh. Pilih 0% jika tidak ada PPN.';
            out.field = 'ppn';
            return out;
        }
        const dasar = tagihan - ppn;
        out.dasar = formatRupiahClient(Number(dasar) / 100);
        out.pph = 'Rp ' + hitung(dasar, values.tarif_pph, false).toLocaleString('id-ID');
    }
    return out;
}

// Kosong berarti belum diketahui. Nol harus diisi atau dipilih secara sengaja.
function nilaiNettoSp2d(row) {
    const tagihan = senPajak(row.nilai_tagihan);
    const ppn = senPajak(row.ppn);
    const pph = senPajak(row.pph);
    if (!tagihan || ppn === null || pph === null) return '';
    const netto = tagihan - ppn - pph;
    if (netto <= 0n) return '';
    const sen = netto % 100n;
    return 'Rp ' + (netto / 100n).toLocaleString('id-ID') + (sen ? ',' + String(sen).padStart(2, '0') : '');
}

// Jangan menimpa nilai dokumen lama atau koreksi yang diketik petugas.
let sp2dManual = false;
function siapkanNetto(manual) {
    sp2dManual = manual;
    perbaruiNetto(false);
}

function perbaruiNetto(isi = true) {
    const field = document.getElementById('input_nilai_sp2d');
    const info = document.getElementById('sp2d-info');
    if (!field || !info) return;
    const baca = key => document.getElementById('input_' + key).value;
    const netto = nilaiNettoSp2d({ nilai_tagihan: baca('nilai_tagihan'), ppn: baca('ppn'), pph: baca('pph') });
    const terbit = baca('ket').trim().toUpperCase() === 'SP2D';
    if (isi && !sp2dManual) setInputValue('input_nilai_sp2d', terbit ? netto : '');
    const pesan = netto ? `Tagihan dikurangi PPN dan PPh menghasilkan ${netto}.`
        : 'Lengkapi tagihan, PPN dan PPh untuk menghitung netto positif. Isi 0 jika bebas pajak.';
    info.textContent = pesan + (sp2dManual ? ' Nominal yang diisi tetap dipakai.' : ' Nilai terisi saat status SP2D dipilih.');
    const preview = document.getElementById('pajak-netto');
    if (preview) preview.textContent = netto ? `Perkiraan SP2D · ${netto}` : '';
    const tombol = document.getElementById('hitung-netto');
    if (tombol) tombol.hidden = !terbit || !netto || !sp2dManual;
}

function gunakanNetto() {
    sp2dManual = false;
    perbaruiNetto();
    scheduleSppDraftSave();
}

function perbaruiPajak(hitungUlang = true) {
    const info = document.getElementById('pajak-info');
    if (!info) return;
    const baca = (key) => document.getElementById('input_' + key).value;
    const hasil = hitungPajakSpp({
        nilai_tagihan: baca('nilai_tagihan'),
        tarif_ppn: baca('tarif_ppn'), tarif_pph: baca('tarif_pph'), ppn: baca('ppn'),
    });
    for (const jenis of JENIS_PAJAK) {
        const field = document.getElementById('input_' + jenis);
        field.readOnly = hasil.otomatis[jenis];
        field.classList.toggle('bg-slate-50', field.readOnly);
        field.classList.toggle('font-semibold', field.readOnly);
        if (field.readOnly && hitungUlang) {
            const nilai = hasil[jenis] ?? '';
            if (senPajak(field.value) !== senPajak(nilai) || !nilai) {
                setInputValue(field.id, nilai);
            }
            field.classList.remove(...SPP_ERROR_CLASSES);
        }
    }
    info.classList.toggle('text-amber-600', !!hasil.error);
    info.classList.toggle('text-slate-500', !hasil.error);
    info.textContent = hasil.error || (hasil.dasar ? `Dasar PPh ${hasil.dasar}. ` : '') +
        (hasil.otomatis.ppn || hasil.otomatis.pph
            ? 'Nominal otomatis dibulatkan ke rupiah terdekat. Pilih Manual untuk menyesuaikan.'
            : 'Pilih tarif untuk menghitung otomatis atau ketik nominal secara manual.');
    if (hitungUlang) perbaruiNetto();
}

function pakaiContohPajak() {
    fillMasterSelect('ppn', '11');
    fillMasterSelect('pph', '1.5');
    // Memicu penghitungan sekaligus penyimpanan draf.
    document.getElementById('input_tarif_pph').dispatchEvent(new Event('change', { bubbles: true }));
}

document.addEventListener('input', (e) => {
    if (['input_nilai_tagihan', 'input_ppn'].includes(e.target.id)) perbaruiPajak();
    if (e.target.id === 'input_pph') perbaruiNetto();
    if (e.target.id === 'input_nilai_sp2d') siapkanNetto(true);
    if (e.target.id === 'quick-sp2d-nilai') e.target.dataset.otomatis = '0';
});
document.addEventListener('change', (e) => {
    if (['input_tarif_ppn', 'input_tarif_pph'].includes(e.target.id)) perbaruiPajak();
    if (e.target.id === 'input_ket') perbaruiNetto();
});

// Jangan kirim pengaturan bila hanya mengubah kolom lain. Berkas lama tetap manual.
function pisahkanPilihanPajak(data, values) {
    const fields = ['tarif_ppn', 'tarif_pph'];
    const adaTarif = values.tarif_ppn || values.tarif_pph;
    const terkait = ['nilai_tagihan', 'ppn', 'pph', 'no_spp', 'no_bap', 'no_bast', 'no_bapp'];
    if ('tarif_ppn' in data || 'tarif_pph' in data || (adaTarif && terkait.some(key => key in data))) {
        data.pajak = { metode: 'termasuk', ppn: values.tarif_ppn || null, pph: values.tarif_pph || null };
    }
    if (!sp2dManual && values.ket === 'SP2D' && values.nilai_sp2d &&
        ['nilai_sp2d', 'nilai_tagihan', 'ppn', 'pph', 'ket'].some(key => key in data)) {
        data.sp2d_otomatis = true;
    }
    fields.forEach(key => delete data[key]);
}
