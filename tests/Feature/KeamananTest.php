<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Support\TanggalIndonesia;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

/**
 * Pengamanan sebelum produksi: batas percobaan login, CSRF API, header keamanan,
 * pesan error tidak bocor, kebijakan password, ganti password sendiri, dan pembaca tanggal.
 */
class KeamananTest extends TestCase
{
    use RefreshDatabase;

    protected const CAPTCHA = ['login_captcha_a' => 3, 'login_captcha_b' => 4, 'login_captcha_answer' => 7];

    protected function attemptLogin(string $username, string $password)
    {
        return $this->withSession(self::CAPTCHA)->post('/login', [
            'username' => $username, 'password' => $password, 'captcha_answer' => 7,
        ]);
    }

    public function test_login_dikunci_sementara_setelah_terlalu_banyak_gagal(): void
    {
        User::factory()->create(['username' => 'staf', 'password' => Hash::make('Benar12345')]);

        for ($i = 0; $i < AuthController::MAX_ATTEMPTS_PER_USER; $i++) {
            $this->attemptLogin('staf', 'salah')->assertSessionHasErrors(['username' => 'Username atau password tidak sesuai.']);
        }

        // Password benar pun ditolak selama masa kunci
        $this->attemptLogin('staf', 'Benar12345')->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('username'));

        // Kunci dicatat sekali saja walau dicoba berulang
        $this->attemptLogin('staf', 'Benar12345');
        $this->assertSame(1, ActivityLog::where('action', 'login_locked')->count());

        // Setelah masa kunci lewat, login berhasil
        $this->travel(AuthController::LOCK_SECONDS + 1)->seconds();
        $this->attemptLogin('staf', 'Benar12345')->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_captcha_salah_juga_dihitung_percobaan_gagal(): void
    {
        User::factory()->create(['username' => 'staf', 'password' => Hash::make('Benar12345')]);

        for ($i = 0; $i < AuthController::MAX_ATTEMPTS_PER_USER; $i++) {
            $this->withSession(self::CAPTCHA)->post('/login', ['username' => 'staf', 'password' => 'Benar12345', 'captcha_answer' => 99]);
        }

        $this->attemptLogin('staf', 'Benar12345');
        $this->assertGuest();
    }

    public function test_api_tulis_wajib_token_csrf(): void
    {
        // Laravel melewati cek CSRF saat unit test; paksa aktif untuk tes ini
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $admin = User::factory()->create(['role' => 'admin']);
        $akun = ['name' => 'Baru', 'username' => 'akunbaru', 'password' => 'Rahasia123', 'role' => 'read_only'];

        $this->actingAs($admin)->postJson('/api/users', $akun)
            ->assertStatus(419)
            ->assertJson(['success' => false]);
        $this->assertDatabaseMissing('users', ['username' => 'akunbaru']);

        $this->actingAs($admin)->withSession(['_token' => 'token-uji'])
            ->postJson('/api/users', $akun, ['X-CSRF-TOKEN' => 'token-uji'])
            ->assertCreated();

        // GET tidak perlu token
        $this->actingAs($admin)->getJson('/api/master-data')->assertOk();
    }

