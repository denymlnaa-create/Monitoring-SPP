// ==========================================
// HALAMAN RIWAYAT AKTIVITAS (KHUSUS ADMIN)
// ==========================================
const logState = {
    page: 1,
    lastPage: 1,
    source: '',
    category: '',
    q: '',
    expanded: new Set(),
};
let lastLogs = [];
let logSearchTimer = null;
let logRequestSeq = 0;

window.onYearChanged = () => {
    logState.page = 1;
    loadActivityLogs();
};

window.onPageReady = () => {
    document.querySelectorAll('.log-source-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            logState.source = btn.dataset.source || '';
            logState.page = 1;
            renderSourceButtons();
            loadActivityLogs();
        });
    });

    document.getElementById('log-category')?.addEventListener('change', (e) => {
        logState.category = e.target.value;
        logState.page = 1;
        loadActivityLogs();
    });

    document.getElementById('log-search')?.addEventListener('input', (e) => {
        clearTimeout(logSearchTimer);
        logSearchTimer = setTimeout(() => {
            logState.q = e.target.value.trim();
            logState.page = 1;
            loadActivityLogs();
        }, 350);
    });

    document.getElementById('log-prev')?.addEventListener('click', () => {
        if (logState.page > 1) {
            logState.page--;
            loadActivityLogs();
        }
    });
    document.getElementById('log-next')?.addEventListener('click', () => {
        if (logState.page < logState.lastPage) {
            logState.page++;
            loadActivityLogs();
        }
    });

    loadActivityLogs();
};

function renderSourceButtons() {
    document.querySelectorAll('.log-source-btn').forEach(btn => {
        const active = (btn.dataset.source || '') === logState.source;
        btn.className = 'log-source-btn px-3 py-1 rounded-lg text-[11px] transition ' + (active
            ? 'font-bold bg-white text-slate-900 shadow-2xs'
            : 'font-semibold text-slate-600 hover:text-slate-900');
    });
}

async function loadActivityLogs() {
    const seq = ++logRequestSeq;
    const tbody = document.getElementById('log-table-body');
    const refreshIcon = document.getElementById('refresh-icon');
    if (refreshIcon) refreshIcon.classList.add('fa-spin');

    const params = new URLSearchParams({ year: currentYear, page: String(logState.page) });
    if (logState.source) params.set('source', logState.source);
    if (logState.category) params.set('category', logState.category);
    if (logState.q) params.set('q', logState.q);

    try {
        const result = await apiFetchJson(`/api/activity-logs?${params.toString()}`);
        if (!result || seq !== logRequestSeq) return;

        if (!result.success) {
            tbody.innerHTML = emptyRow(escapeHtml(result.message || 'Gagal memuat riwayat aktivitas.'), 'text-rose-500');
            return;
        }

        logState.lastPage = result.meta.last_page || 1;
        lastLogs = result.data || [];
        renderLogTable(lastLogs);
        renderLogMeta(result.meta);
    } catch (err) {
        console.error('Gagal memuat riwayat aktivitas:', err);
        if (seq === logRequestSeq) {
            tbody.innerHTML = emptyRow('Gagal memuat riwayat aktivitas. Periksa koneksi lalu coba lagi.', 'text-rose-500');
        }
    } finally {
        if (refreshIcon && seq === logRequestSeq) refreshIcon.classList.remove('fa-spin');
    }
}

function emptyRow(message, colorClass = 'text-slate-400') {
    return `<tr><td colspan="6" class="text-center py-10 ${colorClass} text-xs">${message}</td></tr>`;
}

function renderLogMeta(meta) {
    const summary = document.getElementById('log-summary');
    const pageInfo = document.getElementById('log-page-info');
    const total = meta.total || 0;

    if (summary) summary.innerText = `${total.toLocaleString('id-ID')} aktivitas tercatat`;
    if (pageInfo) {
        pageInfo.innerText = total > 0
            ? `Menampilkan ${meta.from}–${meta.to} dari ${total.toLocaleString('id-ID')} • Halaman ${meta.current_page} dari ${meta.last_page}`
            : '';
    }
    document.getElementById('log-prev').disabled = meta.current_page <= 1;
    document.getElementById('log-next').disabled = meta.current_page >= meta.last_page;
}

