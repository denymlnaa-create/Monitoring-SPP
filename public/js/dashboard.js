
let activeFigmaTab = 1;
let allSPPRows = [];
let figmaFilter = 'all';
let figmaSearchQuery = '';
let filterPtRekap = false;
let figmaStageFilter = null;              // 'tahap_1'..'tahap_7' | 'sp2d' | null (dari klik pipeline)
let tableSort = { key: null, dir: 'asc' }; // urutan kolom tabel
let tablePage = 1;
const TABLE_PAGE_SIZE = 10;
let batasTertahanHari = 3;

const STAGE_LABELS = {
    tahap_1: 'Tahap 1 – Masuk Berkas',
    tahap_2: 'Tahap 2 – Cek Kelengkapan',
    tahap_3: 'Tahap 3 – Buat SPP',
    tahap_4: 'Tahap 4 – KTU–TTD PPK',
    tahap_5: 'Tahap 5 – Berkas Kembali',
    tahap_6: 'Tahap 6 – OTP PPK',
    tahap_7: 'Tahap 7 – Ke SPM',
    sp2d: 'SP2D Terbit',
};
let doughnutChartInstance = null;

function openSmoothModal(modal) {
    if (!modal) return;
    if (modal._closeTimer) {
        clearTimeout(modal._closeTimer);
        modal._closeTimer = null;
    }
    const alreadyVisible = !modal.classList.contains('hidden') && modal.classList.contains('is-open');
    modal.classList.remove('hidden');
    if (alreadyVisible) return;
    void modal.offsetWidth;
    requestAnimationFrame(() => {
        modal.classList.add('is-open');
    });
}

function closeSmoothModal(modal, onAfterClose = null) {
    if (!modal || modal.classList.contains('hidden')) {
        if (onAfterClose) onAfterClose();
        return;
    }
    modal.classList.remove('is-open');
    if (modal._closeTimer) clearTimeout(modal._closeTimer);
    modal._closeTimer = setTimeout(() => {
        modal.classList.add('hidden');
        modal._closeTimer = null;
        if (onAfterClose) onAfterClose();
        const konflik = modal.querySelector('[data-konflik-spp]');
        if (konflik) {
            konflik.remove();
            loadDashboardData(currentYear);
        }
    }, 240);
}

function animateCountValue(el, targetVal, suffix = '', duration = 500) {
    if (!el) return;
    const end = Number(targetVal) || 0;
    const rawCurrent = parseFloat(String(el.innerText || '0').replace(/[^0-9.-]/g, '')) || 0;
    if (el._countRaf) cancelAnimationFrame(el._countRaf);

    if (rawCurrent === end) {
        el.innerText = `${end}${suffix}`;
        return;
    }

    const startTime = performance.now();
    const isFloat = !Number.isInteger(end);

    function tick(now) {
        const elapsed = now - startTime;
        const progress = Math.min(elapsed / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const current = rawCurrent + (end - rawCurrent) * eased;
        el.innerText = isFloat
            ? `${progress < 1 ? current.toFixed(1) : end}${suffix}`
            : `${Math.round(current)}${suffix}`;

        if (progress < 1) {
            el._countRaf = requestAnimationFrame(tick);
        } else {
            el.innerText = `${end}${suffix}`;
            el._countRaf = null;
        }
    }

    el._countRaf = requestAnimationFrame(tick);
}

function renderTableSkeleton() {
    const tbody = document.getElementById('figma-table-body');
    if (!tbody) return;

    let rowsHtml = '';
    for (let i = 0; i < 3; i++) {
        rowsHtml += `
            <tr>
                <td class="py-3.5 px-5"><div class="h-3.5 w-16 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-28 rounded-md skeleton-shimmer"></div></td>
                <td class="py-3.5 px-5"><div class="h-3.5 w-36 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-24 rounded-md skeleton-shimmer"></div></td>
                <td class="py-3.5 px-5"><div class="h-3.5 w-28 rounded-md skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-20 rounded-md skeleton-shimmer"></div></td>
                <td class="py-3.5 px-5"><div class="h-2 w-32 rounded-full skeleton-shimmer mb-1.5"></div><div class="h-2.5 w-16 rounded-md skeleton-shimmer"></div></td>
                <td class="py-3.5 px-5"><div class="h-5 w-20 rounded-full skeleton-shimmer"></div></td>
                <td class="py-3.5 px-5 text-right"><div class="h-4 w-14 rounded-md skeleton-shimmer inline-block"></div></td>
            </tr>
        `;
    }
    tbody.innerHTML = rowsHtml;
}

// Registrasi hook halaman untuk common.js
window.onYearChanged = (year) => loadDashboardData(year);

window.onPageReady = async () => {
    const params = new URLSearchParams(window.location.search);
    const ptRekap = (params.get('pt') || '').trim();
    const initialSearch = ptRekap || (params.get('search') || '').trim();
    filterPtRekap = Boolean(ptRekap);
    const initialSpp = (params.get('spp') || '').trim();
    const initialBaris = (params.get('baris') || '').trim(); // "nomor baris:sidik" dari halaman rekap

    if (initialSearch) {
        const searchInput = document.getElementById('figma-search-input');
        if (searchInput) searchInput.value = initialSearch;
        figmaSearchQuery = initialSearch;
    }

    const sppForm = document.getElementById('form-figma-spp');
    if (sppForm) {
        sppForm.addEventListener('input', scheduleSppDraftSave);
        sppForm.addEventListener('change', scheduleSppDraftSave);
    }
    window.addEventListener('beforeunload', (e) => {
        const sppModal = document.getElementById('modal-tambah-spp');
        const detail = document.getElementById('modal-detail-spp');
        const formOpen = sppModal && !sppModal.classList.contains('hidden');
        if (formOpen && !sppSavePending) saveSppDraftNow();
        if (sppSavePending || (formOpen && isSppEditMode() && isSppFormDirty())
            || (detail?.classList.contains('is-open') && (isMilestoneUpdating || perubahanDetailSpp()))) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Shortcut ESC tutup modal & laci filter
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !e.defaultPrevented) {
            const sppModal = document.getElementById('modal-tambah-spp');
            if (sppModal && !sppModal.classList.contains('hidden')) {
                // Form SPP terbuka: Esc hanya untuk form ini, dan minta konfirmasi kalau ada isian
                requestCloseModalTambahSPP();
                return;
            }
            closeModalDetailSPP();
            closeModalHapusSPP();
            closeModalUsers();
            closeFilterDrawer();
        }
    });

    // Tutup laci filter jika klik di luar
    document.addEventListener('click', (e) => {
        if (!e.target.closest('#filter-drawer-wrapper')) {
            closeFilterDrawer();
        }
    });

    if (!await loadDashboardData(currentYear)) return;

    if (initialSpp || initialBaris) {
        const refBaris = `#baris:${initialBaris}`;
        if (initialBaris && !findRowByKey(refBaris)) {
            showToast('Berkas di rekap sudah berubah. Muat ulang rekap dan pilih kembali berkasnya.', 'error');
            return;
        }
        openModalDetailSPP(initialBaris ? refBaris : initialSpp);
    }
};

// ==========================================
// 2. DATA KPI, CHART & TABEL (REAL-TIME)
// ==========================================
// silent = muat ulang otomatis di latar belakang: tanpa kerangka loading, dilewati bila sedang
//          memuat, dan bila gagal data lama tetap ditampilkan (tidak diganti pesan error).
// quiet  = setelah simpan/centang/hapus: tanpa kerangka loading (tabel tidak berkedip),
//          tapi selalu dijalankan dan error tetap ditampilkan.
async function loadDashboardData(year, { silent = false, quiet = false } = {}) {
    if (silent && isDashboardLoading) return;
    const tabAsal = dashboardYear === year ? activeSheetId : null;
    if (!silent) setSyncStatus('loading', quiet ? tabAsal : null);
    const seq = ++dashboardRequestSeq;
    const stale = () => seq !== dashboardRequestSeq || String(year) !== String(currentYear);
    if (dashboardYear !== year) {
        dashboardYear = year;
        tablePage = 1;
        resetDashboardNumbers();
    }
    isDashboardLoading = true;
    const refreshIcon = document.getElementById('refresh-icon');
    if (refreshIcon) refreshIcon.classList.add('fa-spin');
    if (!silent && !quiet) renderTableSkeleton();

    try {
        const result = await apiFetchJson(`/api/spp?year=${encodeURIComponent(year)}`);
        if (stale() || !result || (silent && isAnyModalOpen())) return;

        if (result.success && result.metrics) {
            syncLoaded(result);
            lastDashboardLoadAt = Date.now();
            allSPPRows = result.data || [];
            tampilkanInfoKontrak();
            refreshJenisSppFilter();
            const m = result.metrics;

            // 1. Update 4 Kartu KPI (animasi count-up halus)
            animateCountValue(document.getElementById('kpi-total-berkas'), m.total_berkas || 0);
            animateCountValue(document.getElementById('kpi-goals-count'), m.goal_count || 0);
            animateCountValue(document.getElementById('kpi-process-count'), m.in_process_count || 0);
            
            const elSp2dSub = document.getElementById('kpi-sp2d-subtext');
            if (elSp2dSub) elSp2dSub.innerText = 'Selesai';

            // Hitung ditolak
            const ditolakCount = m.ditolak_count || 0;
            animateCountValue(document.getElementById('kpi-ditolak-count'), ditolakCount);

            const elDitolakSub = document.getElementById('kpi-ditolak-subtext');
            if (elDitolakSub) elDitolakSub.innerText = ditolakCount > 0 ? 'Perlu perbaikan berkas' : 'Tidak ada berkas ditolak';
            highlightKpiCard('ditolak', ditolakCount > 0, ['border-2', 'border-red-500'], 'text-red-600');

            // Kartu Tertahan: berkas dalam proses yang terlalu lama di satu tahap
            batasTertahanHari = m.batas_tertahan_hari || 3;
            const tertahanCount = m.tertahan_count || 0;
            animateCountValue(document.getElementById('kpi-tertahan-count'), tertahanCount);
            const elTertahanSub = document.getElementById('kpi-tertahan-subtext');
            if (elTertahanSub) {
                elTertahanSub.innerText = tertahanCount > 0
                    ? `Lebih dari ${batasTertahanHari} hari di satu tahap • klik untuk lihat`
                    : `Tidak ada berkas lebih dari ${batasTertahanHari} hari di satu tahap`;
            }
            highlightKpiCard('tertahan', tertahanCount > 0, ['border-2', 'border-orange-400'], 'text-orange-600');

            renderDobelAlert(m.dobel);

            // 2. Update Pipeline Bars
            const p = m.pipeline_counts || {};
            const total = Math.max(m.total_berkas || 1, 1);

            for (let i = 1; i <= 7; i++) {
                const cnt = p[`tahap_${i}`] || 0;
                const elCnt = document.getElementById(`pipe-count-${i}`);
                const elBar = document.getElementById(`pipe-tahap-${i}`);
                if (elCnt) animateCountValue(elCnt, cnt);
                if (elBar) {
                    elBar.style.width = `${Math.min((cnt / total) * 100, 100)}%`;
                }
            }

            const sp2dCnt = m.goal_count || 0;
            const elSp2dCnt = document.getElementById('pipe-count-sp2d');
            const elSp2dBar = document.getElementById('pipe-tahap-sp2d');
            if (elSp2dCnt) animateCountValue(elSp2dCnt, sp2dCnt);
            if (elSp2dBar) {
                elSp2dBar.style.width = `${Math.min((sp2dCnt / total) * 100, 100)}%`;
            }

            // 3. Perbarui hitungan laci filter & Render Tabel Utama
            updateFilterDrawerCounts();
            renderFigmaTable();

            // 4. Update Doughnut Chart (Chart.js) dengan proteksi try...catch
            try {
                updateCapaianChart(m.goal_pct || 0, sp2dCnt, m.in_process_count || 0, ditolakCount);
            } catch (chartErr) {
                console.warn("Chart.js render error:", chartErr);
            }
            return true;
        } else {
            if (silent && !result.year_missing && !result.year_nonstandard && !result.tab_changed) {
                setSyncStatus('failed', tabAsal);
                return;
            }
            setSyncStatus(result.year_missing ? 'missing' : 'failed');
            resetDashboardNumbers();
            const tbody = document.getElementById('figma-table-body');
            if (tbody) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="text-center py-8 text-amber-600 text-xs">
                            <i class="fa-solid fa-circle-exclamation mb-1 text-base"></i>
                            <p class="font-bold">${escapeHtml(result.message || 'Tidak dapat memuat berkas dari Google Sheets.')}</p>
                        </td>
                    </tr>
                `;
            }
        }
        if (result.year_missing) await resolveMissingYear(year);
    } catch (err) {
        if (stale() || (silent && isAnyModalOpen())) return;
        setSyncStatus('failed', silent ? tabAsal : null);
        console.error("Gagal memuat data:", err);
        if (silent) return;
        resetDashboardNumbers();
        const tbody = document.getElementById('figma-table-body');
        if (tbody) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center py-8 text-rose-500 text-xs">
                        <i class="fa-solid fa-triangle-exclamation mb-1 text-base"></i>
                        <p class="font-bold">Gagal memuat data dari Google Sheets</p>
                        <p class="text-[11px] text-slate-400 mt-1">${escapeHtml(err.message || 'Periksa server backend atau koneksi internet')}</p>
                        <button onclick="loadDashboardData(currentYear)" class="mt-2.5 px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold">
                            Coba Lagi
                        </button>
                    </td>
                </tr>
            `;
        }
    } finally {
        if (seq === dashboardRequestSeq) {
            isDashboardLoading = false;
            if (refreshIcon) refreshIcon.classList.remove('fa-spin');
        }
    }
}

// ==========================================
// MUAT ULANG OTOMATIS
// Data diambil ulang tiap AUTO_REFRESH_MS agar perubahan dari staf lain / langsung di
// spreadsheet ikut tampil. Dilewati saat tab browser tidak dilihat atau ada jendela
// (form, detail, hapus, kelola akun) yang sedang terbuka, supaya tidak mengganggu.
// ==========================================
const AUTO_REFRESH_MS = 60 * 1000;
let dashboardRequestSeq = 0;
let dashboardYear = null;
let isDashboardLoading = false;
let lastDashboardLoadAt = 0;

function isAnyModalOpen() {
    return ['modal-tambah-spp', 'modal-detail-spp', 'modal-hapus-spp', 'modal-kelola-user']
        .some((id) => {
            const el = document.getElementById(id);
            return el && !el.classList.contains('hidden');
        });
}

function autoRefreshDashboard() {
    if (document.hidden || isAnyModalOpen() || isDashboardLoading) return;
    if (Date.now() - lastDashboardLoadAt < AUTO_REFRESH_MS - 1000) return;
    loadDashboardData(currentYear, { silent: true });
}

setInterval(autoRefreshDashboard, AUTO_REFRESH_MS);
// Kembali ke tab dashboard setelah lama di tab lain: langsung perbarui
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) autoRefreshDashboard();
});

// Render Doughnut Chart (Chart.js)
function updateCapaianChart(pct, sp2dCount, processCount, ditolakCount) {
    const pctEl = document.getElementById('doughnut-pct-center');
    if (pctEl) animateCountValue(pctEl, pct || 0, '%', 550);
    const sp2dEl = document.getElementById('legend-sp2d-count');
    if (sp2dEl) sp2dEl.innerText = sp2dCount;
    const procEl = document.getElementById('legend-process-count');
    if (procEl) procEl.innerText = processCount;

    const ctx = document.getElementById('capaianDoughnutChart');
    if (!ctx) return;

    if (typeof Chart === 'undefined') {
        console.warn("Chart.js belum siap, melewati render canvas.");
        return;
    }

    try {
        if (doughnutChartInstance) {
            doughnutChartInstance.destroy();
        }

        const totalItems = sp2dCount + processCount + ditolakCount;
        const chartData = totalItems > 0
            ? [sp2dCount, ditolakCount, processCount]
            : [0, 0, 1];
        const chartColors = totalItems > 0
            ? ['#16a34a', '#ef4444', '#e2e8f0']
            : ['#e2e8f0', '#e2e8f0', '#e2e8f0'];

        doughnutChartInstance = new Chart(ctx, {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: chartData,
                    backgroundColor: chartColors,
                    borderWidth: 0,
                    hoverOffset: 3,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '76%',
                animation: {
                    duration: 680,
                    easing: 'easeOutQuart'
                },
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: false }
                }
            }
        });
    } catch (e) {
        console.warn("Chart.js render exception:", e);
    }
}

// Render Tabel Figma
function getRowStatus(row) {
    const ketUpper = (row.ket || '').trim().toUpperCase();
    if (ketUpper === 'SP2D') return 'sp2d';
    if (ketUpper === 'DITOLAK') return 'ditolak';
    return 'process';
}

// Teks nilai rupiah dari sheet, atau '' bila belum diisi. Sel bisa berisi spasi saja, atau
// "Rp -" (tulisan nol di format akuntansi spreadsheet).
function teksNilai(value) {
    const teks = String(value ?? '').trim();
    if (/\d/.test(teks)) return teks;
    return /rp/i.test(teks) ? 'Rp 0' : '';
}

// Untuk nilai yang tidak mungkin nol (kontrak, tagihan, SP2D): nol dianggap belum diisi
function teksNilaiPositif(value) {
    return parseCurrencyClient(value) > 0 ? teksNilai(value) : '';
}

function teksAlatUnit(row) {
    const alat = String(row.jenis_alat ?? '').trim();
    const unit = String(row.unit ?? '').trim();
    if (!alat && !unit) return 'Alat & unit belum diisi';
    return `${alat || 'Alat belum diisi'} • ${unit ? `${unit} unit` : 'unit belum diisi'}`;
}

// Tahap terjauh berkas (1–7), sama dengan grafik pipeline (SPPController::resolvePipelineStage).
// Berkas yang sudah tercatat pasti sudah masuk, jadi minimal tahap 1 walau tanggalnya belum dicatat.
function tahapBerkas(row) {
    // Jika SP2D terbit, berarti tuntas 7 tahap
    if (getRowStatus(row) === 'sp2d') return 7;
    const stages = [
        row.tgl_masuk_berkas, row.cek_kelengkapan, row.buat_spp,
        row.ktu_ttd_ppk, row.berkas_kembali, row.otp_ppk, row.ke_spm
    ];
    return Math.max(1, stages.findLastIndex(s => String(s || '').trim() !== '') + 1);
}

// ==========================================
// KUNCI BERKAS: NO SPP, atau "BAP: …" / "BAST: …" / "BAPP: …" bila NO SPP belum ada (dari server: _key)
// ==========================================
function rowKey(row) {
    return String((row && (row._key || row.no_spp)) || '').trim();
}

// REFERENSI BERKAS di halaman: kuncinya, atau "#baris:N:sidik" untuk berkas tanpa kunci unik
// (belum punya NO SPP/BA, atau nomornya dobel). Berkas seperti itu diubah lewat nomor baris + sidik jari;
// server menolak bila isi baris itu sudah berubah sejak halaman dimuat, jadi tidak salah menimpa baris.
function rowRef(row) {
    const k = rowKey(row);
    return (k && (row._dobel_baris || []).length < 2) ? k : `#baris:${row._row_index}:${row._sidik || ''}`;
}

