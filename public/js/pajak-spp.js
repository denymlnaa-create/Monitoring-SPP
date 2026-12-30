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

// Cek juga satu pajak yang sudah melebihi tagihan meski pajak lainnya belum diisi.
function cekBatasPajak(row, changedKeys = null) {
    const diubah = ['nilai_tagihan', 'ppn', 'pph'].filter(k => changedKeys === null || changedKeys.includes(k));
    const terbit = changedKeys?.includes('ket') && String(row.ket ?? '').trim().toUpperCase() === 'SP2D';
    if (!diubah.length && !terbit) return null;

    const tagihan = senPajak(row.nilai_tagihan);
    const ppn = senPajak(row.ppn) ?? 0n;
    const pph = senPajak(row.pph) ?? 0n;
    if (tagihan === null || ppn + pph <= tagihan) return null;
    const field = diubah.length === 1 ? diubah[0] : (ppn > tagihan ? 'ppn' : 'pph');
    return { field, message: 'Total PPN dan PPh tidak boleh melebihi nilai tagihan.' };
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

// Hanya ikuti perubahan sumber setelah petugas memilih "Gunakan hasil perhitungan".
function tampilkanEstimasiSp2d(row, cepat = false) {
    const netto = nilaiNettoSp2d(row);
    const field = document.getElementById(cepat ? 'quick-sp2d-nilai' : 'input_nilai_sp2d');
    if (field?.dataset.dariEstimasi === '1' && field.value !== netto) {
        // Kosongkan hasil lama jika pajak/tagihan belum lengkap. Ketikan manual melepas kaitan ini.
        setInputValue(field.id, netto);
        field.classList.remove(...SPP_ERROR_CLASSES);
    }
    const prefix = cepat ? 'quick-' : '';
    const info = document.getElementById(prefix + 'sp2d-info');
    const tombol = document.getElementById(prefix + 'hitung-netto');
    const teks = netto ? `Estimasi SP2D · ${netto}` : '';
    if (info) info.textContent = teks || 'Estimasi belum tersedia. Isi nominal sesuai dokumen.';
    if (tombol) {
        tombol.dataset.nominal = netto;
        tombol.hidden = !netto;
    }
    if (!cepat) {
        const preview = document.getElementById('pajak-netto');
        if (preview) preview.textContent = teks;
    }
}

function perbaruiNetto() {
    const baca = key => document.getElementById('input_' + key).value;
    tampilkanEstimasiSp2d({ nilai_tagihan: baca('nilai_tagihan'), ppn: baca('ppn'), pph: baca('pph') });
}

function siapkanNominalSp2d(nominal = '') {
    setInputValue('input_nilai_sp2d', nominal);
    delete document.getElementById('input_nilai_sp2d').dataset.dariEstimasi;
    perbaruiNetto();
}

function gunakanNetto(tombol) {
    const nilai = tombol.dataset.nominal;
    const field = document.getElementById(tombol.getAttribute('aria-controls'));
    if (!field || !nilai) return;
    field.value = nilai;
    // Memperbarui terbilang, validasi, dan draf seperti saat petugas mengetik.
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dataset.dariEstimasi = '1';
}

// Server memeriksa ulang angka yang disalin jika data sumber di Sheets berubah.
function memakaiEstimasi(field) {
    return field?.dataset.dariEstimasi === '1' && field.value !== '';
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
    const batas = cekBatasPajak({ nilai_tagihan: baca('nilai_tagihan'), ppn: baca('ppn'), pph: baca('pph') });
    const pesan = batas?.message || hasil.error;
    info.classList.toggle('text-amber-600', !!pesan);
    info.classList.toggle('text-slate-500', !pesan);
    info.textContent = pesan || (hasil.dasar ? `Dasar PPh ${hasil.dasar}. ` : '') +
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
    if (['input_nilai_tagihan', 'input_ppn', 'input_pph'].includes(e.target.id)) perbaruiPajak();
    if (['input_nilai_sp2d', 'quick-sp2d-nilai'].includes(e.target.id)) delete e.target.dataset.dariEstimasi;
});
document.addEventListener('change', (e) => {
    if (['input_tarif_ppn', 'input_tarif_pph'].includes(e.target.id)) perbaruiPajak();
});

// Jangan kirim pengaturan bila hanya mengubah kolom lain. Berkas lama tetap manual.
function pisahkanPilihanPajak(data, values) {
    const fields = ['tarif_ppn', 'tarif_pph'];
    const adaTarif = values.tarif_ppn || values.tarif_pph;
    const terkait = ['nilai_tagihan', 'ppn', 'pph', 'no_spp', 'no_bap', 'no_bast', 'no_bapp'];
    if ('tarif_ppn' in data || 'tarif_pph' in data || (adaTarif && terkait.some(key => key in data))) {
        data.pajak = { metode: 'termasuk', ppn: values.tarif_ppn || null, pph: values.tarif_pph || null };
    }
    if (data.nilai_sp2d && memakaiEstimasi(document.getElementById('input_nilai_sp2d'))) {
        data.sp2d_otomatis = true;
    }
    fields.forEach(key => delete data[key]);
}
