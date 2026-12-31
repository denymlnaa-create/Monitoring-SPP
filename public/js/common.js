// ==========================================
// UTILITAS BERSAMA, AUTENTIKASI & DROPDOWN TAHUN
// ==========================================
function resolveInitialYear() {
    const urlYear = (new URLSearchParams(window.location.search).get('year') || '').trim();
    return /^\d{4}$/.test(urlYear) ? urlYear : '2026';
}

let currentYear = resolveInitialYear();
let availableYears = [];
let activeSheetId = null;
let statusSeq = 0;
let lastSyncTime = '';

function isAdminUser() {
    return Boolean(window.APP_AUTH && window.APP_AUTH.isAdmin);
}

function isEditorUser() {
    return Boolean(window.APP_AUTH && (window.APP_AUTH.canEdit || window.APP_AUTH.isEditor));
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatRupiahClient(value) {
    const num = Number(value) || 0;
    return 'Rp ' + num.toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function handleUnauthorizedResponse(res) {
    if (res && res.status === 401) {
        window.location.href = '/login';
        return true;
    }
    return false;
}

async function apiFetchJson(url, options = {}) {
    const writesSpp = /^\/api\/spp(?:\/|$)/.test(url) && (options.method || 'GET') !== 'GET';
    if (writesSpp && activeSheetId === null) {
        throw new Error('Data tahun belum terverifikasi. Muat ulang sebelum menyimpan.');
    }
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch(url, {
        ...options,
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(writesSpp ? { 'X-SPP-Tab': String(activeSheetId) } : {}),
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            ...(options.headers || {}),
        },
    });
    if (handleUnauthorizedResponse(res)) {
        return null;
    }
    return await res.json();
}

let toastTimeout = null;
function showToast(message, type = 'info') {
    const toast = document.getElementById('toast');
    const msgEl = document.getElementById('toast-message');
    const iconEl = document.getElementById('toast-icon');
    if (!toast || !msgEl || !iconEl) return;

    msgEl.innerText = message;
    if (type === 'success') {
        iconEl.innerHTML = '<i class="fa-solid fa-circle-check text-emerald-400"></i>';
    } else if (type === 'error') {
        iconEl.innerHTML = '<i class="fa-solid fa-circle-xmark text-rose-400"></i>';
    } else {
        iconEl.innerHTML = '<i class="fa-solid fa-circle-info text-blue-400"></i>';
    }

    toast.classList.remove('translate-y-8', 'scale-95', 'opacity-0');
    if (toastTimeout) clearTimeout(toastTimeout);
    toastTimeout = setTimeout(() => {
        toast.classList.add('translate-y-8', 'scale-95', 'opacity-0');
    }, 3500);
}

function toggleSmoothDrawer(menuId, chevronId, btnId, onBeforeOpen = null) {
    const menu = document.getElementById(menuId);
    if (!menu) return;
    if (menu.classList.contains('hidden')) {
        if (typeof onBeforeOpen === 'function') onBeforeOpen();
        openSmoothDrawer(menuId, chevronId, btnId);
    } else {
        closeSmoothDrawer(menuId, chevronId, btnId);
    }
}

function openSmoothDrawer(menuId, chevronId, btnId) {
    const menu = document.getElementById(menuId);
    const chevron = document.getElementById(chevronId);
    const btn = document.getElementById(btnId);
    if (!menu) return;

    if (menu._closeTimer) {
        clearTimeout(menu._closeTimer);
        menu._closeTimer = null;
    }
    menu.classList.remove('hidden');
    void menu.offsetWidth;
    requestAnimationFrame(() => {
        menu.classList.add('is-open');
    });
    if (chevron) chevron.classList.add('rotate-180');
    if (btn) btn.setAttribute('aria-expanded', 'true');
}

function closeSmoothDrawer(menuId, chevronId, btnId) {
    const menu = document.getElementById(menuId);
    const chevron = document.getElementById(chevronId);
    const btn = document.getElementById(btnId);
    if (!menu || menu.classList.contains('hidden')) return;

    menu.classList.remove('is-open');
    if (chevron) chevron.classList.remove('rotate-180');
    if (btn) btn.setAttribute('aria-expanded', 'false');

    if (menu._closeTimer) clearTimeout(menu._closeTimer);
    menu._closeTimer = setTimeout(() => {
        menu.classList.add('hidden');
        menu._closeTimer = null;
    }, 200);
}

function toggleYearDrawer() {
    toggleSmoothDrawer(
        'year-drawer-menu',
        'year-drawer-chevron',
        'year-drawer-btn',
        () => {
            if (typeof closeFilterDrawer === 'function') closeFilterDrawer();
        }
    );
}

function openYearDrawer() {
    if (typeof closeFilterDrawer === 'function') closeFilterDrawer();
    openSmoothDrawer('year-drawer-menu', 'year-drawer-chevron', 'year-drawer-btn');
}

function closeYearDrawer() {
    closeSmoothDrawer('year-drawer-menu', 'year-drawer-chevron', 'year-drawer-btn');
    toggleOlderYears(false);
}

function syncYearNavigationLinks() {
    document.querySelectorAll('.active-year-label').forEach(el => {
        el.innerText = currentYear;
    });

    const activeLabel = document.getElementById('year-active-label');
    if (activeLabel) activeLabel.innerText = currentYear;

    const routes = window.APP_ROUTES || {};
    const yearParam = `?year=${encodeURIComponent(currentYear)}`;
    for (const [id, path] of [['nav-logo-dashboard', routes.dashboard], ['nav-panduan-btn', routes.panduan]]) {
        const link = document.getElementById(id);
        if (link && path) link.href = path + yearParam;
    }

    const rekapBtn = document.getElementById('nav-rekap-sp2d-btn');
    if (rekapBtn && routes.rekapSp2d) {
        rekapBtn.href = `${routes.rekapSp2d}${yearParam}`;
    }

    const backHeaderBtn = document.getElementById('nav-back-dashboard-btn');
    if (backHeaderBtn && routes.dashboard) {
        backHeaderBtn.href = `${routes.dashboard}${yearParam}`;
    }

    const backPageBtn = document.getElementById('rekap-back-link');
    if (backPageBtn && routes.dashboard) {
        backPageBtn.href = `${routes.dashboard}${yearParam}`;
    }

    const riwayatBtn = document.getElementById('nav-riwayat-btn');
    if (riwayatBtn && routes.riwayat) {
        riwayatBtn.href = `${routes.riwayat}${yearParam}`;
    }
}

async function fetchStatus() {
    const seq = ++statusSeq;
    try {
        const result = await apiFetchJson('/api/status');
        if (seq === statusSeq && result?.success && Array.isArray(result.years)) {
            renderYearSwitcher(result.years);
            return true;
        }
    } catch (err) {
        console.error("Gagal memeriksa status koneksi:", err);
    }
    if (seq === statusSeq) {
        const list = document.getElementById('year-dropdown-list');
        if (list && !availableYears.length) list.textContent = 'Gagal memuat tahun.';
    }
    return false;
}

function setSyncStatus(state, sheetId = null) {
    const ok = state === 'ok';
    // Saat gagal menyegarkan data, dashboard dapat mempertahankan ID tab asal.
    // Server tetap memeriksa ID dan versi baris sebelum menulis perubahan.
    activeSheetId = sheetId;
    const add = document.getElementById('btn-tambah-spp');
    if (add) add.disabled = !ok || activeSheetId === null;
    const text = document.getElementById('live-status-text');
    if (!text) return;
    if (ok) lastSyncTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    text.textContent = { ok: 'Tersinkron', loading: 'Memuat…', failed: 'Gagal sinkron', missing: 'Tab tidak ada' }[state];
    text.classList.toggle('text-[#0e5935]', ok);
    text.classList.toggle('text-red-600', !ok && state !== 'loading');
    const btn = document.getElementById('refresh-data-btn');
    if (btn) btn.title = 'Muat ulang data' + (lastSyncTime ? ` · Terakhir berhasil pukul ${lastSyncTime}` : '');
}

function syncLoaded(result) {
    if (Array.isArray(result.years)) {
        statusSeq++;
        renderYearSwitcher(result.years);
    }
    setSyncStatus('ok', result.sheet_id ?? null);
}

async function resolveMissingYear(year) {
    if (year !== currentYear) return;
    setSyncStatus('missing');
    if (!await fetchStatus() || year !== currentYear) return;
    if (!availableYears.length) {
        showToast('Tidak ada tab tahun yang tersedia.', 'error');
        return;
    }
    if (availableYears.includes(year) || (typeof isAnyModalOpen === 'function' && isAnyModalOpen())) return;
    const next = availableYears[0];
    showToast(`Tab ${year} tidak tersedia. Beralih ke ${next}.`, 'info');
    switchYear(next);
}

function renderYearSwitcher(years) {
    availableYears = [...new Set(years.map(String).filter(y => /^\d{4}$/.test(y)))].sort().reverse();
    const activeLabel = document.getElementById('year-active-label');
    if (activeLabel) activeLabel.innerText = availableYears.includes(currentYear) ? currentYear : 'Pilih';

    const listEl = document.getElementById('year-dropdown-list');
    if (!listEl) return;
    listEl.innerHTML = yearButtons(availableYears.slice(0, 3)) || '<p class="p-2">Belum ada tab tahun.</p>';
    document.getElementById('year-more')?.classList.toggle('hidden', availableYears.length <= 3);
    if (availableYears.length <= 3) toggleOlderYears(false);
    else renderOlderYears();
}

function yearButtons(years) {
    let html = '';
    years.forEach(y => {
        const isActive = (String(y) === String(currentYear));
        const activeClass = isActive
            ? 'bg-emerald-50 text-[#0e5935] font-bold'
            : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-semibold';
        const checkIcon = isActive ? '<i class="fa-solid fa-check text-[10px]"></i>' : '';
        html += `
            <button type="button" onclick="switchYear('${escapeHtml(y)}')" id="tab-year-${escapeHtml(y)}"
                class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs transition-all ${activeClass}">
                <span>${escapeHtml(y)}</span>
                ${checkIcon}
            </button>
        `;
    });
    return html;
}

function toggleOlderYears(open) {
    const panel = document.getElementById('year-older');
    if (!panel) return;
    const show = open ?? panel.classList.contains('hidden');
    panel.classList.toggle('hidden', !show);
    const btn = document.getElementById('year-more');
    btn.setAttribute('aria-expanded', String(show));
    btn.textContent = show ? 'Tutup daftar lainnya' : 'Tahun lainnya';
    const input = document.getElementById('year-search');
    input.value = '';
    if (show) {
        renderOlderYears();
        input.focus();
    }
}

function renderOlderYears() {
    const list = document.getElementById('year-old-list');
    if (!list) return;
    const q = document.getElementById('year-search').value.trim();
    list.innerHTML = yearButtons(availableYears.slice(3).filter(y => y.includes(q)))
        || '<p class="p-2 text-xs text-slate-500">Tahun tidak ditemukan.</p>';
}

function switchYear(year) {
    if (!availableYears.includes(String(year))) return;
    if (typeof isAnyModalOpen === 'function' && isAnyModalOpen()) {
        showToast('Tutup jendela berkas sebelum mengganti tahun.', 'info');
        return;
    }
    activeSheetId = null;
    lastSyncTime = '';
    currentYear = String(year);
    renderYearSwitcher(availableYears);
    syncYearNavigationLinks();
    closeYearDrawer();

    try {
        const nextUrl = `${window.location.pathname}?year=${encodeURIComponent(currentYear)}`;
        window.history.replaceState({}, '', nextUrl);
    } catch (e) {}

    if (typeof window.onYearChanged === 'function') {
        window.onYearChanged(currentYear);
    }
}

async function promptCreateNewYear() {
    closeYearDrawer();
    if (!isAdminUser()) {
        showToast("Fitur tambah tahun baru khusus untuk akun Admin.", "error");
        return;
    }
    const newYear = prompt("Masukkan tahun anggaran baru (contoh: 2028):");
    if (newYear === null) return;
    if (!/^\d{4}$/.test(newYear.trim())) {
        showToast('Tahun anggaran harus terdiri dari 4 angka.', 'error');
        return;
    }

    try {
        const result = await apiFetchJson('/api/sheets/create', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ year: newYear.trim() })
        });
        if (!result) return;
        if (result.success) {
            showToast(result.message, "success");
            renderYearSwitcher([...availableYears, newYear.trim()]);
            switchYear(newYear.trim());
        } else {
            showToast(result.message, "error");
        }
    } catch (err) {
        showToast("Gagal membuat sheet: " + err.message, "error");
    }
}