function parseBarisRef(ref) {
    const m = /^#baris:(\d+):(.*)$/.exec(String(ref || ''));
    return m ? { baris: Number(m[1]), sidik: m[2] } : null;
}

function findRowByKey(key) {
    const ref = parseBarisRef(key);
    if (ref) return allSPPRows.find(r => Number(r._row_index) === ref.baris && String(r._sidik || '') === ref.sidik);
    const k = String(key || '').trim().toLowerCase();
    return k ? allSPPRows.find(r => rowKey(r).toLowerCase() === k) : undefined;
}

// Bekukan versi saat jendela dibuka. Jangan mengambil versi terbaru saat menekan Simpan.
function catatVersiSpp(modal, row) {
    modal.dataset.versi = row?._versi || '';
    modal.querySelector('[data-konflik-spp]')?.remove();
}

function refTarget(ref, modalId) {
    const modal = document.getElementById(modalId);
    const versi = modal?.dataset.versi;
    if (!versi || modal.querySelector('[data-konflik-spp]')) {
        throw new Error('Tutup jendela ini dan buka kembali berkas terbaru.');
    }
    const b = parseBarisRef(ref);
    if (!b) return { path: keyPath(ref), noSpp: ref, extra: { versi } };
    return { path: `baris-${b.baris}`, noSpp: '', extra: { baris: b.baris, sidik: b.sidik, versi } };
}

// Pertahankan isian petugas sampai ia sendiri menutup jendela.
function konflikSpp(result, modalId, target) {
    if (!target || !(result.baris_berubah || result.tab_changed || result.dobel)) return false;
    const modal = document.getElementById(modalId);
    if (!modal || modal.dataset.versi !== target.extra.versi || modal.classList.contains('hidden')) return false;
    const pesan = result.tab_changed ? 'Tab tahun sudah berganti.' : result.dobel ? 'Nomor berkas sudah ganda.' : 'Data berkas sudah berubah.';
    const aksi = modalId === 'modal-hapus-spp' ? 'Penghapusan dibatalkan.' : 'Perubahan Anda belum disimpan. Salin isian yang diperlukan.';
    tampilkanKonflikSpp(modal, `${pesan} ${aksi}`);
    return true;
}

function tampilkanKonflikSpp(modal, pesan) {
    if (modal.querySelector('[data-konflik-spp]')) return;
    showToast('Periksa data berkas terbaru.', 'error');
    const info = document.createElement('p');
    info.dataset.konflikSpp = '1';
    info.setAttribute('role', 'alert');
    info.className = 'shrink-0 bg-amber-50 text-amber-800 text-xs font-semibold px-5 py-3';
    info.textContent = `${pesan} Tutup jendela ini untuk memuat data terbaru.`;
    modal.querySelector('.modal-card').prepend(info);
}

// Setelah berkas lewat nomor baris disimpan, isinya (dan sidik jarinya) berubah: ambil referensi barunya
function refreshRef(ref) {
    const b = parseBarisRef(ref);
    if (!b) return ref;
    const row = allSPPRows.find(r => Number(r._row_index) === b.baris);
    return row ? rowRef(row) : ref;
}

