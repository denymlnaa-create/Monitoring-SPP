<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Membuat akun awal admin, editor, dan viewer.
     *
     * - Akun yang SUDAH ADA tidak disentuh (password yang sudah diganti tidak kembali ke awal).
     * - Password awal diambil dari .env (SEED_ADMIN_PASSWORD, dst). Bila kosong, dibuat acak
     *   dan ditampilkan sekali di terminal. Tidak ada password yang tertulis di kode.
     */
    public function run(): void
    {
        $akun = [
            ['username' => 'admin', 'name' => 'Dika', 'email' => 'admin@psp.pertanian.go.id', 'role' => 'admin', 'env' => 'SEED_ADMIN_PASSWORD'],
            ['username' => 'editor', 'name' => 'Staf Keuangan', 'email' => 'editor@psp.pertanian.go.id', 'role' => 'editor', 'env' => 'SEED_EDITOR_PASSWORD'],
            ['username' => 'viewer', 'name' => 'Monitoring Pimpinan', 'email' => 'viewer@psp.pertanian.go.id', 'role' => 'read_only', 'env' => 'SEED_VIEWER_PASSWORD'],
        ];

        foreach ($akun as $a) {
            if (User::where('username', $a['username'])->exists()) {
                $this->command?->line("Akun {$a['username']} sudah ada, dilewati (password tidak diubah).");

                continue;
            }

            $dariEnv = (string) env($a['env'], '');
            $password = $dariEnv !== '' ? $dariEnv : Str::password(14, symbols: false);

            User::create([
                'username' => $a['username'],
                'name' => $a['name'],
                'email' => $a['email'],
                'password' => Hash::make($password),
                'role' => $a['role'],
            ]);

            $this->command?->warn($dariEnv !== ''
                ? "Akun {$a['username']} dibuat dengan password dari {$a['env']} di .env. Segera ganti setelah login."
                : "Akun {$a['username']} dibuat. Password awal: {$password} (catat sekarang, tidak ditampilkan lagi; segera ganti setelah login).");
        }
    }
}
