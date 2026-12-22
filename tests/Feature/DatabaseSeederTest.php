<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_password_awal_dari_env_atau_acak_tanpa_password_bawaan(): void
    {
        putenv('SEED_ADMIN_PASSWORD=DariEnv#123');
        $_ENV['SEED_ADMIN_PASSWORD'] = $_SERVER['SEED_ADMIN_PASSWORD'] = 'DariEnv#123';
        try {
            $this->seed(DatabaseSeeder::class);
        } finally {
            putenv('SEED_ADMIN_PASSWORD');
            unset($_ENV['SEED_ADMIN_PASSWORD'], $_SERVER['SEED_ADMIN_PASSWORD']);
        }

        $this->assertTrue(Hash::check('DariEnv#123', User::where('username', 'admin')->value('password')));
        $this->assertSame('read_only', User::where('username', 'viewer')->value('role'));
    }
}
