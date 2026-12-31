<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GoogleSheetsService;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets\Resource\SpreadsheetsValues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TahunSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_tahun_tidak_valid_ditolak_sebelum_menyentuh_spreadsheet(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldNotReceive('getAllRows');
        $sheets->shouldNotReceive('createNewYearSheet');
        $this->app->instance(GoogleSheetsService::class, $sheets);
        $viewer = User::factory()->create(['role' => 'read_only']);

        foreach (['coba', '20261', '1999abc', '../2026'] as $year) {
            $this->actingAs($viewer)->getJson('/api/spp?year=' . urlencode($year))
                ->assertStatus(422)->assertJsonValidationErrors('year');
        }

        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->postJson('/api/spp', ['year' => 'x', 'no_spp' => 'A1'])
            ->assertStatus(422)->assertJsonValidationErrors('year');
    }

    public function test_tahun_yang_tabnya_belum_ada_tidak_membuat_tab_baru(): void
    {
        // Google API membalas "Unable to parse range" seperti saat tab tidak ada
        $values = Mockery::mock(SpreadsheetsValues::class);
        $values->shouldReceive('get')->andThrow(new GoogleServiceException('Unable to parse range: 2030!A2:AJ'));
        $api = Mockery::mock(\Google\Service\Sheets::class);
        $api->spreadsheets_values = $values;

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        (new \ReflectionProperty(GoogleSheetsService::class, 'spreadsheetId'))->setValue($sheets, 'dummy');
        $sheets->shouldReceive('getSheetsService')->andReturn($api);
        $sheets->shouldNotReceive('createNewYearSheet');
        $this->app->instance(GoogleSheetsService::class, $sheets);

        $this->actingAs(User::factory()->create(['role' => 'read_only']))
            ->getJson('/api/spp?year=2030')
            ->assertNotFound()
            ->assertJson(['success' => false, 'year_missing' => true])
            ->assertJsonFragment(['message' => 'Data tahun 2030 belum ada di spreadsheet. Admin dapat menambahkannya lewat menu "Tambah tahun".']);
    }

    /** Spreadsheet palsu yang membalas isi tab apa adanya (baris 1 = judul). */
    protected function sheetsWithValues(array $values): GoogleSheetsService
    {
        $api = Mockery::mock(\Google\Service\Sheets::class);
        $api->spreadsheets_values = Mockery::mock(SpreadsheetsValues::class);
        $api->spreadsheets_values->shouldReceive('get')->andReturnUsing(function ($id, $range) use ($values) {
            $rows = str_ends_with($range, 'A1:AJ1') ? array_slice($values, 0, 1) : $values;

            return new \Google\Service\Sheets\ValueRange(['values' => $rows]);
        });
        $api->spreadsheets_values->shouldNotReceive('update', 'append', 'batchUpdate');

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        (new \ReflectionProperty(GoogleSheetsService::class, 'spreadsheetId'))->setValue($sheets, 'dummy');
        $sheets->shouldReceive('getSheetsService')->andReturn($api);
        $sheets->shouldReceive('listSheetYears')->andReturn([['title' => '2026', 'sheet_id' => 0], ['title' => '2025', 'sheet_id' => 3]]);
        $this->app->instance(GoogleSheetsService::class, $sheets);

        return $sheets;
    }

    public function test_tab_lama_beda_format_tidak_dibaca_dan_tidak_ditulis(): void
    {
        // Seperti tab 2024 asli: tanpa baris judul, kolom K berisi nilai uang
        $baris = array_fill(0, 20, 'x');
        $baris[10] = '979.600.000';
        $this->sheetsWithValues([$baris, $baris]);
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($editor)->getJson('/api/spp?year=2024')
            ->assertStatus(409)->assertJson(['success' => false, 'year_nonstandard' => true]);
        $this->actingAs($editor)->putJson('/api/spp/A1', ['year' => '2024', 'uraian' => 'coba'])
            ->assertStatus(409);
        $this->actingAs($editor)->postJson('/api/spp', [
            'year' => '2024', 'no_spp' => 'A1', 'nama_supplier' => 'PT A', 'nomor_kontrak' => 'K-1', 'jenis_alat' => 'DRONE',
            'nilai_kontrak' => 'Rp 1.000', 'nilai_tagihan' => 'Rp 500', 'unit' => '1', 'uraian' => 'x',
        ])->assertStatus(409);

        $this->assertSame(0, \App\Models\JenisAlat::count());
        $this->assertSame(0, \App\Models\SppRecord::count());
    }

    public function test_tab_berjudul_format_2026_tetap_terbaca_dengan_nomor_baris_benar(): void
    {
        $judul = GoogleSheetsService::HEADERS;
        $judul[0] = 'NO';
        $baris = array_fill(0, 36, '');
        $baris[1] = 'PT A';
        $baris[12] = '00155T';
        $this->sheetsWithValues([$judul, $baris]);

        $rows = app(GoogleSheetsService::class)->getAllRows('2026');
        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['_row_index']);
        $this->assertSame('00155T', $rows[0]['no_spp']);
    }

    public function test_jenis_spp_hanya_dibaca_dari_z_meski_tab_lama_memiliki_ak(): void
    {
        $baris = array_fill(0, 37, '');
        $baris[12] = '001';
        $baris[25] = 'KONTRAKTUAL';
        $baris[35] = 'SP2D';
        $baris[36] = 'Reguler,RPATA,Kontrak Lainnya';
        $kedua = array_replace($baris, [12 => '002', 36 => 'RPATA']);
        $this->sheetsWithValues([[...GoogleSheetsService::HEADERS, 'JENIS KONTRAK'], $baris, $kedua]);
        $this->actingAs(User::factory()->create(['role' => 'editor']))->getJson('/api/spp?year=2026')
            ->assertOk()->assertJsonMissingPath('has_jenis_kontrak')
            ->assertJsonMissingPath('data.0.jenis_kontrak')
            ->assertJsonMissingPath('data.1.jenis_kontrak')
            ->assertJsonPath('data.1.jenis_spp', 'KONTRAKTUAL')
            ->assertJsonPath('data.1.ket', 'SP2D');
    }

    public function test_tab_tanpa_header_jenis_kontrak_tidak_membaca_isi_ak_lain(): void
    {
        $header = [...GoogleSheetsService::HEADERS, 'CATATAN'];
        $baris = array_fill(0, 37, '');
        $baris[12] = '001';
        $baris[36] = 'Catatan lain';
        $this->sheetsWithValues([$header, $baris]);
        $this->actingAs(User::factory()->create(['role' => 'editor']))->getJson('/api/spp?year=2025')
            ->assertOk()->assertJsonMissingPath('data.0.jenis_kontrak')->assertJsonPath('data.0.jenis_spp', '');
    }

    public function test_form_dari_tab_sebelumnya_ditolak_sebelum_tulis(): void
    {
        $this->sheetsWithValues([GoogleSheetsService::HEADERS]);
        $this->actingAs(User::factory()->create(['role' => 'editor']))
            ->withHeader('X-SPP-Tab', '12')->postJson('/api/spp', [
                'year' => '2026', 'no_spp' => 'A1', 'nama_supplier' => 'PT Uji', 'nomor_kontrak' => 'K1',
            ])->assertStatus(409)->assertJsonPath('tab_changed', true);
    }

    public function test_dropdown_tahun_hanya_tab_bernama_tahun(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('listSheetYears')->andReturn([
            ['title' => '2027', 'sheet_id' => 2], ['title' => 'Rekap', 'sheet_id' => 3],
            ['title' => '2026', 'sheet_id' => 1], ['title' => 'Sheet1', 'sheet_id' => 4],
        ]);
        $sheets->shouldReceive('getSpreadsheetId')->andReturn('dummy');
        $this->app->instance(GoogleSheetsService::class, $sheets);

        $this->actingAs(User::factory()->create(['role' => 'read_only']))
            ->getJson('/api/status')
            ->assertOk()->assertJsonPath('years', ['2026', '2027']);
    }
}
