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

    public function test_nomor_sp2d_semu_ditolak_saat_tambah_ubah_dan_sp2d_cepat(): void
    {
        $rows = ['A1' => $this->row('A1', $this->payload('A1'))];
        $awal = $rows;
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $versi = $this->versiSpp('A1');
        $cepat = ['year' => '2026', 'no_spp' => 'A1', 'stage' => 'sp2d', 'is_sp2d' => true];
        $pencairan = ['tgl_sp2d' => '2026-05-17', 'nilai_sp2d' => '450'];

        foreach (['', '  ', '-', '–', '—', ' - - ', 'N/A', ' n/a ', 'N / A'] as $nomor) {
            $sp = ['no_sp2d' => $nomor] + $pencairan;
            $this->postJson('/api/spp', $this->payload('A2', ['ket' => 'SP2D'] + $sp))
                ->assertUnprocessable()->assertJsonValidationErrors('no_sp2d');
            $this->putJson('/api/spp/A1', $versi + ['ket' => 'SP2D'] + $sp)
                ->assertUnprocessable()->assertJsonValidationErrors('no_sp2d');
            $this->postJson('/api/spp/milestone', $versi + $cepat + $sp)
                ->assertUnprocessable()->assertJsonValidationErrors('no_sp2d');
        }
        $this->assertSame($awal, $rows);
        $this->postJson('/api/spp/milestone', $versi + $cepat + $pencairan + ['no_sp2d' => 'SP2D-001/26'])->assertOk();
        $this->assertSame('SP2D-001/26', $rows['A1']['no_sp2d']);
    }

    public function test_tanggal_lama_tetap_utuh_sampai_dikoreksi_dan_sp2d_memerlukan_tanggal_valid(): void
    {
        $rows = ['A1' => $this->row('A1', $this->payload('A1', [
            'tgl_spm' => '00/01/1900', 'tgl_sp2d' => '29/02/25', 'no_sp2d' => '001', 'nilai_sp2d' => '450',
        ]))];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['uraian' => 'Pembayaran termin 1'])->assertOk();
        $this->assertSame('00/01/1900', $rows['A1']['tgl_spm']);
        $this->assertSame('29/02/25', $rows['A1']['tgl_sp2d']);

        $versi = $this->versiSpp('A1');
        $this->putJson('/api/spp/A1', $versi + ['ket' => 'SP2D'])
            ->assertUnprocessable()->assertJsonValidationErrors('tgl_sp2d');
        $cepat = ['year' => '2026', 'no_spp' => 'A1', 'stage' => 'sp2d', 'is_sp2d' => true,
            'date' => '2026-05-17', 'no_sp2d' => '001', 'nilai_sp2d' => '450'];
        foreach (['', '29/02/25'] as $tanggal) {
            $this->postJson('/api/spp/milestone', $versi + $cepat + ['tgl_sp2d' => $tanggal])
                ->assertUnprocessable()->assertJsonValidationErrors('tgl_sp2d');
        }
        $this->assertSame('29/02/25', $rows['A1']['tgl_sp2d']);
        $this->putJson('/api/spp/A1', $versi + ['ket' => 'SP2D', 'tgl_sp2d' => '17/05/26'])->assertOk();
        $this->assertSame('17/05/26', $rows['A1']['tgl_sp2d']);
        $this->assertSame('00/01/1900', $rows['A1']['tgl_spm']);
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['tgl_spm' => ''])->assertOk();
        $this->assertSame('', (string) $rows['A1']['tgl_spm']);
        $this->assertSame('17/05/26', $rows['A1']['tgl_sp2d']);
    }

    public function test_sp2d_petugas_pertama_tidak_tertimpa_oleh_form_lama(): void
    {
        $rows = ['U1' => $this->row('U1', [
            'jenis_alat' => 'DRONE', 'unit' => '2', 'uraian' => 'Termin 1', 'ppn' => '50', 'pph' => '10',
        ])];
        $this->fakeSheets($rows);
        $a = $this->editor();
        $b = $this->editor();
        $awalA = $this->actingAs($a)->versiSpp('U1');
        $awalB = $this->actingAs($b)->versiSpp('U1');
        $this->assertSame($awalA, $awalB);
        $cepat = [
            'year' => '2026', 'no_spp' => 'U1', 'stage' => 'sp2d', 'is_sp2d' => true,
            'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => '440', 'sp2d_otomatis' => true,
        ];
        $saved = $this->actingAs($a)->postJson('/api/spp/milestone', $awalA + $cepat + ['no_sp2d' => 'SP2D-01'])->assertOk();
        $this->assertSame(\App\Support\SppKey::sidik($rows['U1']), $saved->json('sidik_tersimpan'));
        $this->actingAs($b)->postJson('/api/spp/milestone', $awalB + $cepat + ['no_sp2d' => 'SP2D-02'])
            ->assertConflict()->assertJsonPath('baris_berubah', true);
        $this->putJson('/api/spp/U1', $awalB + ['nilai_sp2d' => '300'])->assertConflict();
        $this->putJson('/api/spp/U1', $awalB + ['ke_spm' => '2026-11-30'])->assertConflict();
        $this->deleteJson('/api/spp/U1?year=2026&versi='.$awalB['versi'])->assertConflict();
        $this->assertSame('SP2D-01', $rows['U1']['no_sp2d']);
        $this->assertSame('440', $rows['U1']['nilai_sp2d']);
        $this->assertSame('', $rows['U1']['ke_spm']);
        $this->assertSame(1, \App\Models\ActivityLog::where('action', 'spp_milestone')->count());

        // Petugas kedua masih bisa mengoreksi data setelah memeriksa versi terbaru.
        $baru = $this->versiSpp('U1');
        $this->assertNotSame($awalB, $baru);
        $this->postJson('/api/spp/milestone', $baru + $cepat + ['no_sp2d' => 'SP2D-02'])->assertConflict();
        $this->putJson('/api/spp/U1', $baru + ['nilai_sp2d' => '439'])->assertOk();
        $this->assertSame('439', $rows['U1']['nilai_sp2d']);
    }

    public function test_nomor_dipakai_ulang_selepas_tab_kosong_tidak_mewarisi_catatan_atau_tarif(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $sama = $this->payload('S05', ['ppn' => '0', 'pph' => '10']);
        $this->postJson('/api/spp', $sama + [
            'catatan' => 'Catatan pertama', 'pajak' => ['ppn' => '0', 'pph' => '2'],
        ])->assertCreated();
        $this->getJson('/api/spp?year=2026')->assertJsonPath('data.0._pajak.pph', '2');

        $rows = [];
        $this->getJson('/api/spp?year=2026')->assertJsonPath('total', 0);
        // Tambah secara eksplisit berarti berkas baru, sekalipun PT, kontrak dan nominal sama.
        $this->postJson('/api/spp', $sama)->assertCreated();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0._catatan', null)->assertJsonMissingPath('data.0._pajak');
        $this->assertDatabaseHas('spp_records', ['no_spp_key' => 's05', 'pengaturan_pajak' => null]);
        $arsip = \App\Models\ActivityLog::where('action', 'sheet_delete')->sole();
        $this->assertSame('Catatan pertama', $arsip->old_values['catatan']);
        $this->assertSame('2%', $arsip->old_values['tarif_pph']);
        $this->assertSame('0%', $arsip->old_values['tarif_ppn']);
    }

    public function test_penggantian_baris_langsung_di_sheet_memisahkan_catatan_dan_tarif(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->postJson('/api/spp', $this->payload('S05', [
            'nama_supplier' => 'PT ALFA', 'catatan' => 'Khusus ALFA',
            'ppn' => '0', 'pph' => '10', 'pajak' => ['ppn' => '0', 'pph' => '2'],
        ]))->assertCreated();
        $asli = $rows;
        $rows = [];
        $this->getJson('/api/spp?year=2026')->assertJsonPath('total', 0);
        $rows = $asli;
        $rows['S05']['nama_supplier'] = 'PT. Alfa';
        $rows['S05']['nomor_kontrak'] = 'k- 1';
        $rows['S05']['uraian'] = 'Uraian diperbaiki';
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0._catatan', 'Khusus ALFA')->assertJsonPath('data.0._pajak.pph', '2');

        // Nomor, nominal dan posisi baris sama, tetapi berkasnya sudah lain.
        $rows['S05']['nama_supplier'] = 'PT BETA';
        $rows['S05']['nomor_kontrak'] = 'K-2';
        $this->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('data.0.nama_supplier', 'PT BETA')
            ->assertJsonPath('data.0._catatan', null)->assertJsonMissingPath('data.0._pajak');
        $this->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('data.0._catatan', null);
        $this->assertSame('Khusus ALFA', \App\Models\ActivityLog::where('action', 'sheet_delete')->sole()->old_values['catatan']);
    }

    public function test_koreksi_lewat_ubah_tidak_memisahkan_catatan_dan_tarif_milik_berkas_yang_sama(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->postJson('/api/spp', $this->payload('S05', [
            'catatan' => 'Cek dokumen', 'ppn' => '0', 'pph' => '10', 'pajak' => ['ppn' => '0', 'pph' => '2'],
        ]))->assertCreated();
        $this->putJson('/api/spp/S05', $this->versiSpp('S05') + [
            'nama_supplier' => 'PT BETA', 'nomor_kontrak' => 'K-2',
        ])->assertOk();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0._catatan', 'Cek dokumen')->assertJsonPath('data.0._pajak.pph', '2');
        $this->assertDatabaseMissing('activity_logs', ['action' => 'sheet_delete']);
    }

    public function test_perubahan_tarif_tanpa_perubahan_nominal_juga_mengganti_versi(): void
    {
        $rows = ['T1' => $this->row('T1', ['ppn' => '0', 'pph' => '0'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $awal = $this->versiSpp('T1');
        $this->putJson('/api/spp/T1', $awal + ['pajak' => ['ppn' => '0', 'pph' => '0']])->assertOk();
        $this->actingAs($this->editor())->putJson('/api/spp/T1', $awal + ['pajak' => ['ppn' => null, 'pph' => null]])
            ->assertConflict()->assertJsonPath('baris_berubah', true);
        $this->getJson('/api/spp?year=2026')->assertJsonPath('data.0._pajak.ppn', '0');
    }

    public function test_tarif_disimpan_per_berkas_dan_perubahan_manual_sheet_tetap_dihormati(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $opsi = ['metode' => 'termasuk', 'ppn' => '11', 'pph' => '1.5'];
        $data = $this->payload('A1', [
            'nilai_kontrak' => '20.000.000', 'nilai_tagihan' => '11.100.000', 'pajak' => $opsi,
            'ppn' => 'Rp 1.100.000', 'pph' => 'Rp 150.000',
        ]);
        $this->postJson('/api/spp', $data)->assertCreated();
        $this->assertArrayNotHasKey('pajak', $rows['A1']);
        $this->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('data.0._pajak.pph', '1.5');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['uraian' => 'Termin 2'])->assertOk();
        $this->getJson('/api/spp?year=2026')->assertJsonPath('data.0._pajak.ppn', '11');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['nilai_tagihan' => '10.000.000', 'pajak' => $opsi])
            ->assertUnprocessable()->assertJsonValidationErrors('ppn');
        $this->assertSame('11.100.000', $rows['A1']['nilai_tagihan']);
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + [
            'nilai_tagihan' => '10.000.000', 'ppn' => '1.200.000', 'pph' => '200.000',
            'pajak' => ['metode' => 'belum', 'ppn' => '12', 'pph' => '2'],
        ])->assertUnprocessable()->assertJsonValidationErrors('pajak.metode');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + [
            'nilai_tagihan' => '11.200.000', 'ppn' => '1.200.000', 'pph' => '200.000',
            'pajak' => ['metode' => 'termasuk', 'ppn' => '12', 'pph' => '2'],
        ])->assertOk();
        $this->getJson('/api/spp?year=2026')->assertJsonPath('data.0._pajak.metode', 'termasuk');
        $rows['A1']['pph'] = '199.999';
        $this->getJson('/api/spp?year=2026')->assertJsonMissingPath('data.0._pajak')
            ->assertJsonPath('data.0.pph', '199.999');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['pajak' => ['metode' => 'termasuk', 'ppn' => null, 'pph' => null]])->assertOk();
        $this->assertDatabaseHas('spp_records', ['no_spp_key' => 'a1', 'pengaturan_pajak' => null]);
    }

    public function test_netto_diperiksa_saat_simpan_dan_sp2d_cepat_termasuk_dua_termin(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $base = ['nilai_kontrak' => '30.000.000', 'nilai_tagihan' => '11.100.000',
            'ppn' => '1.100.000', 'pph' => '150.000', 'denda' => '100',
            'pajak' => ['ppn' => '11', 'pph' => '1.5'], 'no_bast' => 'Bersama'];
        $sp = ['ket' => 'SP2D', 'no_sp2d' => '01', 'tgl_sp2d' => '2026-06-05',
            'nilai_sp2d' => '9.850.000', 'sp2d_otomatis' => true];
        $a = $this->payload('A1', $base + $sp + ['no_bap' => 'BAP-1']);
        $this->postJson('/api/spp', ['nilai_sp2d' => '11.100.000'] + $a)
            ->assertUnprocessable()->assertJsonValidationErrors('nilai_sp2d');
        $this->postJson('/api/spp', $a)->assertCreated();
        $this->postJson('/api/spp', $this->payload('A2', $base + ['no_bap' => 'BAP-2', 'abaikan_peringatan' => true]))->assertCreated();
        $quick = ['year' => '2026', 'no_spp' => 'A2', 'stage' => 'sp2d', 'is_sp2d' => true, 'no_sp2d' => '02'] + $sp;
        $this->postJson('/api/spp/milestone', $this->versiSpp('A2') + ['nilai_sp2d' => '11.100.000'] + $quick)
            ->assertUnprocessable()->assertJsonValidationErrors('nilai_sp2d');
        $this->postJson('/api/spp/milestone', $this->versiSpp('A2') + $quick)->assertOk();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('metrics.total_nilai_sp2d', 19700000)
            ->assertJsonPath('metrics.total_nilai_kontrak', 30000000);
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['nilai_sp2d' => '9.849.999', 'sp2d_otomatis' => true])->assertUnprocessable();
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['nilai_sp2d' => '9.849.999'])->assertOk();
        $this->assertSame('9.849.999', $rows['A1']['nilai_sp2d']);
    }

    public function test_sp2d_cepat_menunggu_nominal_petugas_dan_merekap_koreksi_manual(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->postJson('/api/spp', $this->payload('U1', [
            'nilai_kontrak' => '20.000.000', 'nilai_tagihan' => '11.100.000',
            'pajak' => ['ppn' => '11', 'pph' => '1.5'], 'ppn' => '1.100.000', 'pph' => '150.000',
        ]))->assertCreated();
        $this->assertSame('', $rows['U1']['nilai_sp2d']);

        $quick = [
            'year' => '2026', 'no_spp' => 'U1', 'stage' => 'sp2d', 'is_sp2d' => true,
            'no_sp2d' => '009', 'tgl_sp2d' => '2026-12-01', 'sp2d_otomatis' => false,
        ];
        $this->postJson('/api/spp/milestone', $this->versiSpp('U1') + $quick + ['nilai_sp2d' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('nilai_sp2d');
        $this->assertSame('', $rows['U1']['ket']);
        $this->postJson('/api/spp/milestone', $this->versiSpp('U1') + $quick + ['nilai_sp2d' => '9.849.000'])->assertOk();
        $this->getJson('/api/spp?year=2026')->assertOk()
            ->assertJsonPath('data.0.nilai_sp2d', '9.849.000')
            ->assertJsonPath('metrics.total_nilai_sp2d', 9849000);
    }

    public function test_pajak_otomatis_wajib_punya_dasar_dan_tarif_valid_termasuk_nol(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $opsi = ['metode' => 'termasuk', 'ppn' => '0', 'pph' => '1.5'];
        $data = $this->payload('B1', ['pajak' => $opsi, 'ppn' => 'Rp 0', 'pph' => '8']);
        foreach (['metode' => 'lain', 'ppn' => '101', 'pph' => '1.59999'] as $key => $val) {
            $this->postJson('/api/spp', array_replace_recursive($data, ['pajak' => [$key => $val]]))
                ->assertUnprocessable()->assertJsonValidationErrors('pajak.'.$key);
        }
        $this->postJson('/api/spp', ['nilai_tagihan' => ''] + $data)->assertUnprocessable()->assertJsonValidationErrors('nilai_tagihan');
        $this->postJson('/api/spp', ['pph' => '7'] + $data)->assertUnprocessable()->assertJsonValidationErrors('pph');
        $this->postJson('/api/spp', ['pajak' => ['metode' => 'termasuk', 'pph' => '1.5'], 'ppn' => ''] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors('ppn');
        $this->assertSame([], $rows);
        $this->postJson('/api/spp', $data)->assertCreated();
        $this->getJson('/api/spp?year=2026')->assertJsonPath('data.0._pajak.ppn', '0');
    }

    public function test_pajak_melebihi_tagihan_ditolak_sebelum_menulis_meski_sp2d_manual(): void
    {
        $rows = [];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $data = $this->payload('P1', [
            'nilai_kontrak' => '2.000.000', 'nilai_tagihan' => 'Rp 1.000.000',
            'ket' => 'SP2D', 'no_sp2d' => '01', 'tgl_sp2d' => '2026-05-01', 'nilai_sp2d' => '900.000',
        ]);
        foreach ([
            ['ppn' => '800.000', 'pph' => '300.000'],
            ['ppn' => '800.000,01', 'pph' => '200.000'],
            ['ppn' => '1.000.000,01', 'pph' => ''],
            ['ppn' => '', 'pph' => '1.000.001'],
            ['ppn' => '99.099', 'pph' => '901.000', 'pajak' => ['ppn' => '11']],
        ] as $pajak) {
            $this->postJson('/api/spp', $data + $pajak)
                ->assertUnprocessable()->assertJsonPath('message', 'Total PPN dan PPh tidak boleh melebihi nilai tagihan.');
        }
        $this->assertSame([], $rows);
        $this->postJson('/api/spp', $data + ['ppn' => '100.000', 'pph' => '30.000'])->assertCreated();
        $this->assertSame('900.000', $rows['P1']['nilai_sp2d']);
    }

    public function test_edit_sebagian_memperhitungkan_pajak_di_sheet_dan_menerima_total_tepat_sebesar_tagihan(): void
    {
        $rows = ['P1' => $this->row('P1', ['nilai_tagihan' => '500,30', 'ppn' => '300,10', 'pph' => '200,19'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $versi = $this->versiSpp('P1');
        $awal = $rows;
        foreach (['ppn' => '300,12', 'pph' => '200,21', 'nilai_tagihan' => '500,28'] as $kolom => $nilai) {
            $this->putJson('/api/spp/P1', $versi + [$kolom => $nilai])
                ->assertUnprocessable()->assertJsonValidationErrors($kolom);
            $this->assertSame($awal, $rows);
        }
        $this->putJson('/api/spp/P1', $versi + ['pph' => '200,20'])->assertOk();
    }

    public function test_pajak_lama_berlebih_tidak_menghalangi_edit_uraian_tapi_harus_dikoreksi_sebelum_sp2d(): void
    {
        $rows = ['P1' => $this->row('P1', [
            'jenis_alat' => 'DRONE', 'unit' => '1', 'ppn' => '400', 'pph' => '101',
        ])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->putJson('/api/spp/P1', $this->versiSpp('P1') + ['uraian' => 'Termin 1'])->assertOk();
        $sp2d = $this->versiSpp('P1') + ['no_sp2d' => '01', 'tgl_sp2d' => '2026-05-01', 'nilai_sp2d' => '200'];
        $this->putJson('/api/spp/P1', $sp2d + ['ket' => 'SP2D'])->assertUnprocessable()->assertJsonValidationErrors('pph');
        $this->postJson('/api/spp/milestone', $sp2d + ['stage' => 'sp2d', 'no_spp' => 'P1', 'is_sp2d' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('pph');
        $this->assertEmpty($rows['P1']['ket']);
        $this->putJson('/api/spp/P1', $sp2d + ['ket' => 'SP2D', 'ppn' => '0'])->assertOk();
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
        $this->actingAs($editor)->putJson('/api/spp/B1', $this->versiSpp('B1') + ['year' => '2026', 'tgl_selesai' => '2026-05-01'])
            ->assertStatus(422)->assertJsonValidationErrors('tgl_selesai');
    }

    public function test_kolom_uang_dan_unit_harus_angka(): void
    {
        $rows = [];
        $this->fakeSheets($rows);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', ['ppn' => 'abc', 'unit' => '3 unit']))
            ->assertStatus(422)->assertJsonValidationErrors(['ppn', 'unit']);

        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', [
            'nilai_kontrak' => '20.000', 'nilai_tagihan' => '10.000', 'ppn' => 'Rp 1.000,50', 'unit' => '3',
        ]))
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

        $this->actingAs($editor)->postJson('/api/spp/milestone', $this->versiSpp('F1') + $cepat)
            ->assertStatus(422)->assertJsonValidationErrors(['nilai_tagihan', 'jenis_alat']);
        $this->actingAs($editor)->putJson('/api/spp/F1', $this->versiSpp('F1') + $sp2d + ['ket' => 'SP2D'])
            ->assertStatus(422)->assertJsonValidationErrors(['nilai_tagihan', 'jenis_alat']);
        $this->assertSame('', $rows['F1']['ket']);

        // Dilengkapi bersamaan dengan penandaan SP2D: boleh. Setelah SP2D tidak bisa dikosongkan lagi.
        $this->actingAs($editor)->putJson('/api/spp/F1', $this->versiSpp('F1') + $sp2d + ['ket' => 'SP2D', 'nilai_tagihan' => 'Rp 500', 'jenis_alat' => 'DRONE'])
            ->assertOk();
        $this->actingAs($editor)->putJson('/api/spp/F1', $this->versiSpp('F1') + ['year' => '2026', 'uraian' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('uraian');
    }

    public function test_sisa_kontrak_kosong_selama_nilai_kontrak_belum_diisi(): void
    {
        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        $sheets->shouldReceive('getAllRows')->andReturn([]);
        $sisa = array_search('sisa_kontrak', GoogleSheetsService::FIELD_KEYS, true);

        $this->assertSame('', $sheets->mapDataToColumns(['no_spp' => 'A1'], '2026')[$sisa]);
        $this->assertSame('Rp 1.000', $sheets->mapDataToColumns(['no_spp' => 'A1', 'nilai_kontrak' => 'Rp 1.000'], '2026')[$sisa]);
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
        $this->actingAs($this->editor())->putJson('/api/spp/C1', $this->versiSpp('C1') + ['year' => '2026', 'uraian' => 'Pembayaran termin 1'])
            ->assertOk();
        $this->assertSame('Pembayaran termin 1', $rows['C1']['uraian']);
    }

    public function test_tombol_sp2d_cepat_wajib_lengkap(): void
    {
        $rows = ['D1' => $this->row('D1', ['jenis_alat' => 'DRONE', 'unit' => '10', 'uraian' => 'Pembayaran 100%'])];
        $this->fakeSheets($rows);
        $editor = $this->editor();
        $base = ['year' => '2026', 'no_spp' => 'D1', 'stage' => 'sp2d', 'date' => '2026-05-01', 'is_sp2d' => true, 'tgl_sp2d' => '2026-05-01'];

        $this->actingAs($editor)->postJson('/api/spp/milestone', $this->versiSpp('D1') + $base)
            ->assertStatus(422)->assertJsonValidationErrors(['no_sp2d', 'nilai_sp2d']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', $this->versiSpp('D1') + $base + ['no_sp2d' => '260002', 'nilai_sp2d' => 'Rp 900'])
            ->assertStatus(422)->assertJsonValidationErrors('nilai_sp2d');
        $this->assertSame('', $rows['D1']['ket']);

        $this->actingAs($editor)->postJson('/api/spp/milestone', $this->versiSpp('D1') + $base + ['no_sp2d' => '260002', 'nilai_sp2d' => 'Rp 500'])
            ->assertOk();
        $this->assertSame('SP2D', $rows['D1']['ket']);
    }

    public function test_ganti_no_spp_ke_nomor_yang_sudah_dipakai_ditolak_dan_catatan_aman(): void
    {
        $rows = ['E1' => $this->row('E1'), 'E2' => $this->row('E2')];
        $this->fakeSheets($rows);
        \App\Models\SppCatatan::create(['tahun' => '2026', 'no_spp' => 'E2', 'no_spp_key' => 'e2', 'catatan' => 'Catatan E2']);

        $this->actingAs($this->editor())->putJson('/api/spp/E1', $this->versiSpp('E1') + ['year' => '2026', 'no_spp' => 'e2'])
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

        $row = $sheets->mapDataToColumns(['no_spp' => 'A1'], '2026');
        $this->assertSame(4, $row[array_search('no_urut', GoogleSheetsService::FIELD_KEYS, true)]);
    }

    public function test_test_connection_khusus_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'read_only']))->get('/test-connection')->assertForbidden();
    }

    public function test_edit_sumber_dana_tidak_menulis_ulang_jenis_spp_lama(): void
    {
        $rows = ['L1' => $this->row('L1', ['jenis_spp' => 'SPP- LS', 'sumber' => 'RM'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $this->putJson('/api/spp/L1', $this->versiSpp('L1') + ['sumber' => 'RK'])->assertOk();
        $this->assertSame('SPP- LS', $rows['L1']['jenis_spp']);
        $this->assertSame('RK', $rows['L1']['sumber']);
        $this->putJson('/api/spp/L1', $this->versiSpp('L1') + ['jenis_spp' => 'SPP LS'])->assertOk();
        $this->assertSame('SPP-LS', $rows['L1']['jenis_spp']);
    }

    public function test_jenis_kontrak_ikut_simpan_edit_dan_riwayat_tanpa_mengubah_jenis_spp(): void
    {
        $rows = [];
        $this->fakeSheets($rows)->shouldReceive('hasJenisKontrak')->with('2026')->andReturn(true);
        $this->actingAs($this->editor())->postJson('/api/spp', $this->payload('A1', [
            'jenis_kontrak' => 'RPATA', 'jenis_spp' => 'SPP- LS',
        ]))->assertCreated();
        $this->getJson('/api/spp?year=2026')->assertOk()->assertJsonPath('data.0.jenis_kontrak', 'RPATA');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['jenis_kontrak' => 'Kontrak Payung'])->assertOk();
        $this->assertSame('Kontrak Payung', $rows['A1']['jenis_kontrak']);
        $this->assertSame('SPP-LS', $rows['A1']['jenis_spp']);
        $log = \App\Models\ActivityLog::where('action', 'spp_update')->sole();
        $this->assertSame('RPATA', $log->old_values['jenis_kontrak']);
        $this->assertSame('Kontrak Payung', $log->new_values['jenis_kontrak']);
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['jenis_kontrak' => ''])->assertOk();
        $this->assertEmpty($rows['A1']['jenis_kontrak']);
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

    public function test_nominal_salah_format_ditolak_di_tambah_ubah_dan_sp2d_cepat(): void
    {
        $rows = ['A1' => $this->row('A1', ['nilai_tagihan' => '200.000', 'nilai_kontrak' => '500.000'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $invalid = 'Rp 1.500.00';
        $this->postJson('/api/spp', $this->payload('B2', ['nilai_kontrak' => $invalid]))
            ->assertUnprocessable()->assertJsonValidationErrors('nilai_kontrak');
        $this->putJson('/api/spp/A1', $this->versiSpp('A1') + ['nilai_tagihan' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('nilai_tagihan');
        $this->postJson('/api/spp/milestone', $this->versiSpp('A1') + [
            'no_spp' => 'A1', 'stage' => 'sp2d', 'is_sp2d' => true,
            'no_sp2d' => '002', 'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => $invalid,
        ])->assertUnprocessable()->assertJsonValidationErrors('nilai_sp2d');
        $this->assertCount(1, $rows);
        $this->assertSame('200.000', $rows['A1']['nilai_tagihan']);
    }

    public function test_format_tanggal_sheet_juga_dibandingkan_saat_edit(): void
    {
        $rows = ['A1' => $this->row('A1', ['tgl_mulai' => '23-04-2026'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor())->putJson('/api/spp/A1', $this->versiSpp('A1') + ['tgl_selesai' => '2026-04-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('tgl_selesai');
        $this->assertSame('2026-09-21', SppRules::parseDate('21, Sep 2026  084849')?->toDateString());
    }

    public function test_milestone_tanpa_pengenal_atau_tanpa_perubahan_sp2d_ditolak(): void
    {
        $rows = [$this->row('', ['unit' => '2', 'jenis_alat' => 'DRONE', 'uraian' => 'Termin 1'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor());
        $data = ['year' => '2026', 'baris' => 2, 'sidik' => \App\Support\SppKey::sidik($rows[0]), 'stage' => 'sp2d'];
        $this->postJson('/api/spp/milestone', $this->versiSpp('') + $data + ['is_sp2d' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_sp2d');
        $this->postJson('/api/spp/milestone', $this->versiSpp('') + $data + [
            'is_sp2d' => true, 'no_sp2d' => '0012', 'tgl_sp2d' => '2026-12-01', 'nilai_sp2d' => '400',
        ])->assertUnprocessable()->assertJsonValidationErrors('no_spp');
        $this->assertSame('', $rows[0]['ket']);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'spp_milestone']);
    }

    public function test_nomor_urut_dan_sisa_dari_form_tidak_menimpa_data(): void
    {
        $rows = ['A1' => $this->row('A1', ['no_urut' => '1', 'sisa_kontrak' => '500'])];
        $this->fakeSheets($rows);
        $this->actingAs($this->editor())->putJson('/api/spp/A1', $this->versiSpp('A1') + ['no_urut' => '555', 'sisa_kontrak' => '0', 'unit' => '2'])->assertOk();
        $this->assertSame('1', $rows['A1']['no_urut']);
        $this->assertSame('500', $rows['A1']['sisa_kontrak']);
        $this->assertSame('2', $rows['A1']['unit']);
    }
}
