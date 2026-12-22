<?php

namespace App\Services;

use App\Exceptions\YearSheetNotFoundException;
use App\Exceptions\YearSheetFormatException;
use App\Support\SppKey;
use Google\Auth\Cache\FileSystemCacheItemPool;
use Google\Client as Google_Client;
use Google\Service\Sheets as Google_Service_Sheets;
use Google\Service\Sheets\ValueRange;
use Google\Service\Sheets\Request as Google_Service_Sheets_Request;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\AddSheetRequest;
use Google\Service\Sheets\DeleteDimensionRequest;
use Google\Service\Sheets\DimensionRange;
use Google\Service\Sheets\CopyPasteRequest;
use Exception;
use Illuminate\Support\Facades\Log;

class GoogleSheetsService
{
    protected string $spreadsheetId;
    protected string $credentialsPath;
    protected ?Google_Client $client = null;
    protected ?Google_Service_Sheets $service = null;

    public const HEADERS = [
        '1',
        'NAMA SUPPLIER',
        'NOMOR KONTRAK',
        'TGL MULAI',
        'TGL SELESAI',
        'NOMOR ADENDUM KONTRAK',
        'TGL ADENDUM',
        'NILAI KONTRAK',
        'NILAI TAGIHAN/SPM',
        'SISA KONTRAK',
        'JENIS ALAT',
        'UNIT',
        'NO SPP/SPM',
        'TGL SPP',
        'TGL SPM',
        'NO SP2D',
        'TGL SP2D',
        'PPN',
        'PPH',
        'DENDA',
        'NILAI SP2D',
        'NO BAP',
        'NO BAST',
        'NO BAPP',
        'URAIAN',
        'JENIS SPP',
        'SUMBER',
        'KODE MAK REAL',
        'TGL MASUK BERKAS',
        'CEK KELENGKAPAN',
        'BUAT SPP',
        'KTU-TTD PPK',
        'BERKAS KEMBALI DR PPK/RAPIKAN',
        'OTP PPK',
        'KE SPM',
        'KET',
    ];

    public const FIELD_KEYS = [
        'no_urut',
        'nama_supplier',
        'nomor_kontrak',
        'tgl_mulai',
        'tgl_selesai',
        'nomor_adendum',
        'tgl_adendum',
        'nilai_kontrak',
        'nilai_tagihan',
        'sisa_kontrak',
        'jenis_alat',
        'unit',
        'no_spp',
        'tgl_spp',
        'tgl_spm',
        'no_sp2d',
        'tgl_sp2d',
        'ppn',
        'pph',
        'denda',
        'nilai_sp2d',
        'no_bap',
        'no_bast',
        'no_bapp',
        'uraian',
        'jenis_spp',
        'sumber',
        'kode_mak',
        'tgl_masuk_berkas',
        'cek_kelengkapan',
        'buat_spp',
        'ktu_ttd_ppk',
        'berkas_kembali',
        'otp_ppk',
        'ke_spm',
        'ket',
    ];

    public function __construct()
    {
        $this->spreadsheetId = (string) (config('services.google.spreadsheet_id') ?: env('SPREADSHEET_ID', ''));
        $credPath = config('services.google.credentials') ?: env('GOOGLE_APPLICATION_CREDENTIALS', 'storage/app/credentials.json');

        if (!file_exists($credPath) && file_exists(base_path($credPath))) {
            $credPath = base_path($credPath);
        } elseif (!file_exists($credPath) && file_exists(storage_path('app/credentials.json'))) {
            $credPath = storage_path('app/credentials.json');
        }

        $this->credentialsPath = $credPath;
    }

    public function getClient(): Google_Client
    {
        if ($this->client === null) {
            if ($this->spreadsheetId === '') {
                throw new Exception('SPREADSHEET_ID belum diisi di file .env.');
            }
            if (!file_exists($this->credentialsPath)) {
                throw new Exception("File kredensial Google tidak ditemukan pada: {$this->credentialsPath}");
            }

            $client = new Google_Client();
            $client->setApplicationName('Dashboard Monitoring SPP PSP');
            $client->setScopes([Google_Service_Sheets::SPREADSHEETS]);
            $client->setAuthConfig($this->credentialsPath);
            $client->setAccessType('offline');
            // Simpan token login Google di storage (bukan folder public) supaya dipakai ulang
            // antar-request selama masa berlakunya (±1 jam). Tanpa ini setiap request login ulang (±1 detik).
            $client->setCache(new FileSystemCacheItemPool(storage_path('framework/cache/google-auth')));

            $this->client = $client;
        }

        return $this->client;
    }

