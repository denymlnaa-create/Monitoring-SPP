<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_ulang_tidak_mengembalikan_password_yang_sudah_diganti(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('username', 'admin')->first();
        $admin->update(['password' => Hash::make('PasswordBaru#2027'), 'name' => 'Nama Diganti']);

        $this->seed(DatabaseSeeder::class);

        $admin->refresh();
        $this->assertTrue(Hash::check('PasswordBaru#2027', $admin->password));
        $this->assertSame('Nama Diganti', $admin->name);
        $this->assertSame(1, User::where('username', 'admin')->count());
    }

    public function test_password_awal_dari_env_dan_yang_kosong_dibuat_acak(): void
    {
        $env = [
            'SEED_ADMIN_PASSWORD' => 'DariEnv#123',
            'SEED_EDITOR_PASSWORD' => '',
            'SEED_VIEWER_PASSWORD' => '',
        ];
        foreach ($env as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        try {
            Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);
            $output = Artisan::output();
        } finally {
            foreach (array_keys($env) as $key) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }

        // Admin: password dari .env dipakai dan tidak ikut dicetak ke terminal.
        $this->assertTrue(Hash::check('DariEnv#123', User::where('username', 'admin')->value('password')));
        $this->assertStringNotContainsString('DariEnv#123', $output);

        // Editor & viewer: password acak dicetak sekali dan benar-benar bisa dipakai login.
        foreach (['editor', 'viewer'] as $username) {
            $this->assertMatchesRegularExpression("/Akun {$username} dibuat\. Password awal: \S+/", $output);
            preg_match("/Akun {$username} dibuat\. Password awal: (\S+)/", $output, $m);
            $this->assertSame(14, strlen($m[1]));
            $this->assertTrue(Hash::check($m[1], User::where('username', $username)->value('password')));
        }

        $this->assertSame('read_only', User::where('username', 'viewer')->value('role'));
    }
}