// Kunci untuk URL: Apache menolak "/" ter-encode, jadi kunci berkarakter khusus dikirim sebagai k_ + base64url
function keyPath(key) {
    const k = String(key || '');
    if (/^[A-Za-z0-9._-]+$/.test(k) && !k.startsWith('k_')) return encodeURIComponent(k);
    return 'k_' + btoa(unescape(encodeURIComponent(k))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

// Label tampilan: NO SPP, atau "Belum ada NO SPP" + nomor BA pengenalnya
function rowKeyLabel(row) {
    if (String(row.no_spp || '').trim()) return String(row.no_spp).trim();
    const k = rowKey(row);
    return k ? `Belum ada NO SPP • ${k}` : `Tanpa nomor • baris ${row._row_index}`;
}

function labelJenisSpp(value) {
    return jenisSppBaku(String(value ?? '').trim().replace(/\s+/g, ' '));
}

function rowsByJenisSpp() {
    const filter = document.getElementById('filter-jenis-spp')?.value;
    if (!filter) return allSPPRows;
    return allSPPRows.filter(row => 'jenis:' + labelJenisSpp(row.jenis_spp).toLowerCase() === filter);
}

function getFilteredSortedRows() {
    const q = figmaSearchQuery.trim().toLowerCase();
    const nomorDicari = normalNomorBerkas('no_spp', q);

    const filtered = rowsByJenisSpp().filter(row => {
        const status = getRowStatus(row);
        if (figmaFilter === 'sp2d' && status !== 'sp2d') return false;
        if (figmaFilter === 'ditolak' && status !== 'ditolak') return false;
        if (figmaFilter === 'process' && status !== 'process') return false;
        if (figmaFilter === 'tertahan' && !row._tertahan) return false;
        if (figmaFilter === 'belum_lengkap' && !(row._belum_lengkap || []).length) return false;
        if (figmaStageFilter && row._tahap_aktif !== figmaStageFilter) return false;

        if (q && filterPtRekap) {
            return String(row._nama_pt || row.nama_supplier || '').trim().toLowerCase() === q;
        }
        if (q !== '') {
            const match =
                String(row.no_spp || '').toLowerCase().includes(q) ||
                (nomorDicari && normalNomorBerkas('no_spp', row.no_spp) === nomorDicari) ||
                String(row.no_bap || '').toLowerCase().includes(q) ||
                String(row.no_bast || '').toLowerCase().includes(q) ||
                String(row.no_bapp || '').toLowerCase().includes(q) ||
                String(row.nama_supplier || '').toLowerCase().includes(q) ||
                // Nama PT di rekap: "PT RUTAN" juga menemukan "PT. RUTAN" dan "RUTAN"
                String(row._nama_pt || '').toLowerCase().includes(q) ||
                String(row.nomor_kontrak || '').toLowerCase().includes(q) ||
                labelJenisSpp(row.jenis_spp).toLowerCase().includes(jenisSppBaku(q).toLowerCase()) ||
                String(row.jenis_alat || '').toLowerCase().includes(q) ||
                String(row._catatan || '').toLowerCase().includes(q);
            if (!match) return false;
        }
        return true;
    });

    // Urutan bawaan: terbaru dulu (baris paling bawah di sheet = berkas yang terakhir ditambahkan)
    const newestFirst = filtered.slice().reverse();
    if (!tableSort.key) return newestFirst;

    const statusRank = { ditolak: 0, process: 1, sp2d: 2 };
    const valueOf = {
        no_spp: r => String(r.no_spp || ''),
        supplier: r => String(r.nama_supplier || ''),
        nilai: r => parseCurrencyClient(r.nilai_kontrak),
        progres: r => tahapBerkas(r),
        status: r => statusRank[getRowStatus(r)],
    }[tableSort.key];
    const dir = tableSort.dir === 'desc' ? -1 : 1;

    return newestFirst
        .map((row, idx) => ({ row, idx }))
        .sort((a, b) => {
            const va = valueOf(a.row);
            const vb = valueOf(b.row);
            const cmp = typeof va === 'string'
                ? va.localeCompare(vb, 'id', { numeric: true, sensitivity: 'base' })
                : va - vb;
            return cmp !== 0 ? cmp * dir : a.idx - b.idx; // nilai sama: tetap terbaru dulu
        })
        .map(item => item.row);
}

function renderFigmaTable(animateRows = true) {
    const tbody = document.getElementById('figma-table-body');
    if (!tbody) return;

    const filtered = getFilteredSortedRows();

    document.getElementById('table-showing-count').innerText = filtered.length;
    document.getElementById('table-total-count').innerText = allSPPRows.length;
    updateSortIndicators();
    updatePipelineHighlight();

    const totalPages = Math.max(1, Math.ceil(filtered.length / TABLE_PAGE_SIZE));
    tablePage = Math.min(Math.max(1, tablePage), totalPages);
    const start = (tablePage - 1) * TABLE_PAGE_SIZE;
    const pageRows = filtered.slice(start, start + TABLE_PAGE_SIZE);
    renderTablePagination(filtered.length, start, pageRows.length, totalPages);

    if (filtered.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-8 text-slate-500 text-xs">
                    Tidak ada berkas yang sesuai dengan filter.
                </td>
            </tr>
        `;
        return;
    }

    let html = '';
    pageRows.forEach((row, idx) => {
        const status = getRowStatus(row);
        const tahap = tahapBerkas(row);
        const nilaiKontrak = teksNilaiPositif(row.nilai_kontrak);
        const nilaiSp2d = status === 'sp2d' ? teksNilaiPositif(row.nilai_sp2d) : '';
        const progressPct = Math.round((tahap / 7) * 100);
        const noSppJs = escapeHtml(JSON.stringify(rowRef(row)));
        const kontrakJs = escapeHtml(JSON.stringify(String(row.nomor_kontrak || '')));

        // Status Badge
        let statusBadge = `
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                Dalam Proses
            </span>
        `;
        if (status === 'sp2d') {
            statusBadge = `
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                    SP2D Terbit
                </span>
            `;
        } else if (status === 'ditolak') {
            statusBadge = `
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                    Ditolak
                </span>
            `;
        }

        // Penanda berkas tertahan terlalu lama di satu tahap
        const tertahanBadge = row._tertahan ? `
            <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-orange-50 text-orange-700 border border-orange-200"
                title="Lebih dari ${batasTertahanHari} hari di tahap yang sama">
                <i class="fa-regular fa-clock text-[10px]"></i> Tertahan ${row._hari_di_tahap} hari
            </span>
        ` : '';
        // Berkas dalam proses yang kolomnya masih harus disusulkan
        const kolomKosong = row._belum_lengkap || [];
        const belumLengkapBadge = kolomKosong.length ? `
            <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200"
                title="Belum diisi: ${escapeHtml(kolomKosong.join(', '))}">
                <i class="fa-regular fa-pen-to-square text-[10px]"></i> Belum lengkap (${kolomKosong.length})
            </span>
        ` : '';
        // Catatan berkas (alasan ditolak / tertunda), dipotong di tabel, lengkap saat diarahkan kursor
        const catatanBadge = row._catatan ? `
            <span class="mt-1 inline-flex items-start gap-1 max-w-[200px] text-[11px] ${status === 'ditolak' ? 'text-rose-700' : 'text-slate-500'}"
                title="${escapeHtml(row._catatan)}">
                <i class="fa-regular fa-note-sticky text-[10px] mt-0.5"></i>
                <span class="truncate">${escapeHtml(row._catatan)}</span>
            </span>
        ` : '';
        const hariInfo = (status === 'process' && row._hari_di_tahap !== null && row._hari_di_tahap !== undefined && !row._tertahan)
            ? ` &bull; ${row._hari_di_tahap} hari`
            : '';

        const delayMs = Math.min(idx * 25, 220);
        const rowAnimClass = animateRows ? 'row-enter' : '';
        const rowAnimStyle = animateRows ? `style="animation-delay: ${delayMs}ms"` : '';

        html += `
            <tr onclick="if (!event.target.closest('button, a, input')) openModalDetailSPP(${noSppJs})" class="cursor-pointer hover:bg-slate-50/80 transition-colors duration-200 ${rowAnimClass}" ${rowAnimStyle}>
                <!-- Kolom 1: No. SPP / Kontrak -->
                <td class="py-3 px-5">
                    ${String(row.no_spp || '').trim()
                        ? `<div class="font-extrabold text-slate-900">${escapeHtml(row.no_spp)}</div>`
                        : `<div class="font-bold text-amber-700 text-xs">Belum ada NO SPP</div><div class="text-[11px] text-slate-600 font-semibold truncate max-w-[180px]">${escapeHtml(rowKey(row) || `Tanpa No BAP/BAST/BAPP • baris ${row._row_index}`)}</div>`}
                    ${(row._dobel_baris || []).length > 1 ? `
                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                            title="Nomor ini ada di baris ${escapeHtml(daftarBaris(row._dobel_baris))} spreadsheet">
                            <i class="fa-solid fa-clone text-[10px]"></i> Dobel &bull; baris ${escapeHtml(String(row._row_index || ''))}
                        </span>` : ''}
                    <div class="flex items-center space-x-1.5 text-[11px] text-slate-500 mt-0.5">
                        <span class="font-mono truncate max-w-[160px]">${escapeHtml(row.nomor_kontrak || '-')}</span>
                        <button onclick="copyToClipboard(${kontrakJs})" title="Salin nomor kontrak" class="hover:text-slate-800">
                            <i class="fa-regular fa-copy"></i>
                        </button>
                    </div>
                </td>

                <!-- Kolom 2: Supplier & Alat -->
                <td class="py-3 px-5">
                    <div class="font-bold text-slate-800">${escapeHtml(row.nama_supplier || 'Tanpa Nama Supplier')}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">${escapeHtml(teksAlatUnit(row))}</div>
                </td>

                <!-- Kolom 3: Nilai Kontrak -->
                <td class="py-3 px-5 whitespace-nowrap">
                    ${nilaiKontrak
                        ? `<div class="font-extrabold text-slate-900">${escapeHtml(nilaiKontrak)}</div>`
                        : '<div class="text-xs font-semibold text-slate-500">Belum diisi</div>'}
                    ${nilaiSp2d
                        ? `<div class="text-[11px] text-emerald-700 font-semibold mt-0.5">SP2D ${escapeHtml(nilaiSp2d)}</div>`
                        : (getRowStatus(row) === 'sp2d' ? '<div class="text-[11px] text-slate-500 mt-0.5">Nilai SP2D belum diisi</div>' : '')}
                </td>

                <!-- Kolom 4: Progres -->
                <td class="py-3 px-5 w-44">
                    <div class="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                        <div class="bg-emerald-600 h-1.5 rounded-full transition-all duration-500" style="width: ${progressPct}%"></div>
                    </div>
                    <div class="text-[11px] text-slate-500 font-medium mt-1">Tahap ${tahap} dari 7${hariInfo}</div>
                </td>

                <!-- Kolom 5: Status -->
                <td class="py-3 px-5">
                    <div class="flex flex-col items-start">
                        ${statusBadge}
                        ${tertahanBadge}
                        ${belumLengkapBadge}
                        ${catatanBadge}
                    </div>
                </td>

                <!-- Kolom 6: Aksi (Eye, Pen, Trash) -->
                <td class="py-3 px-5 text-right">
                    <div class="inline-flex items-center space-x-2.5 text-slate-500">
                        <button onclick="openModalDetailSPP(${noSppJs})" title="Lihat detail lengkap" class="hover:text-slate-800 transition">
                            <i class="fa-regular fa-eye text-sm"></i>
                        </button>
                        ${isEditorUser() ? `
                            <button onclick="openModalEditSPP(${noSppJs})" title="Ubah berkas" class="hover:text-slate-800 transition">
                                <i class="fa-solid fa-pen text-xs"></i>
                            </button>
                            <button onclick="openModalHapusSPP(${noSppJs})" title="Hapus berkas" class="hover:text-rose-600 transition">
                                <i class="fa-regular fa-trash-can text-xs"></i>
                            </button>
                        ` : ''}
                    </div>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

function renderTablePagination(totalRows, start, shownCount, totalPages) {
    const wrapper = document.getElementById('table-pagination');
    const info = document.getElementById('table-page-info');
    const buttons = document.getElementById('table-page-buttons');
    if (!wrapper || !info || !buttons) return;

    if (totalRows <= TABLE_PAGE_SIZE) {
        wrapper.classList.add('hidden');
        return;
    }
    wrapper.classList.remove('hidden');
    info.innerText = `Menampilkan ${start + 1}–${start + shownCount} dari ${totalRows} berkas`;

    // Nomor halaman ringkas: 1 … 4 5 6 … 10
    const pages = [];
    for (let p = 1; p <= totalPages; p++) {
        if (p === 1 || p === totalPages || Math.abs(p - tablePage) <= 1) {
            pages.push(p);
        } else if (pages[pages.length - 1] !== '…') {
            pages.push('…');
        }
    }

    const btnBase = 'min-w-[32px] h-8 px-2 rounded-lg border text-xs font-semibold transition';
    let html = `<button type="button" onclick="goToTablePage(${tablePage - 1})" ${tablePage <= 1 ? 'disabled' : ''}
        class="${btnBase} border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed" title="Halaman sebelumnya">
        <i class="fa-solid fa-chevron-left text-[10px]"></i></button>`;
    pages.forEach(p => {
        if (p === '…') {
            html += '<span class="px-1 text-slate-400">…</span>';
        } else {
            const active = p === tablePage;
            html += `<button type="button" onclick="goToTablePage(${p})" ${active ? 'aria-current="page"' : ''}
                class="${btnBase} ${active ? 'bg-[#0e5935] border-[#0e5935] text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'}">${p}</button>`;
        }
    });
    html += `<button type="button" onclick="goToTablePage(${tablePage + 1})" ${tablePage >= totalPages ? 'disabled' : ''}
        class="${btnBase} border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed" title="Halaman berikutnya">
        <i class="fa-solid fa-chevron-right text-[10px]"></i></button>`;
    buttons.innerHTML = html;
}

function goToTablePage(page) {
    tablePage = page;
    renderFigmaTable(false);
    document.getElementById('spp-table-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Klik judul kolom: naik → turun → kembali ke urutan bawaan (terbaru dulu)
function setTableSort(key) {
    if (tableSort.key !== key) {
        tableSort = { key, dir: 'asc' };
    } else if (tableSort.dir === 'asc') {
        tableSort.dir = 'desc';
    } else {
        tableSort = { key: null, dir: 'asc' };
    }
    tablePage = 1;
    renderFigmaTable(false);
}

function updateSortIndicators() {
    document.querySelectorAll('[data-sort-icon]').forEach(icon => {
        const key = icon.getAttribute('data-sort-icon');
        const active = tableSort.key === key;
        icon.className = active
            ? `fa-solid ${tableSort.dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down'} text-[9px] text-[#0e5935]`
            : 'fa-solid fa-sort text-[9px] text-slate-300';
        const th = icon.closest('th');
        if (th) th.setAttribute('aria-sort', active ? (tableSort.dir === 'asc' ? 'ascending' : 'descending') : 'none');
    });
}

// Klik baris pipeline: saring tabel ke berkas di tahap tersebut (klik lagi untuk batal)
function setStageFilter(stage) {
    figmaStageFilter = (stage && figmaStageFilter !== stage) ? stage : null;
    tablePage = 1;

    const chip = document.getElementById('stage-filter-chip');
    const label = document.getElementById('stage-filter-label');
    if (chip) chip.classList.toggle('hidden', !figmaStageFilter);
    if (label && figmaStageFilter) label.innerText = STAGE_LABELS[figmaStageFilter] || figmaStageFilter;

    if (figmaStageFilter && figmaFilter !== 'all') setFigmaFilter('all');
    else renderFigmaTable();
    if (figmaStageFilter) {
        document.getElementById('spp-table-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function updatePipelineHighlight() {
    document.querySelectorAll('.pipe-row').forEach(rowEl => {
        const active = rowEl.getAttribute('data-stage') === figmaStageFilter;
        rowEl.classList.toggle('bg-emerald-50', active);
        rowEl.classList.toggle('ring-1', active);
        rowEl.classList.toggle('ring-emerald-200', active);
        rowEl.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
}

// Klik kartu KPI "Tertahan"
// Klik kartu KPI: saring tabel sesuai kartu (filter tahap dari pipeline dilepas agar jumlahnya cocok)
function showFilterInTable(type) {
    if (figmaStageFilter) {
        figmaStageFilter = null;
        document.getElementById('stage-filter-chip')?.classList.add('hidden');
    }
    setFigmaFilter(type);
    document.getElementById('spp-table-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function showTertahanInTable() {
    showFilterInTable('tertahan');
}

// Warna penanda kartu aktif mengikuti arti kartunya (sama dengan titik warna di filter status)
const KPI_ACTIVE_RING = {
    process: 'ring-amber-400',
    tertahan: 'ring-orange-400',
    ditolak: 'ring-red-400',
    sp2d: 'ring-green-500',
};

// Tandai kartu KPI yang filternya sedang aktif ("Semua" tidak ditandai)
function updateKpiCardActive(type) {
    document.querySelectorAll('[data-kpi-filter]').forEach((card) => {
        const filter = card.getAttribute('data-kpi-filter');
        const active = type !== 'all' && filter === type;
        card.classList.toggle('ring-2', active);
        card.classList.toggle('ring-offset-2', active);
        Object.values(KPI_ACTIVE_RING).forEach((cls) => card.classList.remove(cls));
        if (active && KPI_ACTIVE_RING[filter]) card.classList.add(KPI_ACTIVE_RING[filter]);
        card.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
}

// Kartu KPI berwarna hanya bila ada isinya (mis. Ditolak merah hanya jika > 0)
function highlightKpiCard(name, isActive, borderClasses, textClass) {
    const card = document.getElementById(`kpi-${name}-card`);
    const label = document.getElementById(`kpi-${name}-label`);
    const count = document.getElementById(`kpi-${name}-count`);
    if (!card) return;

    card.classList.toggle('border-slate-200', !isActive);
    borderClasses.forEach(cls => card.classList.toggle(cls, isActive));
    if (label) {
        label.classList.toggle(textClass, isActive);
        label.classList.toggle('font-bold', isActive);
        label.classList.toggle('text-slate-600', !isActive);
    }
    if (count) {
        count.classList.toggle(textClass, isActive);
        count.classList.toggle('text-slate-900', !isActive);
    }
}

// Pilihan mengikuti isi kolom Z tahun aktif, termasuk jenis yang ditulis langsung di Sheets.
function refreshJenisSppFilter() {
    const select = document.getElementById('filter-jenis-spp');
    if (!select) return;
    select.disabled = allSPPRows.length === 0;
    const previous = select.value;
    const types = new Map();
    for (const row of allSPPRows) {
        const label = labelJenisSpp(row.jenis_spp);
        const key = label.toLowerCase();
        if (!types.has(key)) types.set(key, { label: label || 'Belum diisi', count: 0 });
        types.get(key).count++;
    }

    // Nilai kosong berarti semua jenis, sedangkan "jenis:" khusus untuk kolom Z yang kosong.
    const options = [new Option('Semua jenis SPP', '')];
    for (const key of [...types.keys()].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }))) {
        const { label, count } = types.get(key);
        options.push(new Option(`${label} (${count})`, 'jenis:' + key));
    }
    select.replaceChildren(...options);
    if (options.some(option => option.value === previous)) select.value = previous;
    else tablePage = 1;
    updateJenisSppLabel(select);
}

function updateJenisSppLabel(select) {
    select.dataset.active = String(Boolean(select.value));
    select.title = select.selectedOptions[0].text;
}

function applyJenisSppFilter() {
    const select = document.getElementById('filter-jenis-spp');
    updateJenisSppLabel(select);
    tablePage = 1;
    updateFilterDrawerCounts();
    renderFigmaTable();
}

// Laci Filter & Search Handler Figma
function updateFilterDrawerCounts() {
    const rows = rowsByJenisSpp();
    const map = { all: rows.length, sp2d: 0, process: 0, tertahan: 0, belum_lengkap: 0, ditolak: 0 };
    for (const row of rows) {
        map[getRowStatus(row)]++;
        if (row._tertahan) map.tertahan++;
        if (row._belum_lengkap?.length) map.belum_lengkap++;
    }

    Object.entries(map).forEach(([key, count]) => {
        const el = document.getElementById(`filter-count-${key}`);
        if (el) el.innerText = count;
    });
}

function toggleFilterDrawer() {
    toggleSmoothDrawer('filter-drawer-menu', 'filter-drawer-chevron', 'filter-drawer-btn', closeYearDrawer);
}

function openFilterDrawer() {
    closeYearDrawer();
    openSmoothDrawer('filter-drawer-menu', 'filter-drawer-chevron', 'filter-drawer-btn');
}

function closeFilterDrawer() {
    closeSmoothDrawer('filter-drawer-menu', 'filter-drawer-chevron', 'filter-drawer-btn');
}

function setFigmaFilter(type) {
    if (type !== 'all' && figmaStageFilter) {
        figmaStageFilter = null;
        document.getElementById('stage-filter-chip')?.classList.add('hidden');
    }
    figmaFilter = type;
    tablePage = 1;

    const labels = {
        all: 'Semua',
        sp2d: 'SP2D Terbit',
        process: 'Dalam Proses',
        tertahan: 'Tertahan',
        belum_lengkap: 'Belum Lengkap',
        ditolak: 'Ditolak',
    };

    const labelEl = document.getElementById('filter-active-label');
    if (labelEl) labelEl.innerText = labels[type] || 'Semua';

    const drawerBtn = document.getElementById('filter-drawer-btn');
    const drawerIcon = document.getElementById('filter-drawer-icon');
    if (drawerBtn) {
        if (type === 'all') {
            drawerBtn.className = 'inline-flex w-full justify-center items-center space-x-2 px-3.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 rounded-xl text-xs transition shadow-2xs active:scale-[0.98]';
            if (drawerIcon) drawerIcon.className = 'fa-solid fa-sliders text-[11px] text-slate-400';
        } else {
            drawerBtn.className = 'inline-flex w-full justify-center items-center space-x-2 px-3.5 py-1.5 bg-emerald-50/80 hover:bg-emerald-50 border border-emerald-300 text-[#0e5935] rounded-xl text-xs transition shadow-2xs active:scale-[0.98]';
            if (drawerIcon) drawerIcon.className = 'fa-solid fa-sliders text-[11px] text-[#0e5935]';
        }
    }

    ['all', 'sp2d', 'process', 'tertahan', 'belum_lengkap', 'ditolak'].forEach(f => {
        const optBtn = document.getElementById(`filter-opt-${f}`);
        const checkIcon = document.getElementById(`filter-check-${f}`);
        const countBadge = document.getElementById(`filter-count-${f}`);
        if (!optBtn) return;

        if (f === type) {
            optBtn.className = 'w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-bold bg-emerald-50/70 text-[#0e5935] transition mt-0.5 first:mt-0';
            if (checkIcon) checkIcon.classList.remove('hidden');
            if (countBadge) countBadge.className = 'text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-white text-[#0e5935] border border-emerald-200';
        } else {
            optBtn.className = 'w-full flex items-center justify-between px-2.5 py-2 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition mt-0.5 first:mt-0';
            if (checkIcon) checkIcon.classList.add('hidden');
            if (countBadge) countBadge.className = 'text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600';
        }
    });

    closeFilterDrawer();
    updateKpiCardActive(type);
    renderFigmaTable();
}

function handleFigmaSearch(val) {
    if (filterPtRekap) {
        filterPtRekap = false;
        const params = new URLSearchParams(window.location.search);
        params.delete('pt');
        window.history?.replaceState({}, '', `${window.location.pathname}?${params}`);
    }
    figmaSearchQuery = val;
    tablePage = 1;
    renderFigmaTable(false);
}

function copyToClipboard(text) {
    if (!text || text === '-') return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            showToast("Nomor kontrak disalin ke clipboard", "info");
        }).catch(() => {
            fallbackCopy(text);
        });
    } else {
        fallbackCopy(text);
    }
}

function fallbackCopy(text) {
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.left = "-9999px";
    document.body.appendChild(ta);
    ta.select();
    try {
        document.execCommand('copy');
        showToast("Nomor kontrak disalin ke clipboard", "info");
    } catch (err) {}
    document.body.removeChild(ta);
}

function openModalTambahSPP() {
    if (sppSavePending || !isEditorUser()) return;
    const modal = document.getElementById('modal-tambah-spp');
    if (!modal) return;
    catatVersiSpp(modal, null);

    const form = document.getElementById('form-figma-spp');
    if (form) form.reset();
    form?.querySelectorAll('input[type="date"][name]').forEach(field => isiTanggalSheet(field, ''));

    const hiddenOriginal = document.getElementById('edit_original_no_spp');
    if (hiddenOriginal) hiddenOriginal.value = '';

    const titleEl = document.getElementById('modal-spp-title');
    const subtitleEl = document.getElementById('modal-spp-subtitle');
    const submitBtn = document.getElementById('figma-btn-submit');

    if (titleEl) titleEl.innerText = 'Tambah SPP baru';
    if (subtitleEl) subtitleEl.innerHTML = 'Cukup isi yang bertanda <span class="text-rose-600 font-bold">*</span>: Supplier, Nomor Kontrak, dan salah satu dari NO SPP / No BAP / BAST / BAPP. Kolom lain bisa dilengkapi kemudian.';
    if (submitBtn) submitBtn.innerText = 'Simpan SPP';

    removeExtraSelectOptions();
    editInitialValues = null;
    prepareMasterSelects();
    perbaruiPajak(false);
    siapkanNominalSp2d();
    clearSppFieldErrors();
    sppFormBaseline = form ? collectSppFormValues(form) : null;
    restoreSppDraft(form);
    window.pdfSpp?.form.buka();
    tampilkanNomorDipakai();
    tampilkanInfoKontrak();
    openSmoothModal(modal);
    setFigmaTab(1);
}

function openModalEditSPP(noSpp) {
    if (sppSavePending || !isEditorUser()) return;
    const modal = document.getElementById('modal-tambah-spp');
    if (!modal) return;

    const row = findRowByKey(noSpp);
    if (!row) {
        showToast("Data berkas SPP tidak ditemukan", "error");
        return;
    }

    const form = document.getElementById('form-figma-spp');
    if (form) form.reset();

    removeExtraSelectOptions();
    const hiddenOriginal = document.getElementById('edit_original_no_spp');
    if (hiddenOriginal) hiddenOriginal.value = rowRef(row);
    catatVersiSpp(modal, row);

    const titleEl = document.getElementById('modal-spp-title');
    const subtitleEl = document.getElementById('modal-spp-subtitle');
    const submitBtn = document.getElementById('figma-btn-submit');

    if (titleEl) titleEl.innerText = `Ubah Berkas SPP: #${rowKeyLabel(row)}`;
    if (subtitleEl) subtitleEl.innerText = 'Perbarui data kontrak, keuangan, atau tahapan alur berkas.';
    if (submitBtn) submitBtn.innerText = 'Perbarui SPP';

    form.querySelectorAll('input[type="date"][name]').forEach(field => isiTanggalSheet(field, row[field.name]));

    // Tab 1: Kontrak
    setInputValue('input_no_spp', row.no_spp);
    setInputValue('input_nomor_kontrak', row.nomor_kontrak);
    setInputValue('input_nomor_adendum', row.nomor_adendum);
    prepareMasterSelects(row);
    setInputValue('input_unit', row.unit);
    setInputValue('input_uraian', row.uraian);

    // Tab 2: Keuangan
    setInputValue('input_nilai_kontrak', row.nilai_kontrak);
    setInputValue('input_nilai_tagihan', row.nilai_tagihan);
    setInputValue('input_sisa_kontrak', row.sisa_kontrak);
    setInputValue('input_ppn', row.ppn);
    setInputValue('input_pph', row.pph);
    perbaruiPajak(false);
    setInputValue('input_denda', row.denda);
    setInputValue('input_no_bap', row.no_bap);
    setInputValue('input_no_bast', row.no_bast);
    setInputValue('input_no_bapp', row.no_bapp);
    setInputValue('input_kode_mak', row.kode_mak);

    // Tab 4: SP2D
    setSelectKeepValue('input_ket', row.ket);
    setInputValue('input_no_sp2d', row.no_sp2d);
    siapkanNominalSp2d(row.nilai_sp2d);
    setInputValue('input_catatan', row._catatan);

    // Simpan isi awal: saat disimpan hanya kolom yang benar-benar diubah yang dikirim
    editInitialValues = collectSppFormValues(form);
    tampilkanNomorDipakai();
    tampilkanInfoKontrak();
    sppFormBaseline = editInitialValues;
    window.pdfSpp?.form.buka(row);
    showSppDraftNotice(false);

    clearSppFieldErrors();
    openSmoothModal(modal);
    setFigmaTab(1);
}

function setInputValue(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.hasAttribute('data-terbilang')) {
        isiRupiah(el, val);
        updateTerbilangHint(el);
    } else {
        el.value = val ?? '';
    }
}

function setSelectValue(id, val) {
    const el = document.getElementById(id);
    if (!el || !val) return;
    const trimmedVal = String(val).trim().toLowerCase();
    for (let opt of el.options) {
        if (opt.value.trim().toLowerCase() === trimmedVal || opt.text.trim().toLowerCase() === trimmedVal) {
            el.value = opt.value;
            return;
        }
    }
}

let editInitialValues = null;

function collectSppFormValues(form) {
    const values = {};
    new FormData(form).forEach((val, key) => {
        if (key !== 'edit_original_no_spp') values[key] = String(val);
    });
    // Kotak tanggal tidak bisa memuat teks lama. Pertahankan nilainya untuk perbandingan
    // sampai petugas memilih tanggal pengganti atau mencentang penghapusan.
    form.querySelectorAll('[data-hapus-tanggal]').forEach(box => {
        const key = box.dataset.hapusTanggal;
        if (!box.checked && values[key] === '') values[key] = box.dataset.asli;
    });
    return values;
}

// Pilih nilai persis seperti di spreadsheet. Nilai kosong tetap kosong; nilai yang tidak ada
// di daftar pilihan ditambahkan sementara supaya tidak tertimpa nilai bawaan saat disimpan.
function setSelectKeepValue(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    const raw = String(val ?? '').trim();
    if (!raw) {
        el.value = '';
        return;
    }
    const key = raw.toLowerCase().replace(/\s+/g, '');
    for (const opt of el.options) {
        if (opt.value.toLowerCase().replace(/\s+/g, '') === key) {
            el.value = opt.value;
            return;
        }
    }
    const extra = new Option(`${raw} (dari spreadsheet)`, raw);
    extra.dataset.extra = '1';
    el.appendChild(extra);
    el.value = raw;
}

function removeExtraSelectOptions() {
    document.querySelectorAll('#input_ket option[data-extra]').forEach((opt) => opt.remove());
}

const BULAN_INPUT = {
    jan: 1, januari: 1, january: 1, feb: 2, februari: 2, february: 2, peb: 2, pebruari: 2,
    mar: 3, maret: 3, march: 3, apr: 4, april: 4, mei: 5, may: 5, jun: 6, juni: 6, june: 6,
    jul: 7, juli: 7, july: 7, agu: 8, agt: 8, ags: 8, aug: 8, agustus: 8, august: 8,
    sep: 9, sept: 9, september: 9, okt: 10, oktober: 10, oct: 10, october: 10,
    nov: 11, november: 11, nop: 11, nopember: 11, des: 12, desember: 12, dec: 12, december: 12,
};
// Sama dengan TanggalIndonesia::normalize(): buang tanda di depan, jam di belakang, dan koma
function normalizeSheetDate(value) {
    let text = String(value || '').trim().replace(/^[-–.,'\s]+/, '');
    text = text.replace(/^(.*?\d{2,4})[\s,]+\d{1,2}[:.]?\d{2}(?:[:.]?\d{2})?$/, '$1');
    return text.replace(/,/g, ' ').replace(/\s+/g, ' ').trim();
}
// "YYYY-MM-DD" untuk kotak tanggal, atau '' bila tanggalnya tidak ada (mis. 00/01/1900, 31/02/2026)
function isoDateOrEmpty(year, month, day) {
    const check = new Date(year, month - 1, day);
    if (!month || check.getFullYear() !== year || check.getMonth() !== month - 1 || check.getDate() !== day) return '';
    return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function formatDateForInput(dateStr) {
    if (!dateStr || typeof dateStr !== 'string') return '';
    const trimmed = normalizeSheetDate(dateStr);
    if (!trimmed) return '';
    const ymd = trimmed.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/);
    if (ymd) {
        return isoDateOrEmpty(Number(ymd[1]), Number(ymd[2]), Number(ymd[3]));
    }
    const dmy = trimmed.match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4}|\d{2})$/)
        || trimmed.match(/^(\d{1,2})[\s\-.]*([A-Za-z]+)\.?[\s\-.]*(\d{4}|\d{2})$/);
    if (!dmy) return '';
    const month = Number(dmy[2]) || BULAN_INPUT[dmy[2].toLowerCase()];
    const year = dmy[3].length === 2 ? 2000 + Number(dmy[3]) : Number(dmy[3]);
    return isoDateOrEmpty(year, month, Number(dmy[1]));
}

function tanggalDetail(value) {
    const raw = String(value ?? '').trim();
    return raw && !formatDateForInput(raw) ? `${raw} (tanggal tidak terbaca)` : raw;
}

function isiTanggalSheet(field, value) {
    const id = field.id + '-peringatan';
    const lama = document.getElementById(id);
    if (lama) {
        lama.remove();
        field.removeAttribute('aria-describedby');
    }
    const raw = String(value ?? '').trim();
    const cepat = field.id === 'quick-sp2d-tanggal';
    field.value = cepat && !raw ? getLocalTodayDate() : formatDateForInput(raw);
    if (!raw || field.value) return;

    const info = document.createElement('div');
    info.id = id;
    info.className = 'mt-1 text-[11px] leading-relaxed text-amber-800 break-words';
    info.textContent = `Tanggal “${raw}” tidak terbaca. ` + (cepat
        ? 'Pilih tanggal yang benar sebelum menerbitkan SP2D.'
        : 'Biarkan kosong untuk mempertahankannya atau pilih tanggal pengganti.');
    if (!cepat) {
        const label = document.createElement('label');
        label.className = 'block cursor-pointer mt-1';
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.dataset.hapusTanggal = field.name;
        box.dataset.asli = raw;
        label.append(box, ' Hapus tanggal lama saat disimpan');
        info.append(label);
    }
    field.insertAdjacentElement('afterend', info);
    field.setAttribute('aria-describedby', id);
}

document.addEventListener('input', ({ target }) => {
    if (target?.type !== 'date') return;
    const info = document.getElementById(target.id + '-peringatan');
    if (!info) return;
    info.hidden = Boolean(target.value);
    const box = info.querySelector('[data-hapus-tanggal]');
    if (box) box.checked = false;
});

// ===== Pengaman form Tambah/Ubah SPP: tidak gampang tertutup & isian tidak hilang =====
let sppFormBaseline = null;
let sppDraftTimer = null;
let sppSavePending = false;

function sppDraftKey() {
    const user = (window.APP_AUTH && (window.APP_AUTH.username || window.APP_AUTH.id)) || 'anon';
    return `spp_draft_tambah_${user}_${currentYear}`;
}

function isSppEditMode() {
    const hidden = document.getElementById('edit_original_no_spp');
    return !!(hidden && hidden.value);
}

function isSppFormDirty(values = null) {
    const form = document.getElementById('form-figma-spp');
    if (!form || !sppFormBaseline) return false;
    const now = values ?? collectSppFormValues(form);
    const keys = new Set([...Object.keys(now), ...Object.keys(sppFormBaseline)]);
    for (const k of keys) {
        if (String(now[k] ?? '').trim() !== String(sppFormBaseline[k] ?? '').trim()) return true;
    }
    return false;
}

function saveSppDraftNow(values = null) {
    clearTimeout(sppDraftTimer);
    const modal = document.getElementById('modal-tambah-spp');
    const form = document.getElementById('form-figma-spp');
    if (!form || !modal || !sppFormBaseline || modal.classList.contains('hidden') || isSppEditMode()) return;
    try {
        const key = sppDraftKey();
        values ??= collectSppFormValues(form);
        if (isSppFormDirty(values)) {
            const draft = JSON.stringify({
                savedAt: Date.now(), values, sheetId: activeSheetId,
                dariEstimasi: document.getElementById('input_nilai_sp2d')?.dataset.dariEstimasi === '1',
            });
            localStorage.setItem(key, draft);
            return { key, draft };
        } else {
            localStorage.removeItem(key);
        }
    } catch (e) {}
}

function scheduleSppDraftSave() {
    clearTimeout(sppDraftTimer);
    sppDraftTimer = setTimeout(saveSppDraftNow, 400);
}

function clearSppDraft(submitted = null) {
    clearTimeout(sppDraftTimer);
    try {
        // Tab lain bisa menulis draf baru saat kita menunggu balasan simpan.
        if (submitted && localStorage.getItem(submitted.key) !== submitted.draft) return;
        localStorage.removeItem(submitted?.key ?? sppDraftKey());
    } catch (e) {}
}

function showSppDraftNotice(show, savedAt = null) {
    const box = document.getElementById('spp-draft-notice');
    if (!box) return;
    box.classList.toggle('hidden', !show);
    const timeEl = document.getElementById('spp-draft-time');
    if (timeEl && savedAt) {
        timeEl.textContent = new Date(savedAt).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
}

function restoreSppDraft(form) {
    showSppDraftNotice(false);
    if (!form) return;
    let draft = null;
    try { draft = JSON.parse(localStorage.getItem(sppDraftKey()) || 'null'); } catch (e) {}
    const values = draft && draft.values;
    if (draft?.sheetId != null && draft.sheetId !== activeSheetId) {
        showToast('Draf berasal dari tab lama sehingga tidak diisikan ke tab baru.', 'info');
        return;
    }
    if (!values || !Object.values(values).some((v) => String(v).trim() !== '')) return;

    // Draf metode lama tetap menampilkan nominal asli sebagai isian manual.
    prepareMasterSelects(values,
        values.metode_ppn === 'belum' ? {} : { ppn: values.tarif_ppn, pph: values.tarif_pph });
    Object.entries(values).forEach(([name, val]) => {
        if (Object.values(MASTER_SELECTS).includes(`input_${name}`)) return;
        const el = form.elements.namedItem(name);
        if (!el || typeof el.value === 'undefined') return;
        if (el.tagName === 'SELECT') {
            setSelectKeepValue(el.id, val);
        } else if (el.hasAttribute?.('data-terbilang')) {
            setInputValue(el.id, val);
        } else {
            el.value = val;
        }
    });
    // Draf versi lama dapat berisi estimasi yang belum pernah dipilih petugas.
    const nominal = document.getElementById('input_nilai_sp2d');
    if (draft.sp2dManual === false) setInputValue('input_nilai_sp2d', '');
    if (draft.dariEstimasi) nominal.dataset.dariEstimasi = '1';
    perbaruiPajak();
    showSppDraftNotice(true, draft.savedAt);
}

// Tombol "Kosongkan form" pada pemberitahuan draf
function discardSppDraft() {
    if (sppSavePending) return;
    if (!confirm('Hapus isian yang dipulihkan dan mulai dari form kosong?')) return;
    clearSppDraft();
    window.pdfSpp?.form.tutup();
    const form = document.getElementById('form-figma-spp');
    if (form) form.reset();
    removeExtraSelectOptions();
    prepareMasterSelects();
    perbaruiPajak(false);
    siapkanNominalSp2d();
    if (form) {
        form.querySelectorAll('[data-terbilang]').forEach((el) => updateTerbilangHint(el));
        sppFormBaseline = collectSppFormValues(form);
    }
    clearSppFieldErrors();
    window.pdfSpp?.form.buka();
    tampilkanNomorDipakai();
    tampilkanInfoKontrak();
    showSppDraftNotice(false);
    setFigmaTab(1);
}

// Dipanggil oleh tombol X, Batal, dan Esc. Klik di luar form tidak menutup form.
function requestCloseModalTambahSPP() {
    if (sppSavePending) {
        showToast('Tunggu sampai penyimpanan SPP selesai.', 'info');
        return;
    }
    const modal = document.getElementById('modal-tambah-spp');
    if (!modal || modal.classList.contains('hidden')) return;
    if (window.pdfSpp && !window.pdfSpp.form.bolehTutup()) return;
    if (isSppFormDirty()) {
        const pesan = isSppEditMode()
            ? 'Perubahan pada berkas ini belum disimpan.\n\nTutup tanpa menyimpan? Perubahan akan hilang.'
            : 'Data SPP yang sudah diisi belum disimpan.\n\nTutup form? Isian disimpan sebagai draf dan akan muncul lagi saat Anda klik "Tambah SPP".';
        if (!confirm(pesan)) return;
        saveSppDraftNow();
    }
    closeModalTambahSPP();
}

function closeModalTambahSPP() {
    window.pdfSpp?.form.tutup();
    clearTimeout(sppDraftTimer);
    const modal = document.getElementById('modal-tambah-spp');
    closeSmoothModal(modal, () => {
        const hiddenOriginal = document.getElementById('edit_original_no_spp');
        if (hiddenOriginal) hiddenOriginal.value = '';
    });
}

// Tab Navigasi Sesuai Figma (4 Tab Lengkap)
function setFigmaTab(tabNum) {
    if (tabNum < 1 || tabNum > 4) return;

    activeFigmaTab = tabNum;

    for (let i = 1; i <= 4; i++) {
        const btn = document.getElementById(`figma-tab-btn-${i}`);
        const content = document.getElementById(`figma-tab-content-${i}`);
        const badge = document.getElementById(`badge-tab-${i}`);

        if (!btn || !content) continue;

        if (i === tabNum) {
            btn.className = 'pb-3 border-b-2 border-[#0e5935] text-[#0e5935] font-bold flex items-center space-x-2 transition-all duration-250 whitespace-nowrap';
            if (badge) badge.className = 'w-5 h-5 rounded-full bg-[#0e5935] text-white flex items-center justify-center text-[11px] font-bold transition-all duration-250 scale-105';
            content.classList.remove('hidden', 'tab-panel-enter');
            void content.offsetWidth;
            content.classList.add('tab-panel-enter');
        } else {
            btn.className = 'pb-3 border-b-2 border-transparent text-slate-500 hover:text-slate-800 flex items-center space-x-2 transition-all duration-250 whitespace-nowrap';
            if (badge) badge.className = 'w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-[11px] font-bold transition-all duration-250';
            content.classList.add('hidden');
            content.classList.remove('tab-panel-enter');
        }
    }

    // Atur tombol navigasi bawah (Prev, Next, Submit)
    const btnPrev = document.getElementById('figma-btn-prev');
    const btnNext = document.getElementById('figma-btn-next');
    const btnSubmit = document.getElementById('figma-btn-submit');
    const nextLabel = document.getElementById('figma-next-label');

    const isEditMode = Boolean((document.getElementById('edit_original_no_spp')?.value || '').trim());
    const submitLabel = isEditMode ? 'Perbarui SPP' : 'Simpan SPP';

    if (tabNum === 1) {
        if (btnPrev) btnPrev.classList.add('hidden');
        if (btnNext) btnNext.classList.remove('hidden');
        if (nextLabel) nextLabel.innerText = 'Lanjut: Keuangan';
        if (btnSubmit) {
            btnSubmit.innerText = submitLabel;
            btnSubmit.className = 'px-4 py-2 border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs transition';
        }
    } else if (tabNum === 2) {
        if (btnPrev) btnPrev.classList.remove('hidden');
        if (btnNext) btnNext.classList.remove('hidden');
        if (nextLabel) nextLabel.innerText = 'Lanjut: Alur berkas';
        if (btnSubmit) {
            btnSubmit.innerText = submitLabel;
            btnSubmit.className = 'px-4 py-2 border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs transition';
        }
    } else if (tabNum === 3) {
        if (btnPrev) btnPrev.classList.remove('hidden');
        if (btnNext) btnNext.classList.remove('hidden');
        if (nextLabel) nextLabel.innerText = 'Lanjut: SP2D';
        if (btnSubmit) {
            btnSubmit.innerText = submitLabel;
            btnSubmit.className = 'px-4 py-2 border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs transition';
        }
    } else if (tabNum === 4) {
        // Tab 4 (Terakhir): Tombol Simpan jadi tombol aksi utama hijau (Persis Figma)
        if (btnPrev) btnPrev.classList.remove('hidden');
        if (btnNext) btnNext.classList.add('hidden');
        if (btnSubmit) {
            btnSubmit.innerText = submitLabel;
            btnSubmit.className = 'px-5 py-2 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-xl text-xs transition shadow-sm';
        }
    }
}

function navigateFigmaTab(direction) {
    const next = activeFigmaTab + direction;
    if (next >= 1 && next <= 4) {
        setFigmaTab(next);
    }
}

function getLocalTodayDate() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

// Data tahun gagal dimuat (mis. tab tahun belum ada): kosongkan angka agar tidak
// menampilkan angka tahun sebelumnya.
function resetDashboardNumbers() {
    allSPPRows = [];
    tampilkanInfoKontrak();
    refreshJenisSppFilter();
    renderDobelAlert([]);
    document.getElementById('table-pagination')?.classList.add('hidden');
    const zero = (el) => {
        if (!el) return;
        if (el._countRaf) cancelAnimationFrame(el._countRaf);
        el.innerText = '0';
    };
    ['kpi-ditolak-subtext', 'kpi-tertahan-subtext'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.innerText = '';
    });
    ['kpi-total-berkas', 'kpi-goals-count', 'kpi-process-count', 'kpi-ditolak-count', 'kpi-tertahan-count',
        'table-showing-count', 'table-total-count']
        .forEach(id => zero(document.getElementById(id)));
    highlightKpiCard('ditolak', false, ['border-2', 'border-red-500'], 'text-red-600');
    highlightKpiCard('tertahan', false, ['border-2', 'border-orange-400'], 'text-orange-600');
    [...Array.from({ length: 7 }, (_, i) => i + 1), 'sp2d'].forEach((k) => {
        const elCnt = document.getElementById(`pipe-count-${k}`);
        const elBar = document.getElementById(`pipe-tahap-${k}`);
        zero(elCnt);
        if (elBar) elBar.style.width = '0%';
    });
    try {
        zero(document.getElementById('doughnut-pct-center'));
        updateCapaianChart(0, 0, 0, 0);
    } catch (chartErr) {
        console.warn("Chart.js render error:", chartErr);
    }
    if (typeof updateFilterDrawerCounts === 'function') updateFilterDrawerCounts();
}

function hitungSisaFigma(showNotif = false) {
    const valK = document.getElementById('input_nilai_kontrak').value || '0';
    const valT = document.getElementById('input_nilai_tagihan').value || '0';

    const numK = parseCurrencyClient(valK);
    const numT = parseCurrencyClient(valT);
    // Nilai kontrak belum diisi: sisa dibiarkan kosong ("Rp 0" akan terbaca seolah kontraknya habis)
    if (numK <= 0) {
        const el = document.getElementById('input_sisa_kontrak');
        el.value = '';
        updateTerbilangHint(el);
        if (showNotif) showToast('Isi nilai kontrak dulu untuk menghitung sisa kontrak.', 'info');
        return;
    }

    const sisa = numK - numT;

    // Tagihan melebihi kontrak: tampilkan minus berwarna merah, jangan disamarkan jadi Rp 0
    const formatted = (sisa < 0 ? '-Rp ' : 'Rp ') + Math.abs(sisa).toLocaleString('id-ID');
    const sisaEl = document.getElementById('input_sisa_kontrak');
    sisaEl.value = formatted;
    updateTerbilangHint(sisaEl);
    sisaEl.classList.toggle('text-rose-600', sisa < 0);
    sisaEl.classList.toggle('text-slate-800', sisa >= 0);

    if (showNotif) {
        showToast(sisa < 0
            ? 'Nilai tagihan melebihi nilai kontrak. Periksa kembali nilainya.'
            : `Sisa kontrak terhitung: ${formatted}`, sisa < 0 ? 'error' : 'info');
    }
}

// Wajib untuk berkas baru. Saat edit, kolom wajib hanya dicek bila kolomnya diubah (sama seperti server):
// data lama yang belum lengkap tidak boleh menghalangi perubahan kolom lain.
const SPP_REQUIRED_FIELDS = [
    { id: 'input_nama_supplier', label: 'Nama supplier / PT / CV', tab: 1 },
    { id: 'input_nomor_kontrak', label: 'Nomor kontrak', tab: 1 },
];
// Boleh menyusul, tapi wajib terisi sebelum berkas ditandai SP2D (cermin SppRules::KOLOM_MENYUSUL)
const SPP_KOLOM_MENYUSUL = {
    nilai_kontrak: 'Nilai kontrak', nilai_tagihan: 'Nilai tagihan',
    jenis_alat: 'Jenis alat', unit: 'Jumlah unit', uraian: 'Uraian pembayaran',
};

const SPP_ERROR_CLASSES = ['border-rose-500', 'ring-2', 'ring-rose-100', 'bg-rose-50/40'];

function parseCurrencyClient(value) {
    if (typeof value === 'number') return Number.isFinite(value) ? value : 0;
    const text = String(value ?? '').trim();
    const raw = text.replace(/^-\s*/, '');
    // Seperti Rupiah::parse, jangan menebak nilai dengan membuang semua tanda baca.
    const num = SPP_CURRENCY_PATTERN.test(raw)
        ? Number(raw.replace(/^rp\.?\s*/i, '').replace(/[. ]/g, '').replace(',', '.'))
        : (/^\d+\.\d{1,2}$/.test(raw) ? Number(raw) : 0);
    return Number.isFinite(num) ? (text.startsWith('-') ? -num : num) : 0;
}

// ==========================================
// TERBILANG: nilai uang ditulis dengan huruf di bawah kolom isian (input ber-atribut data-terbilang)
// ==========================================
const TERBILANG_SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
const TERBILANG_SKALA = ['', 'ribu', 'juta', 'miliar', 'triliun'];

function terbilangRatusan(n) {
    if (n < 12) return TERBILANG_SATUAN[n];
    if (n < 20) return `${TERBILANG_SATUAN[n - 10]} belas`;
    if (n < 100) return `${TERBILANG_SATUAN[Math.floor(n / 10)]} puluh ${TERBILANG_SATUAN[n % 10]}`.trim();
    const ratus = Math.floor(n / 100) === 1 ? 'seratus' : `${TERBILANG_SATUAN[Math.floor(n / 100)]} ratus`;
    return `${ratus} ${terbilangRatusan(n % 100)}`.trim();
}

/** 1250000 → "satu juta dua ratus lima puluh ribu". Kosong bila di luar jangkauan (≥ 1.000 triliun). */
function terbilangBulat(n) {
    if (n === 0) return 'nol';
    if (!Number.isFinite(n) || n >= 1e15) return '';
    const parts = [];
    for (let i = 0; n > 0; i++, n = Math.floor(n / 1000)) {
        const grup = n % 1000;
        if (grup === 0) continue;
        parts.unshift(i === 1 && grup === 1 ? 'seribu' : `${terbilangRatusan(grup)} ${TERBILANG_SKALA[i]}`.trim());
    }
    return parts.join(' ');
}

function terbilangRupiah(value) {
    const nilai = Math.abs(parseCurrencyClient(value));
    const negatif = String(value || '').trim().startsWith('-');
    const bulat = Math.floor(nilai);
    const sen = Math.round((nilai - bulat) * 100);
    const teks = terbilangBulat(bulat);
    if (!teks) return '';
    return `${negatif ? 'minus ' : ''}${teks} rupiah${sen > 0 ? ` ${terbilangBulat(sen)} sen` : ''}`;
}

function updateTerbilangHint(input) {
    if (!input) return;
    let hint = input._terbilangHint;
    if (!hint) {
        hint = document.createElement('p');
        hint.className = 'text-[10.5px] leading-snug mt-1 italic';
        // Input di dalam baris flex (mis. sisa kontrak): taruh keterangan di bawah barisnya
        const anchor = input.parentElement && input.parentElement.classList.contains('flex') ? input.parentElement : input;
        anchor.insertAdjacentElement('afterend', hint);
        input._terbilangHint = hint;
    }

    const raw = String(input.value || '').trim();
    const angka = raw.replace(/^-/, '');
    if (raw === '' || parseCurrencyClient(angka) === 0 && !/\d/.test(angka)) {
        hint.textContent = '';
        hint.classList.add('hidden');
        return;
    }

    const valid = SPP_CURRENCY_PATTERN.test(angka);
    const teks = valid ? terbilangRupiah(raw) : '';
    hint.textContent = valid ? (teks || 'Nilai terlalu besar, periksa kembali.') : 'Bukan angka yang valid, contoh: Rp 1.500.000';
    hint.classList.toggle('text-slate-500', valid && Boolean(teks));
    hint.classList.toggle('text-amber-600', !valid || !teks);
    hint.classList.remove('hidden');
}

function refreshTerbilangHints(root = document) {
    root.querySelectorAll('input[data-terbilang]').forEach(updateTerbilangHint);
}

document.addEventListener('input', (e) => {
    if (e.target && e.target.matches && e.target.matches('input[data-terbilang]')) updateTerbilangHint(e.target);
});
// form.reset() mengosongkan nilai setelah event ini, jadi keterangan diperbarui sesudahnya
document.addEventListener('reset', (e) => setTimeout(() => refreshTerbilangHints(e.target), 0));

// Kolom yang ikut dicek aturan format & antar-kolom (field = name di form)
const SPP_RULE_FIELDS = {
    no_spp: 1, no_bap: 2, no_bast: 2, no_bapp: 2,
    jenis_alat: 1, unit: 1, uraian: 1, tgl_mulai: 1, tgl_selesai: 1, nomor_adendum: 1, tgl_adendum: 1,
    nilai_kontrak: 2, nilai_tagihan: 2, ppn: 2, pph: 2, denda: 2,
    no_sp2d: 4, tgl_sp2d: 4, nilai_sp2d: 4,
};
const SPP_CURRENCY_LABELS = {
    nilai_kontrak: 'Nilai kontrak', nilai_tagihan: 'Nilai tagihan', ppn: 'PPN',
    pph: 'PPH', denda: 'Denda', nilai_sp2d: 'Nilai SP2D',
};
// Sama dengan StoreSPPRequest::CURRENCY_PATTERN di server
const SPP_CURRENCY_PATTERN = /^(?:rp\.?\s*)?(?:\d+|\d{1,3}(?:\.\d{3})+|\d{1,3}(?: \d{3})+)(?:,\d{1,2})?$/i;

// Hanya kelompokkan ulang titik yang berasal dari format sebelumnya. Jangan
// mengubah tempelan yang salah format (mis. "1.500.00") menjadi angka lain.
function isiRupiah(el, value, event = null) {
    const raw = String(value ?? '');
    const hapus = event?.inputType?.startsWith('delete');
    const ketik = event?.inputType === 'insertText' && /^[\d,]+$/.test(event.data);
    const text = el._rupiahTerformat && (hapus || ketik) ? raw.replace(/\./g, '').trim() : raw.trim();
    // Pertahankan sen persis seperti yang diketik, termasuk koma sebelum digit pertama.
    el._rupiahTerformat = SPP_CURRENCY_PATTERN.test(text.endsWith(',') ? text + '0' : text);
    if (!el._rupiahTerformat) {
        const sisa = !text || (hapus && /^rp$/i.test(text)) ? '' : raw;
        if (el.value !== sisa) el.value = sisa;
        return;
    }
    const [bulat, sen] = text.replace(/^rp\.?\s*/i, '').split(',');
    const rupiah = BigInt(bulat.replace(/[. ]/g, '')).toLocaleString('id-ID');
    const formatted = 'Rp ' + rupiah + (sen === undefined ? '' : ',' + sen);
    if (el.value === formatted) return;

    // Hitung dari kanan supaya kursor tetap di dekat digit yang disunting.
    let kanan = event ? raw.slice(el.selectionStart).replace(/[^\d,]/g, '').length : 0;
    let pos = formatted.length;
    while (kanan > 0 && pos > 3) {
        if (/[\d,]/.test(formatted[--pos])) kanan--;
    }
    el.value = formatted;
    if (event) el.setSelectionRange(pos, pos);
}

// Saat menyunting nominal yang sudah diformat, lewati awalan Rp dan pemisah ribuan.
document.addEventListener('beforeinput', (e) => {
    const el = e.target;
    if (!el.matches?.('input[data-terbilang]') || el.readOnly || e.isComposing) return;
    const text = el.value;
    if (!el._rupiahTerformat || !text.startsWith('Rp ')) return;
    const start = el.selectionStart, end = el.selectionEnd;
    if (start < 3 && end < text.length) el.setSelectionRange(3, Math.max(3, end));
    if (start !== end) return;
    if (e.inputType === 'deleteContentBackward') {
        if (start <= 3) e.preventDefault();
        else if (text[start - 1] === '.') el.setSelectionRange(start - 2, start);
    } else if (e.inputType === 'deleteContentForward' && text[start] === '.') {
        el.setSelectionRange(start, start + 2);
    }
});

// Fase capture memastikan sisa kontrak, pajak, terbilang dan draf menerima angka yang sama.
document.addEventListener('input', (e) => {
    const el = e.target;
    if (!el.matches?.('input[data-terbilang]') || el.readOnly || e.isComposing) return;
    isiRupiah(el, el.value, e);
}, true);

function clearSppFieldErrors() {
    [...SPP_REQUIRED_FIELDS.map(f => f.id), ...Object.keys(SPP_RULE_FIELDS).map(k => `input_${k}`), 'input_catatan']
        .forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.classList.remove(...SPP_ERROR_CLASSES);
        });
}

function nomorKosong(nomor) {
    return /^(?:[-–—\s]*|n\s*\/\s*a)$/i.test(nomor.trim());
}

const PESAN_NOMOR_SP2D = 'Nomor SP2D wajib diisi dan tidak boleh hanya berupa tanda hubung atau N/A.';

/**
 * Aturan format & antar-kolom (cermin SppRules di server). Saat edit, aturan hanya dicek
 * bila salah satu kolomnya diubah, supaya data lama yang belum lengkap tidak menghalangi.
 * Mengembalikan daftar { field, message }.
 */
function collectSppRuleErrors(values, changedKeys) {
    const get = (k) => String(values[k] ?? '').trim();
    const touches = (keys) => changedKeys === null || keys.some(k => changedKeys.includes(k));
    const money = (k) => parseCurrencyClient(get(k));
    const errors = [];
    const add = (field, message) => {
        if (!errors.some(e => e.field === field)) errors.push({ field, message });
    };

    Object.entries(SPP_CURRENCY_LABELS).forEach(([k, label]) => {
        if (touches([k]) && get(k) !== '' && !SPP_CURRENCY_PATTERN.test(get(k))) {
            add(k, `${label} harus berupa angka, mis. Rp 1.500.000.`);
        }
    });
    ['nilai_kontrak', 'nilai_tagihan'].forEach((k) => {
        if (touches([k]) && get(k) !== '' && money(k) <= 0) add(k, `${SPP_KOLOM_MENYUSUL[k]} harus lebih besar dari Rp 0.`);
    });
    // Pengenal berkas: NO SPP, atau minimal salah satu No BAP / BAST / BAPP
    const nomor = Object.keys(SPP_NOMOR_BERKAS);
    if (touches(nomor)) {
        const kunci = nomor.find(k => get(k) !== '');
        if (!kunci) add('no_spp', 'Isi NO SPP, atau No BAP / BAST / BAPP bila NO SPP belum ada.');
        else if (nomorKosong(get(kunci))) {
            add(kunci, `Isi ${SPP_NOMOR_BERKAS[kunci]} dengan nomor sebenarnya atau kosongkan kolom ini.`);
        }
    }
    if (touches(['unit']) && get('unit') !== '' && !/^\d+$/.test(get('unit'))) {
        add('unit', 'Jumlah unit harus berupa angka bulat, mis. 30.');
    }

    if (touches(['nilai_kontrak', 'nilai_tagihan']) && get('nilai_kontrak') && get('nilai_tagihan')
        && money('nilai_tagihan') > money('nilai_kontrak')) {
        add('nilai_tagihan', 'Nilai tagihan tidak boleh melebihi nilai kontrak.');
    }

    const batasPajak = cekBatasPajak(values, changedKeys);
    if (batasPajak) add(batasPajak.field, batasPajak.message);

    const pencairan = ['no_sp2d', 'tgl_sp2d', 'nilai_sp2d'];
    if (get('ket').toUpperCase() === 'DITOLAK' && touches(['ket', ...pencairan])) {
        const terisi = pencairan.find(k => get(k) !== '');
        if (terisi) add(terisi, 'Berkas Ditolak masih berisi data SP2D. Periksa status atau kosongkan nomor, tanggal, dan nilai SP2D.');
    }
    if (get('ket').toUpperCase() === 'SP2D' && touches(['ket', ...pencairan])) {
        if (nomorKosong(get('no_sp2d'))) add('no_sp2d', PESAN_NOMOR_SP2D);
        if (!formatDateForInput(get('tgl_sp2d'))) add('tgl_sp2d', 'Status SP2D wajib disertai Tanggal SP2D yang valid.');
        if (!get('nilai_sp2d') || money('nilai_sp2d') <= 0) add('nilai_sp2d', 'Status SP2D wajib disertai Nilai SP2D lebih dari Rp 0.');
    }
    if (get('ket').toUpperCase() === 'SP2D') {
        Object.entries(SPP_KOLOM_MENYUSUL).forEach(([k, label]) => {
            const kosong = ['', '-'].includes(get(k)) || (k.startsWith('nilai_') && money(k) <= 0);
            if (kosong && touches(['ket', k])) add(k, `${label} wajib diisi sebelum berkas ditandai SP2D.`);
        });
    }
    if (touches(['nilai_sp2d', 'nilai_tagihan']) && get('nilai_sp2d') && get('nilai_tagihan')
        && money('nilai_sp2d') > money('nilai_tagihan')) {
        add('nilai_sp2d', 'Nilai SP2D tidak boleh melebihi nilai tagihan.');
    }

    // Kotak tanggal mengirim format yyyy-mm-dd, jadi bisa dibandingkan langsung sebagai teks
    const isoDate = /^\d{4}-\d{2}-\d{2}$/;
    if (touches(['tgl_mulai', 'tgl_selesai']) && isoDate.test(get('tgl_mulai')) && isoDate.test(get('tgl_selesai'))
        && get('tgl_selesai') < get('tgl_mulai')) {
        add('tgl_selesai', 'Tanggal selesai kontrak tidak boleh sebelum tanggal mulai.');
    }

    if (touches(['nomor_adendum', 'tgl_adendum'])) {
        if (get('nomor_adendum') && !get('tgl_adendum')) add('tgl_adendum', 'Tanggal adendum wajib diisi jika ada nomor adendum.');
        else if (get('tgl_adendum') && !get('nomor_adendum')) add('nomor_adendum', 'Nomor adendum wajib diisi jika ada tanggal adendum.');
    }

    return errors;
}

// Satu kontrak bisa punya beberapa termin. Informasi ini tidak ikut memblokir Simpan.
function tampilkanInfoKontrak() {
    const info = document.getElementById('info-kontrak-dipakai');
    if (!info) return;
    // Sama dengan SppKey::normalKontrak(). Tanda hubung dan nol di depan tetap bermakna.
    const normal = value => String(value ?? '').replace(/\s+/g, '').toUpperCase();
    const nomor = normal(document.getElementById('input_nomor_kontrak')?.value);
    const sendiri = findRowByKey(document.getElementById('edit_original_no_spp')?.value);
    const cocok = !nomor || nomor === '-' ? [] :
        allSPPRows.filter(row => row !== sendiri && normal(row.nomor_kontrak) === nomor);
    info.hidden = !cocok.length;
    if (info.hidden) {
        info.textContent = '';
        return;
    }

    // Cocokkan juga nama resmi dari rekap agar variasi seperti PT. MAJU dan MAJU dikenali.
    const nama = value => masterSearchText(value).replace(/^pt | pt$/g, '');
    const dipilih = nama(document.getElementById('input_nama_supplier')?.value);
    const resmi = dipilih && allSPPRows.find(row => row._nama_pt && nama(row.nama_supplier) === dipilih)?._nama_pt;
    const pilihan = nama(resmi) || dipilih;
    const berbeda = pilihan && cocok.find(row =>
        nama(row.nama_supplier) && nama(row._nama_pt || row.nama_supplier) !== pilihan);
    const kosong = cocok.find(row => !nama(row.nama_supplier));
    let warna = 'bg-slate-100 text-slate-700';
    let pesan;
    if (berbeda) {
        warna = 'bg-amber-50 text-amber-800';
        pesan = `Penyedia berbeda. Nomor ini juga dipakai oleh ${berbeda.nama_supplier} di baris ${berbeda._row_index}. Jika sudah benar, Anda tetap bisa menyimpan.`;
    } else if (kosong) {
        pesan = `Nomor ini sudah dipakai di baris ${kosong._row_index}. Nama penyedia di baris itu masih kosong.`;
    } else if (!pilihan) {
        pesan = `Nomor ini sudah dipakai pada ${cocok.length} berkas. Pilih penyedia untuk membandingkan.`;
    } else {
        warna = 'bg-emerald-50 text-emerald-800';
        const baris = cocok.length <= 3 ? ` (baris ${daftarBaris(cocok.map(row => row._row_index))})` : '';
        pesan = `Ada ${cocok.length} berkas dengan nomor dan penyedia yang sama${baris}. Jika ini termin lain, silakan simpan.`;
    }
    info.className = `mt-1.5 rounded-lg px-2.5 py-2 text-[11px] font-medium leading-relaxed break-words ${warna}`;
    if (info.textContent !== pesan) info.textContent = pesan;
}

document.addEventListener('input', e => {
    if (e.target.id === 'input_nomor_kontrak') tampilkanInfoKontrak();
});
document.addEventListener('change', e => {
    if (e.target.id === 'input_nama_supplier') tampilkanInfoKontrak();
});

// ===== Nomor berkas yang sudah dipakai: diperingatkan saat diketik, tidak bisa disimpan =====
const SPP_NOMOR_BERKAS = { no_spp: 'NO SPP', no_bap: 'No BAP', no_bast: 'No BAST', no_bapp: 'No BAPP' };

// Sama dengan SppKey::normalNoSpp() dan SppKey::normalizeBa() di server
function normalNomorBerkas(field, value) {
    const s = String(value || '').toLowerCase();
    return field === 'no_spp' ? s.replace(/\s+/g, '').replace(/^0+(?=.)/, '') : s.replace(/\s+/g, ' ').trim();
}

/** Cermin keyConflict() & berkasMenungguNoSpp() di server. Mengembalikan daftar { field, message }. */
function cekNomorDipakai() {
    const nilai = (f) => (document.getElementById(`input_${f}`)?.value || '').trim();
    const fields = Object.keys(SPP_NOMOR_BERKAS);
    const refEdit = (document.getElementById('edit_original_no_spp')?.value || '').trim();
    const sendiri = refEdit ? findRowByKey(refEdit) : null;
    if (refEdit && !sendiri) return []; // barisnya berubah sejak form dibuka: server yang memeriksa
    // Nomor pengenal berkas ini: yang pertama terisi (NO SPP, BAP, BAST, BAPP)
    const pengenal = fields.find((f) => nilai(f) !== '');
    if (!pengenal) return [];
    if (sendiri && fields.every((f) => normalNomorBerkas(f, nilai(f)) === normalNomorBerkas(f, sendiri[f]))) return [];

    const hasil = [];
    fields.forEach((f) => {
        const dicari = normalNomorBerkas(f, nilai(f));
        if (!dicari) return;
        const sama = allSPPRows.find((r) => {
            if (r === sendiri || normalNomorBerkas(f, r[f]) !== dicari) return false;
            if (f === pengenal) return true;
            // Nomor BA pengenal berkas yang belum punya NO SPP: berkas yang sama, tinggal dilengkapi
            return !sendiri && fields.find((k) => String(r[k] || '').trim() !== '') === f;
        });
        if (!sama) return;
        const tanpaSpp = !String(sama.no_spp || '').trim();
        hasil.push({
            field: f,
            message: `${SPP_NOMOR_BERKAS[f]} ini telah dipakai berkas di baris ${sama._row_index} (${sama.nama_supplier || 'tanpa nama PT'}). `
                + (tanpaSpp ? 'Lengkapi berkas itu lewat tombol Ubah.' : 'Gunakan nomor lain, atau ubah berkas yang sudah ada.'),
        });
    });
    return hasil;
}

function tampilkanNomorDipakai() {
    const hasil = cekNomorDipakai();
    Object.keys(SPP_NOMOR_BERKAS).forEach((f) => {
        const el = document.getElementById(`input_${f}`);
        if (!el) return;
        const pesan = hasil.find((h) => h.field === f)?.message || '';
        let info = document.getElementById(`nomor-dipakai-${f}`);
        if (!info) {
            info = document.createElement('p');
            info.id = `nomor-dipakai-${f}`;
            info.className = 'hidden mt-1 text-[11px] font-semibold text-rose-600';
            info.setAttribute('role', 'alert');
            el.insertAdjacentElement('afterend', info);
        }
        if (info.textContent !== pesan) info.textContent = pesan;
        info.classList.toggle('hidden', !pesan);
        if (pesan) {
            el.classList.add(...SPP_ERROR_CLASSES);
            el.dataset.nomorDipakai = '1';
        } else if (el.dataset.nomorDipakai) {
            el.classList.remove(...SPP_ERROR_CLASSES);
            delete el.dataset.nomorDipakai;
        }
    });
    return hasil;
}

document.addEventListener('input', (e) => {
    if (e.target?.form?.id === 'form-figma-spp' && e.target.name in SPP_NOMOR_BERKAS) tampilkanNomorDipakai();
});

function validateFigmaSppForm() {
    clearSppFieldErrors();
    const nomorDipakai = tampilkanNomorDipakai();
    if (nomorDipakai.length > 0) {
        const { field } = nomorDipakai[0];
        setFigmaTab(SPP_RULE_FIELDS[field]);
        setTimeout(() => document.getElementById(`input_${field}`)?.focus(), 80);
        showToast(nomorDipakai.map((n) => n.message).join(' '), 'error');
        return false;
    }
    const invalidFields = [];

    const isEditForm = Boolean((document.getElementById('edit_original_no_spp')?.value || '').trim());
    SPP_REQUIRED_FIELDS.forEach((field) => {
        const el = document.getElementById(field.id);
        if (!el) return;
        if (isEditForm && (el.value || '') === ((editInitialValues || {})[el.name] ?? '')) return;

        if ((el.value || '').trim() === '') {
            invalidFields.push({ ...field, el });
            el.classList.add(...SPP_ERROR_CLASSES);
            if (!el._clearValidationBound) {
                el.addEventListener('input', () => {
                    el.classList.remove(...SPP_ERROR_CLASSES);
                });
                el._clearValidationBound = true;
            }
        }
    });

    if (invalidFields.length > 0) {
        const firstInvalid = invalidFields[0];
        setFigmaTab(firstInvalid.tab);
        setTimeout(() => firstInvalid.el.focus(), 80);

        const missingLabels = invalidFields.map(f => f.label).join(', ');
        showToast(`Lengkapi data penting yang belum terisi: ${missingLabels}`, 'error');
        return false;
    }

    // Aturan format & antar-kolom
    const form = document.getElementById('form-figma-spp');
    const values = collectSppFormValues(form);
    const isEdit = Boolean((document.getElementById('edit_original_no_spp')?.value || '').trim());
    const changedKeys = isEdit
        ? Object.keys(values).filter(k => values[k] !== ((editInitialValues || {})[k] ?? ''))
        : null;
    const ruleErrors = collectSppRuleErrors(values, changedKeys);
    const pajak = hitungPajakSpp(values);
    if (pajak.error && !ruleErrors.some(e => e.field === pajak.field)) {
        ruleErrors.push({ field: pajak.field, message: pajak.error });
    }

    if (ruleErrors.length > 0) {
        ruleErrors.forEach(({ field }) => {
            const el = document.getElementById(`input_${field}`);
            if (!el) return;
            el.classList.add(...SPP_ERROR_CLASSES);
            el.addEventListener('input', () => el.classList.remove(...SPP_ERROR_CLASSES), { once: true });
        });
        const first = ruleErrors[0];
        setFigmaTab(SPP_RULE_FIELDS[first.field] || 1);
        setTimeout(() => document.getElementById(`input_${first.field}`)?.focus(), 80);
        showToast(ruleErrors.map(e => e.message).join(' '), 'error');
        return false;
    }

    return true;
}

// Tambah, Ubah, dan SP2D Cepat memakai konfirmasi yang sama. Kirim ulang hanya sekali.
async function kirimPembayaran(url, method, data) {
    const kirim = body => apiFetchJson(url, {
        method,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    });
    const result = await kirim(data);
    if (!result?.perlu_konfirmasi || result.success) return result;
    const daftar = (result.peringatan || []).map(p => `• ${p}`).join('\n');
    const tanya = method === 'POST' && url === '/api/spp' ? 'Tetap simpan sebagai berkas baru?' : 'Tetap simpan perubahan?';
    if (!confirm(`${result.message}\n\n${daftar}\n\n${tanya}`)) {
        showToast('Belum disimpan. Silakan periksa kembali isian.', 'info');
        return null;
    }
    return kirim({ ...data, abaikan_peringatan: true });
}

// Submit Form ke Google Sheets (Tambah & Ubah)
async function handleFigmaSubmit(e) {
    e.preventDefault();
    if (sppSavePending) return;
    if (!isEditorUser()) {
        showToast("Akun Read Only tidak dapat mengubah data.", "error");
        return;
    }

    const form = document.getElementById('form-figma-spp');
    if (form.querySelector('[id^="master-add-save-"]:disabled')) {
        showToast('Tunggu sampai pilihan baru selesai ditambahkan.', 'info');
        return;
    }

    // Nomor lama tidak boleh memicu perubahan status saat hanya memasang PDF atau mengedit kolom lain.
    const ketSelect = document.getElementById('input_ket');
    const noSp2dVal = (document.getElementById('input_no_sp2d')?.value || '').trim();
    const nomorBaru = !isSppEditMode() || noSp2dVal !== String(editInitialValues?.no_sp2d ?? '').trim();
    if (nomorBaru && ketSelect && !nomorKosong(noSp2dVal) && ketSelect.value === '') {
        if (confirm(`Nomor SP2D sudah diisi (${noSp2dVal}), tapi status masih "Dalam proses".\n\nUbah status menjadi SP2D sekarang?\n(Pilih Batal untuk menyimpan tanpa mengubah status.)`)) {
            ketSelect.value = 'SP2D';
        }
    }

    if (document.getElementById('input_nilai_sp2d')?.dataset.dariEstimasi === '1') perbaruiNetto();
    if (window.pdfSpp && !window.pdfSpp.form.validasi()) return;
    if (!validateFigmaSppForm()) {
        return;
    }

    // Status Ditolak wajib disertai alasan di kolom Catatan
    const ketEl = document.getElementById('input_ket');
    const catatanEl = document.getElementById('input_catatan');
    if (ketEl && catatanEl && ketEl.value.toUpperCase() === 'DITOLAK' && !catatanEl.value.trim()) {
        setFigmaTab(4);
        catatanEl.classList.add(...SPP_ERROR_CLASSES);
        catatanEl.addEventListener('input', () => catatanEl.classList.remove(...SPP_ERROR_CLASSES), { once: true });
        setTimeout(() => catatanEl.focus(), 80);
        showToast('Status Ditolak wajib disertai alasan penolakan di kolom Catatan.', 'error');
        return;
    }

    const editOriginalNoSpp = (document.getElementById('edit_original_no_spp')?.value || '').trim();
    const isEditMode = Boolean(editOriginalNoSpp);

    if (!isEditMode && !document.getElementById('input_sisa_kontrak').value) {
        hitungSisaFigma();
    }
    const values = collectSppFormValues(form);
    const data = { year: currentYear };
    let hanyaPdf = false;

    if (isEditMode) {
        // Hanya kirim kolom yang diubah agar teks dan format tanggal lama tetap utuh.
        const initial = editInitialValues || {};
        Object.keys(values).forEach((key) => {
            if (values[key] !== (initial[key] ?? '')) data[key] = values[key];
        });
        pisahkanPilihanPajak(data, values);
        hanyaPdf = Object.keys(data).length === 1 && window.pdfSpp?.form.pending;
        if (Object.keys(data).length === 1 && !hanyaPdf) {
            showToast('Tidak ada perubahan yang perlu disimpan.', 'info');
            closeModalTambahSPP();
            return;
        }
    } else {
        Object.assign(data, values);
        pisahkanPilihanPajak(data, values);
    }

    const submitted = isEditMode ? null : saveSppDraftNow(values);
    const modal = document.getElementById('modal-tambah-spp');
    const card = modal.querySelector('.modal-card');
    const submitBtn = document.getElementById('figma-btn-submit');
    const origSubmitText = submitBtn ? submitBtn.innerText : '';
    sppSavePending = true;
    card.inert = true;
    modal.ariaBusy = 'true';
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerText = 'Menyimpan...';
    }

    try {
        const target = isEditMode ? refTarget(editOriginalNoSpp, 'modal-tambah-spp') : null;
        if (target) Object.assign(data, target.extra);
        const url = isEditMode
            ? `/api/spp/${target.path}`
            : '/api/spp';
        const method = isEditMode ? 'PUT' : 'POST';

        const result = hanyaPdf
            ? { success: true, message: 'Lampiran SPP berhasil disimpan.' }
            : await kirimPembayaran(url, method, data);
        if (!result) return;
        if (result.success) {
            const pdfOk = await window.pdfSpp?.form.setelahSimpan();
            if (pdfOk === false) showToast('SPP tersimpan. Coba lagi untuk lampiran PDF di atas tabel.', 'error');
            else if (pdfOk?.peringatan) showToast(pdfOk.peringatan, 'info');
            else showToast(result.message || (isEditMode ? "Berkas SPP berhasil diperbarui!" : "Berkas SPP berhasil disimpan!"), "success");
            if (submitted) clearSppDraft(submitted);
            sppFormBaseline = null;
            form.reset();
            clearSppFieldErrors();
            const hiddenOriginal = document.getElementById('edit_original_no_spp');
            if (hiddenOriginal) hiddenOriginal.value = '';
            closeModalTambahSPP();
            loadDashboardData(currentYear, { quiet: true });
        } else {
            if (!konflikSpp(result, 'modal-tambah-spp', target)) showToast(result.message || "Gagal menyimpan berkas.", "error");
        }
    } catch (err) {
        showToast("Terjadi kesalahan: " + err.message, "error");
    } finally {
        sppSavePending = false;
        card.inert = false;
        modal.ariaBusy = 'false';
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerText = origSubmitText || (isEditMode ? 'Perbarui SPP' : 'Simpan SPP');
        }
    }
}

// ==========================================
// 5. MODAL DETAIL BERKAS
// ==========================================
let currentDetailKontrak = '';
let currentDetailNoSpp = '';

function openModalDetailSPP(noSpp, preserveQuickDate = false) {
    const row = findRowByKey(noSpp);
    if (!row) {
        showToast("Data berkas tidak ditemukan", "error");
        return;
    }

    currentDetailKontrak = row.nomor_kontrak || '';
    currentDetailNoSpp = rowRef(row);
    if (!preserveQuickDate) window.pdfSpp?.detail.buka(row);
    catatVersiSpp(document.getElementById('modal-detail-spp'), row);

    // Title & Subtitle
    document.getElementById('detail-title-spp').innerText = `SPP #${rowKeyLabel(row)}`;
    document.getElementById('detail-subtitle-supplier').innerText = `${row.nama_supplier || 'Tanpa Supplier'} • ${teksAlatUnit(row)}`;

    // Status Badge
    const isSP2D = (row.ket || '').trim().toUpperCase() === 'SP2D';
    const isDitolak = (row.ket || '').trim().toLowerCase() === 'ditolak';
    const badgeEl = document.getElementById('detail-badge-status');

    if (isSP2D) {
        badgeEl.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200';
        badgeEl.innerText = 'SP2D Terbit';
    } else if (isDitolak) {
        badgeEl.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
        badgeEl.innerText = 'Ditolak';
    } else {
        badgeEl.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200';
        badgeEl.innerText = 'Dalam Proses';
    }

    // Informasi Kontrak
    document.getElementById('detail-supplier').innerText = row.nama_supplier || '-';
    document.getElementById('detail-kontrak').innerText = row.nomor_kontrak || '-';
    document.getElementById('detail-alat').innerText = teksAlatUnit(row);
    
    let masaKontrak = '-';
    if (row.tgl_mulai || row.tgl_selesai) {
        masaKontrak = `${tanggalDetail(row.tgl_mulai) || '?'} s/d ${tanggalDetail(row.tgl_selesai) || '?'}`;
    }
    document.getElementById('detail-masa-kontrak').innerText = masaKontrak;
    document.getElementById('detail-uraian').innerText = row.uraian || 'Tidak ada uraian pembayaran.';
    renderDetailCatatan(row);
    renderDetailDobel(row);
    renderDetailBelumLengkap(row);

    document.getElementById('detail-sumber').innerText = row.sumber || '-';
    document.getElementById('detail-kode-mak').innerText = row.kode_mak || '-';

    // Kolom lain dari spreadsheet; yang kosong ditampilkan "-" berwarna pudar.
    // Warna aslinya ditukar, bukan ditumpuk: dua kelas warna sekaligus membuat hasilnya bergantung
    // urutan aturan di CSS (di public/css/app.css text-slate-300 kalah dari text-slate-800).
    const setDetailText = (id, value, kosong = '-') => {
        const el = document.getElementById(id);
        if (!el) return;
        const text = String(value ?? '').trim();
        const pudar = kosong === '-' ? 'text-slate-300' : 'text-slate-500';
        el.innerText = text || kosong;
        if (el.dataset.warnaAsli === undefined) {
            el.dataset.warnaAsli = [...el.classList].find(c => /^text-(slate-\d+|\[#\w+\])$/.test(c) && c !== 'text-slate-300') || '';
        }
        if (el.dataset.warnaAsli) el.classList.toggle(el.dataset.warnaAsli, Boolean(text));
        el.classList.toggle(pudar, !text);
    };

    // Keuangan & Pajak
    setDetailText('detail-nilai-kontrak', teksNilaiPositif(row.nilai_kontrak), 'Belum diisi');
    setDetailText('detail-nilai-sp2d', isSP2D ? teksNilaiPositif(row.nilai_sp2d) : '', isSP2D ? 'Belum diisi' : 'Belum SP2D');
    setDetailText('detail-sisa-kontrak', teksNilai(row.sisa_kontrak), 'Belum diisi');
    setDetailText('detail-ppn', teksNilai(row.ppn), 'Belum diisi');
    setDetailText('detail-pph', teksNilai(row.pph), 'Belum diisi');
    setDetailText('detail-nilai-tagihan', teksNilaiPositif(row.nilai_tagihan), 'Belum diisi');
    setDetailText('detail-denda', teksNilai(row.denda));
    setDetailText('detail-jenis-spp', jenisSppBaku(row.jenis_spp));
    setDetailText('detail-no-bap', row.no_bap);
    setDetailText('detail-no-bast', row.no_bast);
    setDetailText('detail-no-bapp', row.no_bapp);
    setDetailText('detail-tgl-spp', tanggalDetail(row.tgl_spp));
    setDetailText('detail-tgl-spm', tanggalDetail(row.tgl_spm));
    setDetailText('detail-no-urut', row.no_urut);
    const adendum = [row.nomor_adendum, tanggalDetail(row.tgl_adendum)].map(v => String(v ?? '').trim()).filter(Boolean).join(' • ');
    setDetailText('detail-adendum', adendum || '');
    if (!adendum) document.getElementById('detail-adendum').innerText = 'Tidak ada';

    // 7 Tahap Alur Berkas
    const milestones = [
        { num: 1, key: 'tgl_masuk_berkas', name: 'Masuk berkas', desc: 'Tagihan diterima di bagian keuangan', date: row.tgl_masuk_berkas },
        { num: 2, key: 'cek_kelengkapan', name: 'Cek kelengkapan', desc: 'Berkas diverifikasi lengkap', date: row.cek_kelengkapan },
        { num: 3, key: 'buat_spp', name: 'Buat SPP', desc: 'SPP dibuat pada aplikasi keuangan', date: row.buat_spp },
        { num: 4, key: 'ktu_ttd_ppk', name: 'KTU – TTD PPK', desc: 'Diajukan dan ditandatangani PPK', date: row.ktu_ttd_ppk },
        { num: 5, key: 'berkas_kembali', name: 'Berkas kembali / rapikan', desc: 'Berkas kembali dari PPK untuk arsip', date: row.berkas_kembali },
        { num: 6, key: 'otp_ppk', name: 'OTP PPK', desc: 'Pengesahan OTP PPK di SAKTI', date: row.otp_ppk },
        { num: 7, key: 'ke_spm', name: 'Diajukan ke SPM', desc: 'Berkas diserahkan ke pengujian SPM', date: row.ke_spm },
    ];

    document.getElementById('detail-progres-text').innerText = `Tahap ${tahapBerkas(row)} dari 7`;

    const canEdit = isEditorUser();
    let mHtml = '';
    milestones.forEach((m) => {
        const raw = String(m.date ?? '').trim();
        const isoValue = formatDateForInput(raw);
        // Tahap 1 selalu selesai: berkas yang tercatat pasti sudah masuk
        const isDone = Boolean(raw) || isSP2D || m.num === 1;
        const tanpaTanggal = m.num === 1 && !raw && !isSP2D;

        let actionCol;
        if (canEdit) {
            // Tanggal teks di sheet yang tidak bisa dibaca kotak tanggal (mis. "18 April") tetap
            // ditampilkan di sampingnya, dan tidak ikut terkirim kecuali kotaknya diubah.
            actionCol = `
                <div class="flex flex-col sm:items-end gap-1.5 min-w-0 sm:max-w-xs">
                    ${tanpaTanggal ? '<span data-tanpa-tanggal class="text-[10px] text-slate-500">Tanggal belum dicatat</span>' : ''}
                    ${raw && !isoValue ? `<span data-tanggal-lama class="text-[11px] text-amber-800 break-words">Tanggal “${escapeHtml(raw)}” tidak terbaca</span>` : ''}
                    <input type="date" aria-label="Tanggal ${m.name}" data-stage="${m.key}" data-initial="${isoValue}" value="${isoValue}"
                        oninput="onDetailMilestoneInput(this)"
                        class="w-full sm:w-auto min-w-0 px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-[#0e5935] bg-white">
                </div>
            `;
        } else if (raw && !isoValue) {
            actionCol = `<span class="text-[11px] text-amber-800 break-words">${escapeHtml(tanggalDetail(raw))}</span>`;
        } else if (raw) {
            actionCol = `<span class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-semibold text-[10px] border border-emerald-200"><i class="fa-regular fa-calendar-check text-[9px]"></i><span>${escapeHtml(raw)}</span></span>`;
        } else if (isSP2D) {
            actionCol = '<span class="text-[10px] text-emerald-600 font-semibold">Selesai</span>';
        } else if (tanpaTanggal) {
            actionCol = '<span class="text-[10px] text-slate-500">Tanggal belum dicatat</span>';
        } else {
            actionCol = '<span class="text-[10px] text-slate-400">Belum selesai</span>';
        }

        mHtml += `
            <div data-milestone-row class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-2.5 rounded-lg bg-white border border-slate-100">
                <div class="flex items-center space-x-2.5 min-w-0">
                    ${milestoneIcon(m.num, isDone)}
                    <div class="min-w-0">
                        <span class="font-bold text-slate-800 text-xs">${m.name}</span>
                        <span class="text-[10px] text-slate-400 block sm:inline sm:ml-2">${m.desc}</span>
                    </div>
                </div>
                <div class="min-w-0 sm:max-w-xs">${actionCol}</div>
            </div>
        `;
    });
    document.getElementById('detail-milestone-list').innerHTML = mHtml;
    detailMilestoneIsSp2d = isSP2D;
    updateDetailMilestoneState();

    // Seksi SP2D vs Aksi Cepat SP2D
    const nilaiSp2dTerisi = teksNilaiPositif(row.nilai_sp2d);
    const seksiSp2d = document.getElementById('detail-seksi-sp2d');
    const quickSp2d = document.getElementById('detail-quick-sp2d');
    if (isSP2D) {
        if (seksiSp2d) seksiSp2d.classList.remove('hidden');
        if (quickSp2d) quickSp2d.classList.add('hidden');
        document.getElementById('detail-sp2d-nomor').innerText = row.no_sp2d || '-';
        document.getElementById('detail-sp2d-tanggal').innerText = tanggalDetail(row.tgl_sp2d) || '-';
        document.getElementById('detail-sp2d-nilai').innerText = nilaiSp2dTerisi || 'Belum diisi, tidak masuk total SP2D';
    } else {
        if (seksiSp2d) seksiSp2d.classList.add('hidden');
        if (quickSp2d) {
            if (isEditorUser() && !isDitolak && rowKey(row)) {
                quickSp2d.classList.remove('hidden');
                siapkanSp2dCepat(row, preserveQuickDate);
            } else {
                quickSp2d.classList.add('hidden');
            }
        }
    }

    // Tampilkan modal dengan transisi halus
    openSmoothModal(document.getElementById('modal-detail-spp'));
}

let isMilestoneUpdating = false;

function kunciDetailSpp(sibuk) {
    isMilestoneUpdating = sibuk;
    const modal = document.getElementById('modal-detail-spp');
    const card = modal?.querySelector('.modal-card');
    if (card) card.inert = sibuk;
    if (modal) modal.ariaBusy = String(sibuk);
    updateDetailMilestoneState();
}

let detailMilestoneIsSp2d = false;

function milestoneIcon(num, isDone) {
    return isDone
        ? '<span class="milestone-icon w-5 h-5 rounded-full bg-emerald-600 text-white flex items-center justify-center text-[10px] shrink-0"><i class="fa-solid fa-check"></i></span>'
        : `<span class="milestone-icon w-5 h-5 rounded-full bg-slate-200 text-slate-500 flex items-center justify-center text-[10px] font-bold shrink-0">${num}</span>`;
}

function getChangedDetailMilestones() {
    const changes = {};
    document.querySelectorAll('#detail-milestone-list input[data-stage]').forEach((el) => {
        if ((el.value || '') !== (el.dataset.initial || '')) changes[el.dataset.stage] = el.value || '';
    });
    return changes;
}

// Ikon centang ikut berubah saat tanggal diisi/dikosongkan, dan tombol Simpan aktif bila ada perubahan
function onDetailMilestoneInput(el) {
    const row = el.closest('[data-milestone-row]');
    const icon = row?.querySelector('.milestone-icon');
    if (icon) {
        const num = Array.from(document.querySelectorAll('#detail-milestone-list input[data-stage]')).indexOf(el) + 1;
        const hasText = row.querySelector('[data-tanggal-lama]') && !el.dataset.initial && !el.value;
        icon.outerHTML = milestoneIcon(num, num === 1 || Boolean(el.value) || hasText || detailMilestoneIsSp2d);
    }
    row?.querySelector('[data-tanpa-tanggal]')?.classList.toggle('hidden', Boolean(el.value));
    row?.querySelector('[data-tanggal-lama]')?.classList.toggle('hidden', Boolean(el.value));
    updateDetailMilestoneState();
}

function updateDetailMilestoneState() {
    const count = Object.keys(getChangedDetailMilestones()).length;
    const btn = document.getElementById('btn-save-milestones');
    const hint = document.getElementById('detail-milestone-hint');
    if (btn) btn.disabled = count === 0 || isMilestoneUpdating;
    if (hint) {
        hint.innerText = count === 0 ? 'Belum ada perubahan' : `${count} tahap diubah, belum disimpan`;
        hint.classList.toggle('text-amber-600', count > 0);
        hint.classList.toggle('font-semibold', count > 0);
        hint.classList.toggle('text-slate-400', count === 0);
    }
}

// Buka kembali hanya baris yang dikonfirmasi server sesudah penyimpanan.
async function muatDetailSetelahSimpan(ref, sidikTersimpan) {
    await loadDashboardData(currentYear, { quiet: true });
    const modal = document.getElementById('modal-detail-spp');
    if (!modal || modal.classList.contains('hidden') || currentDetailNoSpp !== ref) return;
    const refBaru = refreshRef(ref);
    // Jangan pasangkan isian SP2D Cepat dengan baris lain atau perubahan berikutnya.
    if (!sidikTersimpan || findRowByKey(refBaru)?._sidik !== sidikTersimpan) {
        tampilkanKonflikSpp(modal, 'Perubahan tersimpan, tetapi data terbaru perlu diperiksa. Salin isian yang diperlukan.');
        return;
    }
    openModalDetailSPP(refBaru, true);
}

async function saveDetailMilestones() {
    if (!isEditorUser() || !currentDetailNoSpp || isMilestoneUpdating) return;
    const changes = getChangedDetailMilestones();
    if (Object.keys(changes).length === 0) return;

    const btn = document.getElementById('btn-save-milestones');
    const originalHtml = btn ? btn.innerHTML : '';
    kunciDetailSpp(true);
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i><span>Menyimpan...</span>';
    }
    const activeNoSpp = currentDetailNoSpp;

    try {
        showToast("Menyimpan tahapan berkas ke Google Sheets...", "info");
        const target = refTarget(activeNoSpp, 'modal-detail-spp');
        const result = await apiFetchJson(`/api/spp/${target.path}`, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ year: currentYear, ...changes, ...target.extra })
        });
        if (!result) return;
        if (result.success) {
            showToast("Tahapan berkas berhasil disimpan.", "success");
            await muatDetailSetelahSimpan(activeNoSpp, result.sidik_tersimpan);
        } else {
            if (!konflikSpp(result, 'modal-detail-spp', target)) showToast(result.message || "Gagal menyimpan tahapan.", "error");
        }
    } catch (err) {
        showToast("Terjadi kesalahan: " + err.message, "error");
    } finally {
        kunciDetailSpp(false);
        if (btn) btn.innerHTML = originalHtml;
    }
}
const KOLOM_SP2D_CEPAT = ['quick-sp2d-nomor', 'quick-sp2d-tanggal', 'quick-sp2d-nilai'];