    public function getSheetsService(): Google_Service_Sheets
    {
        if ($this->service === null) {
            $this->service = new Google_Service_Sheets($this->getClient());
        }

        return $this->service;
    }

    public function getSpreadsheetId(): string
    {
        return $this->spreadsheetId;
    }

    /**
     * Mengambil daftar sheet / tab tahun yang tersedia
     */
    public function listSheetYears(): array
    {
        $service = $this->getSheetsService();
        $spreadsheet = $service->spreadsheets->get($this->spreadsheetId);
        $sheets = $spreadsheet->getSheets();

        $years = [];
        foreach ($sheets as $sheet) {
            $title = $sheet->getProperties()->getTitle();
            $years[] = [
                'title' => $title,
                'sheet_id' => $sheet->getProperties()->getSheetId(),
            ];
        }

        return $years;
    }

    /**
     * Mengambil Sheet ID numerik berdasarkan nama tahun / judul tab
     */
    public function getSheetIdByTitle(string $year): ?int
    {
        $years = $this->listSheetYears();
        foreach ($years as $sheet) {
            if ($sheet['title'] === $year) {
                return (int) $sheet['sheet_id'];
            }
        }
        return null;
    }

    /**
     * Membuat tab tahun baru lengkap dengan 36 kolom header
     */
    public function createNewYearSheet(string $newYear): bool
    {
        $service = $this->getSheetsService();
        $existingYears = array_column($this->listSheetYears(), 'title');

        if (in_array($newYear, $existingYears, true)) {
            return false; // Sudah ada
        }

        // Tambah Sheet baru
        $addSheetRequest = new AddSheetRequest([
            'properties' => [
                'title' => $newYear,
            ],
        ]);

        $batchUpdateRequest = new BatchUpdateSpreadsheetRequest([
            'requests' => [
                new Google_Service_Sheets_Request([
                    'addSheet' => $addSheetRequest,
                ]),
            ],
        ]);

        $service->spreadsheets->batchUpdate($this->spreadsheetId, $batchUpdateRequest);

        // Isi baris header A1:AJ1
        $headerBody = new ValueRange([
            'values' => [self::HEADERS],
        ]);

        $service->spreadsheets_values->update(
            $this->spreadsheetId,
            "{$newYear}!A1:AJ1",
            $headerBody,
            ['valueInputOption' => 'USER_ENTERED']
        );

        return true;
    }

    /**
     * Mengambil seluruh data baris pada sheet tahun tertentu (mulai baris 2 hingga akhir)
     */
    public function getAllRows(string $year = '2026'): array
    {
        $service = $this->getSheetsService();
        // Baris 1 (judul) ikut dibaca untuk memastikan tab berformat 36 kolom
        $range = "{$year}!A1:AJ";

        try {
            $response = $service->spreadsheets_values->get($this->spreadsheetId, $range);
            $values = $response->getValues();
        } catch (Exception $e) {
            // Tab tahun belum ada: JANGAN dibuat otomatis (dulu ini membuat tab sampah di spreadsheet).
            // Tab baru hanya lewat tombol Admin.
            if (str_contains($e->getMessage(), 'Unable to parse range') || str_contains($e->getMessage(), 'not found')) {
                throw new YearSheetNotFoundException($year);
            }
            throw $e;
        }

        if (empty($values)) {
            return [];
        }

        $this->assertStandardHeader($year, $values[0] ?? []);
        unset($values[0]);

        $rows = [];
        foreach ($values as $index => $row) {
            // Pastikan baris memiliki 36 elemen
            $paddedRow = array_pad($row, 36, '');

            // Skip baris yang tidak memiliki data utama (NO SPP, Supplier, atau Nomor Kontrak)
            $noSpp = trim((string)($paddedRow[12] ?? ''));
            $supplier = trim((string)($paddedRow[1] ?? ''));
            $kontrak = trim((string)($paddedRow[2] ?? ''));

            if ($noSpp === '' && $supplier === '' && $kontrak === '') {
                continue;
            }

            $item = [
                '_row_index' => $index + 1, // Baris di Spreadsheet (index 0 = judul di baris 1)
            ];

            foreach (self::FIELD_KEYS as $colIdx => $key) {
                $item[$key] = $paddedRow[$colIdx] ?? '';
            }

            $rows[] = $item;
        }

        return $rows;
    }