    public function test_header_keamanan_terpasang(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy'));
        // HSTS hanya untuk HTTPS
        $response->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');

        $this->actingAs(User::factory()->create())->getJson('/api/master-data')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_halaman_hanya_memuat_aset_dari_server_sendiri(): void
    {
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('http', $csp, 'CSP tidak boleh mengizinkan host luar.');

        $origin = rtrim(url('/'), '/');
        $admin = User::factory()->create(['role' => 'admin']);
        $html = [];

        foreach (['/login', '/', '/rekap-sp2d', '/riwayat-aktivitas', '/panduan'] as $halaman) {
            if ($halaman !== '/login') {
                $this->actingAs($admin);
            }
            $html[$halaman] = $this->get($halaman)->assertOk()->getContent();

            preg_match_all('#<(?:script|link|img|source|iframe)\b[^>]*\b(?:src|href)="([^"]+)"#i', $html[$halaman], $m);
            $this->assertNotEmpty($m[1]);
            foreach ($m[1] as $url) {
                $this->assertStringStartsWith($origin.'/', $url, "Aset dari luar server di {$halaman}: {$url}");
                $path = parse_url($url, PHP_URL_PATH);
                if (preg_match('/\.(css|js|png|woff2)$/', $path)) {
                    $this->assertFileExists(public_path(ltrim($path, '/')), "Aset di {$halaman} tidak ada: {$path}");
                }
            }
        }

        $this->assertStringContainsString('/css/app.css', $html['/']);
        $this->assertStringContainsString('/vendor/chartjs/chart.umd.min.js', $html['/']);
        // html2pdf dimuat saat tombol Unduh PDF ditekan
        $this->assertStringContainsString('vendor\/html2pdf\/html2pdf.bundle.min.js', $html['/panduan']);
        $this->assertFileExists(public_path('vendor/html2pdf/html2pdf.bundle.min.js'));

        // Font yang dirujuk file CSS harus ikut tersimpan
        foreach (['css/app.css', 'vendor/fontawesome/css/all.min.css'] as $css) {
            preg_match_all('#url\(["\']?([^)"\'?\#]+)#', file_get_contents(public_path($css)), $m);
            $this->assertNotEmpty($m[1], "{$css} tidak merujuk font apa pun");
            foreach (array_unique($m[1]) as $rel) {
                $this->assertFileExists(dirname(public_path($css)).'/'.$rel, "Font di {$css} tidak ada: {$rel}");
            }
        }
    }

    public function test_error_mentah_google_tidak_ditampilkan_ke_pengguna(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->andThrow(new GoogleServiceException('{"error":{"code":500,"message":"backendError /var/www/rahasia"}}', 500));
        $this->app->instance(GoogleSheetsService::class, $sheets);

        $response = $this->actingAs(User::factory()->create(['role' => 'read_only']))->getJson('/api/spp?year=2026');

        $response->assertStatus(500)->assertJson(['success' => false]);
        $message = $response->json('message');
        $this->assertStringNotContainsString('backendError', $message);
        $this->assertStringNotContainsString('/var/www', $message);
        $this->assertMatchesRegularExpression('/^Gagal mengambil data SPP: terjadi gangguan .*\(kode: [A-Z0-9]{6}\)\.$/', $message);
    }

    public function test_password_akun_minimal_8_karakter_berisi_huruf_dan_angka(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kirim = fn ($pwd) => $this->actingAs($admin)->postJson('/api/users', ['name' => 'X', 'username' => 'akun'.strlen($pwd).md5($pwd), 'password' => $pwd, 'role' => 'editor']);

        $kirim('abc123')->assertStatus(422)->assertJsonFragment(['password' => ['Password minimal 8 karakter.']]);
        $kirim('abcdefgh')->assertStatus(422)->assertJsonFragment(['password' => ['Password harus berisi huruf dan angka.']]);
        $kirim('12345678')->assertStatus(422)->assertJsonFragment(['password' => ['Password harus berisi huruf dan angka.']]);
        $kirim('abcd1234')->assertCreated();

        // Reset password oleh admin memakai aturan yang sama; kosong = tidak diubah
        $user = User::factory()->create(['username' => 'staf1', 'role' => 'editor']);
        $this->actingAs($admin)->putJson("/api/users/{$user->id}", ['name' => 'Staf', 'username' => 'staf1', 'role' => 'editor', 'password' => 'pendek1'])
            ->assertStatus(422);
        $this->actingAs($admin)->putJson("/api/users/{$user->id}", ['name' => 'Staf', 'username' => 'staf1', 'role' => 'editor', 'password' => ''])
            ->assertOk();
    }

    public function test_pengguna_bisa_ganti_password_sendiri(): void
    {
        $user = User::factory()->create(['role' => 'read_only', 'password' => Hash::make('Lama12345')]);
        $ganti = fn (array $data) => $this->actingAs($user)->putJson('/api/profile/password', $data);

        $ganti(['current_password' => 'keliru', 'password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])
            ->assertStatus(422)->assertJsonFragment(['current_password' => ['Password lama tidak sesuai.']]);
        $ganti(['current_password' => 'Lama12345', 'password' => 'Baru12345', 'password_confirmation' => 'Beda12345'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $ganti(['current_password' => 'Lama12345', 'password' => 'Lama12345', 'password_confirmation' => 'Lama12345'])
            ->assertStatus(422)->assertJsonFragment(['password' => ['Password baru harus berbeda dari password lama.']]);
        $ganti(['current_password' => 'Lama12345', 'password' => 'barubaru', 'password_confirmation' => 'barubaru'])
            ->assertStatus(422);

        $ganti(['current_password' => 'Lama12345', 'password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertTrue(Hash::check('Baru12345', $user->fresh()->password));
        $log = ActivityLog::where('action', 'password_change')->firstOrFail();
        $this->assertSame(['password' => 'diganti'], $log->new_values);
        $this->assertStringNotContainsString('Baru12345', json_encode($log->toArray()));
    }

    public function test_ganti_password_dikunci_setelah_password_lama_salah_berulang(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Lama12345')]);
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->putJson('/api/profile/password', ['current_password' => 'tebak'.$i, 'password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])
                ->assertStatus(422);
        }

        $this->actingAs($user)->putJson('/api/profile/password', ['current_password' => 'Lama12345', 'password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])
            ->assertStatus(429);
        $this->assertTrue(Hash::check('Lama12345', $user->fresh()->password));
    }

    public function test_tamu_tidak_bisa_ganti_password(): void
    {
        $this->putJson('/api/profile/password', ['current_password' => 'x', 'password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])
            ->assertUnauthorized();
    }

    public function test_pembaca_tanggal_format_campuran_di_sheet(): void
    {
        $kasus = [
            '21, Sep 2026' => '2026-09-21',
            '22, Sep 2026  084849' => '2026-09-22',
            '22, Sep 2026,  085402' => '2026-09-22',
            '29/09/2026  133625' => '2026-09-29',
            '29/09/2026 13:45' => '2026-09-29',
            '21sept 2026' => '2026-09-21',
            '11Desember 2026' => '2026-12-11',
            '03-Des-2026' => '2026-12-03',
            '16-Apr-26' => '2026-04-16',
            '-08 Desember 2026' => '2026-12-08',
            '4 Mei 2026' => '2026-05-04',
            '23/04/2026' => '2026-04-23',
            '17/05/26' => '2026-05-17',
            '17-05-26' => '2026-05-17',
            '3.4.26 13:45' => '2026-04-03',
            '29/02/24' => '2024-02-29',
            '01/01/00' => '2000-01-01',
            '30 Nop 26' => '2026-11-30',
            '15 December 2026' => '2026-12-15',
            '2026-12-03' => '2026-12-03',
        ];
        foreach ($kasus as $teks => $harapan) {
            $this->assertSame($harapan, TanggalIndonesia::parse($teks)?->format('Y-m-d'), "Gagal membaca '{$teks}'");
        }

        foreach (['00/01/1900', '31/02/2026', '29/02/25', '17-13-26', 'besok', '12 Foo 2026', '12 Mareeet 26', ''] as $bukanTanggal) {
            $this->assertNull(TanggalIndonesia::parse($bukanTanggal), "'{$bukanTanggal}' seharusnya tidak terbaca");
        }
    }
}