const LOG_SOURCE_BADGE = {
    web: '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-50 text-[#0e5935] text-[10px] font-bold"><i class="fa-solid fa-globe text-[9px]"></i>Web</span>',
    spreadsheet: '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 text-amber-700 text-[10px] font-bold"><i class="fa-solid fa-table text-[9px]"></i>Spreadsheet</span>',
    sistem: '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 text-slate-500 text-[10px] font-bold"><i class="fa-solid fa-gear text-[9px]"></i>Sistem</span>',
};

function actionBadgeClass(action) {
    if (action.endsWith('_delete') || action === 'login_failed' || action === 'login_locked') return 'bg-rose-50 text-rose-600';
    if (action.endsWith('_create') || action === 'sync_initial') return 'bg-emerald-50 text-emerald-700';
    if (action === 'spp_milestone') return 'bg-sky-50 text-sky-700';
    if (action.endsWith('_update')) return 'bg-amber-50 text-amber-700';
    return 'bg-slate-100 text-slate-600';
}

function renderLogTable(logs) {
    const tbody = document.getElementById('log-table-body');
    if (!logs.length) {
        tbody.innerHTML = emptyRow('Belum ada aktivitas yang cocok dengan filter ini.');
        return;
    }

    tbody.innerHTML = logs.map(log => {
        const hasChanges = Array.isArray(log.changes) && log.changes.length > 0;
        const isOpen = logState.expanded.has(log.id);
        const userCell = log.user_name
            ? `<span class="font-semibold text-slate-800">${escapeHtml(log.user_name)}</span>`
            : '<span class="text-slate-400 italic">Tidak diketahui</span>';

        let html = `
            <tr class="hover:bg-slate-50/70 ${hasChanges ? 'cursor-pointer' : ''}" ${hasChanges ? `onclick="toggleLogDetail(${log.id})"` : ''}>
                <td class="py-3 px-5 whitespace-nowrap align-top">
                    <div class="font-semibold text-slate-800">${escapeHtml(log.date)}</div>
                    <div class="text-[11px] text-slate-400">${escapeHtml(log.time)}</div>
                </td>
                <td class="py-3 px-4 whitespace-nowrap align-top">${userCell}</td>
                <td class="py-3 px-4 whitespace-nowrap align-top">
                    <span class="inline-block px-2 py-0.5 rounded-lg text-[10px] font-bold ${actionBadgeClass(log.action)}">${escapeHtml(log.action_label)}</span>
                </td>
                <td class="py-3 px-4 align-top text-slate-600 min-w-[260px]">${escapeHtml(log.description)}</td>
                <td class="py-3 px-4 whitespace-nowrap align-top">${LOG_SOURCE_BADGE[log.source] || escapeHtml(log.source)}</td>
                <td class="py-3 px-4 text-right whitespace-nowrap align-top">
                    ${hasChanges
                        ? `<span class="inline-flex items-center gap-1 text-[11px] font-bold text-[#0e5935]">${log.changes.length} kolom <i class="fa-solid fa-chevron-down text-[9px] transition-transform ${isOpen ? 'rotate-180' : ''}"></i></span>`
                        : '<span class="text-slate-300">–</span>'}
                </td>
            </tr>
        `;

        if (hasChanges && isOpen) {
            html += `
                <tr class="bg-slate-50/60">
                    <td colspan="6" class="px-5 py-3">
                        <table class="w-full text-[11px] border border-slate-200 rounded-xl overflow-hidden bg-white">
                            <thead class="bg-slate-50 text-slate-400">
                                <tr>
                                    <th class="py-2 px-3 text-left font-semibold w-1/4">Kolom</th>
                                    <th class="py-2 px-3 text-left font-semibold">Sebelum</th>
                                    <th class="py-2 px-3 text-left font-semibold">Sesudah</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                ${log.changes.map(c => `
                                    <tr>
                                        <td class="py-1.5 px-3 font-bold text-slate-600">${escapeHtml(c.label)}</td>
                                        <td class="py-1.5 px-3 text-rose-600 break-all">${formatChangeValue(c.old)}</td>
                                        <td class="py-1.5 px-3 text-emerald-700 break-all">${formatChangeValue(c.new)}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </td>
                </tr>
            `;
        }
        return html;
    }).join('');
}

function formatChangeValue(value) {
    if (value === null || value === undefined || String(value).trim() === '') {
        return '<span class="text-slate-300 italic">kosong</span>';
    }
    return escapeHtml(value);
}

function toggleLogDetail(id) {
    if (logState.expanded.has(id)) {
        logState.expanded.delete(id);
    } else {
        logState.expanded.add(id);
    }
    renderLogTable(lastLogs);
}
