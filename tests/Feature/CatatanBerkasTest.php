<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SppCatatan;
use App\Models\User;
use App\Services\GoogleSheetsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CatatanBerkasTest extends TestCase
{
    use RefreshDatabase;

    protected function row(string $noSpp, array $values = []): array
    {
        $base = array_fill_keys(GoogleSheetsService::FIELD_KEYS, '');

        return array_merge($base, [
            'no_spp' => $noSpp, 'nama_supplier' => 'PT A', 'nomor_kontrak' => 'K-1',
            'nilai_kontrak' => 'Rp 1.000', 'nilai_tagihan' => 'Rp 500', '_row_index' => 2,
        ], $values);
    }

    /** Spreadsheet palsu: isinya ikut berubah saat ditulis. */
    protected function fakeSheets(array &$rows): Mockery\MockInterface
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->andReturnUsing(function () use (&$rows) {
            return array_values($rows);
        });
        $sheets->shouldReceive('findRowIndexByNoSpp')->andReturnUsing(function ($y, $no) use (&$rows) {
            return isset($rows[$no]) ? 2 : null;
        });
        $sheets->shouldReceive('addRow')->andReturnUsing(function ($y, $data) use (&$rows) {
            $rows[$data['no_spp']] = $this->row($data['no_spp'], ['ket' => (string) ($data['ket'] ?? '')]);

            return true;
        });
        $sheets->shouldReceive('updateRowByNoSpp')->andReturnUsing(function ($y, $no, $data) use (&$rows) {
            $new = $data['no_spp'] ?? $no;
            $row = array_merge($rows[$no], array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));
            unset($rows[$no]);
            $rows[$new] = $row;

            return true;
        });
        $sheets->shouldReceive('deleteRowByNoSpp')->andReturnUsing(function ($y, $no) use (&$rows) {
            unset($rows[$no]);

            return true;
        });
        $this->app->instance(GoogleSheetsService::class, $sheets);

        return $sheets;
    }

    protected function payload(string $noSpp, array $extra = []): array
    {
        return array_merge([
            'year' => '2026', 'no_spp' => $noSpp, 'nama_supplier' => 'PT A', 'nomor_kontrak' => 'K-1',
            'jenis_alat' => 'DRONE', 'nilai_kontrak' => 'Rp 1.000', 'nilai_tagihan' => 'Rp 500',
            'unit' => '10', 'uraian' => 'Pembayaran 100%',
        ], $extra);
    }

    public function test_catatan_berubah_tanpa_perubahan_di_sheet_tetap_terlindungi(): void
    {
        $rows = ['B1' => $this->row('B1')];
        $this->fakeSheets($rows);
        $editor = User::factory()->create(['role' => 'editor']);
        $awal = $this->actingAs($editor)->versiSpp('B1');
        $this->putJson('/api/spp/B1', $awal + ['catatan' => 'Periksa dokumen'])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->putJson('/api/spp/B1', $awal + ['catatan' => 'Catatan lain'])->assertConflict();
        $this->deleteJson('/api/spp/B1', $awal)->assertConflict();
        $this->assertSame('Periksa dokumen', SppCatatan::findFor('2026', 'B1')?->catatan);
        $this->assertSame(1, ActivityLog::where('action', 'spp_catatan')->count());
        $this->assertArrayHasKey('B1', $rows);
    }

    public function test_ditolak_tanpa_catatan_ditolak_server(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', ['ket' => 'DITOLAK']))
            ->assertStatus(422)->assertJsonValidationErrors('catatan');
        $this->assertSame([], $rows, 'Tidak boleh ada yang ditulis ke spreadsheet');

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', ['ket' => 'DITOLAK', 'catatan' => 'BAST belum TTD']))
            ->assertCreated();
        $this->assertSame('BAST belum TTD', SppCatatan::findFor('2026', 'a1')->catatan);
    }

    public function test_catatan_tampil_di_daftar_ikut_pindah_saat_ganti_no_spp_dan_terhapus_bersama_berkas(): void
    {
        $rows = ['B1' => $this->row('B1')];
        $this->fakeSheets($rows);
        $editor = User::factory()->create(['role' => 'editor', 'name' => 'Dika']);

        // Ubah sebagian: hanya catatan yang dikirim
        $this->actingAs($editor)->putJson('/api/spp/B1', $this->versiSpp('B1') + ['year' => '2026', 'catatan' => 'Menunggu TTD PPK'])->assertOk();
        $row = collect($this->actingAs($editor)->getJson('/api/spp?year=2026')->json('data'))->firstWhere('no_spp', 'B1');
        $this->assertSame('Menunggu TTD PPK', $row['_catatan']);
        $this->assertSame('Dika', $row['_catatan_oleh']);
        $this->assertSame(1, ActivityLog::where('action', 'spp_catatan')->count());

        // Status Ditolak boleh tanpa kirim catatan karena catatan lama sudah ada
        $this->actingAs($editor)->putJson('/api/spp/B1', $this->versiSpp('B1') + ['year' => '2026', 'ket' => 'DITOLAK'])->assertOk();

        // Ganti NO SPP: catatan ikut pindah
        $this->actingAs($editor)->putJson('/api/spp/B1', $this->versiSpp('B1') + ['year' => '2026', 'no_spp' => 'B2'])->assertOk();
        $this->assertNull(SppCatatan::findFor('2026', 'B1'));
        $this->assertSame('Menunggu TTD PPK', SppCatatan::findFor('2026', 'B2')->catatan);

        // Berkas sudah Ditolak: catatan tidak boleh dikosongkan
        $this->actingAs($editor)->putJson('/api/spp/B2', $this->versiSpp('B2') + ['year' => '2026', 'catatan' => ''])->assertStatus(422);
        $this->assertNotNull(SppCatatan::findFor('2026', 'B2'));

        // Kembali ke proses: catatan boleh dikosongkan
        $this->actingAs($editor)->putJson('/api/spp/B2', $this->versiSpp('B2') + ['year' => '2026', 'ket' => '', 'catatan' => ''])->assertOk();
        $this->assertNull(SppCatatan::findFor('2026', 'B2'));

        $this->actingAs($editor)->putJson('/api/spp/B2', $this->versiSpp('B2') + ['year' => '2026', 'catatan' => 'Lagi'])->assertOk();
        $this->actingAs($editor)->deleteJson('/api/spp/B2?year=2026', $this->versiSpp('B2'))->assertOk();
        $this->assertSame(0, SppCatatan::count());
    }

    public function test_status_ditolak_dan_catatan_dikosongkan_bersamaan_ditolak(): void
    {
        $rows = ['C1' => $this->row('C1')];
        $this->fakeSheets($rows);
        SppCatatan::create(['tahun' => '2026', 'no_spp' => 'C1', 'no_spp_key' => 'c1', 'catatan' => 'lama']);

        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->putJson('/api/spp/C1', $this->versiSpp('C1') + ['year' => '2026', 'ket' => 'DITOLAK', 'catatan' => ''])
            ->assertStatus(422);
        $this->assertSame('lama', SppCatatan::findFor('2026', 'C1')->catatan);
    }
}
