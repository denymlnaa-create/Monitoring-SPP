<!-- ============================================================== -->
<!-- MODAL KELOLA AKUN PENGGUNA SATKER (KHUSUS EDITOR / ADMIN)      -->
<!-- ============================================================== -->
<div id="modal-kelola-user" onclick="if (event.target === this) closeModalUsers()" class="modal-backdrop fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4">
    <div class="modal-card bg-white rounded-2xl max-w-3xl w-full shadow-2xl flex flex-col overflow-hidden max-h-[92vh]">

        <!-- Header Modal -->
        <div class="p-5 sm:p-6 pb-4 border-b border-slate-200 flex items-start justify-between bg-slate-50/70">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-[#0e5935] flex items-center justify-center font-bold text-base flex-shrink-0">
                    <i class="fa-solid fa-users-gear"></i>
                </div>
                <div>
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900">Kelola Akun Pengguna</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Tambahkan, ubah hak akses (Admin / Editor / Read Only), atau atur ulang password akun Satker.</p>
                </div>
            </div>
            <button type="button" onclick="closeModalUsers()" class="text-slate-400 hover:text-slate-600 text-lg p-1 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Isi Modal (Scrollable) -->
        <div class="p-5 sm:p-6 overflow-y-auto modal-scroll space-y-6 text-xs">

            <!-- 1. Form Tambah / Ubah Akun -->
            <form id="form-kelola-user" onsubmit="handleUserSubmit(event)" class="bg-slate-50/80 border border-slate-200 rounded-2xl p-4 sm:p-5 space-y-4">
                <input type="hidden" id="user_edit_id" value="">

                <div class="flex items-center justify-between">
                    <h4 id="user-form-title" class="text-[11px] font-extrabold text-[#0e5935] uppercase tracking-wider flex items-center space-x-1.5">
                        <i class="fa-solid fa-user-plus"></i>
                        <span>Tambah Akun Baru</span>
                    </h4>
                    <button type="button" id="btn-cancel-edit-user" onclick="resetUserForm()" class="hidden text-[11px] font-semibold text-slate-500 hover:text-slate-800 underline">
                        Batal Edit &amp; Buat Baru
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="user_name_input" class="block font-semibold text-slate-700 mb-1">Nama Lengkap <span class="text-[#0e5935]">*</span></label>
                        <input type="text" id="user_name_input" required placeholder="Contoh: Staf Keuangan PPK"
                            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-1 focus:ring-[#0e5935]">
                    </div>
                    <div>
                        <label for="user_username_input" class="block font-semibold text-slate-700 mb-1">Username <span class="text-[#0e5935]">*</span></label>
                        <input type="text" id="user_username_input" required placeholder="Contoh: staf_ppk"
                            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-1 focus:ring-[#0e5935]">
                    </div>
                    <div>
                        <label for="user_role_input" class="block font-semibold text-slate-700 mb-1">Hak Akses (Role)</label>
                        <select id="user_role_input" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] font-semibold">
                            <option value="read_only">Read Only (Hanya Lihat)</option>
                            <option value="editor">Editor (Kelola Data SPP)</option>
                            <option value="admin">Admin (Akses Penuh &amp; Kelola Akun)</option>
                        </select>
                    </div>
                    <div>
                        <label for="user_password_input" class="block font-semibold text-slate-700 mb-1">Password <span id="user-password-required-mark" class="text-[#0e5935]">*</span></label>
                        <div class="relative">
                            <input type="password" id="user_password_input" required minlength="8" placeholder="Min. 8 karakter, huruf &amp; angka"
                                class="w-full px-3 py-2 pr-9 bg-white border border-slate-300 rounded-xl outline-none focus:border-[#0e5935] focus:ring-1 focus:ring-[#0e5935]">
                            <button type="button" onclick="toggleUserPasswordVisibility()" title="Lihat / sembunyikan password"
                                class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-600">
                                <i id="user-password-eye" class="fa-regular fa-eye text-xs"></i>
                            </button>
                        </div>
                        <p id="user-password-hint" class="text-[10px] text-slate-400 mt-1">Wajib diisi untuk akun baru: minimal 8 karakter, berisi huruf dan angka.</p>
                    </div>
                </div>

                <div class="flex items-center justify-end pt-1">
                    <button type="submit" id="btn-submit-user" class="px-4 py-2 bg-[#0e5935] hover:bg-[#0b4d2c] text-white font-bold rounded-xl text-xs transition flex items-center space-x-1.5 shadow-xs">
                        <i class="fa-solid fa-check text-xs"></i>
                        <span>Simpan Akun</span>
                    </button>
                </div>
            </form>

            <!-- 2. Daftar Akun Terdaftar -->
            <div>
                <div class="flex items-center justify-between mb-2.5">
                    <h4 class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">Daftar Akun Satker Terdaftar</h4>
                    <span id="users-total-badge" class="text-[11px] font-bold text-slate-500">Memuat...</span>
                </div>

                <div class="border border-slate-200 rounded-2xl overflow-hidden bg-white">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="text-slate-400 font-bold border-b border-slate-100 text-[11px] bg-slate-50/60">
                                    <th class="py-2.5 px-4 font-semibold">Nama Pengguna</th>
                                    <th class="py-2.5 px-4 font-semibold">Username</th>
                                    <th class="py-2.5 px-4 font-semibold">Hak Akses</th>
                                    <th class="py-2.5 px-4 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="users-table-body" class="divide-y divide-slate-100 text-slate-700">
                                <tr>
                                    <td colspan="4" class="text-center py-6 text-slate-400">
                                        <i class="fa-solid fa-spinner fa-spin text-emerald-600 mr-1.5"></i> Memuat daftar akun...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

        <!-- Footer Modal -->
        <div class="p-4 sm:p-5 border-t border-slate-200 bg-slate-50 flex items-center justify-between">
            <span class="text-[11px] text-slate-400">Perubahan akun langsung aktif pada sesi login berikutnya.</span>
            <button type="button" onclick="closeModalUsers()" class="px-4 py-2 border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold rounded-xl text-xs transition">
                Tutup
            </button>
        </div>

    </div>
</div>