function refreshData() {
    if (typeof isAnyModalOpen === 'function' && isAnyModalOpen()) return;
    if (typeof window.onYearChanged === 'function') {
        window.onYearChanged(currentYear);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    syncYearNavigationLinks();
    fetchStatus();

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeYearDrawer();
            const password = document.getElementById('modal-ganti-password');
            if (password && !password.classList.contains('hidden')) {
                e.preventDefault();
                closeModalPassword();
            }
        }
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#year-drawer-wrapper')) {
            closeYearDrawer();
        }
    });

    if (typeof window.onPageReady === 'function') {
        window.onPageReady();
    }
});

// ==========================================
// GANTI PASSWORD AKUN SENDIRI (SEMUA PERAN)
// ==========================================
function openModalPassword() {
    const modal = document.getElementById('modal-ganti-password');
    if (!modal) return;
    clearTimeout(modal._closeTimer);
    document.getElementById('form-ganti-password')?.reset();
    showPasswordError('');
    modal.classList.remove('hidden');
    void modal.offsetWidth;
    requestAnimationFrame(() => modal.classList.add('is-open'));
    setTimeout(() => document.getElementById('pwd_current')?.focus(), 80);
}

function closeModalPassword() {
    const modal = document.getElementById('modal-ganti-password');
    if (!modal || modal.classList.contains('hidden')) return;
    modal.classList.remove('is-open');
    modal._closeTimer = setTimeout(() => modal.classList.add('hidden'), 240);
}