function siapkanSp2dCepat(row, pertahankanIsian = false) {
    if (!pertahankanIsian) {
        setInputValue('quick-sp2d-nomor', row.no_sp2d || '');
        isiTanggalSheet(document.getElementById('quick-sp2d-tanggal'), row.tgl_sp2d);
        setInputValue('quick-sp2d-nilai', teksNilaiPositif(row.nilai_sp2d));
        delete document.getElementById('quick-sp2d-nilai').dataset.dariEstimasi;
        KOLOM_SP2D_CEPAT.forEach(id => {
            const field = document.getElementById(id);
            field.dataset.initial = field.value;
            field.classList.remove(...SPP_ERROR_CLASSES);
        });
    }
    tampilkanEstimasiSp2d(row, true);
}

async function quickMarkSP2D() {
    if (!isEditorUser() || !currentDetailNoSpp || isMilestoneUpdating) return;
    if (Object.keys(getChangedDetailMilestones()).length) {
        showToast('Simpan perubahan tahapan dulu sebelum menandai SP2D terbit.', 'info');
        return;
    }

    const noSp2d = (document.getElementById('quick-sp2d-nomor')?.value || '').trim();
    const tglSp2d = (document.getElementById('quick-sp2d-tanggal')?.value || '').trim();
    const nilaiSp2d = (document.getElementById('quick-sp2d-nilai')?.value || '').trim();

    // Nomor, tanggal, dan nilai SP2D wajib diisi; nilai tidak boleh melebihi tagihan
    const detailRow = findRowByKey(currentDetailNoSpp) || {};
    const batasPajak = cekBatasPajak(detailRow);
    if (batasPajak) {
        showToast(batasPajak.message + ' Perbaiki lewat tombol Ubah sebelum menandai SP2D.', 'error');
        return;
    }
    const kolomKosong = detailRow._belum_lengkap || [];
    if (kolomKosong.length) {
        showToast(`Lengkapi dulu lewat tombol Ubah sebelum ditandai SP2D: ${kolomKosong.join(', ')}.`, 'error');
        return;
    }
    const quickErrors = [];
    if (nomorKosong(noSp2d)) quickErrors.push(['quick-sp2d-nomor', PESAN_NOMOR_SP2D]);
    if (!formatDateForInput(tglSp2d)) quickErrors.push(['quick-sp2d-tanggal', 'Tanggal SP2D wajib diisi dengan tanggal yang valid.']);
    if (!nilaiSp2d || !SPP_CURRENCY_PATTERN.test(nilaiSp2d) || parseCurrencyClient(nilaiSp2d) <= 0) {
        quickErrors.push(['quick-sp2d-nilai', 'Nilai SP2D wajib diisi berupa angka lebih dari Rp 0.']);
    } else if (String(detailRow.nilai_tagihan || '').trim() && parseCurrencyClient(nilaiSp2d) > parseCurrencyClient(detailRow.nilai_tagihan)) {
        quickErrors.push(['quick-sp2d-nilai', 'Nilai SP2D tidak boleh melebihi nilai tagihan.']);
    }
    if (quickErrors.length > 0) {
        quickErrors.forEach(([id]) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.classList.add(...SPP_ERROR_CLASSES);
            el.addEventListener('input', () => el.classList.remove(...SPP_ERROR_CLASSES), { once: true });
        });
        document.getElementById(quickErrors[0][0])?.focus();
        showToast(quickErrors.map(e => e[1]).join(' '), 'error');
        return;
    }

    const btn = document.getElementById('btn-quick-sp2d');
    const originalHtml = btn ? btn.innerHTML : '';
    kunciDetailSpp(true);
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i><span>Menyimpan...</span>';
    }

    const activeNoSpp = currentDetailNoSpp;

    try {
        showToast("Menandai berkas SP2D Terbit di Google Sheets...", "info");
        const target = refTarget(activeNoSpp, 'modal-detail-spp');
        const result = await kirimPembayaran('/api/spp/milestone', 'POST', {
            year: currentYear,
            ...(target.noSpp ? { no_spp: target.noSpp } : {}),
            ...target.extra,
            stage: 'sp2d',
            date: tglSp2d,
            is_sp2d: true,
            sp2d_otomatis: memakaiEstimasi(document.getElementById('quick-sp2d-nilai')),
            no_sp2d: noSp2d,
            tgl_sp2d: tglSp2d,
            nilai_sp2d: nilaiSp2d
        });
        if (!result) return;
        if (result.success) {
            showToast(result.message || "Berkas berhasil ditandai SP2D Terbit.", "success");
            await muatDetailSetelahSimpan(activeNoSpp, result.sidik_tersimpan);
        } else {
            if (!konflikSpp(result, 'modal-detail-spp', target)) showToast(result.message || "Gagal menandai SP2D.", "error");
        }
    } catch (err) {
        showToast("Terjadi kesalahan: " + err.message, "error");
    } finally {
        kunciDetailSpp(false);
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

function perubahanDetailSpp() {
    const pending = Object.keys(getChangedDetailMilestones()).length;
    const quick = document.getElementById('detail-quick-sp2d');
    const sp2d = quick && !quick.classList.contains('hidden') && KOLOM_SP2D_CEPAT.some(id => {
        const field = document.getElementById(id);
        return field && field.value !== field.dataset.initial;
    });
    return [pending && `${pending} tahap`, sp2d && 'isian SP2D Cepat'].filter(Boolean).join(' dan ');
}

function closeModalDetailSPP() {
    const modal = document.getElementById('modal-detail-spp');
    if (!modal || modal.classList.contains('hidden')) return true;
    if (isMilestoneUpdating) return false;
    if (window.pdfSpp && !window.pdfSpp.detail.bolehTutup()) return false;
    const pending = perubahanDetailSpp();
    if (pending && !confirm(`Perubahan pada ${pending} belum disimpan.\n\nTutup dan buang perubahan?`)) {
        return false;
    }
    window.pdfSpp?.detail.tutup();
    closeSmoothModal(modal);
    return true;
}

function copyDetailKontrak() {
    if (!currentDetailKontrak || currentDetailKontrak === '-') return;
    copyToClipboard(currentDetailKontrak);
}

function lanjutDariDetail(bukaModal) {
    if (document.getElementById('modal-detail-spp')?.querySelector('[data-konflik-spp]')) {
        showToast('Tutup detail dulu untuk memuat berkas terbaru.', 'info');
        return;
    }
    if (closeModalDetailSPP() && currentDetailNoSpp) bukaModal(currentDetailNoSpp);
}

function editFromDetailModal() {
    lanjutDariDetail(openModalEditSPP);
}

// ==========================================
// 6. MODAL HAPUS BERKAS SPP
// ==========================================
let targetHapusNoSpp = '';

function openModalHapusSPP(noSpp) {
    if (!isEditorUser()) return;
    const row = findRowByKey(noSpp);
    if (!row) {
        showToast("Data berkas tidak ditemukan", "error");
        return;
    }

    targetHapusNoSpp = rowRef(row);
    catatVersiSpp(document.getElementById('modal-hapus-spp'), row);
    const elNomor = document.getElementById('hapus-spp-nomor');
    const elSupplier = document.getElementById('hapus-spp-supplier');

    // Berkas dobel: sebutkan barisnya, karena yang dihapus hanya baris ini
    const barisDobel = (row._dobel_baris || []).length > 1 ? ` • baris ${row._row_index}` : '';
    if (elNomor) elNomor.innerText = `SPP #${rowKeyLabel(row)}${barisDobel}`;
    if (elSupplier) elSupplier.innerText = row.nama_supplier || 'Tanpa Nama Rekanan';

    openSmoothModal(document.getElementById('modal-hapus-spp'));
}

function closeModalHapusSPP() {
    closeSmoothModal(document.getElementById('modal-hapus-spp'), () => {
        targetHapusNoSpp = '';
    });
}

function hapusFromDetailModal() {
    lanjutDariDetail(openModalHapusSPP);
}

let isHapusRunning = false;

async function confirmHapusSPP() {
    if (!isEditorUser() || !targetHapusNoSpp || isHapusRunning) return;

    // Kunci tombol agar klik dua kali tidak mengirim hapus dua kali
    isHapusRunning = true;
    const hapusBtn = document.getElementById('btn-confirm-hapus-spp');
    const hapusBtnHtml = hapusBtn ? hapusBtn.innerHTML : '';
    if (hapusBtn) {
        hapusBtn.disabled = true;
        hapusBtn.classList.add('opacity-60', 'cursor-not-allowed');
        hapusBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i><span>Menghapus...</span>';
    }

    try {
        showToast("Menghapus berkas dari Google Sheets...", "info");
        const target = refTarget(targetHapusNoSpp, 'modal-hapus-spp');
        const query = new URLSearchParams({ year: currentYear, ...target.extra });
        const result = await apiFetchJson(`/api/spp/${target.path}?${query}`, {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' }
        });
        if (!result) return;
        if (result.success) {
            showToast(result.message || 'Berkas SPP berhasil dihapus.', "success");
            closeModalHapusSPP();
            loadDashboardData(currentYear, { quiet: true });
        } else {
            if (!konflikSpp(result, 'modal-hapus-spp', target)) showToast(result.message || "Gagal menghapus berkas.", "error");
        }
    } catch (err) {
        showToast("Terjadi kesalahan: " + err.message, "error");
    } finally {
        isHapusRunning = false;
        if (hapusBtn) {
            hapusBtn.disabled = false;
            hapusBtn.classList.remove('opacity-60', 'cursor-not-allowed');
            hapusBtn.innerHTML = hapusBtnHtml;
        }
    }
}

// ==========================================
// 7. MODAL KELOLA AKUN PENGGUNA (KHUSUS EDITOR)
// ==========================================
let allUsersList = [];
let pendingDeleteUserId = null;

function openModalUsers() {
    if (!isAdminUser()) return;
    const modal = document.getElementById('modal-kelola-user');
    if (!modal) return;

    resetUserForm();
    pendingDeleteUserId = null;
    openSmoothModal(modal);
    loadUsersList();
}

function closeModalUsers() {
    closeSmoothModal(document.getElementById('modal-kelola-user'), () => {
        pendingDeleteUserId = null;
    });
}

function toggleUserPasswordVisibility() {
    const input = document.getElementById('user_password_input');
    const icon = document.getElementById('user-password-eye');
    if (!input || !icon) return;

    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fa-regular fa-eye-slash text-xs';
    } else {
        input.type = 'password';
        icon.className = 'fa-regular fa-eye text-xs';
    }
}

