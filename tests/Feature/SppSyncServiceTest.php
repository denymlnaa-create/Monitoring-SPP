<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SppRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Services\SppSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SppSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Jangan pernah memanggil Google Sheets asli di test; parseCurrency tetap memakai kode asli
        $this->app->instance(GoogleSheetsService::class, Mockery::mock(GoogleSheetsService::class)->makePartial());
    }

    protected function row(string $noSpp, array $overrides = [], int $rowIndex = 2): array
    {
        $row = array_fill_keys(GoogleSheetsService::FIELD_KEYS, '');
        $row['no_spp'] = $noSpp;
        $row['nama_supplier'] = 'PT Maju Tani';
        $row['nilai_kontrak'] = 'Rp 1.000.000';
        $row['_row_index'] = $rowIndex;

        return array_merge($row, $overrides);
    }

    protected function sync(): SppSyncService
    {
        return app(SppSyncService::class);
    }

    public function test_sinkron_awal_menyalin_semua_berkas_tanpa_log_per_berkas(): void
    {
        $this->sync()->syncYear('2026', [$this->row('SPP-1'), $this->row('SPP-2', [], 3)]);

        $this->assertSame(2, SppRecord::where('tahun', '2026')->count());
        // Daftar PT tidak diisi otomatis dari spreadsheet
        $this->assertSame(0, Supplier::count());
        $this->assertSame(['sync_initial'], ActivityLog::pluck('action')->all());
        $this->assertEquals(1000000, SppRecord::first()->nilai_kontrak);
    }

    public function test_perubahan_langsung_di_spreadsheet_tercatat(): void
    {
        $this->sync()->syncYear('2026', [$this->row('SPP-1'), $this->row('SPP-2', [], 3)]);

        // SPP-1 diubah, SPP-2 dihapus, SPP-3 ditambah langsung di sheet
        $this->sync()->syncYear('2026', [
            $this->row('SPP-1', ['ket' => 'SP2D', 'nilai_kontrak' => 'Rp 2.000.000']),
            $this->row('SPP-3', [], 3),
        ]);

        $update = ActivityLog::where('action', 'sheet_update')->firstOrFail();
        $this->assertSame('spreadsheet', $update->source);
        $this->assertNull($update->user_id);
        $this->assertSame(['nilai_kontrak' => 'Rp 1.000.000', 'ket' => ''], $update->old_values);
        $this->assertSame(['nilai_kontrak' => 'Rp 2.000.000', 'ket' => 'SP2D'], $update->new_values);

        $this->assertSame('SPP-3', ActivityLog::where('action', 'sheet_create')->value('subject_key'));
        $this->assertSame('SPP-2', ActivityLog::where('action', 'sheet_delete')->value('subject_key'));

        $this->assertSame(['spp-1', 'spp-3'], SppRecord::orderBy('no_spp_key')->pluck('no_spp_key')->all());
        $this->assertSame('sp2d', SppRecord::where('no_spp_key', 'spp-1')->value('status'));
    }

    public function test_baris_bergeser_saja_tidak_dicatat(): void
    {
        $this->sync()->syncYear('2026', [$this->row('SPP-1', [], 5)]);
        $this->sync()->syncYear('2026', [$this->row('SPP-1', [], 4)]);

        $this->assertSame(0, ActivityLog::where('action', 'sheet_update')->count());
        $this->assertSame(4, SppRecord::first()->row_index);
    }

    public function test_tab_dibuat_ulang_tidak_mencampur_catatan_lama_meski_nomor_sama(): void
    {
        $sheets = app(GoogleSheetsService::class);
        $sheets->shouldReceive('getSpreadsheetId')->andReturn('dummy');
        $sheets->shouldReceive('loadedTabId')->andReturn(0, 99, 99);
        $sync = $this->sync();
        $sync->syncYear('2028', [$this->row('A'), $this->row('B', [], 3)]);
        \App\Models\SppCatatan::create(['tahun' => '2028', 'no_spp' => 'A', 'no_spp_key' => 'a', 'catatan' => 'Lama']);
        $sync->syncYear('2028', []);
        $this->assertSame(0, SppRecord::count());
        $sync->syncYear('2028', [$this->row('A', ['nomor_kontrak' => 'baru'])]);
        $this->assertSame('baru', SppRecord::sole()->nomor_kontrak);
        $this->assertNull(\App\Models\SppCatatan::findFor('2028', 'A'));
        $this->assertSame(3, SppRecord::withoutGlobalScopes()->count());
        $this->assertSame('Lama', \App\Models\SppCatatan::withoutGlobalScopes()->sole()->catatan);
        $this->assertSame(1, ActivityLog::where('action', 'sheet_replaced')->count());
        $this->assertSame(0, ActivityLog::where('action', 'sheet_delete')->count());
    }

    public function test_sheet_terbaca_kosong_tidak_menghapus_salinan(): void
    {
        $this->sync()->syncYear('2026', [$this->row('SPP-1')]);
        $this->sync()->syncYear('2026', []);

        $this->assertSame(1, SppRecord::count());
        $this->assertSame(0, ActivityLog::where('action', 'sheet_delete')->count());
    }

    public function test_perubahan_dari_web_dicatat_dan_tidak_dobel_saat_sinkron(): void
    {
        $user = User::factory()->create(['role' => 'editor', 'username' => 'editor1']);
        $this->actingAs($user);

        $this->sync()->syncYear('2026', [$this->row('SPP-1')]);

        $old = $this->row('SPP-1');
        $new = $this->row('SPP-1', ['buat_spp' => '10/12/2026']);
        $this->sync()->recordWebChange('2026', 'spp_milestone', 'SPP-1', $old, $new, "Menyelesaikan tahap BUAT SPP berkas SPP 'SPP-1'");

        $log = ActivityLog::where('action', 'spp_milestone')->firstOrFail();
        $this->assertSame('web', $log->source);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(['buat_spp' => '10/12/2026'], $log->new_values);

        // Sinkron berikutnya membaca nilai yang sama dari sheet: tidak boleh tercatat sebagai edit spreadsheet
        $this->sync()->syncYear('2026', [$new]);
        $this->assertSame(0, ActivityLog::where('action', 'sheet_update')->count());
        $this->assertSame('tahap_3', SppRecord::first()->tahap);
    }

    public function test_bast_bersama_tidak_memindahkan_catatan_antar_termin(): void
    {
        $sync = $this->sync();
        $sync->syncYear('2026', [$this->row('SPP-1', ['no_bast' => '01/BAST'])]);
        \App\Models\SppCatatan::create(['tahun' => '2026', 'no_spp' => 'SPP-1', 'no_spp_key' => 'spp-1', 'catatan' => 'Termin satu']);
        $sync->syncYear('2026', [$this->row('SPP-2', ['no_bast' => '01/BAST'])]);
        $this->assertNull(\App\Models\SppCatatan::findFor('2026', 'SPP-2'));
        $this->assertSame('Termin satu', ActivityLog::where('action', 'sheet_delete')->sole()->old_values['catatan']);
        $sync->syncYear('2026', [$this->row('SPP-2'), $this->row('SPP-1', ['nomor_kontrak' => 'K-Baru'], 3)]);
        $this->assertNull(\App\Models\SppCatatan::findFor('2026', 'SPP-1'));
    }

    public function test_gagal_baca_ulang_setelah_edit_tidak_menghapus_salinan(): void
    {
        $old = $this->row('SPP-1');
        $sync = $this->sync();
        $sync->syncYear('2026', [$old, $this->row('SPP-2', [], 3)]);
        $sync->recordWebChange('2026', 'spp_update', 'SPP-1', $old, null, 'Ubah berkas');
        $this->assertDatabaseHas('spp_records', ['no_spp_key' => 'spp-1']);
        $sync->syncYear('2026', [$this->row('SPP-1', ['unit' => '3']), $this->row('SPP-2', [], 3)]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'sheet_create']);
    }

    public function test_halaman_riwayat_khusus_admin(): void
    {
        $editor = User::factory()->create(['role' => 'editor', 'username' => 'editor1']);
        $admin = User::factory()->create(['role' => 'admin', 'username' => 'admin1']);

        $this->actingAs($editor)->get('/riwayat-aktivitas')->assertForbidden();
        $this->actingAs($editor)->getJson('/api/activity-logs')->assertForbidden();

        $this->actingAs($admin)->get('/riwayat-aktivitas')->assertOk();
        $this->actingAs($admin)->getJson('/api/activity-logs?year=2026')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
