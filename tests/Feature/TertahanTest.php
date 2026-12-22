<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Support\TanggalIndonesia;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TertahanTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_format_tanggal_di_sheet_terbaca(): void
    {
        $this->assertSame('2026-04-23', TanggalIndonesia::parse('23/04/2026')?->toDateString());
        $this->assertSame('2026-12-03', TanggalIndonesia::parse('2026-12-03')?->toDateString());
        $this->assertSame('2026-05-04', TanggalIndonesia::parse('4 Mei 2026')?->toDateString());
        $this->assertSame('2026-06-08', TanggalIndonesia::parse('08 Juni 2026')?->toDateString());
        $this->assertSame('2026-08-17', TanggalIndonesia::parse('17 Agt 2026')?->toDateString());
        $this->assertNull(TanggalIndonesia::parse(''));
        $this->assertNull(TanggalIndonesia::parse('31/02/2026'));
        $this->assertNull(TanggalIndonesia::parse('besok'));
    }

    public function test_berkas_lama_di_satu_tahap_ditandai_tertahan(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 20, 9, 0, 0, 'Asia/Jakarta'));
        config(['spp.batas_tertahan_hari' => 7]);

        $row = function (string $noSpp, array $values, int $index) {
            $base = array_fill_keys(GoogleSheetsService::FIELD_KEYS, '');

            return array_merge($base, ['no_spp' => $noSpp, 'nama_supplier' => 'PT A', '_row_index' => $index], $values);
        };

        $rows = [
            // Tahap 3 sejak 1 Des → 19 hari → tertahan
            $row('LAMA', ['tgl_masuk_berkas' => '01/12/2026', 'buat_spp' => '1 Desember 2026'], 2),
            // Tahap 2 sejak 18 Des → 2 hari → aman
            $row('BARU', ['tgl_masuk_berkas' => '2026-12-17', 'cek_kelengkapan' => '2026-12-18'], 3),
            // Sudah SP2D → tidak pernah tertahan
            $row('SELESAI', ['tgl_masuk_berkas' => '01/01/2026', 'ket' => 'SP2D'], 4),
        ];

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->with('2026')->andReturn($rows);
        $this->app->instance(GoogleSheetsService::class, $sheets);

        $user = User::factory()->create(['role' => 'read_only', 'username' => 'viewer1']);
        $response = $this->actingAs($user)->getJson('/api/spp?year=2026')->assertOk();

        $response->assertJsonPath('metrics.tertahan_count', 1);
        $data = collect($response->json('data'))->keyBy('no_spp');
        $this->assertTrue($data['LAMA']['_tertahan']);
        $this->assertSame(19, $data['LAMA']['_hari_di_tahap']);
        $this->assertSame('tahap_3', $data['LAMA']['_tahap_aktif']);
        $this->assertFalse($data['BARU']['_tertahan']);
        $this->assertSame(2, $data['BARU']['_hari_di_tahap']);
        $this->assertFalse($data['SELESAI']['_tertahan']);
        $this->assertSame('sp2d', $data['SELESAI']['_tahap_aktif']);
    }
}
