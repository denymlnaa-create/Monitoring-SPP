<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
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
        // Lewat nomor baris (ada sidik jari): baris itu; selain itu dicari pakai kunci, seperti aslinya
        $target = fn ($key, $hint, $sidik) => $sidik !== null ? $hint - 2 : $find($key);
        $sheets->shouldReceive('updateRowByNoSpp')->andReturnUsing(function ($y, $key, $data, $hint = null, $sidik = null) use (&$rows, $target) {
            $i = $target($key, $hint, $sidik);
            $rows[$i] = array_merge($rows[$i], array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS)));

            return true;
        });
        $sheets->shouldReceive('updateMilestone')->andReturnUsing(function ($y, $key, $stage, $date, $sp2d = false, $extra = [], $hint = null, $sidik = null) use (&$rows, $target) {
            $rows[$target($key, $hint, $sidik)][$stage] = $date;

            return true;
        });
        $sheets->shouldReceive('deleteRowByNoSpp')->andReturnUsing(function ($y, $key, $hint = null, $sidik = null) use (&$rows, $target) {
            unset($rows[$target($key, $hint, $sidik)]);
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

    /** Ambil [baris, sidik] baris ke-$i dari daftar yang dikirim ke halaman. */
    protected function target(User $user, int $i): array
    {
        $row = $this->actingAs($user)->getJson('/api/spp?year=2026')->assertOk()->json("data.{$i}");

        return ['baris' => $row['_row_index'], 'sidik' => $row['_sidik']];
    }

    public function test_berkas_dobel_diubah_dan_dihapus_lewat_nomor_baris(): void
    {
        $rows = [
            $this->row(['no_spp' => '1747', 'nomor_kontrak' => 'K-A']),
            $this->row(['no_spp' => '1747', 'nomor_kontrak' => 'K-B']),
        ];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        SppCatatan::create(['tahun' => '2026', 'no_spp' => '1747', 'no_spp_key' => '1747', 'catatan' => 'cek dobel']);

        // Hanya baris kedua (baris 3) yang berubah
        $this->actingAs($editor)->putJson('/api/spp/baris-3', ['year' => '2026', 'uraian' => 'ganti'] + $this->target($editor, 1))
            ->assertOk();
        $this->assertSame('', $rows[0]['uraian']);
        $this->assertSame('ganti', $rows[1]['uraian']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', [
            'year' => '2026', 'stage' => 'buat_spp', 'date' => '2026-12-23',
        ] + $this->target($editor, 1))->assertOk();
        $this->assertSame('2026-12-23', $rows[1]['buat_spp']);
        $this->assertSame('', $rows[0]['buat_spp']);

        // Hapus baris kedua: baris pertama & catatannya tetap, dan tidak tercatat sebagai "ditambahkan di spreadsheet"
        $t = $this->target($editor, 1);
        $this->actingAs($editor)->deleteJson("/api/spp/baris-3?year=2026&baris={$t['baris']}&sidik={$t['sidik']}")->assertOk();
        $this->assertCount(1, $rows);
        $this->assertSame('K-A', $rows[0]['nomor_kontrak']);
        $this->assertSame('cek dobel', SppCatatan::findFor('2026', '1747')?->catatan);

        $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('metrics.dobel', []);
        $this->assertSame(0, ActivityLog::whereIn('action', ['sheet_create', 'sheet_update', 'sheet_delete'])->count());
        $this->assertSame('K-A', SppRecord::where('tahun', '2026')->sole()->nomor_kontrak);
    }

    public function test_berkas_tanpa_nomor_bisa_dibuka_dan_dilengkapi_lewat_nomor_baris(): void
    {
        $rows = [$this->row(['nomor_kontrak' => 'EP-01'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0._key', '')
            ->assertJsonPath('data.0._sidik', SppKey::sidik($rows[0]));

        // Tetap harus diberi nomor pengenal
        $this->actingAs($editor)->putJson('/api/spp/baris-2', ['year' => '2026', 'uraian' => 'x'] + $this->target($editor, 0))
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');

        $this->actingAs($editor)->putJson('/api/spp/baris-2', ['year' => '2026', 'no_spp' => '02300t'] + $this->target($editor, 0))
            ->assertOk();
        $this->assertSame('02300T', $rows[0]['no_spp']);
        $this->assertSame(['02300t'], SppRecord::where('tahun', '2026')->pluck('no_spp_key')->all());
    }

    public function test_nomor_baris_dengan_isi_yang_sudah_berubah_ditolak(): void
    {
        $rows = [$this->row(['nomor_kontrak' => 'EP-01']), $this->row(['nomor_kontrak' => 'EP-02'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $t = $this->target($editor, 0);

        // Baris 2 dihapus langsung di spreadsheet: baris EP-02 naik ke baris 2
        array_shift($rows);

        $this->actingAs($editor)->putJson('/api/spp/baris-2', ['year' => '2026', 'no_spp' => '1'] + $t)
            ->assertStatus(409)->assertJsonPath('baris_berubah', true);
        $this->actingAs($editor)->deleteJson("/api/spp/baris-2?year=2026&baris={$t['baris']}&sidik={$t['sidik']}")
            ->assertStatus(409);
        $this->assertSame([['EP-02', '']], array_map(fn ($r) => [$r['nomor_kontrak'], $r['no_spp']], $rows));
    }

    public function test_no_spp_beda_tulisan_ditolak_dan_berkas_mirip_minta_konfirmasi(): void
    {
        $rows = [
            $this->row(['no_spp' => '02088T', 'nomor_kontrak' => 'K-X', 'nilai_tagihan' => 'Rp 700']),
            $this->row(['no_spp' => '01921T', 'nomor_kontrak' => 'K-Y', 'nilai_tagihan' => 'Rp 800']),
        ];
        $this->fakeSheets($rows);
        $editor = $this->editor();

        // Spasi, huruf kecil & nol di depan diabaikan: nomor yang sama
        $this->actingAs($editor)->postJson('/api/spp', $this->payload(['no_spp' => '2088 t']))
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');

        // Angka sama, akhiran beda: hanya peringatan
        $this->actingAs($editor)->postJson('/api/spp', $this->payload(['no_spp' => '1921']))
            ->assertStatus(409)->assertJsonPath('perlu_konfirmasi', true);
        $this->assertCount(2, $rows);

        // Kontrak + nilai tagihan sama dengan berkas lain: peringatan
        $this->actingAs($editor)->postJson('/api/spp', $this->payload(['no_spp' => '05000T', 'nomor_kontrak' => 'k-x ', 'nilai_tagihan' => 'Rp 700']))
            ->assertStatus(409)->assertJsonPath('perlu_konfirmasi', true);

        // Tetap disimpan setelah dikonfirmasi
        $this->actingAs($editor)->postJson('/api/spp', $this->payload(['no_spp' => '1921', 'abaikan_peringatan' => true]))
            ->assertCreated();
        $this->assertCount(3, $rows);
    }

    public function test_berkas_diproses_tanpa_tanggal_tahap_dihitung_tahap_1(): void
    {
        $rows = [
            $this->row(['no_spp' => 'A1']),
            $this->row(['no_spp' => 'A2', 'buat_spp' => '2026-12-01']),
            $this->row(['no_spp' => 'A3', 'ket' => 'DITOLAK']),
        ];
        $this->fakeSheets($rows);

        $res = $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk();
        $this->assertSame('tahap_1', $res->json('data.0._tahap_aktif'));
        $this->assertSame('tahap_3', $res->json('data.1._tahap_aktif'));
        $this->assertNull($res->json('data.2._tahap_aktif'));
        $this->assertSame(1, $res->json('metrics.pipeline_counts.tahap_1'));
        $this->assertSame('tahap_1', SppRecord::where('no_spp_key', 'a1')->value('tahap'));
    }
}
