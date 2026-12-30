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
            ->assertExactJson(['success' => true, 'suppliers' => ['PT MAJU'], 'alat' => ['POMPA AIR'],
                'kontrak' => ['Reguler', 'RPATA', 'Kontrak Lainnya'],
                'jenis_spp' => ['SPP-LS', 'KONTRAKTUAL'],
                'sumber' => ['RM', 'RK', 'PNBP', 'PHLN'],
                'tarif' => ['ppn' => ['0', '11', '12'], 'pph' => ['0', '1.5', '2']]]);
    }

    public function test_jenis_kontrak_bisa_diedit_editor_dan_dilihat_pembaca(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']))->get('/')
            ->assertOk()
            ->assertSee('id="input_jenis_kontrak"', false)
            ->assertSee('id="master-search-input-kontrak"', false)
            ->assertSee('id="master-add-btn-kontrak"', false)
            ->assertSee('id="master-search-input-jenis_spp"', false)
            ->assertSee('id="master-add-btn-jenis_spp"', false)
            ->assertSee('id="master-search-input-sumber"', false)
            ->assertSee('id="master-add-btn-sumber"', false)
            ->assertSee('id="input_tarif_ppn"', false)
            ->assertSee('id="input_tarif_pph"', false)
            ->assertDontSee('id="input_metode_ppn"', false)
            ->assertSee('id="pajak-netto"', false)
            ->assertSee('id="hitung-netto"', false)
            ->assertSee('id="quick-hitung-netto"', false)
            ->assertSee('Gunakan hasil perhitungan')
            ->assertSee('id="detail-jenis-kontrak"', false);

        $this->actingAs(User::factory()->create(['role' => 'read_only']))->get('/')
            ->assertOk()
            ->assertDontSee('id="input_jenis_kontrak"', false)
            ->assertSee('id="detail-jenis-kontrak"', false);
    }

    public function test_tambah_jenis_kontrak_dipakai_bersama_tanpa_mengubah_dropdown_sheet(): void
    {
        $this->mockSheets()->shouldNotReceive('getSheetsService');
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->postJson('/api/master-data/kontrak', ['nama' => '  Kontrak   Payung '])
            ->assertCreated()->assertJson(['created' => true, 'nama' => 'Kontrak Payung']);
        $this->postJson('/api/master-data/kontrak', ['nama' => 'KONTRAK PAYUNG'])
            ->assertOk()->assertJson(['created' => false, 'nama' => 'Kontrak Payung']);
        $this->postJson('/api/master-data/kontrak', ['nama' => 'rpata'])
            ->assertOk()->assertJson(['created' => false, 'nama' => 'RPATA']);
        $this->postJson('/api/master-data/kontrak', ['nama' => '  '])->assertUnprocessable();
        $this->assertSame(1, ActivityLog::where('action', 'master_create')->count());
        $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson('/api/master-data')
            ->assertOk()->assertJsonPath('kontrak', ['Reguler', 'RPATA', 'Kontrak Lainnya', 'Kontrak Payung']);
        $this->actingAs(User::factory()->create(['role' => 'read_only']))
            ->postJson('/api/master-data/kontrak', ['nama' => 'X'])->assertForbidden();
    }

    public function test_pilihan_jenis_spp_dan_sumber_dibagikan_tanpa_duplikat(): void
    {
        $this->mockSheets()->shouldReceive('addJenisSppToSheetValidation')->once()->with('SPP-UJI');
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        foreach (['spp ls', 'SPP- LS', ' SPP-LS ', 'sppls'] as $nama) {
            $this->postJson('/api/master-data/jenis_spp', compact('nama'))
                ->assertOk()->assertJson(['nama' => 'SPP-LS', 'created' => false]);
        }
        $this->postJson('/api/master-data/jenis_spp', ['nama' => 'spp-uji'])->assertCreated();
        $this->postJson('/api/master-data/jenis_spp', ['nama' => 'SPP-UJI'])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson('/api/master-data/sumber', ['nama' => ' uji   baru '])->assertCreated()->assertJsonPath('nama', 'UJI BARU');
        $this->postJson('/api/master-data/sumber', ['nama' => 'UJI BARU'])->assertOk();
        $this->postJson('/api/master-data/jenis_spp', ['nama' => '=1'])->assertUnprocessable();
        $this->assertSame(2, ActivityLog::where('action', 'master_create')->count());

        $this->actingAs(User::factory()->create(['role' => 'read_only']));
        $this->getJson('/api/master-data')->assertOk()
            ->assertJsonPath('jenis_spp', ['SPP-LS', 'KONTRAKTUAL', 'SPP-UJI'])
            ->assertJsonPath('sumber', ['RM', 'RK', 'PNBP', 'PHLN', 'UJI BARU']);
        $this->postJson('/api/master-data/sumber', ['nama' => 'UJI'])->assertForbidden();
        $this->postJson('/api/master-data/jenis_spp', ['nama' => 'UJI'])->assertForbidden();
    }

    public function test_gagal_sinkron_jenis_spp_bisa_dicoba_lagi_tanpa_pilihan_yang_tidak_valid(): void
    {
        $this->mockSheets()->shouldReceive('addJenisSppToSheetValidation')->once()->andThrow(new \Exception('offline'));
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->postJson('/api/master-data/jenis_spp', ['nama' => 'UJI'])
            ->assertStatus(503)->assertJsonPath('success', false)->assertDontSee('offline');
        $this->assertDatabaseMissing('pilihan_spp', ['kategori' => 'jenis_spp', 'nama' => 'UJI']);
        $this->postJson('/api/master-data/sumber', ['nama' => 'UJI'])->assertCreated();
    }

    public function test_tarif_berlaku_per_jenis_dan_bisa_ditambah_editor_tanpa_akses_sheet(): void
    {
        $this->mockSheets()->shouldNotReceive('getSheetsService');
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->postJson('/api/master-data/pph', ['nama' => '2,25'])->assertCreated()->assertJsonPath('nama', '2.25');
        $this->postJson('/api/master-data/pph', ['nama' => '02.250'])->assertOk()->assertJsonPath('created', false);
        foreach (['-1', '1,2,3', '100.01', '11%', '0,00123', '1e2'] as $nama) {
            $this->postJson('/api/master-data/ppn', compact('nama'))->assertUnprocessable();
        }
        $this->getJson('/api/master-data')->assertOk()
            ->assertJsonPath('tarif.pph', ['0', '1.5', '2', '2.25'])
            ->assertJsonPath('tarif.ppn', ['0', '11', '12']);
        $this->actingAs(User::factory()->create(['role' => 'read_only']))
            ->postJson('/api/master-data/ppn', ['nama' => '5'])->assertForbidden();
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
