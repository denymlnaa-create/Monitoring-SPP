<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Support\SppRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ValidasiBerkasTest extends TestCase
{
    use RefreshDatabase;

    protected function row(string $noSpp, array $values = []): array
    {
        return array_merge(array_fill_keys(GoogleSheetsService::FIELD_KEYS, ''), [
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
            $rows[$data['no_spp']] = $this->row($data['no_spp'], array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));

            return true;
        });
        $sheets->shouldReceive('updateRowByNoSpp')->andReturnUsing(function ($y, $no, $data) use (&$rows) {
            $rows[$no] = array_merge($rows[$no], array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));

            return true;
        });
        $sheets->shouldReceive('updateMilestone')->andReturnUsing(function ($y, $no, $stage, $date, $isSp2d, $extra) use (&$rows) {
            $rows[$no] = array_merge($rows[$no], array_filter($extra), $isSp2d ? ['ket' => 'SP2D'] : []);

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

    protected function editor(): User
    {
        return User::factory()->create(['role' => 'editor']);
    }

    public function test_tagihan_melebihi_kontrak_ditolak_dan_tidak_ditulis(): void
    {
        $rows = [];
        $this->fakeSheets($rows);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', ['nilai_tagihan' => 'Rp 2.000']))
            ->assertStatus(422)->assertJsonValidationErrors('nilai_tagihan');
        $this->assertSame([], $rows);
    }

    public function test_status_sp2d_wajib_disertai_nomor_tanggal_nilai_dan_nilai_tidak_melebihi_tagihan(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', ['ket' => 'SP2D']))
            ->assertStatus(422)->assertJsonValidationErrors(['no_sp2d', 'tgl_sp2d', 'nilai_sp2d']);

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', [
            'ket' => 'SP2D', 'no_sp2d' => '260001', 'tgl_sp2d' => '2026-05-01', 'nilai_sp2d' => 'Rp 600',
        ]))->assertStatus(422)->assertJsonValidationErrors('nilai_sp2d');

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', [
            'ket' => 'SP2D', 'no_sp2d' => '260001', 'tgl_sp2d' => '2026-05-01', 'nilai_sp2d' => 'Rp 450',
        ]))->assertCreated();
    }

    public function test_tanggal_selesai_sebelum_mulai_dan_adendum_tidak_berpasangan_ditolak(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', ['tgl_mulai' => '2026-05-10', 'tgl_selesai' => '2026-05-01']))
            ->assertStatus(422)->assertJsonValidationErrors('tgl_selesai');

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', ['nomor_adendum' => 'ADD-1']))
            ->assertStatus(422)->assertJsonValidationErrors('tgl_adendum');

        // Data lama bertanggal teks ("04 Mei 2026") tetap dibandingkan dengan benar
        $rows['B1'] = $this->row('B1', ['tgl_mulai' => '04 Mei 2026']);
        $this->actingAs($editor)->putJson('/api/spp/B1', ['year' => '2026', 'tgl_selesai' => '2026-05-01'])
            ->assertStatus(422)->assertJsonValidationErrors('tgl_selesai');
    }

    public function test_kolom_uang_dan_unit_harus_angka(): void
    {
        $rows = [];
        $this->fakeSheets($rows);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', ['ppn' => 'abc', 'unit' => '3 unit']))
            ->assertStatus(422)->assertJsonValidationErrors(['ppn', 'unit']);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', ['ppn' => 'Rp 1.000,50', 'unit' => '3']))
            ->assertCreated();
    }

    public function test_input_awal_cukup_pt_kontrak_dan_satu_nomor(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $kosong = array_fill_keys(array_keys(SppRules::KOLOM_MENYUSUL), '');

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1', $kosong))->assertCreated()
            ->assertJsonFragment(['message' => "Berkas SPP 'A1' berhasil ditambahkan ke Google Sheets. Masih perlu dilengkapi: Nilai kontrak, Nilai tagihan, Jenis alat, Jumlah unit, Uraian pembayaran."]);

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('', $kosong))
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');
        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A2', ['nama_supplier' => '', 'nomor_kontrak' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['nama_supplier', 'nomor_kontrak']);
        // Boleh kosong, tapi kalau diisi tetap harus lebih dari Rp 0
        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A3', ['nilai_kontrak' => 'Rp 0']))
            ->assertStatus(422)->assertJsonValidationErrors('nilai_kontrak');
        $this->assertSame(['A1'], array_keys($rows));
    }

    public function test_daftar_berkas_memberi_tahu_kolom_yang_belum_lengkap(): void
    {
        $rows = [
            'A1' => $this->row('A1', ['nilai_tagihan' => 'Rp 0', 'unit' => '5', 'uraian' => 'Termin 1']),
            'A2' => $this->row('A2', ['ket' => 'SP2D', '_row_index' => 3]),
            'A3' => $this->row('A3', ['jenis_alat' => 'DRONE', 'unit' => '5', 'uraian' => 'Termin 1', '_row_index' => 4]),
        ];
        $this->fakeSheets($rows);

        $data = $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk()->json('data');
        $this->assertSame(
            ['A1' => ['Nilai tagihan', 'Jenis alat'], 'A2' => [], 'A3' => []],
            array_column($data, '_belum_lengkap', 'no_spp')
        );
    }

    public function test_sp2d_ditolak_selama_kolom_menyusul_masih_kosong(): void
    {
        $rows = ['F1' => $this->row('F1', ['nilai_tagihan' => '', 'unit' => '5', 'uraian' => 'Termin 1'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $sp2d = ['year' => '2026', 'no_sp2d' => '260003', 'tgl_sp2d' => '2026-05-01', 'nilai_sp2d' => 'Rp 400'];
        $cepat = $sp2d + ['no_spp' => 'F1', 'stage' => 'sp2d', 'date' => '2026-05-01', 'is_sp2d' => true];

        $this->actingAs($editor)->postJson('/api/spp/milestone', $cepat)
            ->assertStatus(422)->assertJsonValidationErrors(['nilai_tagihan', 'jenis_alat']);
        $this->actingAs($editor)->putJson('/api/spp/F1', $sp2d + ['ket' => 'SP2D'])
            ->assertStatus(422)->assertJsonValidationErrors(['nilai_tagihan', 'jenis_alat']);
        $this->assertSame('', $rows['F1']['ket']);

        // Dilengkapi bersamaan dengan penandaan SP2D: boleh. Setelah SP2D tidak bisa dikosongkan lagi.
        $this->actingAs($editor)->putJson('/api/spp/F1', $sp2d + ['ket' => 'SP2D', 'nilai_tagihan' => 'Rp 500', 'jenis_alat' => 'DRONE'])
            ->assertOk();
        $this->actingAs($editor)->putJson('/api/spp/F1', ['year' => '2026', 'uraian' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('uraian');
    }

    public function test_sisa_kontrak_kosong_selama_nilai_kontrak_belum_diisi(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->andReturn([]);
        $sisa = array_search('sisa_kontrak', GoogleSheetsService::FIELD_KEYS, true);

        $this->assertSame('', $sheets->mapDataTo36Columns(['no_spp' => 'A1'], '2026')[$sisa]);
        $this->assertSame('Rp 1.000', $sheets->mapDataTo36Columns(['no_spp' => 'A1', 'nilai_kontrak' => 'Rp 1.000'], '2026')[$sisa]);
    }

    public function test_no_spp_diseragamkan_huruf_besar(): void
    {
        $rows = [];
        $this->fakeSheets($rows);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('  45678t '))->assertCreated();
        $this->assertArrayHasKey('45678T', $rows);
    }

    public function test_data_lama_tidak_lengkap_tidak_menghalangi_edit_kolom_lain(): void
    {
        $rows = ['C1' => $this->row('C1', ['ket' => 'SP2D', 'nilai_tagihan' => 'Rp 5.000'])];
        $this->fakeSheets($rows);

        // Data lama: SP2D tanpa nomor & tagihan > kontrak. Mengubah uraian saja tetap boleh.
        $this->actingAs($this->editor())->putJson('/api/spp/C1', ['year' => '2026', 'uraian' => 'Pembayaran termin 1'])
            ->assertOk();
        $this->assertSame('Pembayaran termin 1', $rows['C1']['uraian']);
    }

    public function test_tombol_sp2d_cepat_wajib_lengkap(): void
    {
        $rows = ['D1' => $this->row('D1', ['jenis_alat' => 'DRONE', 'unit' => '10', 'uraian' => 'Pembayaran 100%'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $base = ['year' => '2026', 'no_spp' => 'D1', 'stage' => 'sp2d', 'date' => '2026-05-01', 'is_sp2d' => true, 'tgl_sp2d' => '2026-05-01'];

        $this->actingAs($editor)->postJson('/api/spp/milestone', $base)
            ->assertStatus(422)->assertJsonValidationErrors(['no_sp2d', 'nilai_sp2d']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', $base + ['no_sp2d' => '260002', 'nilai_sp2d' => 'Rp 900'])
            ->assertStatus(422)->assertJsonValidationErrors('nilai_sp2d');
        $this->assertSame('', $rows['D1']['ket']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', $base + ['no_sp2d' => '260002', 'nilai_sp2d' => 'Rp 500'])
            ->assertOk();
        $this->assertSame('SP2D', $rows['D1']['ket']);
    }

    public function test_ganti_no_spp_ke_nomor_yang_sudah_dipakai_ditolak_dan_catatan_aman(): void
    {
        $rows = ['E1' => $this->row('E1'), 'E2' => $this->row('E2')];
        $this->fakeSheets($rows);
        \App\Models\SppCatatan::create(['tahun' => '2026', 'no_spp' => 'E2', 'no_spp_key' => 'e2', 'catatan' => 'Catatan E2']);

        $this->actingAs($this->editor())->putJson('/api/spp/E1', ['year' => '2026', 'no_spp' => 'e2'])
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');
        $this->assertSame('E1', $rows['E1']['no_spp']);
        $this->assertSame('Catatan E2', \App\Models\SppCatatan::findFor('2026', 'E2')->catatan);
    }

    public function test_berkas_yang_sudah_hilang_dapat_pesan_jelas(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->putJson('/api/spp/X9', ['year' => '2026', 'uraian' => 'a'])->assertNotFound()
            ->assertJsonFragment(['success' => false]);
        $this->actingAs($editor)->deleteJson('/api/spp/X9?year=2026')->assertNotFound();
        $this->actingAs($editor)->postJson('/api/spp/milestone', ['year' => '2026', 'no_spp' => 'X9', 'stage' => 'buat_spp', 'date' => '2026-05-01'])
            ->assertNotFound();
    }

    public function test_tanggal_masuk_berkas_kosong_diisi_hari_ini(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 18:30:00', 'UTC')); // 21 Des 01.30 WIB

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A1'))->assertCreated();
        $this->assertSame('2026-12-21', $rows['A1']['tgl_masuk_berkas']);

        $this->actingAs($editor)->postJson('/api/spp', $this->payload('A2', ['nomor_kontrak' => 'K-2', 'tgl_masuk_berkas' => '2026-12-01']))->assertCreated();
        $this->assertSame('2026-12-01', $rows['A2']['tgl_masuk_berkas']);
    }

    public function test_nomor_urut_berkas_baru_dari_nomor_terbesar(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        // Baris nomor 2 sudah dihapus: jumlah baris 2, tapi nomor terbesar 3
        $sheets->shouldReceive('getAllRows')->andReturn([['no_urut' => '1'], ['no_urut' => '3']]);

        $row = $sheets->mapDataTo36Columns(['no_spp' => 'A1'], '2026');
        $this->assertSame(4, $row[array_search('no_urut', GoogleSheetsService::FIELD_KEYS, true)]);
    }

    public function test_test_connection_khusus_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'read_only']))->get('/test-connection')->assertForbidden();
    }

    public function test_parse_tanggal_berbagai_format(): void
    {
        $this->assertSame('2026-05-04', SppRules::parseDate('04 Mei 2026')?->toDateString());
        $this->assertSame('2026-04-14', SppRules::parseDate('14-Apr-26')?->toDateString());
        $this->assertSame('2026-04-23', SppRules::parseDate('23/04/2026')?->toDateString());
        $this->assertSame('2026-04-23', SppRules::parseDate('2026-04-23')?->toDateString());
        $this->assertNull(SppRules::parseDate('18 April'));
        $this->assertNull(SppRules::parseDate('31 Februari 2026'));
    }
}