    /**
     * Menambah 1 baris baru ke sheet tahun tertentu
     */
    public function addRow(string $year, array $data): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        $range = "{$year}!A:AJ";

        $rowValues = $this->mapDataTo36Columns($data, $year);

        $body = new ValueRange([
            'values' => [$rowValues],
        ]);

        $params = ['valueInputOption' => 'USER_ENTERED'];
        $response = $service->spreadsheets_values->append($this->spreadsheetId, $range, $body, $params);

        // Samakan tampilan baris baru (garis, warna, format angka, dropdown) dengan baris di atasnya
        $updatedRange = (string) ($response->getUpdates()?->getUpdatedRange() ?? '');
        if (preg_match('/![A-Z]+(\d+)/', $updatedRange, $m) && (int) $m[1] > 2) {
            $newRow = (int) $m[1];
            try {
                $this->copyRowFormat($year, $newRow - 1, $newRow);

                // Tulis ulang nilainya agar Sheets menerapkan format otomatis (tanggal, Rupiah)
                // di atas format yang baru disalin; tanpa ini tanggal bisa tampil sebagai angka seri.
                $service->spreadsheets_values->update(
                    $this->spreadsheetId,
                    "{$year}!A{$newRow}:AJ{$newRow}",
                    $body,
                    ['valueInputOption' => 'USER_ENTERED']
                );
            } catch (Exception $e) {
                // Data sudah tersimpan; gagal merapikan format tidak boleh menggagalkan penambahan berkas
                Log::warning("Gagal menyalin format ke baris {$newRow} sheet {$year}: " . $e->getMessage());
            }
        }