function resetUserForm() {
    const form = document.getElementById('form-kelola-user');
    if (form) form.reset();

    setInputValue('user_edit_id', '');
    setSelectValue('user_role_input', 'read_only');

    const titleEl = document.getElementById('user-form-title');
    const cancelBtn = document.getElementById('btn-cancel-edit-user');
    const submitBtn = document.getElementById('btn-submit-user');
    const pwdInput = document.getElementById('user_password_input');
    const pwdMark = document.getElementById('user-password-required-mark');
    const pwdHint = document.getElementById('user-password-hint');

    if (titleEl) titleEl.innerHTML = '<i class="fa-solid fa-user-plus"></i><span>Tambah Akun Baru</span>';
    if (cancelBtn) cancelBtn.classList.add('hidden');
    if (submitBtn) submitBtn.innerHTML = '<i class="fa-solid fa-check text-xs"></i><span>Simpan Akun</span>';
    if (pwdInput) {
        pwdInput.required = true;
        pwdInput.placeholder = 'Min. 8 karakter, huruf & angka';
        pwdInput.type = 'password';
    }
    const eyeIcon = document.getElementById('user-password-eye');
    if (eyeIcon) eyeIcon.className = 'fa-regular fa-eye text-xs';
    if (pwdMark) pwdMark.classList.remove('hidden');
    if (pwdHint) pwdHint.innerText = 'Wajib diisi untuk akun baru: minimal 8 karakter, berisi huruf dan angka.';
}

