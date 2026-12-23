<!-- ============================================================== -->
<!-- MODAL GANTI PASSWORD AKUN SENDIRI (SEMUA PERAN)                 -->
<!-- ============================================================== -->
<div id="modal-ganti-password" onclick="if (event.target === this) closeModalPassword()" class="modal-backdrop fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4">
    <div class="modal-card bg-white rounded-2xl max-w-md w-full shadow-2xl flex flex-col overflow-hidden">
        <div class="p-5 pb-4 border-b border-slate-200 flex items-start justify-between bg-slate-50/70">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-[#0e5935] flex items-center justify-center font-bold text-base flex-shrink-0">
                    <i class="fa-solid fa-key"></i>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Ganti Password</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Akun <b>{{ auth()->user()->username }}</b></p>
                </div>
            </div>
            <button type="button" onclick="closeModalPassword()" class="text-slate-400 hover:text-slate-600 text-lg p-1 transition" aria-label="Tutup">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="form-ganti-password" onsubmit="handlePasswordSubmit(event)" class="p-5 space-y-3.5 text-xs">
            <div>
                <label for="pwd_current" class="block font-bold text-slate-700 mb-1">Password lama</label>
                <input type="password" id="pwd_current" name="current_password" required autocomplete="current-password"
                    class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-2 focus:ring-emerald-100">
            </div>
            <div>
                <label for="pwd_new" class="block font-bold text-slate-700 mb-1">Password baru</label>
                <input type="password" id="pwd_new" name="password" required minlength="8" autocomplete="new-password"
                    class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-2 focus:ring-emerald-100">
                <p class="text-[10px] text-slate-400 mt-1">Minimal 8 karakter, berisi huruf dan angka.</p>
            </div>
            <div>
                <label for="pwd_confirm" class="block font-bold text-slate-700 mb-1">Ulangi password baru</label>
                <input type="password" id="pwd_confirm" name="password_confirmation" required minlength="8" autocomplete="new-password"
                    class="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-2 focus:ring-emerald-100">
            </div>
            <p id="pwd-error" class="hidden text-rose-600 font-semibold"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeModalPassword()" class="px-4 py-2 border border-slate-300 text-slate-600 hover:bg-slate-100 rounded-xl font-semibold transition">Batal</button>
                <button type="submit" id="btn-save-password" class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#0e5935] hover:bg-[#0b4d2c] text-white rounded-xl font-bold transition">
                    <i class="fa-solid fa-check text-xs"></i><span>Simpan Password</span>
                </button>
            </div>
        </form>
    </div>
</div>
