<?php

namespace Tests\Feature;

use App\Models\SppCatatan;
use App\Models\SppRecord;
use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Services\SppSyncService;
use App\Support\SppKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Berkas tanpa NO SPP dikenali lewat No BAP → BAST → BAPP.
 */
class KunciBerkasTest extends TestCase
{
    use RefreshDatabase;

    protected function row(array $values): array
    {
        return array_merge(array_fill_keys(GoogleSheetsService::FIELD_KEYS, ''), [
            'nama_supplier' => 'PT A', 'nomor_kontrak' => 'K-1',
            'nilai_kontrak' => 'Rp 1.000', 'nilai_tagihan' => 'Rp 500',
        ], $values);
    }

    /** Spreadsheet palsu (list baris), dicari pakai kunci berkas seperti aslinya. */
    protected function fakeSheets(array &$rows): void
    {
        $find = function (string $key) use (&$rows): ?int {
            foreach ($rows as $i => $row) {
                if (SppKey::matches($row, $key)) {
                    return $i;
                }
            }

            return null;
        };

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->andReturnUsing(function () use (&$rows) {
            return array_map(fn ($r, $i) => $r + ['_row_index' => $i + 2], $rows, array_keys($rows));
        });
        $sheets->shouldReceive('findRowIndexByNoSpp')->andReturnUsing(fn ($y, $key) => ($i = $find($key)) === null ? null : $i + 2);
        $sheets->shouldReceive('addRow')->andReturnUsing(function ($y, $data) use (&$rows) {
            $rows[] = $this->row(array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));

            return true;
        });
        $sheets->shouldReceive('updateRowByNoSpp')->andReturnUsing(function ($y, $key, $data) use (&$rows, $find) {
            $i = $find($key);
            $rows[$i] = array_merge($rows[$i], array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));

            return true;
        });
        $sheets->shouldReceive('updateMilestone')->andReturnUsing(function ($y, $key, $stage, $date) use (&$rows, $find) {
            $rows[$find($key)][$stage] = $date;

            return true;
        });
        $sheets->shouldReceive('deleteRowByNoSpp')->andReturnUsing(function ($y, $key) use (&$rows, $find) {
            unset($rows[$find($key)]);
            $rows = array_values($rows);

            return true;
        });
        $this->app->instance(GoogleSheetsService::class, $sheets);
    }

    protected function payload(array $extra = []): array
    {
        return array_merge([
            'year' => '2026', 'nama_supplier' => 'PT A', 'nomor_kontrak' => 'K-1',
            'jenis_alat' => 'DRONE', 'nilai_kontrak' => 'Rp 1.000', 'nilai_tagihan' => 'Rp 500',
            'unit' => '10', 'uraian' => 'Termin 1',
        ], $extra);
    }

    protected function param(string $key): string
    {
        return 'k_' . rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    protected function editor(): User
    {
        return User::factory()->create(['role' => 'editor']);
    }

    public function test_urutan_kunci_spp_lalu_bap_bast_bapp(): void
    {
        $this->assertSame('00155T', SppKey::of(['no_spp' => ' 00155T ', 'no_bap' => 'X']));
        $this->assertSame('BAP: 03/BAP/2026', SppKey::of(['no_bap' => ' 03/BAP/2026 ', 'no_bast' => 'Y']));
        $this->assertSame('BAST: 7/BAST', SppKey::of(['no_bast' => '7/BAST']));
        $this->assertSame('BAPP: 9', SppKey::of(['no_bapp' => '9']));
        $this->assertSame('', SppKey::of(['nomor_kontrak' => 'K-1']));
        $this->assertSame(['no_bast', '7/BAST'], SppKey::baPart('BAST: 7/BAST'));
        $this->assertNull(SppKey::baPart('00155T'));
        $this->assertSame('BAP: 03/BAP/2026', SppKey::fromParam($this->param('BAP: 03/BAP/2026')));
        $this->assertSame('00155T', SppKey::fromParam('00155T'));
    }

    public function test_berkas_baru_tanpa_no_spp_wajib_punya_bap_bast_atau_bapp(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->postJson('/api/spp', $this->payload())
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');
        $this->assertSame([], $rows);

        $this->actingAs($editor)->postJson('/api/spp', $this->payload(['no_bap' => '03/BAP/2026', 'catatan' => 'tunggu SPP']))
            ->assertCreated();
        $this->assertCount(1, $rows);
        $this->assertSame('tunggu SPP', SppCatatan::findFor('2026', 'BAP: 03/BAP/2026')?->catatan);
    }

    public function test_no_bap_dobel_ditolak(): void
    {
        $rows = [$this->row(['no_spp' => '00100T', 'no_bap' => '03/BAP/2026'])];
        $this->fakeSheets($rows);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload(['no_bap' => ' 03/bap/2026 ']))
            ->assertStatus(422)->assertJsonValidationErrors('no_bap');
        $this->assertCount(1, $rows);
    }

    public function test_daftar_mengirim_kunci_dan_berkas_bap_bisa_diubah_dan_dihapus(): void
    {
        $rows = [$this->row(['no_bap' => '03/BAP/2026'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->getJson('/api/spp?year=2026')
            ->assertOk()->assertJsonPath('data.0._key', 'BAP: 03/BAP/2026');

        $this->actingAs($editor)->getJson('/api/spp/' . $this->param('BAP: 03/BAP/2026') . '?year=2026')->assertOk();

        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), ['year' => '2026', 'uraian' => 'Termin 2'])
            ->assertOk();
        $this->assertSame('Termin 2', $rows[0]['uraian']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', [
            'year' => '2026', 'no_spp' => 'BAP: 03/BAP/2026', 'stage' => 'buat_spp', 'date' => '2026-12-17',
        ])->assertOk();
        $this->assertSame('2026-12-17', $rows[0]['buat_spp']);

        // Menghapus NO BAP tanpa pengganti → berkas tak punya pengenal, ditolak
        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), ['year' => '2026', 'no_bap' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');

        $this->actingAs($editor)->deleteJson('/api/spp/' . $this->param('BAP: 03/BAP/2026') . '?year=2026')->assertOk();
        $this->assertSame([], $rows);
    }

    public function test_berkas_bap_diberi_no_spp_lewat_web_catatan_ikut_pindah(): void
    {
        $rows = [$this->row(['no_bap' => '03/BAP/2026'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk();
        SppCatatan::create(['tahun' => '2026', 'no_spp' => 'BAP: 03/BAP/2026', 'no_spp_key' => SppRecord::keyOf('BAP: 03/BAP/2026'), 'catatan' => 'penting']);

        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), ['year' => '2026', 'no_spp' => '00200t'])
            ->assertOk();

        $this->assertSame('00200T', $rows[0]['no_spp']);
        $this->assertSame('penting', SppCatatan::findFor('2026', '00200T')?->catatan);
        $this->assertNull(SppCatatan::findFor('2026', 'BAP: 03/BAP/2026'));
        $this->assertSame(1, SppRecord::where('tahun', '2026')->count());
    }

    public function test_no_spp_diisi_langsung_di_sheet_catatan_ikut_pindah_saat_sinkron(): void
    {
        $rows = [$this->row(['no_bap' => '03/BAP/2026'])];
        $this->fakeSheets($rows);
        $sync = app(SppSyncService::class);
        $sync->fetchAndSync('2026');
        SppCatatan::create(['tahun' => '2026', 'no_spp' => 'BAP: 03/BAP/2026', 'no_spp_key' => SppRecord::keyOf('BAP: 03/BAP/2026'), 'catatan' => 'penting']);

        $rows[0]['no_spp'] = '00300T';
        $sync->fetchAndSync('2026');

        $this->assertSame('penting', SppCatatan::findFor('2026', '00300T')?->catatan);
        $this->assertSame(['00300t'], SppRecord::where('tahun', '2026')->pluck('no_spp_key')->all());
    }

    public function test_nomor_dobel_ditandai_dan_dikunci_dari_web(): void
    {
        $rows = [
            $this->row(['no_spp' => '1747', 'nomor_kontrak' => 'K-A']),
            $this->row(['no_spp' => '2000']),
            $this->row(['no_spp' => '1747 ', 'nomor_kontrak' => 'K-B']),
            $this->row(['no_bap' => '05/BAP/2026']),
            $this->row(['no_bap' => '05/bap/2026']),
        ];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $res = $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk();
        $this->assertSame([2, 4], $res->json('data.0._dobel_baris'));
        $this->assertSame([2, 4], $res->json('data.2._dobel_baris'));
        $this->assertNull($res->json('data.1._dobel_baris'));
        $this->assertSame([5, 6], $res->json('data.3._dobel_baris'));
        $this->assertSame([['key' => '1747', 'baris' => [2, 4]], ['key' => 'BAP: 05/BAP/2026', 'baris' => [5, 6]]], $res->json('metrics.dobel'));

        $this->actingAs($editor)->putJson('/api/spp/1747', ['year' => '2026', 'uraian' => 'ganti'])
            ->assertStatus(409)->assertJsonPath('dobel', true);
        $this->actingAs($editor)->postJson('/api/spp/milestone', ['year' => '2026', 'no_spp' => '1747', 'stage' => 'buat_spp', 'date' => '2026-12-21'])
            ->assertStatus(409);
        $this->actingAs($editor)->deleteJson('/api/spp/' . $this->param('BAP: 05/BAP/2026') . '?year=2026')
            ->assertStatus(409);
        $this->assertCount(5, $rows);
        $this->assertSame('', $rows[0]['uraian']);
        $this->assertSame('', $rows[0]['buat_spp']);

        // Berkas yang tidak dobel tetap bisa diubah
        $this->actingAs($editor)->putJson('/api/spp/2000', ['year' => '2026', 'uraian' => 'ganti'])->assertOk();
    }
}
