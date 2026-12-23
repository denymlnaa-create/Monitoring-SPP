<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PasswordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function __construct(protected ActivityLogger $activityLogger)
    {
    }

    /**
     * GET /api/users
     * Daftar akun pengguna Satker untuk halaman Kelola Pengguna.
     */
    public function index(): JsonResponse
    {
        $users = User::select('id', 'name', 'username', 'role', 'created_at')
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 WHEN role = 'editor' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->get()
            ->map(function (User $user) {
                $user->role = $user->role === 'viewer' ? 'read_only' : $user->role;
                return $user;
            });

        return response()->json([
            'success' => true,
            'data'    => $users,
        ]);
    }

    /**
     * POST /api/users
     * Tambah akun pengguna baru oleh Admin.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'username' => strtolower(trim((string) $request->input('username', ''))),
        ]);

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/', 'unique:users,username'],
            'password' => PasswordRules::rules(),
            'role'     => 'required|in:admin,editor,read_only',
        ], [
            'name.required'     => 'Nama lengkap wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.min'      => 'Username minimal 3 karakter.',
            'username.regex'    => 'Username hanya boleh berisi huruf, angka, titik, strip (-), atau underscore (_).',
            'username.unique'   => 'Username sudah digunakan akun lain.',
            ...PasswordRules::messages(),
            'password.required' => 'Password wajib diisi untuk akun baru.',
            'role.in'           => 'Peran harus Admin, Editor, atau Read Only.',
        ]);

        $email = $validated['username'] . '@psp.pertanian.go.id';
        if (User::where('email', $email)->exists()) {
            $email = $validated['username'] . '.' . time() . '@psp.pertanian.go.id';
        }

        $user = User::create([
            'name'     => trim($validated['name']),
            'username' => $validated['username'],
            'email'    => $email,
            'password' => Hash::make($validated['password']),
            'role'     => $validated['role'],
        ]);

        $this->activityLogger->log('user_create', "Menambah akun '{$user->username}' ({$user->roleLabel()}).", [
            'subject_type' => 'user',
            'subject_key'  => $user->username,
            'new'          => $user->only(['name', 'username', 'role']),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun '{$user->username}' berhasil ditambahkan.",
            'data'    => $user->only(['id', 'name', 'username', 'role', 'created_at']),
        ], 201);
    }

    /**
     * PUT /api/users/{id}
     * Perbarui nama, username, peran, atau reset password akun pengguna.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akun pengguna tidak ditemukan.',
            ], 404);
        }

        $request->merge([
            'username' => strtolower(trim((string) $request->input('username', ''))),
        ]);

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/', "unique:users,username,{$id}"],
            'password' => PasswordRules::rules(required: false),
            'role'     => 'required|in:admin,editor,read_only',
        ], [
            'name.required'     => 'Nama lengkap wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.min'      => 'Username minimal 3 karakter.',
            'username.regex'    => 'Username hanya boleh berisi huruf, angka, titik, strip (-), atau underscore (_).',
            'username.unique'   => 'Username sudah digunakan akun lain.',
            ...PasswordRules::messages('password', 'Password baru'),
            'role.in'           => 'Peran harus Admin, Editor, atau Read Only.',
        ]);

        if ($user->isAdmin() && $validated['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal harus tersisa satu akun dengan peran Admin.',
            ], 422);
        }

        $payload = [
            'name'     => trim($validated['name']),
            'username' => $validated['username'],
            'role'     => $validated['role'],
        ];

        $before = $user->only(['name', 'username', 'role']);

        if (!empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $user->update($payload);

        $after = $user->only(['name', 'username', 'role']);
        $oldValues = array_diff_assoc($before, $after);
        $newValues = array_intersect_key($after, $oldValues);
        if (!empty($validated['password'])) {
            // Password tidak pernah disimpan di log, hanya ditandai bahwa direset
            $newValues['password'] = 'direset';
        }
        $this->activityLogger->log('user_update', "Mengubah akun '{$user->username}'.", [
            'subject_type' => 'user',
            'subject_key'  => $user->username,
            'old'          => $oldValues ?: null,
            'new'          => $newValues ?: null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Data akun '{$user->username}' berhasil diperbarui.",
            'data'    => $user->only(['id', 'name', 'username', 'role', 'created_at']),
        ]);
    }

    /**
     * DELETE /api/users/{id}
     * Hapus akun pengguna Satker.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akun pengguna tidak ditemukan.',
            ], 404);
        }

        if ((int) $request->user()?->id === (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus akun yang sedang aktif digunakan.',
            ], 422);
        }

        if ($user->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal harus tersisa satu akun dengan peran Admin.',
            ], 422);
        }

        $username = $user->username;
        $deleted = $user->only(['name', 'username', 'role']);
        $user->delete();

        $this->activityLogger->log('user_delete', "Menghapus akun '{$username}'.", [
            'subject_type' => 'user',
            'subject_key'  => $username,
            'old'          => $deleted,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun '{$username}' berhasil dihapus.",
        ]);
    }
}
