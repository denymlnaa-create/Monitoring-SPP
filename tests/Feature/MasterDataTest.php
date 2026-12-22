<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\JenisAlat;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GoogleSheetsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function mockSheets(): Mockery\MockInterface
    {
        $mock = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $this->app->instance(GoogleSheetsService::class, $mock);

        return $mock;
    }

    public function test_dropdown_pt_hanya_berisi_pt_yang_ditambah_lewat_tombol(): void
    {
        $this->mockSheets();
        Supplier::create(['nama' => 'PT DARI SHEET', 'nama_normalized' => 'pt dari sheet']);
        Supplier::create(['nama' => 'PT MAJU', 'nama_normalized' => 'pt maju', 'tampil_di_pilihan' => true]);
        JenisAlat::create(['nama' => 'POMPA AIR', 'nama_normalized' => 'pompa air']);

        $this->actingAs(User::factory()->create(['role' => 'viewer']))
            ->getJson('/api/master-data')
            ->assertOk()
            ->assertExactJson(['success' => true, 'suppliers' => ['PT MAJU'], 'alat' => ['POMPA AIR']]);
    }

    public function test_tambah_pt_pertama_kali_lalu_tidak_dobel(): void
    {
        $this->mockSheets();
        $editor = User::factory()->create(['role' => 'editor']);
        Supplier::create(['nama' => 'PT LAMA', 'nama_normalized' => 'pt lama']);

        $this->actingAs($editor)->postJson('/api/master-data/supplier', ['nama' => 'pt   lama'])
            ->assertCreated()->assertJson(['nama' => 'PT LAMA']);
        $this->actingAs($editor)->postJson('/api/master-data/supplier', ['nama' => 'PT LAMA'])
            ->assertOk()->assertJson(['created' => false]);

        $this->assertSame(1, Supplier::count());
        $this->assertTrue(Supplier::first()->tampil_di_pilihan);
        $this->assertSame(1, ActivityLog::where('action', 'master_create')->count());
    }

    public function test_tambah_alat_ikut_masuk_dropdown_spreadsheet(): void
    {
        $this->mockSheets()->shouldReceive('addJenisAlatToSheetValidation')
            ->once()->with('COMBINE HARVESTER')->andReturn(['2026']);

        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->postJson('/api/master-data/alat', ['nama' => ' COMBINE  HARVESTER '])
            ->assertCreated()
            ->assertJson(['created' => true, 'nama' => 'COMBINE HARVESTER']);

        $this->assertSame(1, JenisAlat::count());
    }

    public function test_gagal_update_spreadsheet_tidak_membatalkan(): void
    {
        $this->mockSheets()->shouldReceive('addJenisAlatToSheetValidation')->andThrow(new \Exception('offline'));

        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->postJson('/api/master-data/alat', ['nama' => 'DRONE'])
            ->assertCreated()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'tambahkan manual'));
    }

    public function test_viewer_tidak_bisa_menambah_dan_tipe_asing_ditolak(): void
    {
        $this->mockSheets();
        $this->actingAs(User::factory()->create(['role' => 'viewer']))
            ->postJson('/api/master-data/alat', ['nama' => 'X'])
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->postJson('/api/master-data/lainnya', ['nama' => 'X'])
            ->assertNotFound();
    }
}
