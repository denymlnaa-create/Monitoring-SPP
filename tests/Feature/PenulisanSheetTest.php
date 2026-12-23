<?php

namespace Tests\Feature;

use App\Exceptions\SheetsUserException;
use App\Models\User;
use App\Services\GoogleSheetsService;
use App\Support\SppKey;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets;
use Google\Service\Sheets\AppendValuesResponse;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\Resource\SpreadsheetsValues;
use Google\Service\Sheets\UpdateValuesResponse;
use Google\Service\Sheets\ValueRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Cara aplikasi menulis ke Google Sheets: hanya sel yang berubah, kolom teks RAW (tidak jadi rumus /
 * angka), kolom tanggal & uang USER_ENTERED.
 */
class PenulisanSheetTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{option: string, cells: array<string, mixed>}> */
    protected array $batchCalls = [];

    protected array $appendCalls = [];

    protected function fakeSheets(array $row): GoogleSheetsService
    {
        $values = Mockery::mock(SpreadsheetsValues::class);
        $values->shouldReceive('get')->andReturnUsing(function ($id, $range) use ($row) {
            return new ValueRange(['values' => [str_ends_with($range, 'A1:AJ1') ? GoogleSheetsService::HEADERS : $row]]);
        });
        $values->shouldReceive('batchUpdate')->andReturnUsing(function ($id, BatchUpdateValuesRequest $req) {
            $cells = [];
            foreach ($req->getData() as $vr) {
                $cells[$vr->getRange()] = $vr->getValues()[0][0];
            }
            $this->batchCalls[] = ['option' => $req->getValueInputOption(), 'cells' => $cells];
        });
        $values->shouldReceive('append')->andReturnUsing(function ($id, $range, ValueRange $body, $params) {
            $this->appendCalls[] = ['values' => $body->getValues()[0], 'option' => $params['valueInputOption']];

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
        $row = array_fill(0, 36, '');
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

    public function test_parse_currency_format_indonesia(): void
    {
        $sheets = app(GoogleSheetsService::class);

        $this->assertSame(1500.0, $sheets->parseCurrency('1.500'));
        $this->assertSame(2000.0, $sheets->parseCurrency('2.000'));
        $this->assertSame(1500000.0, $sheets->parseCurrency('Rp 1.500.000'));
        $this->assertSame(1666666666.0, $sheets->parseCurrency('Rp1.666.666.666,00'));
        $this->assertSame(1234567.5, $sheets->parseCurrency('1.234.567,50'));
        $this->assertSame(1500000.5, $sheets->parseCurrency('1500000.5'));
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
        $this->assertSame('Termin 1', $this->allCells()['2026!Y7']);
        $this->assertSame('00999T', $this->allCells()['2026!M7']);
    }

    public function test_tagihan_1_500_tidak_dianggap_rp_1_koma_5(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateRowByNoSpp('2026', '00155T', ['nilai_kontrak' => '2.000', 'nilai_tagihan' => '1.500'], 5);

        $this->assertSame('Rp 500', $this->allCells()['2026!J5']);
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

        // Kolom teks RAW: disimpan apa adanya, bukan rumus / angka
        $raw = $this->cellsWithOption('RAW');
        $this->assertSame('=IMPORTDATA("http://contoh")', $raw['2026!B5']);
        $this->assertSame('260011301000123', $raw['2026!P5']);

        // Kolom tanggal/uang USER_ENTERED; isian berawalan "=" dijadikan teks
        $entered = $this->cellsWithOption('USER_ENTERED');
        $this->assertSame('Rp 5.000.000', $entered['2026!I5']);
        $this->assertSame("'=1+1", $entered['2026!N5']);
        $this->assertSame('Rp 5.000.000', $entered['2026!J5']); // sisa kontrak dihitung ulang
    }

    public function test_update_tahap_hanya_menulis_sel_tahap_dan_sp2d(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->updateMilestone('2026', '00155T', 'sp2d', '2026-12-23', true, [
            'no_sp2d' => '0012', 'tgl_sp2d' => '2026-12-23', 'nilai_sp2d' => 'Rp 4.000.000',
        ], 5);

        $this->assertSame(['2026!AJ5' => 'SP2D', '2026!P5' => '0012'], $this->cellsWithOption('RAW'));
        $this->assertSame(['2026!Q5' => '2026-12-23', '2026!U5' => 'Rp 4.000.000'], $this->cellsWithOption('USER_ENTERED'));

        $this->batchCalls = [];
        $sheets->updateMilestone('2026', '00155T', 'cek_kelengkapan', '2026-12-20', false, [], 5);
        $this->assertSame(['2026!AD5' => '2026-12-20'], $this->allCells());
    }

    public function test_tambah_berkas_append_raw_lalu_tanggal_dan_uang_user_entered(): void
    {
        $sheets = $this->fakeSheets($this->existingRow());
        $sheets->addRow('2026', [
            'no_urut' => 5, 'no_spp' => '00099', 'nama_supplier' => '+PT Baru', 'nilai_kontrak' => 'Rp 1.000',
            'nilai_tagihan' => 'Rp 1.000', 'tgl_masuk_berkas' => '2026-12-23',
        ]);

        $this->assertCount(1, $this->appendCalls);
        $this->assertSame('RAW', $this->appendCalls[0]['option']);
        $this->assertSame('00099', $this->appendCalls[0]['values'][12]);

        // Tahap 2 hanya kolom non-teks, sebagai USER_ENTERED
        $this->assertSame([], $this->cellsWithOption('RAW'));
        $entered = $this->cellsWithOption('USER_ENTERED');
        $this->assertSame('2026-12-23', $entered['2026!AC5']);
        $this->assertSame('Rp 1.000', $entered['2026!H5']);
        $this->assertArrayNotHasKey('2026!M5', $entered);
        $this->assertArrayNotHasKey('2026!B5', $entered);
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