function editUserRow(id) {
    const user = allUsersList.find(u => Number(u.id) === Number(id));
    if (!user) return;

    const normalizedRole = user.role === 'viewer' ? 'read_only' : (user.role || 'read_only');
    setInputValue('user_edit_id', user.id);
    setInputValue('user_name_input', user.name);
    setInputValue('user_username_input', user.username);
    setSelectValue('user_role_input', normalizedRole);
    setInputValue('user_password_input', '');

    const titleEl = document.getElementById('user-form-title');
    const cancelBtn = document.getElementById('btn-cancel-edit-user');
    const submitBtn = document.getElementById('btn-submit-user');
    const pwdInput = document.getElementById('user_password_input');
    const pwdMark = document.getElementById('user-password-required-mark');
    const pwdHint = document.getElementById('user-password-hint');

    if (titleEl) titleEl.innerHTML = `<i class="fa-solid fa-user-pen"></i><span>Ubah Akun: @${escapeHtml(user.username)}</span>`;
    if (cancelBtn) cancelBtn.classList.remove('hidden');
    if (submitBtn) submitBtn.innerHTML = '<i class="fa-solid fa-check text-xs"></i><span>Perbarui Akun</span>';
    if (pwdInput) {
        pwdInput.required = false;
        pwdInput.placeholder = 'Kosongkan jika password tetap';
    }
    if (pwdMark) pwdMark.classList.add('hidden');
    if (pwdHint) pwdHint.innerText = 'Kosongkan jika tidak ingin mengubah password akun ini.';

    document.getElementById('user_name_input')?.focus();
}

