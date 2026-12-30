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

    public function test_versi_wajib_dan_perubahan_langsung_di_sheet_hanya_memblokir_berkas_itu(): void
    {
        $rows = [$this->row(['no_spp' => 'A1']), $this->row(['no_spp' => 'A2'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $awal = $this->versiSpp('A1');
        $lain = $this->versiSpp('A2');
        $this->getJson('/api/spp/A1')->assertJsonPath('data._versi', $awal['versi']);
        $this->putJson('/api/spp/A1', ['uraian' => 'Tanpa versi'])->assertConflict();
        $this->deleteJson('/api/spp/A1')->assertConflict();
        $this->postJson('/api/spp/milestone', ['no_spp' => 'A1', 'stage' => 'buat_spp', 'date' => '2026-11-01'])
            ->assertConflict();
        $rows[0]['uraian'] = 'Koreksi di spreadsheet';
        $this->putJson('/api/spp/A1', $awal + ['uraian' => 'Dari form lama'])
            ->assertConflict()->assertJsonPath('baris_berubah', true);
        $this->postJson('/api/spp/milestone', $awal + ['no_spp' => 'A1', 'stage' => 'buat_spp', 'date' => '2026-11-01'])
            ->assertConflict();
        $this->putJson('/api/spp/A2', $lain + ['uraian' => 'Perubahan A2'])->assertOk();
        $this->assertSame('Koreksi di spreadsheet', $rows[0]['uraian']);
        $this->assertSame('', $rows[0]['buat_spp']);
        $this->assertSame('Perubahan A2', $rows[1]['uraian']);
    }

    public function test_kunci_tab_berlaku_sejak_baca_hingga_selesai_tulis_dan_dilepas_kembali(): void
    {
        $row = $this->row(['no_spp' => 'A1', '_row_index' => 2]);
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $this->app->instance(GoogleSheetsService::class, $sheets);
        $bisaMasuk = static fn ($tahun) => \Illuminate\Support\Facades\Cache::lock("spp-tab-{$tahun}", 10)->get(fn () => true);
        $urutan = [];
        $sheets->shouldReceive('getAllRows')->andReturnUsing(function () use (&$urutan, &$row, $bisaMasuk) {
            $urutan[] = ['baca', $bisaMasuk('2026')];
            return [$row];
        });
        $sheets->shouldReceive('updateRowByNoSpp')->once()->andReturnUsing(function ($tahun, $key, $data, $baris, $sidik) use (&$urutan, &$row, $bisaMasuk) {
            $urutan[] = ['tulis', $bisaMasuk($tahun), $bisaMasuk('2027'), $sidik === SppKey::sidik($row)];
            $row['uraian'] = $data['uraian'];
            return true;
        });
        $this->actingAs($this->editor());
        $awal = $this->versiSpp('A1');
        $urutan = [];
        $this->putJson('/api/spp/A1', $awal + ['uraian' => 'Ubah'])->assertOk();
        $this->assertSame([['baca', false], ['tulis', false, true, true], ['baca', false]], $urutan);
        $this->assertTrue($bisaMasuk('2026'));
        $this->putJson('/api/spp/A1', $awal + ['uraian' => 'Ubah lagi'])->assertConflict();
        $this->assertTrue($bisaMasuk('2026'));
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

        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), $this->versiSpp('BAP: 03/BAP/2026') + ['year' => '2026', 'uraian' => 'Termin 2'])
            ->assertOk();
        $this->assertSame('Termin 2', $rows[0]['uraian']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', $this->versiSpp('BAP: 03/BAP/2026') + [
            'year' => '2026', 'no_spp' => 'BAP: 03/BAP/2026', 'stage' => 'buat_spp', 'date' => '2026-12-17',
        ])->assertOk();
        $this->assertSame('2026-12-17', $rows[0]['buat_spp']);

        // Menghapus NO BAP tanpa pengganti → berkas tak punya pengenal, ditolak
        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), $this->versiSpp('BAP: 03/BAP/2026') + ['year' => '2026', 'no_bap' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('no_spp');

        $this->actingAs($editor)->deleteJson('/api/spp/' . $this->param('BAP: 03/BAP/2026') . '?year=2026', $this->versiSpp('BAP: 03/BAP/2026'))->assertOk();
        $this->assertSame([], $rows);
    }

    public function test_berkas_bap_diberi_no_spp_lewat_web_catatan_ikut_pindah(): void
    {
        $rows = [$this->row(['no_bap' => '03/BAP/2026'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk();
        SppCatatan::create(['tahun' => '2026', 'no_spp' => 'BAP: 03/BAP/2026', 'no_spp_key' => SppRecord::keyOf('BAP: 03/BAP/2026'), 'catatan' => 'penting']);

        $this->actingAs($editor)->putJson('/api/spp/' . $this->param('BAP: 03/BAP/2026'), $this->versiSpp('BAP: 03/BAP/2026') + ['year' => '2026', 'no_spp' => '00200t'])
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
        $this->actingAs($editor)->putJson('/api/spp/2000', $this->versiSpp('2000') + ['year' => '2026', 'uraian' => 'ganti'])->assertOk();
    }

    /** Ambil [baris, sidik] baris ke-$i dari daftar yang dikirim ke halaman. */
    protected function target(User $user, int $i): array
    {
        $row = $this->actingAs($user)->getJson('/api/spp?year=2026')->assertOk()->json("data.{$i}");

        return ['baris' => $row['_row_index'], 'sidik' => $row['_sidik'], 'versi' => $row['_versi']];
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
        $this->actingAs($editor)->deleteJson("/api/spp/baris-3?year=2026&baris={$t['baris']}&sidik={$t['sidik']}&versi={$t['versi']}")->assertOk();
        $this->assertCount(1, $rows);
        $this->assertSame('K-A', $rows[0]['nomor_kontrak']);
        $this->assertSame('cek dobel', SppCatatan::findFor('2026', '1747')?->catatan);

        $this->actingAs($editor)->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('metrics.dobel', []);
        $this->assertSame(0, ActivityLog::whereIn('action', ['sheet_create', 'sheet_update', 'sheet_delete'])->count());
        $this->assertSame('K-A', SppRecord::where('tahun', '2026')->sole()->nomor_kontrak);
    }

    public function test_nomor_dobel_bertukar_posisi_lalu_pemilik_catatan_dihapus(): void
    {
        $rows = [$this->row(['no_spp' => '1747', 'nomor_kontrak' => 'K-A'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $this->actingAs($editor)->putJson('/api/spp/1747', $this->versiSpp('1747') + [
            'catatan' => 'Hanya untuk K-A', 'ppn' => '0', 'pph' => '10',
            'pajak' => ['ppn' => '0', 'pph' => '2'],
        ])->assertOk();

        array_unshift($rows, ['nomor_kontrak' => 'K-B'] + $rows[0]);
        $t = $this->target($editor, 1);
        $this->assertSame('Hanya untuk K-A', SppCatatan::findFor('2026', '1747')?->catatan);
        $this->assertSame('K-A', SppRecord::sole()->nomor_kontrak);

        $this->deleteJson("/api/spp/baris-3?year=2026&baris={$t['baris']}&sidik={$t['sidik']}&versi={$t['versi']}")->assertOk();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0.nomor_kontrak', 'K-B')
            ->assertJsonPath('data.0._catatan', null)->assertJsonMissingPath('data.0._pajak');
        $this->assertSame('Hanya untuk K-A', ActivityLog::where('action', 'sheet_delete')->sole()->old_values['catatan']);
    }

    public function test_tarif_hanya_ikut_ke_nomor_yang_dikoreksi(): void
    {
        $rows = [$this->row(['no_spp' => '1747']), $this->row(['no_spp' => '1747'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $this->actingAs($editor)->putJson('/api/spp/baris-3', [
            'year' => '2026', 'no_spp' => '1748', 'ppn' => '0', 'pph' => '10',
            'pajak' => ['metode' => 'termasuk', 'ppn' => '0', 'pph' => '2'],
        ] + $this->target($editor, 1))->assertOk();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonMissingPath('data.0._pajak')->assertJsonPath('data.1._pajak.pph', '2');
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
        $this->actingAs($editor)->deleteJson("/api/spp/baris-2?year=2026&baris={$t['baris']}&sidik={$t['sidik']}&versi={$t['versi']}")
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

    public function test_nomor_kontrak_sama_tetap_bisa_disimpan_untuk_termin_dan_pt_lain(): void
    {
        $rows = [$this->row(['no_spp' => '001T'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());

        $this->postJson('/api/spp', $this->payload([
            'no_spp' => '002T', 'nilai_tagihan' => 'Rp 300', 'uraian' => 'Termin 2',
        ]))->assertCreated();
        $this->postJson('/api/spp', $this->payload([
            'no_spp' => '003T', 'nama_supplier' => 'PT B', 'nilai_tagihan' => 'Rp 200',
        ]))->assertCreated();

        $this->assertSame(['K-1', 'K-1', 'K-1'], array_column($rows, 'nomor_kontrak'));
        $this->assertSame(['PT A', 'PT A', 'PT B'], array_column($rows, 'nama_supplier'));
    }

    public function test_berkas_yang_menunggu_no_spp_tidak_bisa_ditambah_lagi(): void
    {
        $rows = [
            $this->row(['no_bap' => 'BAP/01', 'nomor_kontrak' => 'K-X', 'nilai_tagihan' => '']),
            $this->row(['no_spp' => '00010T', 'no_bap' => 'BAP/02', 'no_bast' => 'BAST/02', 'nomor_kontrak' => 'K-Y', 'nilai_tagihan' => 'Rp 700']),
        ];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $kirim = fn (array $data) => $this->actingAs($editor)->postJson('/api/spp', $this->payload($data));

        // NO SPP baru, tapi No BAP-nya milik berkas yang masih menunggu NO SPP: berkas yang sama
        $kirim(['no_spp' => '00011T', 'no_bap' => 'bap/01', 'nomor_kontrak' => 'K-Z', 'abaikan_peringatan' => true])
            ->assertStatus(422)->assertJsonValidationErrors('no_bap');
        // No BAP milik berkas yang sudah punya NO SPP lain: hanya peringatan
        $kirim(['no_spp' => '00011T', 'no_bap' => 'BAP/02', 'nomor_kontrak' => 'K-Z'])
            ->assertStatus(409)->assertJsonPath('perlu_konfirmasi', true);
        // Kontrak sama dengan berkas proses yang tagihannya masih kosong: peringatan
        $kirim(['no_spp' => '00011T', 'nomor_kontrak' => 'K-X', 'nilai_tagihan' => 'Rp 400'])
            ->assertStatus(409)->assertJsonPath('perlu_konfirmasi', true);
        $this->assertCount(2, $rows);
        // BAST boleh dipakai bersama. Rp 700 + Rp 400 melewati batas Rp 1.000.
        $kirim(['no_spp' => '00011T', 'no_bast' => 'BAST/02', 'nomor_kontrak' => 'K-Y', 'nilai_tagihan' => 'Rp 400'])
            ->assertConflict()->assertJsonPath('perlu_konfirmasi', true)->assertJsonCount(1, 'peringatan');
        // Tepat sebesar nilai kontrak boleh langsung disimpan.
        $kirim(['no_spp' => '00011T', 'no_bast' => 'BAST/02', 'nomor_kontrak' => 'K-Y', 'nilai_tagihan' => 'Rp 300'])
            ->assertCreated();
    }

    public function test_peringatan_termin_dan_sp2d_memakai_baris_lain_dan_bisa_dikonfirmasi(): void
    {
        $rows = [
            $this->row(['no_spp' => 'A1', 'no_sp2d' => 'SP 001', 'nilai_tagihan' => '700']),
            $this->row(['no_spp' => 'A2', 'nama_supplier' => 'PT B', 'nilai_tagihan' => '900']),
            $this->row(['no_spp' => 'A3', 'ket' => 'DITOLAK', 'nilai_tagihan' => '800']),
        ];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $data = $this->payload(['no_spp' => 'A4', 'nama_supplier' => 'PT. A', 'nomor_kontrak' => ' k-1',
            'nilai_tagihan' => '500', 'no_sp2d' => 'sp001', 'ket' => 'SP2D', 'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => '450']);
        $hasil = $this->postJson('/api/spp', $data)->assertConflict()->assertJsonCount(2, 'peringatan');
        $this->assertStringContainsString('SP2D', $hasil->json('peringatan.0'));
        $this->assertStringContainsString('Rp 1.200', $hasil->json('peringatan.1'));
        $this->assertCount(3, $rows);
        $this->postJson('/api/spp', $data + ['abaikan_peringatan' => true])->assertCreated();
        $this->assertCount(4, $rows);
        $this->getJson('/api/spp?year=2026')->assertJsonPath('metrics.kontrak_melebihi', 1);
        $this->putJson('/api/spp/A4', $this->versiSpp('A4') + ['uraian' => 'Koreksi'])->assertOk();
        $edit = $this->versiSpp('A4') + ['nilai_tagihan' => '490'];
        $this->putJson('/api/spp/A4', $edit)->assertConflict()->assertJsonCount(1, 'peringatan');
        $this->putJson('/api/spp/A4', $edit + ['abaikan_peringatan' => true])->assertOk();
        $this->putJson('/api/spp/A4', $this->versiSpp('A4') + ['nilai_tagihan' => '300', 'nilai_sp2d' => '290'])->assertOk();
        $this->getJson('/api/spp?year=2026')->assertJsonPath('metrics.kontrak_melebihi', 0);
    }

    public function test_sp2d_cepat_memperingatkan_nomor_sama_sebelum_menyimpan(): void
    {
        $rows = [
            $this->row(['no_spp' => 'A1', 'no_sp2d' => 'SP 001']),
            $this->row($this->payload(['no_spp' => 'A2'])),
        ];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $data = $this->versiSpp('A2') + ['year' => '2026', 'no_spp' => 'A2', 'stage' => 'sp2d', 'is_sp2d' => true,
            'no_sp2d' => 'sp001', 'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => '450'];
        $this->postJson('/api/spp/milestone', $data)->assertConflict()->assertJsonPath('perlu_konfirmasi', true);
        $this->assertSame('', $rows[1]['ket']);
        $this->postJson('/api/spp/milestone', $data + ['abaikan_peringatan' => true])->assertOk();
    }

    public function test_penanda_kosong_tidak_boleh_menjadi_identitas_dan_ditolak_tidak_boleh_berisi_pencairan(): void
    {
        $rows = [$this->row(['no_spp' => 'T1', 'no_bap' => '-', 'no_sp2d' => 'SP1'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        foreach (['no_spp', 'no_bap', 'no_bast', 'no_bapp'] as $key) {
            $this->postJson('/api/spp', $this->payload([$key => '-']))->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $edit = $this->versiSpp('T1');
        $this->putJson('/api/spp/T1', $edit + ['no_spp' => ''])->assertUnprocessable()->assertJsonValidationErrors('no_bap');
        $tolak = ['ket' => 'DITOLAK', 'catatan' => 'Perbaiki'];
        foreach (['no_sp2d' => 'SP1', 'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => '400'] as $field => $value) {
            $this->postJson('/api/spp', $this->payload($tolak + ['no_spp' => 'A2', $field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->putJson('/api/spp/T1', $edit + $tolak)->assertUnprocessable()->assertJsonValidationErrors('no_sp2d');
        $this->putJson('/api/spp/T1', $edit + $tolak + ['no_sp2d' => ''])->assertOk();
    }

    public function test_rekap_menggabungkan_variasi_penulisan_nama_pt(): void
    {
        $rows = [];
        foreach (['PT RUTAN', 'PT. RUTAN', 'Rutan', 'PT RUTAN TUNDA BAYAR', 'RUTAN, PT', 'PT RUTAN JAYA (PLN)'] as $i => $nama) {
            $rows[] = $this->row(['no_spp' => "A{$i}", 'nama_supplier' => $nama]);
        }
        $this->fakeSheets($rows);
        \App\Models\Supplier::create(['nama' => 'PT RUTAN', 'nama_normalized' => 'pt rutan', 'tampil_di_pilihan' => true]);

        $hasil = $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk();
        $this->assertEqualsCanonicalizing(
            ['PT RUTAN' => 5, 'PT RUTAN JAYA (PLN)' => 1],
            array_column($hasil->json('metrics.rekap_sp2d_pt'), 'total_berkas', 'nama_supplier')
        );
        $this->assertSame('PT RUTAN', $hasil->json('data.1._nama_pt'));
        $this->assertSame('PT. RUTAN', $hasil->json('data.1.nama_supplier'));
    }

    public function test_kontrak_satu_penyedia_dengan_dua_termin_dihitung_sekali(): void
    {
        $base = ['ket' => 'SP2D', 'nilai_kontrak' => '100.000.000'];
        $rows = [
            $this->row($base + ['no_spp' => '1', 'nilai_tagihan' => '40.000.000', 'nilai_sp2d' => '40.000.000']),
            $this->row($base + ['no_spp' => '2', 'nama_supplier' => 'PT. A', 'nomor_kontrak' => 'k- 1',
                'nilai_tagihan' => '60.000.000', 'nilai_sp2d' => '60.000.000']),
        ];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('metrics.total_nilai_kontrak', 100000000)
            ->assertJsonPath('metrics.total_nilai_tagihan', 100000000)
            ->assertJsonPath('metrics.total_sisa_kontrak', 0)
            ->assertJsonPath('metrics.total_nilai_sp2d', 100000000)
            ->assertJsonPath('metrics.realisasi_sp2d_pct', 100)
            ->assertJsonPath('metrics.kontrak_berulang', 1)
            ->assertJsonPath('metrics.kontrak_per_baris_rp', 'Rp 200.000.000')
            ->assertJsonPath('metrics.realisasi_per_baris_pct', 50)
            ->assertJsonPath('metrics.rekap_sp2d_pt.0.realisasi_kontrak_pct', 100)
            ->assertJsonCount(2, 'metrics.rekap_sp2d_pt.0.items');
    }

    public function test_pt_dan_cv_terpisah_dan_sp2d_kosong_tidak_diganti_tagihan(): void
    {
        $rows = [
            $this->row(['no_spp' => '1', 'nama_supplier' => 'PT MAJU', 'ket' => 'SP2D']),
            $this->row(['no_spp' => '2', 'nama_supplier' => 'CV. MAJU', 'ket' => 'SP2D', 'nilai_sp2d' => '400,50']),
            $this->row(['no_spp' => '3', 'nama_supplier' => 'MAJU, CV', 'nilai_kontrak' => '2.000']),
            $this->row(['no_spp' => '4', 'nama_supplier' => 'PT MAJU', 'nilai_kontrak' => '1.500.00']),
        ];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('metrics.total_pt', 2)
            ->assertJsonPath('metrics.total_nilai_kontrak', 4000)
            ->assertJsonPath('metrics.kontrak_berbeda', 1)
            ->assertJsonPath('metrics.baris_nominal_invalid', [5])
            ->assertJsonPath('metrics.sp2d_tanpa_nilai', 1)
            ->assertJsonPath('metrics.total_nilai_sp2d_rp', 'Rp 400,50')
            ->assertJsonPath('metrics.rekap_sp2d_pt.1.total_nilai_sp2d', 0);
    }

    public function test_nomor_mirip_ditandai_dan_catatan_ambigu_tidak_bisa_ditimpa(): void
    {
        $rows = [$this->row(['no_spp' => '00012 T']), $this->row(['no_spp' => '12T']), $this->row(['no_spp' => '12T'])];
        $this->fakeSheets($rows);
        SppCatatan::create(['tahun' => '2026', 'no_spp' => '12T', 'no_spp_key' => '12t', 'catatan' => 'lama']);
        $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('metrics.dobel.0.baris', [2, 3, 4])
            ->assertJsonPath('data.1._catatan', null)
            ->assertJsonPath('data.2._catatan', null);
        $this->putJson('/api/spp/baris-3', $this->versiSpp('12T') + ['baris' => 3, 'sidik' => SppKey::sidik($rows[1]), 'catatan' => 'baru'])
            ->assertUnprocessable()->assertJsonValidationErrors('catatan');
        $this->assertSame('lama', SppCatatan::findFor('2026', '12T')?->catatan);
    }

    public function test_item_rekap_membawa_penunjuk_berkas_walau_tanpa_no_spp(): void
    {
        $rows = [
            $this->row(['no_spp' => '', 'no_bap' => '03/BAP/2026']),
            $this->row(['no_spp' => '', 'no_bap' => '', 'no_bast' => '', 'no_bapp' => '']),
        ];
        $this->fakeSheets($rows);

        $res = $this->actingAs($this->editor())->getJson('/api/spp?year=2026')->assertOk();
        $items = $res->json('metrics.rekap_sp2d_pt.0.items');

        $this->assertSame(['BAP: 03/BAP/2026', ''], array_column($items, 'key'));
        $this->assertSame(array_column($res->json('data'), '_row_index'), array_column($items, 'baris'));
        $this->assertSame(array_column($res->json('data'), '_sidik'), array_column($items, 'sidik'));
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
