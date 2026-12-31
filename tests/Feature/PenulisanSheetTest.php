<?php

namespace Tests\Feature;

use App\Exceptions\SheetsUserException;
use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Support\SppKey;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets;
use Google\Service\Sheets\AppendValuesResponse;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\Resource\Spreadsheets;
use Google\Service\Sheets\Resource\SpreadsheetsValues;
use Google\Service\Sheets\Spreadsheet;
use Google\Service\Sheets\UpdateValuesResponse;
use Google\Service\Sheets\ValueRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Hanya sel yang berubah ditulis dalam satu permintaan. Teks literal dan angka dipisahkan tipenya.
 */
class PenulisanSheetTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{option: string, cells: array<string, mixed>}> */
    protected array $batchCalls = [];

    protected array $appendCalls = [];

    protected function fakeSheets(array $row, array $header = GoogleSheetsService::HEADERS): GoogleSheetsService
    {
        $values = Mockery::mock(SpreadsheetsValues::class);
        $values->shouldReceive('get')->andReturnUsing(function ($id, $range) use ($row, $header) {
            return new ValueRange(['values' => [str_ends_with($range, 'A1:AJ1') ? $header : $row]]);
        });
        $values->shouldReceive('batchUpdate')->andReturnUsing(function ($id, BatchUpdateValuesRequest $req) {
            $cells = [];
            foreach ($req->getData() as $vr) {
                $cells[$vr->getRange()] = $vr->getValues()[0][0];
            }
            $this->batchCalls[] = ['option' => $req->getValueInputOption(), 'cells' => $cells];
        });
        $values->shouldReceive('append')->andReturnUsing(function ($id, $range, ValueRange $body, $params) {
            $this->appendCalls[] = ['range' => $range, 'values' => $body->getValues()[0], 'option' => $params['valueInputOption']];

            return new AppendValuesResponse(['updates' => new UpdateValuesResponse(['updatedRange' => '2026!A5:AJ5'])]);
        });
        // Menimpa satu baris penuh tidak boleh lagi terjadi
        $values->shouldNotReceive('update');

        $api = Mockery::mock(Sheets::class);
        $api->spreadsheets_values = $values;

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        (new \ReflectionProperty(GoogleSheetsService::class, 'spreadsheetId'))->setValue($sheets, 'dummy');
        $sheets->shouldReceive('getSheetsService')->andReturn($api);
        $sheets->shouldReceive('copyRowFormat')->andReturnNull();

        return $sheets;
    }

    protected function existingRow(): array
    {
        $row = array_fill(0, count(GoogleSheetsService::FIELD_KEYS), '');
        $row[0] = '4';
        $row[1] = 'PT Lama';
        $row[7] = 'Rp 10.000.000';
        $row[8] = 'Rp 4.000.000';
        $row[9] = 'Rp 6.000.000';
        $row[12] = '00155T';

        return $row;
    }

    protected function allCells(): array
    {
        return array_merge(...array_map(fn ($c) => $c['cells'], $this->batchCalls));
    }

    protected function cellsWithOption(string $option): array
    {
        return array_merge([], ...array_map(fn ($c) => $c['cells'], array_filter($this->batchCalls, fn ($c) => $c['option'] === $option)));
    }

    public function test_spp_ls_tanpa_spasi_di_z_dan_sumber_di_aa_saat_tambah_dan_edit(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->shouldReceive('getSheetIdByTitle')->with('2026')->andReturn(0);
        $sheets->shouldReceive('addJenisSppToSheetValidation')->once()->with('SPP-LS', '2026');
        $sheets->addRow('2026', ['no_urut' => 5, 'jenis_spp' => 'SPP-LS', 'sumber' => 'RK']);
        $this->assertSame("'SPP-LS", $this->appendCalls[0]['values'][25]);
        $this->assertSame("'RK", $this->appendCalls[0]['values'][26]);
        $sheets->updateRowByNoSpp('2026', '00155T', ['jenis_spp' => 'SPP-LS', 'sumber' => 'PHLN'], 5);
        $this->assertSame(['2026!Z5' => "'SPP-LS", '2026!AA5' => "'PHLN"], $this->allCells());
    }

    public function test_dropdown_z_hanya_menambah_pilihan_yang_belum_ada_pada_aturan_daftar(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $api = $sheets->getSheetsService()->spreadsheets = Mockery::mock(Spreadsheets::class);
        $meta = new Spreadsheet(['sheets' => array_map(fn ($title, $cols) => [
            'properties' => ['title' => $title, 'gridProperties' => ['columnCount' => $cols]],
        ], ['2026', '2027', '2028', 'Rekap'], [37, 26, 10, 37])]);
        $header = fn ($text) => ['values' => [['formattedValue' => $text]]];
        $rule = fn ($items) => ['values' => [['dataValidation' => [
            'condition' => ['type' => 'ONE_OF_LIST', 'values' => array_map(fn ($v) => ['userEnteredValue' => $v], $items)],
            'strict' => true, 'showCustomUi' => true, 'inputMessage' => 'Pilih jenis',
        ]]]];
        $old = $rule(['SPP- LS', 'SPP LS', 'KONTRAKTUAL']);
        $other = ['values' => [['dataValidation' => ['condition' => ['type' => 'ONE_OF_RANGE']]]]];
        $grid = new Spreadsheet(['sheets' => [
            ['properties' => ['sheetId' => 0], 'data' => [['rowData' => [
                $header('JENIS SPP'), $old, $old, [], $other, $rule(['SPP-LS']), $rule(['LAIN']),
            ]]]],
            ['properties' => ['sheetId' => 1], 'data' => [['rowData' => [$header('LAIN'), $old]]]],
        ]]);
        $api->shouldReceive('get')->once()->with('dummy', Mockery::on(fn ($p) => ! isset($p['ranges'])))->andReturn($meta);
        $api->shouldReceive('get')->once()->with('dummy', Mockery::on(fn ($p) =>
            ($p['ranges'] ?? []) === ["'2026'!Z1:Z", "'2027'!Z1:Z"]))->andReturn($grid);
        $api->shouldReceive('batchUpdate')->once()->andReturnUsing(function ($id, BatchUpdateSpreadsheetRequest $body) {
            $requests = $body->getRequests();
            $this->assertCount(2, $requests);
            foreach ([[1, 3, ['SPP- LS', 'SPP LS', 'KONTRAKTUAL', 'SPP-LS']], [6, 7, ['LAIN', 'SPP-LS']]] as $i => [$start, $end, $expected]) {
                $set = $requests[$i]->getSetDataValidation();
                $range = $set->getRange();
                $this->assertSame([0, $start, $end, 25, 26], [
                    $range->getSheetId(), $range->getStartRowIndex(), $range->getEndRowIndex(),
                    $range->getStartColumnIndex(), $range->getEndColumnIndex(),
                ]);
                $rule = $set->getRule();
                $this->assertTrue($rule->getStrict());
                $this->assertTrue($rule->getShowCustomUi());
                $this->assertSame('Pilih jenis', $rule->getInputMessage());
                $this->assertSame($expected, array_map(fn ($v) => $v->getUserEnteredValue(), $rule->getCondition()->getValues()));
            }
        });

        $sheets->addJenisSppToSheetValidation('SPP-LS');
    }

    public function test_parse_currency_format_indonesia(): void
    {
        $sheets = app(GoogleSheetsService::class);

        $this->assertSame(1500.0, $sheets->parseCurrency('1.500'));
        $this->assertSame(2000.0, $sheets->parseCurrency('2.000'));
        $this->assertSame(1500000.0, $sheets->parseCurrency('Rp 1.500.000'));
        $this->assertSame(1666666666.0, $sheets->parseCurrency('Rp1.666.666.666,00'));
        $this->assertSame(1234567.5, $sheets->parseCurrency('1.234.567,50'));
        $this->assertSame(1500000.5, $sheets->parseCurrency('1500000.5'));
        $this->assertSame(1500000.25, $sheets->parseCurrency('Rp. 1 500 000,25'));
        $this->assertSame(0.0, $sheets->parseCurrency('Rp 1.500.00'));
        $this->assertSame(1500000.0, $sheets->parseCurrency('1500000'));
        $this->assertSame(-5000.0, $sheets->parseCurrency('-Rp 5.000'));
        $this->assertSame(250.0, $sheets->parseCurrency(250));
        $this->assertSame(0.0, $sheets->parseCurrency(''));
        $this->assertSame(0.0, $sheets->parseCurrency(null));
    }

    public function test_tulis_lewat_nomor_baris_hanya_bila_sidik_jari_cocok(): void
    {
        $row = $this->existingRow();
        $row[12] = ''; // berkas tanpa NO SPP / BA
        $sidik = SppKey::sidik(array_combine(GoogleSheetsService::FIELD_KEYS, $row));

        $sheets = $this->fakeSheets($row);
        try {
            $sheets->updateRowByNoSpp('2026', '', ['uraian' => 'Termin 1'], 7, 'sidik-lama');
            $this->fail('Baris yang isinya berbeda seharusnya ditolak');
        } catch (SheetsUserException $e) {
            $this->assertSame(GoogleSheetsService::PESAN_BARIS_BERUBAH, $e->getMessage());
        }
        $this->assertSame([], $this->batchCalls);

        $sheets->updateRowByNoSpp('2026', '', ['uraian' => 'Termin 1', 'no_spp' => '00999T'], 7, $sidik);
        $this->assertSame("'Termin 1", $this->allCells()['2026!Y7']);
        $this->assertSame("'00999T", $this->allCells()['2026!M7']);
    }

    public function test_tagihan_1_500_tidak_dianggap_rp_1_koma_5(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateRowByNoSpp('2026', '00155T', ['nilai_kontrak' => '2.000', 'nilai_tagihan' => '1.500'], 5);

        $this->assertSame(500.0, $this->allCells()['2026!J5']);
    }

    public function test_nominal_berawalan_rp_dari_form_disimpan_sebagai_angka(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateRowByNoSpp('2026', '00155T', [
            'nilai_kontrak' => 'Rp 222.222', 'nilai_tagihan' => 'Rp 111.000,50',
            'ppn' => 'Rp 11.000', 'pph' => 'Rp 1.500', 'denda' => 'Rp 0', 'nilai_sp2d' => 'Rp 98.500,50',
        ], 5);
        $cells = $this->allCells();
        foreach (['H' => 222222.0, 'I' => 111000.5, 'J' => 111221.5, 'R' => 11000.0,
            'S' => 1500.0, 'T' => 0.0, 'U' => 98500.5] as $kolom => $nilai) {
            $this->assertSame($nilai, $cells["2026!{$kolom}5"]);
        }
    }

    public function test_sisa_kontrak_mempertahankan_sen_dan_mengabaikan_sisa_dari_form(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $data = ['nilai_kontrak' => '1.000,75', 'nilai_tagihan' => '200,25', 'sisa_kontrak' => '900'];
        $sheets->updateRowByNoSpp('2026', '00155T', $data, 5);
        $this->assertSame(800.5, $this->allCells()['2026!J5']);
        $this->assertSame('Rp 800,50', $sheets->mapDataToColumns(['no_urut' => 1] + $data)[9]);
    }

    public function test_nominal_ppn_pph_masuk_r_dan_s_sebagai_angka_tanpa_mengubah_denda(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $data = ['ppn' => 'Rp 1.100.000', 'pph' => 'Rp 150.000'];
        $sheets->addRow('2026', $data + ['no_urut' => '5', 'nilai_tagihan' => '11.100.000']);
        $values = $this->appendCalls[0]['values'];
        $this->assertSame(11100000.0, $values[8]);
        $this->assertSame(1100000.0, $values[17]);
        $this->assertSame(150000.0, $values[18]);
        $this->assertSame('', $values[19]);
        $sheets->updateRowByNoSpp('2026', '00155T', $data, 5);
        $this->assertSame(['2026!R5' => 1100000.0, '2026!S5' => 150000.0], $this->allCells());
    }

    public function test_simpan_dan_edit_jenis_spp_hanya_memakai_z_pada_tab_dengan_ak(): void
    {
        $row = $this->existingRow();
        $sidik = SppKey::sidik(array_combine(GoogleSheetsService::FIELD_KEYS, $row));
        $row[36] = 'Reguler';
        $sheets = $this->fakeSheets($row, [...GoogleSheetsService::HEADERS, 'JENIS KONTRAK']);
        $sheets->addRow('2026', ['no_urut' => 5, 'jenis_spp' => 'KONTRAKTUAL', 'jenis_kontrak' => 'RPATA', 'ket' => 'SP2D']);
        $this->assertSame('2026!A:AJ', $this->appendCalls[0]['range']);
        $this->assertCount(36, $this->appendCalls[0]['values']);
        $this->assertSame("'KONTRAKTUAL", $this->appendCalls[0]['values'][25]);
        $this->assertSame("'SP2D", $this->appendCalls[0]['values'][35]);
        $sheets->updateRowByNoSpp('2026', '00155T', ['jenis_spp' => 'RPATA', 'jenis_kontrak' => ''], 5, $sidik);
        $this->assertSame(['2026!Z5' => "'RPATA"], $this->allCells());
    }

    public function test_tab_lama_tetap_36_kolom_dan_ak_tidak_ditimpa(): void
    {
        $header = GoogleSheetsService::HEADERS;
        $this->assertCount(36, $header);
        $this->assertSame('JENIS SPP', $header[25]);
        $this->assertSame('KET', $header[35]);
        $sheets = $this->fakeSheets($this->existingRow(), $header);
        $sheets->addRow('2025', ['no_urut' => 5, 'no_spp' => '123']);
        $this->assertSame('2025!A:AJ', $this->appendCalls[0]['range']);
        $this->assertCount(36, $this->appendCalls[0]['values']);
        $sheets->updateRowByNoSpp('2025', '00155T', ['jenis_kontrak' => '', 'uraian' => 'Termin 1'], 5);
        $this->assertSame(['2025!Y5' => "'Termin 1"], $this->allCells());
        $sheets->updateRowByNoSpp('2025', '00155T', ['jenis_kontrak' => 'Reguler'], 5);
        $this->assertCount(1, $this->batchCalls);
    }

    public function test_edit_hanya_menulis_kolom_yang_dikirim(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateRowByNoSpp('2026', '00155T', [
            'nama_supplier' => '=IMPORTDATA("http://contoh")',
            'no_sp2d' => '260011301000123',
            'nilai_tagihan' => 'Rp 5.000.000',
            'tgl_spp' => '=1+1',
            'year' => '2026',
            'catatan' => 'bukan kolom sheet',
        ], 5);

        // Kolom lain (no urut, no spp, nilai kontrak, dst.) tidak ditulis ulang
        $this->assertEqualsCanonicalizing(['2026!B5', '2026!P5', '2026!I5', '2026!N5', '2026!J5'], array_keys($this->allCells()));

        $this->assertCount(1, $this->batchCalls);
        $entered = $this->cellsWithOption('USER_ENTERED');
        $this->assertSame("'".'=IMPORTDATA("http://contoh")', $entered['2026!B5']);
        $this->assertSame("'260011301000123", $entered['2026!P5']);
        $this->assertSame(5000000.0, $entered['2026!I5']);
        $this->assertSame("'=1+1", $entered['2026!N5']);
        $this->assertSame(5000000.0, $entered['2026!J5']);
    }

    public function test_update_tahap_hanya_menulis_sel_tahap_dan_sp2d(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateMilestone('2026', '00155T', 'sp2d', '2026-12-23', true, [
            'no_sp2d' => '0012', 'tgl_sp2d' => '2026-12-23', 'nilai_sp2d' => 'Rp 4.000.000',
        ], 5);

        $this->assertCount(1, $this->batchCalls);
        $this->assertSame([
            '2026!AJ5' => "'SP2D", '2026!P5' => "'0012",
            '2026!Q5' => '2026-12-23', '2026!U5' => 4000000.0,
        ], $this->cellsWithOption('USER_ENTERED'));

        $this->batchCalls = [];
        $sheets->updateMilestone('2026', '00155T', 'cek_kelengkapan', '2026-12-20', false, [], 5);
        $this->assertSame(['2026!AD5' => '2026-12-20'], $this->allCells());
    }

    public function test_tambah_berkas_sekali_tanpa_menulis_ulang_data_setelah_append(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->addRow('2026', [
            'no_urut' => 5, 'no_spp' => '00099', 'nama_supplier' => '+PT Baru', 'nilai_kontrak' => 'Rp 1.000',
            'nilai_tagihan' => 'Rp 1.000', 'tgl_masuk_berkas' => '2026-12-23',
        ]);

        $this->assertCount(1, $this->appendCalls);
        $this->assertSame('USER_ENTERED', $this->appendCalls[0]['option']);
        $this->assertSame("'00099", $this->appendCalls[0]['values'][12]);
        $this->assertSame("'+PT Baru", $this->appendCalls[0]['values'][1]);
        $this->assertSame('2026-12-23', $this->appendCalls[0]['values'][28]);
        $this->assertSame(1000.0, $this->appendCalls[0]['values'][7]);
        $this->assertSame(0.0, $this->appendCalls[0]['values'][9]);
        $this->assertSame([], $this->batchCalls);
    }

    public function test_spreadsheet_id_salah_tidak_disuruh_tambah_tahun(): void
    {
        $values = Mockery::mock(SpreadsheetsValues::class);
        $values->shouldReceive('get')->andThrow(new GoogleServiceException('{"error":{"code":404,"message":"Requested entity was not found.","status":"NOT_FOUND"}}', 404));
        $api = Mockery::mock(Sheets::class);
        $api->spreadsheets_values = $values;

        $sheets = Mockery::mock(GoogleSheetsService::class)->makePartial();
        (new \ReflectionProperty(GoogleSheetsService::class, 'spreadsheetId'))->setValue($sheets, 'salah');
        $sheets->shouldReceive('getSheetsService')->andReturn($api);
        $this->app->instance(GoogleSheetsService::class, $sheets);

        $this->actingAs(User::factory()->create(['role' => 'read_only']))
            ->getJson('/api/spp?year=2026')
            ->assertStatus(500)
            ->assertJsonMissing(['year_missing' => true])
            ->assertJsonFragment(['message' => 'Gagal mengambil data SPP: Spreadsheet tidak ditemukan. Periksa SPREADSHEET_ID di file .env.']);
    }
}
