// ==========================================
// HALAMAN REKAPITULASI NILAI SP2D PER PERUSAHAAN
// ==========================================
let allRekapPt = [];
let rekapRequestSeq = 0;
let rekapYear = null;
let rekapPtSort = 'desc';
let rekapPtSearchQuery = '';
let expandedPtKeys = new Set();

window.onYearChanged = (year) => loadRekapSp2dData(year);

window.onPageReady = () => {
    loadRekapSp2dData(currentYear);
};

async function loadRekapSp2dData(year) {
    setSyncStatus('loading');
    const seq = ++rekapRequestSeq;
    const stale = () => seq !== rekapRequestSeq || String(year) !== String(currentYear);
    if (rekapYear !== year) {
        rekapYear = year;
        expandedPtKeys.clear();
        resetRekapSp2d();
    }
    const refreshIcon = document.getElementById('refresh-icon');
    if (refreshIcon) refreshIcon.classList.add('fa-spin');

    const tbody = document.getElementById('rekap-pt-table-body');
    if (tbody) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center py-10 text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-emerald-600 mr-1.5"></i> Memuat rekapitulasi nilai SP2D...
                </td>
            </tr>
        `;
    }

    try {
        const result = await apiFetchJson(`/api/spp?year=${encodeURIComponent(year)}`);
        if (stale() || !result) return;

        if (result.success && result.metrics) {
            syncLoaded(result);
            const m = result.metrics;
            allRekapPt = Array.isArray(m.rekap_sp2d_pt) ? m.rekap_sp2d_pt : [];
            updateRekapSp2dSummary(m);
            renderRekapSp2dTable();
        } else {
            setSyncStatus(result.year_missing ? 'missing' : 'failed');
            resetRekapSp2d();
            if (tbody) tbody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-8 text-amber-600 text-xs font-semibold">
                        ${escapeHtml(result.message || 'Tidak dapat memuat rekap nilai SP2D.')}
                    </td>
                </tr>
            `;
        }
        if (result.year_missing) await resolveMissingYear(year);
    } catch (err) {
        if (stale()) return;
        setSyncStatus('failed');
        resetRekapSp2d();
        console.error("Gagal memuat rekap SP2D:", err);
        if (tbody) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-8 text-rose-500 text-xs">
                        <p class="font-bold">Gagal memuat rekapitulasi nilai SP2D</p>
                        <p class="text-[11px] text-slate-400 mt-1">${escapeHtml(err.message || 'Periksa server atau koneksi internet')}</p>
                        <button type="button" onclick="loadRekapSp2dData(currentYear)" class="mt-2.5 px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold">
                            Coba Lagi
                        </button>
                    </td>
                </tr>
            `;
        }
    } finally {
        if (seq === rekapRequestSeq && refreshIcon) refreshIcon.classList.remove('fa-spin');
    }
}

function resetRekapSp2d() {
    allRekapPt = [];
    updateRekapSp2dSummary({});
    renderRekapSp2dTable();
}

function updateRekapSp2dSummary(m) {
    const warning = document.getElementById('rekap-warning');
    if (warning) {
        const pesan = [];
        if (m.kontrak_melebihi) pesan.push(`Total tagihan melebihi nilai kontrak pada ${m.kontrak_melebihi} kontrak. Periksa termin dan adendum di penyedia yang ditandai.`);
        if (m.kontrak_berulang) {
            pesan.push(`Pada ${m.kontrak_berulang} kontrak, nilai yang sama muncul di beberapa berkas. Rekap menghitungnya sekali per penyedia dan nomor kontrak. Jika setiap baris memuat porsi termin, total kontrak menjadi ${m.kontrak_per_baris_rp} dan realisasi ${m.realisasi_per_baris_pct}%.`);
        }
        if (m.kontrak_berbeda) pesan.push(`Periksa ${m.kontrak_berbeda} kontrak dengan nilai berbeda antartermin. Rekap menjumlahkan setiap barisnya.`);
        if (m.sp2d_tanpa_nilai) pesan.push(`${m.sp2d_tanpa_nilai} berkas SP2D belum memiliki nilai pencairan yang valid. Nilainya tidak masuk total.`);
        if (m.baris_nominal_invalid?.length) pesan.push(`Nominal tidak terbaca dan tidak dihitung. Periksa baris ${m.baris_nominal_invalid.join(', ')} di spreadsheet.`);
        if (m.dobel?.length) pesan.push('Ada nomor berkas ganda. Periksa di Dashboard karena semua baris ikut dihitung.');
        warning.textContent = pesan.length ? 'Rekap sementara. ' + pesan.join(' ') : '';
        warning.classList.toggle('hidden', !pesan.length);
    }
    const totalEl = document.getElementById('sp2d-summary-total');
    const subEl = document.getElementById('sp2d-summary-sub');
    const kontrakEl = document.getElementById('sp2d-summary-kontrak');
    const tagihanEl = document.getElementById('sp2d-summary-tagihan');
    const pctEl = document.getElementById('sp2d-summary-pct');
    const barEl = document.getElementById('sp2d-summary-bar');
    const ptCountEl = document.getElementById('sp2d-summary-pt-count');

    const realisasiPct = Number(m.realisasi_sp2d_pct) || 0;

    if (totalEl) totalEl.innerText = m.total_nilai_sp2d_rp || 'Rp 0';
    if (subEl) subEl.innerText = `${m.goal_count || 0} berkas SP2D • ${m.total_pt || 0} perusahaan`;
    if (kontrakEl) kontrakEl.innerText = m.total_nilai_kontrak_rp || 'Rp 0';
    if (tagihanEl) tagihanEl.innerText = `Tagihan / SPM: ${m.total_nilai_tagihan_rp || 'Rp 0'}`;
    if (pctEl) pctEl.innerText = `${realisasiPct}%`;
    if (barEl) barEl.style.width = `${Math.min(realisasiPct, 100)}%`;
    if (ptCountEl) ptCountEl.innerText = `${m.total_pt_sp2d || 0} dari ${m.total_pt || 0} perusahaan telah SP2D`;
}

function setRekapPtSort(order) {
    rekapPtSort = order === 'asc' ? 'asc' : 'desc';
    ['desc', 'asc'].forEach(key => {
        const btn = document.getElementById(`rekap-pt-sort-${key}`);
        if (!btn) return;
        const active = key === rekapPtSort;
        btn.className = active
            ? 'inline-flex items-center space-x-1 px-3 py-1 rounded-lg text-[11px] font-bold bg-white text-slate-900 shadow-2xs transition'
            : 'inline-flex items-center space-x-1 px-3 py-1 rounded-lg text-[11px] font-semibold text-slate-600 hover:text-slate-900 transition';
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = key === 'desc'
                ? `fa-solid fa-arrow-down-wide-short text-[10px] ${active ? 'text-[#0e5935]' : 'text-slate-400'}`
                : `fa-solid fa-arrow-up-short-wide text-[10px] ${active ? 'text-[#0e5935]' : 'text-slate-400'}`;
        }
    });
    renderRekapSp2dTable();
}

function handleRekapPtSearch(val) {
    rekapPtSearchQuery = String(val || '');
    renderRekapSp2dTable();
}

function getPtKey(pt) {
    return String(pt?.nama_supplier || '').trim().toLowerCase();
}

function toggleRekapPtIndex(idx) {
    const pt = allRekapPt[idx];
    if (!pt) return;
    const key = getPtKey(pt);
    if (expandedPtKeys.has(key)) {
        expandedPtKeys.delete(key);
    } else {
        expandedPtKeys.add(key);
    }
    renderRekapSp2dTable();
}

function goToDashboardWithPt(ptIdx) {
    const pt = allRekapPt[ptIdx];
    const baseUrl = window.APP_ROUTES?.dashboard || '/';
    if (!pt || !pt.nama_supplier) {
        window.location.href = `${baseUrl}?year=${encodeURIComponent(currentYear)}`;
        return;
    }
    window.location.href = `${baseUrl}?year=${encodeURIComponent(currentYear)}&pt=${encodeURIComponent(pt.nama_supplier)}`;
}

function goToDashboardWithSpp(ptIdx, itemIdx) {
    const item = allRekapPt[ptIdx]?.items?.[itemIdx];
    const baseUrl = window.APP_ROUTES?.dashboard || '/';
    if (!item) return;
    const params = new URLSearchParams({ year: currentYear, spp: item.key || '', baris: `${item.baris}:${item.sidik}` });
    window.location.href = `${baseUrl}?${params}`;
}

function renderRekapSp2dTable() {
    const tbody = document.getElementById('rekap-pt-table-body');
    const footerLabelEl = document.getElementById('rekap-pt-footer-label');
    const footerBerkasEl = document.getElementById('rekap-pt-footer-berkas');
    const footerKontrakEl = document.getElementById('rekap-pt-footer-kontrak');
    const footerSp2dEl = document.getElementById('rekap-pt-footer-sp2d');
    if (!tbody) return;

    const query = rekapPtSearchQuery.trim().toLowerCase();
    const indexedPts = allRekapPt.map((pt, idx) => ({ pt, idx }));
    const filtered = indexedPts.filter(({ pt }) => {
        if (query !== '') {
            return String(pt.nama_supplier || '').toLowerCase().includes(query);
        }
        return true;
    });

    const direction = rekapPtSort === 'asc' ? 1 : -1;
    filtered.sort((a, b) => {
        const diffSp2d = (Number(a.pt.total_nilai_sp2d) || 0) - (Number(b.pt.total_nilai_sp2d) || 0);
        if (diffSp2d !== 0) return diffSp2d * direction;

        const diffKontrak = (Number(a.pt.total_nilai_kontrak) || 0) - (Number(b.pt.total_nilai_kontrak) || 0);
        if (diffKontrak !== 0) return diffKontrak * direction;

        return String(a.pt.nama_supplier || '').localeCompare(String(b.pt.nama_supplier || ''), 'id');
    });

    const sumBerkas = filtered.reduce((acc, { pt }) => acc + (Number(pt.total_berkas) || 0), 0);
    const sumSp2dCount = filtered.reduce((acc, { pt }) => acc + (Number(pt.sp2d_count) || 0), 0);
    const sumKontrak = filtered.reduce((acc, { pt }) => acc + (Number(pt.total_nilai_kontrak) || 0), 0);
    const sumSp2d = filtered.reduce((acc, { pt }) => acc + (Number(pt.total_nilai_sp2d) || 0), 0);

    const isFiltered = query !== '';
    if (footerLabelEl) {
        footerLabelEl.innerText = isFiltered
            ? `Total Pencarian (${filtered.length} dari ${allRekapPt.length} PT)`
            : `Total Keseluruhan (${filtered.length} Perusahaan)`;
    }
    if (footerBerkasEl) footerBerkasEl.innerText = `${sumSp2dCount} / ${sumBerkas} SP2D`;
    if (footerKontrakEl) footerKontrakEl.innerText = formatRupiahClient(sumKontrak);
    if (footerSp2dEl) footerSp2dEl.innerText = formatRupiahClient(sumSp2d);

    if (filtered.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center py-10 text-slate-400">
                    <i class="fa-regular fa-building text-lg mb-1.5 block text-slate-300"></i>
                    <p class="font-semibold text-xs text-slate-500">Tidak ada data perusahaan yang sesuai filter.</p>
                </td>
            </tr>
        `;
        return;
    }

    let html = '';
    filtered.forEach(({ pt, idx }) => {
        const ptKey = getPtKey(pt);
        const isExpanded = expandedPtKeys.has(ptKey);
        const hasSp2d = (Number(pt.sp2d_count) || 0) > 0;
        const realisasiPct = Math.min(Number(pt.realisasi_kontrak_pct) || 0, 100);
        const items = Array.isArray(pt.items) ? pt.items : [];

        const berkasBadgeClass = hasSp2d
            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
            : 'bg-slate-100 text-slate-500 border-slate-200';

        html += `
            <tr onclick="toggleRekapPtIndex(${idx})" class="hover:bg-slate-50/80 transition-colors cursor-pointer group ${isExpanded ? 'bg-emerald-50/30' : ''}">
                <td class="py-3.5 px-5">
                    <div class="flex items-start space-x-2.5">
                        <span class="w-5 h-5 rounded-md bg-slate-100 group-hover:bg-emerald-100 text-slate-500 group-hover:text-[#0e5935] flex items-center justify-center shrink-0 mt-0.5 transition">
                            <i class="fa-solid fa-chevron-right text-[9px] transition-transform duration-200 ${isExpanded ? 'rotate-90 text-[#0e5935]' : ''}"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900">${escapeHtml(pt.nama_supplier)}</div>
                            <div class="mt-0.5">
                                <button type="button" onclick="event.stopPropagation(); goToDashboardWithPt(${idx})"
                                    class="text-[10px] text-[#0e5935] hover:underline font-semibold inline-flex items-center space-x-1">
                                    <span>Lihat berkas di Dashboard</span>
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[8px]"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${berkasBadgeClass}">
                        ${pt.sp2d_count || 0} / ${pt.total_berkas || 0} SP2D
                    </span>
                </td>
                <td class="py-3.5 px-4 text-right font-semibold text-slate-700 tabular-nums whitespace-nowrap">
                    ${escapeHtml(pt.total_nilai_kontrak_rp || 'Rp 0')}
                    ${pt.kontrak_berbeda ? '<div class="text-xs text-amber-700">Periksa nilai kontrak</div>' : ''}
                    ${pt.kontrak_melebihi ? '<div class="text-xs text-amber-700">Tagihan melebihi kontrak</div>' : ''}
                </td>
                <td class="py-3.5 px-5 text-right whitespace-nowrap">
                    <div class="font-extrabold ${hasSp2d ? 'text-[#0e5935]' : 'text-slate-400'} tabular-nums">
                        ${escapeHtml(pt.total_nilai_sp2d_rp || 'Rp 0')}
                    </div>
                    <div class="flex items-center justify-end space-x-1.5 mt-1">
                        <div class="w-16 bg-slate-100 rounded-full h-1 overflow-hidden">
                            <div class="bg-[#0e5935] h-1 rounded-full" style="width: ${realisasiPct}%"></div>
                        </div>
                        <span class="text-[10px] text-slate-400 tabular-nums">${pt.realisasi_kontrak_pct || 0}%</span>
                    </div>
                </td>
                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                    <span class="text-[10px] font-semibold text-slate-400 group-hover:text-[#0e5935] transition">
                        ${isExpanded ? 'Tutup' : `${items.length} SPP`}
                    </span>
                </td>
            </tr>
        `;

        if (isExpanded) {
            let itemsHtml = '';
            items.forEach((item, itemIdx) => {
                const statusBadge = item.is_sp2d
                    ? '<span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-bold">SP2D</span>'
                    : (item.is_ditolak
                        ? '<span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[9px] font-bold">Ditolak</span>'
                        : '<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[9px] font-bold">Proses</span>');
                const sp2dMeta = item.is_sp2d && item.no_sp2d
                    ? `SP2D: ${escapeHtml(item.no_sp2d)}${item.tgl_sp2d ? ' (' + escapeHtml(item.tgl_sp2d) + ')' : ''}`
                    : (item.jenis_alat ? escapeHtml(item.jenis_alat) : '-');
                const sp2dAmtHtml = item.is_sp2d
                    ? `<span class="font-bold text-[#0e5935] tabular-nums">${item.nilai_sp2d > 0 ? escapeHtml(item.nilai_sp2d_rp) : 'Belum diisi'}</span>`
                    : '<span class="text-slate-400">Belum SP2D</span>';

                itemsHtml += `
                    <div onclick="goToDashboardWithSpp(${idx}, ${itemIdx})"
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-white border border-slate-200/80 hover:border-emerald-300 hover:bg-emerald-50/40 cursor-pointer transition text-[11px]">
                        <div class="flex flex-wrap items-center gap-2 min-w-0">
                            ${String(item.no_spp || '').trim()
                                ? `<span class="font-extrabold text-slate-900">${escapeHtml(item.no_spp)}</span>`
                                : `<span class="font-bold text-amber-700">Belum ada NO SPP</span><span class="font-semibold text-slate-600">${escapeHtml(item.key || `baris ${item.baris}`)}</span>`}
                            ${statusBadge}
                            <span class="text-slate-400 truncate">${sp2dMeta}</span>
                        </div>
                        <div class="flex items-center justify-between sm:justify-end gap-4 shrink-0">
                            <span class="text-slate-400 text-[10px]">Kontrak: <strong class="text-slate-600 tabular-nums">${item.nilai_kontrak > 0 ? escapeHtml(item.nilai_kontrak_rp) : 'Belum diisi'}</strong></span>
                            <span class="whitespace-nowrap">${sp2dAmtHtml}</span>
                        </div>
                    </div>
                `;
            });

            html += `
                <tr class="bg-slate-50/90">
                    <td colspan="5" class="px-5 py-3.5">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">
                                <span>Daftar Berkas SPP — ${escapeHtml(pt.nama_supplier)}</span>
                                <span class="text-[#0e5935]">Total Nilai SP2D: ${escapeHtml(pt.total_nilai_sp2d_rp || 'Rp 0')}</span>
                            </div>
                            ${itemsHtml}
                        </div>
                    </td>
                </tr>
            `;
        }
    });

    tbody.innerHTML = html;
}