        return true;
    }

    /**
     * Salin format (garis, warna, perataan, format angka) dan validasi data/dropdown
     * dari satu baris ke baris lain pada kolom A–AJ. Nomor baris 1-indexed seperti di sheet.
     */
    public function copyRowFormat(string $year, int $sourceRow, int $targetRow): void
    {
        $sheetId = $this->getSheetIdByTitle($year);
        if ($sheetId === null) {
            throw new Exception("Sheet tahun {$year} tidak ditemukan.");
        }

        $gridRange = fn (int $row) => [
            'sheetId'          => $sheetId,
            'startRowIndex'    => $row - 1,
            'endRowIndex'      => $row,
            'startColumnIndex' => 0,
            'endColumnIndex'   => 36,
        ];

        $requests = [];
        foreach (['PASTE_FORMAT', 'PASTE_DATA_VALIDATION'] as $pasteType) {
            $requests[] = new Google_Service_Sheets_Request([
                'copyPaste' => new CopyPasteRequest([
                    'source'      => $gridRange($sourceRow),
                    'destination' => $gridRange($targetRow),
                    'pasteType'   => $pasteType,
                ]),
            ]);
        }

        $this->getSheetsService()->spreadsheets->batchUpdate(
            $this->spreadsheetId,
            new BatchUpdateSpreadsheetRequest(['requests' => $requests])
        );
    }

    /**
     * Tambahkan satu pilihan ke dropdown kolom JENIS ALAT (K) di semua tab tahun yang memakai
     * aturan "daftar pilihan". Aturannya ketat, jadi tanpa ini isian dari web ditandai tidak valid.
     * Mengembalikan judul tab yang diperbarui.
     *
     * @return string[]
     */
    public function addJenisAlatToSheetValidation(string $nama): array
    {
        $service = $this->getSheetsService();
        $meta = $service->spreadsheets->get($this->spreadsheetId, [
            'fields' => 'sheets(properties(sheetId,title,gridProperties(rowCount)))',
        ]);

        $tabs = [];
        foreach ($meta->getSheets() as $sheet) {
            $props = $sheet->getProperties();
            if (preg_match('/^\d{4}$/', (string) $props->getTitle())) {
                $tabs[$props->getTitle()] = $props;
            }
        }
        if ($tabs === []) {
            return [];
        }

        $grid = $service->spreadsheets->get($this->spreadsheetId, [
            'ranges' => array_map(fn ($t) => "'{$t}'!K2", array_keys($tabs)),
            'fields' => 'sheets(properties(title),data(rowData(values(dataValidation))))',
        ]);

        $wanted = mb_strtolower(trim($nama), 'UTF-8');
        $requests = [];
        $updated = [];
        foreach ($grid->getSheets() as $sheet) {
            $title = $sheet->getProperties()->getTitle();
            $data = $sheet->getData() ?? [];
            $rowData = isset($data[0]) ? ($data[0]->getRowData() ?? []) : [];
            $cells = isset($rowData[0]) ? ($rowData[0]->getValues() ?? []) : [];
            $rule = isset($cells[0]) ? $cells[0]->getDataValidation() : null;
            if (! $rule || ! isset($tabs[$title]) || $rule->getCondition()?->getType() !== 'ONE_OF_LIST') {
                continue;
            }

            $values = array_map(fn ($v) => (string) $v->getUserEnteredValue(), $rule->getCondition()->getValues() ?? []);
            $already = array_filter($values, fn ($v) => mb_strtolower(trim($v), 'UTF-8') === $wanted);
            if ($already !== []) {
                continue;
            }
            $values[] = $nama;

            $requests[] = new Google_Service_Sheets_Request([
                'setDataValidation' => [
                    'range' => [
                        'sheetId'          => $tabs[$title]->getSheetId(),
                        'startRowIndex'    => 1,
                        'endRowIndex'      => (int) $tabs[$title]->getGridProperties()->getRowCount(),
                        'startColumnIndex' => 10,
                        'endColumnIndex'   => 11,
                    ],
                    'rule' => [
                        'condition'    => [
                            'type'   => 'ONE_OF_LIST',
                            'values' => array_map(fn ($v) => ['userEnteredValue' => $v], $values),
                        ],
                        'strict'       => (bool) $rule->getStrict(),
                        'showCustomUi' => (bool) $rule->getShowCustomUi(),
                    ],
                ],
            ]);
            $updated[] = $title;
        }

        if ($requests !== []) {
            $service->spreadsheets->batchUpdate(
                $this->spreadsheetId,
                new BatchUpdateSpreadsheetRequest(['requests' => $requests])
            );
        }

        return $updated;
    }

    /**
     * Update 1 baris berdasarkan NO SPP/SPM
     */
    /**
     * Ambil nomor baris + isi baris untuk NO SPP. Bila $rowHint (nomor baris dari pembacaan
     * sebelumnya) masih berisi NO SPP yang sama, langsung dipakai tanpa mencari ulang.
     *
     * @return array{0: int, 1: array}
     */
    protected function locateRow(string $year, string $noSpp, ?int $rowHint = null): array
    {
        $service = $this->getSheetsService();
        $readRow = fn (int $idx) => $service->spreadsheets_values->get(
            $this->spreadsheetId,
            "{$year}!A{$idx}:AJ{$idx}"
        )->getValues()[0] ?? [];

        if ($rowHint !== null && $rowHint >= 2) {
            $row = $readRow($rowHint);
            if (SppKey::matches(array_combine(self::FIELD_KEYS, array_pad(array_slice($row, 0, 36), 36, '')), $noSpp)) {
                return [$rowHint, $row];
            }
        }

        $rowIndex = $this->findRowIndexByNoSpp($year, $noSpp);
        if (!$rowIndex) {
            throw new Exception("Data dengan NO SPP/SPM '{$noSpp}' tidak ditemukan pada sheet tahun {$year}.");
        }

        return [$rowIndex, $readRow($rowIndex)];
    }

    public function updateRowByNoSpp(string $year, string $noSpp, array $data, ?int $rowHint = null): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        // Ambil data baris yang ada untuk mempertahankan field yang tidak diubah
        [$rowIndex, $existingRow] = $this->locateRow($year, $noSpp, $rowHint);

        $existingPadded = array_pad($existingRow, 36, '');
        $updatedValues = $this->mergeDataWithExistingRow($existingPadded, $data);

        $body = new ValueRange([
            'values' => [$updatedValues],
        ]);

        $service->spreadsheets_values->update(
            $this->spreadsheetId,
            "{$year}!A{$rowIndex}:AJ{$rowIndex}",
            $body,
            ['valueInputOption' => 'USER_ENTERED']
        );

        return true;
    }

    /**
     * Update milestome (tahapan alur) secara cepat
     */
    public function updateMilestone(string $year, string $noSpp, string $stageField, string $date, bool $isSP2D = false, array $extraSp2d = [], ?int $rowHint = null): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        [$rowIndex, $existingRow] = $this->locateRow($year, $noSpp, $rowHint);

        $row = array_pad($existingRow, 36, '');

        // Cari index kolom untuk stageField
        $stageIndex = array_search($stageField, self::FIELD_KEYS, true);
        if ($stageIndex !== false) {
            $row[$stageIndex] = $date;
        }

        // Jika ditandai sebagai SP2D
        if ($isSP2D) {
            $row[35] = 'SP2D'; // KET
            if (!empty($extraSp2d['no_sp2d'])) {
                $row[15] = $extraSp2d['no_sp2d'];
            }
            if (!empty($extraSp2d['tgl_sp2d'])) {
                $row[16] = $extraSp2d['tgl_sp2d'];
            }
            if (!empty($extraSp2d['nilai_sp2d'])) {
                $row[20] = $extraSp2d['nilai_sp2d'];
            }
        }

        $body = new ValueRange([
            'values' => [$this->normalizeRow36($row)],
        ]);

        $service->spreadsheets_values->update(
            $this->spreadsheetId,
            "{$year}!A{$rowIndex}:AJ{$rowIndex}",
            $body,
            ['valueInputOption' => 'USER_ENTERED']
        );

        return true;
    }

    /**
     * Menghapus baris berdasarkan NO SPP/SPM
     */
    public function deleteRowByNoSpp(string $year, string $noSpp): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        $rowIndex = $this->findRowIndexByNoSpp($year, $noSpp);

        if (!$rowIndex) {
            throw new Exception("Data dengan NO SPP/SPM '{$noSpp}' tidak ditemukan pada sheet tahun {$year}.");
        }

        $sheetId = $this->getSheetIdByTitle($year);
        if ($sheetId === null) {
            throw new Exception("Sheet tahun {$year} tidak ditemukan.");
        }

        // Google Sheets API batchUpdate deleteDimension: 0-indexed, exclusive end
        $deleteRequest = new DeleteDimensionRequest([
            'range' => new DimensionRange([
                'sheetId' => $sheetId,
                'dimension' => 'ROWS',
                'startIndex' => $rowIndex - 1,
                'endIndex' => $rowIndex,
            ]),
        ]);

        $batchRequest = new BatchUpdateSpreadsheetRequest([
            'requests' => [
                new Google_Service_Sheets_Request([
                    'deleteDimension' => $deleteRequest,
                ]),
            ],
        ]);

        $service->spreadsheets->batchUpdate($this->spreadsheetId, $batchRequest);

        return true;
    }

    /**
     * Mencari nomor baris (1-indexed) berdasarkan kunci berkas: NO SPP (kolom M), atau untuk berkas
     * yang belum punya NO SPP, kunci BA seperti "BAP: 03/PPKPSP06/BAP/02/2025" (lihat SppKey).
     */
    /** @var array<string, true> tab yang judulnya sudah dicek dalam request ini */
    protected array $standardSheets = [];

    /**
     * Tab harus berjudul sesuai HEADERS (kolom B–AJ; kolom A boleh "NO"/"1"). Tab lama yang beda
     * format ditolak, supaya tidak salah baca dan tidak ditimpa baris 36 kolom.
     */
    protected function assertStandardHeader(string $year, array $header): void
    {
        $norm = fn ($v) => mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 'UTF-8');
        $header = array_pad($header, 36, '');
        for ($i = 1; $i < 36; $i++) {
            if ($norm($header[$i]) !== $norm(self::HEADERS[$i])) {
                throw new YearSheetFormatException($year);
            }
        }
        $this->standardSheets[$year] = true;
    }

    /** Cek judul tab sebelum menulis (sekali per request). */
    protected function ensureStandardSheet(string $year): void
    {
        if (isset($this->standardSheets[$year])) {
            return;
        }

        try {
            $response = $this->getSheetsService()->spreadsheets_values->get($this->spreadsheetId, "{$year}!A1:AJ1");
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'Unable to parse range') || str_contains($e->getMessage(), 'not found')) {
                throw new YearSheetNotFoundException($year);
            }
            throw $e;
        }

        $this->assertStandardHeader($year, ($response->getValues() ?? [])[0] ?? []);
    }

    public function findRowIndexByNoSpp(string $year, string $noSpp): ?int
    {
        if (SppKey::baPart($noSpp) !== null) {
            foreach ($this->getAllRows($year) as $row) {
                if (SppKey::matches($row, $noSpp)) {
                    return (int) $row['_row_index'];
                }
            }

            return null;
        }

        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        $range = "{$year}!M2:M";

        try {
            $response = $service->spreadsheets_values->get($this->spreadsheetId, $range);
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'Unable to parse range') || str_contains($e->getMessage(), 'not found')) {
                throw new YearSheetNotFoundException($year);
            }
            throw $e;
        }
        $values = $response->getValues();

        if (empty($values)) {
            return null;
        }

        $noSppTrimmed = trim((string) $noSpp);
        foreach ($values as $idx => $cell) {
            $val = trim((string) ($cell[0] ?? ''));
            if ($val !== '' && strcasecmp($val, $noSppTrimmed) === 0) {
                return $idx + 2; // +2 karena mulai dari M2
            }
        }

        return null;
    }

    /**
     * Parse Rupiah string or formatted number to float
     */
    public function parseCurrency(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (empty($value) || !is_string($value)) {
            return 0.0;
        }

        $val = trim($value);
        $val = str_ireplace(['rp', 'rp.', ' '], '', $val);

        if (str_contains($val, ',')) {
            $parts = explode(',', $val);
            $integerPart = preg_replace('/[^0-9]/', '', $parts[0] ?? '0');
            $decimalPart = preg_replace('/[^0-9]/', '', $parts[1] ?? '0');
            return (float) ($integerPart . '.' . substr($decimalPart, 0, 2));
        }

        return (float) preg_replace('/[^0-9]/', '', $val);
    }

    /**
     * Memetakan data request menjadi array 36 kolom terurut
     */
    public function mapDataTo36Columns(array $data, string $year = '2026'): array
    {
        $row = array_fill(0, 36, '');

        // Auto hitung No Urut jika kosong
        if (empty($data['no_urut'])) {
            // Nomor terbesar + 1 (bukan jumlah baris + 1, yang bisa dobel bila ada baris dihapus/terlewat)
            $nomor = array_map(fn ($r) => (int) preg_replace('/\D/', '', (string) ($r['no_urut'] ?? '')), $this->getAllRows($year));
            $data['no_urut'] = ($nomor === [] ? 0 : max($nomor)) + 1;
        }

        // Auto hitung Sisa Kontrak jika belum diisi
        if (!isset($data['sisa_kontrak']) || $data['sisa_kontrak'] === '') {
            $nilaiKontrak = $this->parseCurrency($data['nilai_kontrak'] ?? 0);
            $nilaiTagihan = $this->parseCurrency($data['nilai_tagihan'] ?? 0);
            $sisa = max(0, $nilaiKontrak - $nilaiTagihan);
            $data['sisa_kontrak'] = 'Rp ' . number_format($sisa, 0, ',', '.');
        }

        foreach (self::FIELD_KEYS as $idx => $key) {
            if (array_key_exists($key, $data)) {
                $row[$idx] = $data[$key] === null ? '' : $data[$key];
            }
        }

        return $this->normalizeRow36($row);
    }

    /**
     * Menggabungkan data update ke array baris eksisting
     */
    protected function mergeDataWithExistingRow(array $existing, array $data): array
    {
        $row = $this->normalizeRow36($existing);

        // Auto hitung ulang Sisa Kontrak jika ada perubahan nilai kontrak atau tagihan
        if (array_key_exists('nilai_kontrak', $data) || array_key_exists('nilai_tagihan', $data)) {
            $nilaiKontrak = array_key_exists('nilai_kontrak', $data)
                ? $this->parseCurrency($data['nilai_kontrak'] ?? 0)
                : $this->parseCurrency($row[7] ?? 0);

            $nilaiTagihan = array_key_exists('nilai_tagihan', $data)
                ? $this->parseCurrency($data['nilai_tagihan'] ?? 0)
                : $this->parseCurrency($row[8] ?? 0);

            $sisa = max(0, $nilaiKontrak - $nilaiTagihan);
            $data['sisa_kontrak'] = 'Rp ' . number_format($sisa, 0, ',', '.');
        }

        foreach (self::FIELD_KEYS as $idx => $key) {
            if (array_key_exists($key, $data)) {
                $row[$idx] = $data[$key] === null ? '' : $data[$key];
            }
        }

        return $this->normalizeRow36($row);
    }

    /**
     * Memastikan baris selalu berupa array dense 0..35 tanpa nilai null
     * agar tidak diserialisasi sebagai JSON object oleh Google API client.
     */
    protected function normalizeRow36(array $row): array
    {
        $normalized = [];
        for ($i = 0; $i < 36; $i++) {
            $cell = $row[$i] ?? '';
            $normalized[] = ($cell === null) ? '' : $cell;
        }
        return $normalized;
    }
}