async function loadUsersList() {
    const tbody = document.getElementById('users-table-body');
    const badge = document.getElementById('users-total-badge');
    if (tbody) {
        tbody.innerHTML = `
            <tr>
                <td colspan="4" class="text-center py-6 text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-emerald-600 mr-1.5"></i> Memuat daftar akun...
                </td>
            </tr>
        `;
    }

    try {
        const result = await apiFetchJson('/api/users');
        if (!result) return;
        if (result.success) {
            allUsersList = result.data || [];
            if (badge) badge.innerText = `${allUsersList.length} akun`;
            renderUsersList();
        } else {
            showToast(result.message || 'Gagal memuat daftar akun.', 'error');
        }
    } catch (err) {
        showToast('Gagal memuat daftar akun: ' + err.message, 'error');
    }
}

function renderUsersList() {
    const tbody = document.getElementById('users-table-body');
    if (!tbody) return;

    if (allUsersList.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="4" class="text-center py-6 text-slate-400">Belum ada akun pengguna terdaftar.</td>
            </tr>
        `;
        return;
    }

    const currentUserId = window.APP_AUTH?.id;
    let html = '';

    allUsersList.forEach(user => {
        const isSelf = currentUserId && Number(user.id) === Number(currentUserId);
        const roleBadgeMap = {
            admin: '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#0e5935]/10 text-[#0e5935] border border-[#0e5935]/20">Admin</span>',
            editor: '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">Editor</span>',
            read_only: '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Read Only</span>',
        };
        const normalizedRole = user.role === 'viewer' ? 'read_only' : (user.role || 'read_only');
        const roleBadge = roleBadgeMap[normalizedRole] || roleBadgeMap.read_only;

        let actionHtml = `
            <button type="button" onclick="editUserRow(${Number(user.id)})" title="Ubah atau reset password" class="px-2 py-1 text-slate-500 hover:text-[#0e5935] hover:bg-emerald-50 rounded-lg transition text-[11px] font-semibold">
                <i class="fa-solid fa-pen"></i>
            </button>
        `;

        if (!isSelf) {
            if (Number(pendingDeleteUserId) === Number(user.id)) {
                actionHtml += `
                    <button type="button" onclick="confirmDeleteUser(${Number(user.id)})" class="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-[10px] font-bold transition">
                        Hapus?
                    </button>
                    <button type="button" onclick="cancelDeleteUser()" class="px-2 py-1 border border-slate-300 text-slate-600 hover:bg-slate-100 rounded-lg text-[10px] font-semibold transition">
                        Batal
                    </button>
                `;
            } else {
                actionHtml += `
                    <button type="button" onclick="requestDeleteUser(${Number(user.id)})" title="Hapus akun" class="px-2 py-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition text-[11px]">
                        <i class="fa-regular fa-trash-can"></i>
                    </button>
                `;
            }
        }

        html += `
            <tr class="hover:bg-slate-50/60 transition">
                <td class="py-2.5 px-4 font-bold text-slate-900">
                    ${escapeHtml(user.name)}
                    ${isSelf ? '<span class="ml-1.5 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded">Anda</span>' : ''}
                </td>
                <td class="py-2.5 px-4 font-mono text-slate-600">@${escapeHtml(user.username || '-')}</td>
                <td class="py-2.5 px-4">${roleBadge}</td>
                <td class="py-2.5 px-4 text-right">
                    <div class="inline-flex items-center space-x-1">${actionHtml}</div>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

function requestDeleteUser(id) {
    pendingDeleteUserId = id;
    renderUsersList();
}

function cancelDeleteUser() {
    pendingDeleteUserId = null;
    renderUsersList();
}

async function confirmDeleteUser(id) {
    if (!isAdminUser()) return;
    try {
        const result = await apiFetchJson(`/api/users/${encodeURIComponent(id)}`, {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' }
        });
        if (!result) return;
        if (result.success) {
            showToast(result.message || 'Akun berhasil dihapus.', 'success');
            pendingDeleteUserId = null;
            if (Number(document.getElementById('user_edit_id')?.value) === Number(id)) {
                resetUserForm();
            }
            loadUsersList();
        } else {
            showToast(result.message || 'Gagal menghapus akun.', 'error');
            pendingDeleteUserId = null;
            renderUsersList();
        }
    } catch (err) {
        showToast('Terjadi kesalahan: ' + err.message, 'error');
    }
}

async function handleUserSubmit(e) {
    e.preventDefault();
    if (!isAdminUser()) return;

    const editId = (document.getElementById('user_edit_id')?.value || '').trim();
    const isEdit = Boolean(editId);

    const payload = {
        name: (document.getElementById('user_name_input')?.value || '').trim(),
        username: (document.getElementById('user_username_input')?.value || '').trim(),
        role: document.getElementById('user_role_input')?.value || 'read_only',
        password: document.getElementById('user_password_input')?.value || '',
    };

    if (isEdit && !payload.password) {
        delete payload.password;
    }

    const btn = document.getElementById('btn-submit-user');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i><span>Menyimpan...</span>';
    }

    try {
        const url = isEdit ? `/api/users/${encodeURIComponent(editId)}` : '/api/users';
        const method = isEdit ? 'PUT' : 'POST';

        const result = await apiFetchJson(url, {
            method,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        if (!result) return;

        if (result.success) {
            showToast(result.message || 'Data akun berhasil disimpan.', 'success');
            resetUserForm();
            loadUsersList();
        } else {
            showToast(result.message || 'Gagal menyimpan akun.', 'error');
        }
    } catch (err) {
        showToast('Terjadi kesalahan: ' + err.message, 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}

// ==========================================
// PILIHAN BERSAMA DI FORM SPP
// ==========================================
let masterData = { supplier: [], alat: [], jenis_spp: [], sumber: [], ppn: [], pph: [] };
let masterFormSeq = 0;
const MASTER_SELECTS = {
    supplier: 'input_nama_supplier', alat: 'input_jenis_alat',
    jenis_spp: 'input_jenis_spp', sumber: 'input_sumber',
    ppn: 'input_tarif_ppn', pph: 'input_tarif_pph',
};
const MASTER_PLACEHOLDERS = {
    supplier: '— Pilih PT / supplier —', alat: '— Pilih jenis alat / barang —',
    jenis_spp: '— Pilih jenis SPP —', sumber: '— Pilih sumber dana —',
    ppn: 'Manual', pph: 'Manual',
};

function normalizeMasterName(val) {
    return String(val || '').replace(/\s+/g, ' ').trim().toLowerCase();
}

function jenisSppBaku(nama) {
    return /^SPP\s*-?\s*LS$/i.test(String(nama ?? '').trim()) ? 'SPP-LS' : nama;
}

function masterLabel(type, nama) {
    if (type === 'sumber' && nama === 'RM') return 'RM (Rupiah Murni)';
    return JENIS_PAJAK.includes(type) ? nama.replace('.', ',') + '%' : nama;
}

async function loadMasterData(seq) {
    try {
        const result = await apiFetchJson('/api/master-data');
        if (seq === masterFormSeq && result?.success) {
            masterData = {
                supplier: result.suppliers || [], alat: result.alat || [],
                jenis_spp: result.jenis_spp || [], sumber: result.sumber || [],
                ppn: result.tarif?.ppn || [], pph: result.tarif?.pph || [],
            };
        }
    } catch (err) {
        showToast('Gagal memuat daftar pilihan: ' + err.message, 'error');
    }
}

// Isi ulang <select>; nilai lama yang belum ada di daftar (mis. dari spreadsheet) tetap ditampilkan
function fillMasterSelect(type, selected) {
    const el = document.getElementById(MASTER_SELECTS[type]);
    if (!el) return;
    const items = masterData[type];
    // Dicocokkan persis: nama di spreadsheet yang beda huruf besar-kecil tidak boleh berganti sendiri saat Ubah
    const wanted = String(selected ?? '').trim();

    el.innerHTML = '';
    const placeholder = items.length === 0 && type === 'supplier'
        ? '— Belum ada PT, klik "Tambah" di bawah —'
        : MASTER_PLACEHOLDERS[type];
    el.appendChild(new Option(placeholder, ''));
    let matched = '';
    items.forEach((nama) => {
        el.appendChild(new Option(masterLabel(type, nama), nama));
        if (wanted && nama === wanted) matched = nama;
    });
    if (wanted && !matched) {
        matched = wanted;
        el.appendChild(new Option(masterLabel(type, matched), matched));
    }
    el.value = matched;
    if (masterSearchOpen === type) renderMasterSearch(type);
}

// ===== Pencarian di dropdown =====
// <select> tetap menyimpan nilainya; panel ini hanya menggantikan daftar bawaan browser.
let masterSearchOpen = null;
let masterSearchActive = -1;

// Titik & tanda baca diabaikan, jadi "pt rutan" menemukan "PT. RUTAN"
function masterSearchText(val) {
    return normalizeMasterName(String(val || '').replace(/[^\p{L}\p{N}]+/gu, ' '));
}

function toggleMasterSearch(type, awal = '') {
    if (masterSearchOpen === type) {
        closeMasterSearch(true);
        return;
    }
    closeMasterSearch();
    const panel = document.getElementById(`master-search-panel-${type}`);
    const input = document.getElementById(`master-search-input-${type}`);
    if (!panel || !input) return;
    masterSearchOpen = type;
    input.value = awal;
    panel.classList.remove('hidden');
    renderMasterSearch(type);
    panel.scrollIntoView({ block: 'nearest' });
    input.focus({ preventScroll: true });
}

function closeMasterSearch(kembaliFokus = false) {
    if (!masterSearchOpen) return;
    const type = masterSearchOpen;
    masterSearchOpen = null;
    document.getElementById(`master-search-panel-${type}`)?.classList.add('hidden');
    if (kembaliFokus) document.getElementById(MASTER_SELECTS[type])?.focus({ preventScroll: true });
}

function renderMasterSearch(type) {
    const select = document.getElementById(MASTER_SELECTS[type]);
    const input = document.getElementById(`master-search-input-${type}`);
    const list = document.getElementById(`master-search-list-${type}`);
    if (!select || !input || !list) return;

    const ketikan = type === 'jenis_spp' ? jenisSppBaku(input.value.trim()) : input.value.trim();
    const kata = masterSearchText(ketikan).split(' ').filter(Boolean);
    const label = (nama) => masterLabel(type, nama);
    const cocok = Array.from(select.options).map((o) => o.value)
        .filter((nama) => nama && kata.every((k) => masterSearchText(label(nama)).includes(k)));
    // Nama yang kata-katanya berawalan ketikan didahulukan: "ru" → PT RUTAN sebelum PT PURA BARUTAMA
    const awalKata = (nama) => kata.every((k) => ` ${masterSearchText(nama)}`.includes(` ${k}`));
    if (kata.length) cocok.sort((a, b) => awalKata(b) - awalKata(a));

    list.innerHTML = '';
    const tambahBaris = (teks, kelas, aksi) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.tabIndex = -1;
        btn.setAttribute('role', 'option');
        btn.className = `w-full text-left px-2.5 py-2 rounded-lg text-xs hover:bg-slate-100 ${kelas}`;
        btn.textContent = teks;
        btn.addEventListener('click', aksi);
        list.appendChild(btn);
        return btn;
    };

    if (select.value && !kata.length) tambahBaris('Kosongkan pilihan', 'text-slate-500', () => pilihMaster(type, ''));
    let terpilih = -1;
    cocok.forEach((nama) => {
        const aktif = nama === select.value;
        const btn = tambahBaris(label(nama), aktif ? 'font-bold text-[#0e5935]' : 'text-slate-700', () => pilihMaster(type, nama));
        btn.setAttribute('aria-selected', aktif ? 'true' : 'false');
        if (aktif) terpilih = list.children.length - 1;
    });
    if (!cocok.length) {
        const info = document.createElement('p');
        info.className = 'px-2.5 py-2 text-xs text-slate-500';
        info.textContent = kata.length ? 'Tidak ditemukan.' : 'Daftar masih kosong.';
        list.appendChild(info);
    }
    const sama = cocok.some(nama => [nama, label(nama)].some(teks => normalizeMasterName(teks) === normalizeMasterName(ketikan)));
    // Jenis SPP dan sumber baru boleh ditambah meski sebagian namanya sudah cocok.
    if (ketikan && !sama && (['jenis_spp', 'sumber'].includes(type) || !cocok.length)) {
        const namaBaru = ketikan.toUpperCase();
        tambahBaris(`+ Tambah "${namaBaru}"`, 'font-semibold text-[#0e5935]', () => {
            closeMasterSearch();
            toggleMasterAdd(type, true);
            const baru = document.getElementById(`master-add-input-${type}`);
            if (baru) baru.value = namaBaru;
        });
    }
    // Saat mencari, hasil pertama siap dipilih dengan Enter
    setMasterSearchActive(type, kata.length ? 0 : terpilih);
}

function setMasterSearchActive(type, index) {
    const items = document.querySelectorAll(`#master-search-list-${type} button`);
    masterSearchActive = items.length ? Math.min(index, items.length - 1) : -1;
    items.forEach((btn, i) => btn.classList.toggle('bg-slate-100', i === masterSearchActive));
    items[masterSearchActive]?.scrollIntoView({ block: 'nearest' });
}

function pilihMaster(type, nama) {
    const select = document.getElementById(MASTER_SELECTS[type]);
    if (!select) return;
    select.value = nama;
    closeMasterSearch(true);
    // Memicu penyimpanan draf dan menghapus tanda merah validasi
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

function initMasterSearch() {
    Object.entries(MASTER_SELECTS).forEach(([type, id]) => {
        const select = document.getElementById(id);
        const input = document.getElementById(`master-search-input-${type}`);
        if (!select || !input) return;

        select.addEventListener('keydown', (e) => {
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            const huruf = e.key.length === 1 && e.key !== ' ';
            if (!huruf && !['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(e.key)) return;
            e.preventDefault();
            toggleMasterSearch(type, huruf ? e.key : '');
        });
        input.addEventListener('input', (e) => {
            e.stopPropagation();
            renderMasterSearch(type);
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                setMasterSearchActive(type, Math.max(0, masterSearchActive + (e.key === 'ArrowDown' ? 1 : -1)));
            } else if (e.key === 'Enter') {
                e.preventDefault();
                document.querySelectorAll(`#master-search-list-${type} button`)[masterSearchActive]?.click();
            } else if (e.key === 'Escape') {
                // Hanya menutup pencarian, bukan formnya
                e.preventDefault();
                e.stopPropagation();
                closeMasterSearch(true);
            } else if (e.key === 'Tab') {
                closeMasterSearch(true);
            }
        });
    });
    document.addEventListener('pointerdown', (e) => {
        if (!masterSearchOpen) return;
        const wadah = document.getElementById(`master-search-panel-${masterSearchOpen}`)?.parentElement;
        if (wadah && !wadah.contains(e.target)) closeMasterSearch();
    });
}

document.addEventListener('DOMContentLoaded', initMasterSearch);

function prepareMasterSelects(row = { jenis_spp: 'SPP-LS', sumber: 'RM' }, pajak = row._pajak) {
    const seq = ++masterFormSeq;
    closeMasterSearch();
    const values = {
        supplier: row.nama_supplier, alat: row.jenis_alat,
        jenis_spp: jenisSppBaku(row.jenis_spp), sumber: row.sumber,
        ppn: pajak?.ppn, pph: pajak?.pph,
    };
    for (const [type, value] of Object.entries(values)) {
        toggleMasterAdd(type, false);
        fillMasterSelect(type, value);
    }
    // Ambil daftar terbaru (bisa saja rekan lain baru menambah PT), pilihan yang sedang aktif dipertahankan
    loadMasterData(seq).then(() => {
        if (seq !== masterFormSeq) return;
        Object.keys(MASTER_SELECTS).forEach((type) => {
            const el = document.getElementById(MASTER_SELECTS[type]);
            fillMasterSelect(type, el ? el.value : '');
        });
    });
}

function toggleMasterAdd(type, show) {
    if (show && JENIS_PAJAK.includes(type)) toggleMasterAdd(type === 'ppn' ? 'pph' : 'ppn', false);
    const box = document.getElementById(`master-add-box-${type}`);
    const btn = document.getElementById(`master-add-btn-${type}`);
    const input = document.getElementById(`master-add-input-${type}`);
    if (!box) return;
    box.classList.toggle('hidden', !show);
    if (btn) btn.classList.toggle('hidden', show);
    if (input) {
        input.value = '';
        if (show) setTimeout(() => input.focus(), 50);
    }
}

async function saveMasterItem(type) {
    if (!isEditorUser()) return;
    const input = document.getElementById(`master-add-input-${type}`);
    const saveBtn = document.getElementById(`master-add-save-${type}`);
    if (saveBtn?.disabled) return;
    const seq = masterFormSeq;
    const text = (input?.value || '').replace(/\s+/g, ' ').trim();
    const nama = text.toUpperCase();
    if (!nama) {
        showToast(JENIS_PAJAK.includes(type) ? 'Ketik tarifnya dulu.' : 'Ketik namanya dulu.', 'error');
        input?.focus();
        return;
    }

    if (saveBtn) saveBtn.disabled = true;
    try {
        const result = await apiFetchJson(`/api/master-data/${type}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ nama }),
        });
        if (!result) return;
        if (!result.success) {
            showToast(result.message || 'Gagal menambah pilihan.', 'error');
            return;
        }
        const list = masterData[type];
        if (!list.some((n) => normalizeMasterName(n) === normalizeMasterName(result.nama))) {
            list.push(result.nama);
            if (JENIS_PAJAK.includes(type)) list.sort((a, b) => Number(a) - Number(b));
            else if (type === 'supplier' || type === 'alat') list.sort((a, b) => a.localeCompare(b, 'id'));
        }
        if (seq !== masterFormSeq) return;
        fillMasterSelect(type, result.nama);
        pilihMaster(type, result.nama);
        const selectEl = document.getElementById(MASTER_SELECTS[type]);
        if (selectEl) selectEl.classList.remove(...SPP_ERROR_CLASSES);
        toggleMasterAdd(type, false);
        showToast(result.message, result.created ? 'success' : 'info');
    } catch (err) {
        showToast('Terjadi kesalahan: ' + err.message, 'error');
    } finally {
        if (saveBtn) saveBtn.disabled = false;
    }
}

// "baris 203 dan 229" / "baris 10, 11 dan 12"
function daftarBaris(baris) {
    const b = (baris || []).map(String);
    return b.length > 1 ? `${b.slice(0, -1).join(', ')} dan ${b[b.length - 1]}` : (b[0] || '');
}

// Peringatan di modal detail: nomornya dobel, atau berkas belum punya nomor pengenal sama sekali
function renderDetailDobel(row) {
    const box = document.getElementById('detail-dobel-box');
    if (!box) return;
    const baris = row._dobel_baris || [];
    const tanpaKunci = !rowKey(row);
    box.classList.toggle('hidden', baris.length < 2 && !tanpaKunci);
    const textEl = document.getElementById('detail-dobel-text');
    const judulEl = document.getElementById('detail-dobel-judul');
    if (judulEl) judulEl.innerText = tanpaKunci ? 'Belum punya nomor pengenal' : 'Berkas dobel';
    if (tanpaKunci) {
        textEl.innerText = `Berkas di baris ${row._row_index} ini belum punya NO SPP maupun No BAP / BAST / BAPP. `
            + `Klik Ubah lalu isi salah satunya, supaya berkas punya nomor pengenal.`;
    } else if (baris.length > 1) {
        textEl.innerText = `Nomor berkas ini muncul di ${baris.length} baris spreadsheet (baris ${daftarBaris(baris)}). `
            + `Yang tampil di sini adalah baris ${row._row_index}; ubah atau hapus dari sini hanya mengenai baris ini. `
            + (row._catatan_ambigu ? 'Catatan disembunyikan sampai nomor unik. ' : '')
            + `Rapikan baris yang dobel: hapus yang ganda atau perbaiki nomornya.`;
    }
}

// Pengingat di modal detail: kolom yang masih harus disusulkan
function renderDetailBelumLengkap(row) {
    const box = document.getElementById('detail-belum-lengkap-box');
    if (!box) return;
    const kosong = row._belum_lengkap || [];
    box.classList.toggle('hidden', kosong.length === 0);
    if (!kosong.length) return;
    document.getElementById('detail-belum-lengkap-text').innerText = `Belum diisi: ${kosong.join(', ')}. `
        + (isEditorUser() ? 'Klik Ubah untuk melengkapi. ' : '')
        + 'Semua kolom ini wajib terisi sebelum berkas ditandai SP2D.';
}

// Daftar berkas dobel di atas tabel; klik nomornya untuk mencari berkas tersebut
function renderDobelAlert(dobel) {
    const box = document.getElementById('dobel-alert');
    if (!box) return;
    const list = Array.isArray(dobel) ? dobel : [];
    box.classList.toggle('hidden', list.length === 0);
    if (!list.length) return;
    const chips = list.map((d) => `
        <button type="button" onclick="cariBerkasDobel(${escapeHtml(JSON.stringify(d.key))})"
            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white border border-rose-200 text-rose-700 font-bold hover:bg-rose-100"
            title="Baris ${escapeHtml(daftarBaris(d.baris))} di spreadsheet">
            ${escapeHtml(d.key)} <span class="font-semibold text-rose-500">(baris ${escapeHtml(daftarBaris(d.baris))})</span>
        </button>`).join('');
    box.innerHTML = `
        <div class="flex items-start gap-2">
            <i class="fa-solid fa-triangle-exclamation text-rose-600 mt-0.5"></i>
            <div class="min-w-0">
                <p class="font-bold text-rose-800">Ada ${list.length} berkas dengan nomor dobel di spreadsheet</p>
                <p class="text-rose-700 mt-0.5">Satu nomor tercatat di lebih dari satu baris, sehingga terhitung dua kali. Klik nomornya, buka tiap baris, lalu hapus yang ganda atau perbaiki nomornya (bisa dari web maupun spreadsheet).</p>
                <div class="flex flex-wrap gap-1.5 mt-2">${chips}</div>
            </div>
        </div>`;
}

function cariBerkasDobel(key) {
    // Tampilkan semua baris pembanding meskipun jenis SPP-nya berbeda.
    const select = document.getElementById('filter-jenis-spp');
    if (select?.value) {
        select.value = '';
        updateJenisSppLabel(select);
        updateFilterDrawerCounts();
    }
    showFilterInTable('all');
    key = String(key).replace(/^(BAP|BAST|BAPP): /, '');
    const input = document.getElementById('figma-search-input');
    if (input) input.value = key;
    handleFigmaSearch(key);
}

// Kotak catatan di modal detail: merah jika berkas ditolak, kuning untuk catatan biasa
function renderDetailCatatan(row) {
    const box = document.getElementById('detail-catatan-box');
    if (!box) return;
    const text = (row._catatan || '').trim();
    box.classList.toggle('hidden', !text);
    if (!text) return;

    const isDitolak = String(row.ket || '').trim().toUpperCase() === 'DITOLAK';
    box.classList.toggle('border-amber-200', !isDitolak);
    box.classList.toggle('bg-amber-50/60', !isDitolak);
    box.classList.toggle('border-rose-200', isDitolak);
    box.classList.toggle('bg-rose-50/60', isDitolak);
    const title = document.getElementById('detail-catatan-title');
    if (title) {
        title.classList.toggle('text-amber-800', !isDitolak);
        title.classList.toggle('text-rose-700', isDitolak);
        title.querySelector('span').innerText = isDitolak ? 'Alasan ditolak' : 'Catatan';
    }
    document.getElementById('detail-catatan-text').innerText = text;
    const meta = [row._catatan_oleh, row._catatan_waktu].filter(Boolean).join(' • ');
    document.getElementById('detail-catatan-meta').innerText = meta ? `Terakhir diubah: ${meta}` : '';
}