function showPasswordError(message) {
    const el = document.getElementById('pwd-error');
    if (!el) return;
    el.innerText = message;
    el.classList.toggle('hidden', !message);
}

async function handlePasswordSubmit(e) {
    e.preventDefault();
    const current = document.getElementById('pwd_current').value;
    const password = document.getElementById('pwd_new').value;
    const confirmation = document.getElementById('pwd_confirm').value;

    // Pengecekan cepat di browser; aturan sebenarnya tetap dicek server
    if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
        showPasswordError('Password baru minimal 8 karakter, berisi huruf dan angka.');
        return;
    }
    if (password !== confirmation) {
        showPasswordError('Ulangi password baru belum sama.');
        return;
    }

    const btn = document.getElementById('btn-save-password');
    if (btn) btn.disabled = true;
    try {
        const result = await apiFetchJson('/api/profile/password', {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ current_password: current, password, password_confirmation: confirmation }),
        });
        if (!result) return;
        if (result.success) {
            closeModalPassword();
            showToast(result.message || 'Password berhasil diganti.', 'success');
        } else {
            const firstError = result.errors ? Object.values(result.errors)[0]?.[0] : null;
            showPasswordError(firstError || result.message || 'Gagal mengganti password.');
        }
    } catch (err) {
        showPasswordError('Terjadi kesalahan: ' + err.message);
    } finally {
        if (btn) btn.disabled = false;
    }
}
