<?php

namespace App\Services;

use App\Exceptions\YearSheetNotFoundException;
use App\Exceptions\SheetsUserException;
use App\Exceptions\YearSheetFormatException;
use App\Support\SppKey;
use App\Support\Rupiah;
use Google\Auth\Cache\FileSystemCacheItemPool;
use Google\Client as Google_Client;
use Google\Service\Sheets as Google_Service_Sheets;
use Google\Service\Sheets\ValueRange;
use Google\Service\Sheets\Request as Google_Service_Sheets_Request;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\AddSheetRequest;
use Google\Service\Sheets\DeleteDimensionRequest;
use Google\Service\Sheets\DimensionRange;
use Google\Service\Sheets\CopyPasteRequest;
use Google\Service\Sheets\ConditionValue;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GoogleSheetsService
{
    protected string $spreadsheetId;
    protected string $credentialsPath;
    protected ?Google_Client $client = null;
    protected ?Google_Service_Sheets $service = null;
    private ?array $tabs = null;

    public function loadedTabs(): array
    {
        return $this->tabs ?? [];
    }

    public function loadedTabId(string $year): ?int
    {
        foreach ($this->loadedTabs() as $tab) {
            if ($tab['title'] === $year) {
                return (int) $tab['sheet_id'];
            }
        }
        return null;
    }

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
        'JENIS KONTRAK',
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
        'jenis_kontrak',
    ];

    /** Kolom teks selalu diperlakukan sebagai teks literal, termasuk nomor dengan nol di depan. */
    public const TEXT_COLUMNS = [1, 2, 5, 10, 12, 15, 21, 22, 23, 24, 25, 26, 27, 35, 36];
    private const AK = 36; // Kolom tambahan, sesudah 36 kolom wajib A–AJ
    private const JENIS_SPP = 25; // Z
    private const MONEY_COLUMNS = [7, 8, 9, 17, 18, 19, 20];

    /** Baris yang dituju lewat nomor baris sudah bergeser atau diubah sejak halaman dimuat. */
    public const PESAN_BARIS_BERUBAH = 'Isi baris berkas ini di spreadsheet sudah berubah sejak halaman dimuat '
        .'(baris bergeser atau diubah orang lain). Muat ulang halaman lalu coba lagi.';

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
                throw new SheetsUserException('SPREADSHEET_ID belum diisi di file .env.');
            }
            if (!file_exists($this->credentialsPath)) {
                // Lokasi file hanya di log server, tidak ditampilkan ke pengguna
                Log::error("File kredensial Google tidak ditemukan pada: {$this->credentialsPath}");
                throw new SheetsUserException('File kredensial Google tidak ditemukan. Periksa GOOGLE_APPLICATION_CREDENTIALS di file .env.');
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
        $spreadsheet = $service->spreadsheets->get($this->spreadsheetId, [
            'fields' => 'sheets(properties(sheetId,title))',
        ]);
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
        $years = $this->tabs ??= $this->listSheetYears();
        foreach ($years as $sheet) {
            if ($sheet['title'] === $year) {
                return (int) $sheet['sheet_id'];
            }
        }
        return null;
    }

    /**
     * Membuat tab tahun baru lengkap hingga JENIS KONTRAK.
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
                'gridProperties' => ['columnCount' => count(self::HEADERS)],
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

        // Isi baris header termasuk AK.
        $headerBody = new ValueRange([
            'values' => [self::HEADERS],
        ]);

        $service->spreadsheets_values->update(
            $this->spreadsheetId,
            "{$newYear}!A1:AK1",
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
        // Baris judul menentukan apakah tab ini sudah memiliki JENIS KONTRAK di AK.
        $range = "{$year}!A1:AK";

        try {
            $response = $service->spreadsheets_values->get($this->spreadsheetId, $range);
            $values = $response->getValues();
        } catch (Exception $e) {
            // Tab tahun belum ada: JANGAN dibuat otomatis (dulu ini membuat tab sampah di spreadsheet).
            // Tab baru hanya lewat tombol Admin.
            $this->rethrowApiError($e, $year);
        }

        $this->assertStandardHeader($year, $values[0] ?? []);
        if ($this->getSheetIdByTitle($year) === null) {
            throw new YearSheetNotFoundException($year);
        }
        unset($values[0]);

        $rows = [];
        foreach ($values as $index => $row) {
            $item = $this->readFields($year, $index + 1, $row);
            $noSpp = trim((string) $item['no_spp']);
            $supplier = trim((string) $item['nama_supplier']);
            $kontrak = trim((string) $item['nomor_kontrak']);

            if ($noSpp === '' && $supplier === '' && $kontrak === '') {
                continue;
            }

            $rows[] = ['_row_index' => $index + 1] + $item;
        }

        return $rows;
    }

    /** Dipakai juga saat memeriksa sidik jari agar isi baris konsisten dengan tampilan. */
    private function readFields(string $year, int $rowIndex, array $row): array
    {
        $fields = array_combine(self::FIELD_KEYS, $this->normalizeRow($row));
        // AK2 tahun 2026 berisi contoh daftar pilihan, bukan satu jenis kontrak milik berkas.
        if (!$this->hasJenisKontrak($year) || ($year === '2026' && $rowIndex === 2
            && preg_match('/^\s*Reguler\s*,\s*RPATA\s*,\s*Kontrak Lainnya\s*$/iu', $fields['jenis_kontrak']))) {
            $fields['jenis_kontrak'] = '';
        }

        return $fields;
    }

    /**
     * Menambah 1 baris baru ke sheet tahun tertentu
     */
    public function addRow(string $year, array $data): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        $rowValues = $this->mapDataToColumns($data, $year);
        $this->checkJenisKontrak($year, $data);
        $this->ensureSppLsAllowed($year, $rowValues[self::JENIS_SPP] ?? null);
        $range = "{$year}!A:".$this->lastColumn($year);
        $rowValues = array_slice($rowValues, 0, $this->standardSheets[$year]);

        // Semua nilai ditulis satu kali. Jangan tulis ulang data berdasarkan posisi setelah append.
        foreach ($rowValues as $idx => $value) {
            $rowValues[$idx] = $this->cellInput($idx, $value);
        }
        $response = $service->spreadsheets_values->append(
            $this->spreadsheetId,
            $range,
            new ValueRange(['values' => [$rowValues]]),
            ['valueInputOption' => 'USER_ENTERED']
        );

        $updatedRange = (string) ($response->getUpdates()?->getUpdatedRange() ?? '');
        if (!preg_match('/![A-Z]+(\d+)/', $updatedRange, $m)) {
            Log::warning("Baris baru sheet {$year} tersimpan, tetapi nomor barisnya tidak terbaca ({$updatedRange}).");

            return true;
        }
        $newRow = (int) $m[1];

        // Samakan tampilan baris baru (garis, warna, format angka, dropdown) dengan baris di atasnya
        if ($newRow > 2) {
            try {
                $this->copyRowFormat($year, $newRow - 1, $newRow);
            } catch (Exception $e) {
                // Data sudah tersimpan; gagal merapikan format tidak boleh menggagalkan penambahan berkas
                Log::warning("Gagal menyalin format ke baris {$newRow} sheet {$year}: " . $e->getMessage());
            }
        }

        return true;
    }

    /** USER_ENTERED mengenali awalan petik tunggal sebagai penanda teks, bukan bagian dari nilai. */
    private function cellInput(int $idx, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (in_array($idx, self::TEXT_COLUMNS, true)) {
            return "'" . $value;
        }
        if (in_array($idx, self::MONEY_COLUMNS, true)) {
            // Angka JSON tidak bergantung pada pemisah desimal atau ribuan di setelan spreadsheet.
            return Rupiah::parse($value) ?? throw new SheetsUserException('Format nominal tidak valid.');
        }

        return $this->guardFormula($value);
    }

    /**
     * Satu batch atomik untuk seluruh perubahan, termasuk KET, nomor, tanggal dan nilai SP2D.
     * Sel yang tidak diedit, termasuk rumus, tidak disentuh.
     */
    protected function writeCells(string $year, int $rowIndex, array $cells): void
    {
        $this->ensureSppLsAllowed($year, $cells[self::JENIS_SPP] ?? null);
        $data = [];
        foreach ($cells as $idx => $value) {
            $idx = (int) $idx;
            if ($idx < 0 || $idx >= $this->standardSheets[$year]) {
                continue;
            }
            $data[] = new ValueRange([
                'range'  => "{$year}!" . self::columnLetter($idx) . $rowIndex,
                'values' => [[$this->cellInput($idx, $value)]],
            ]);
        }

        if ($data !== []) {
            $this->getSheetsService()->spreadsheets_values->batchUpdate(
                $this->spreadsheetId,
                new BatchUpdateValuesRequest(['valueInputOption' => 'USER_ENTERED', 'data' => $data])
            );
        }
    }

    /**
     * Isian kolom tanggal/uang yang diawali "=", "+" atau "@" diberi tanda petik di depan
     * supaya Sheets menyimpannya sebagai teks, bukan menjalankannya sebagai rumus.
     */
    protected function guardFormula(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^\s*[=+@]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    /** Huruf kolom dari index 0-based: 0 => A, 25 => Z, 26 => AA, 35 => AJ. */
    protected static function columnLetter(int $index): string
    {
        $letter = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = chr(65 + ($n - 1) % 26) . $letter;
        }

        return $letter;
    }

    /**
     * Salin format dan validasi hanya di A–AJ. Dropdown jenis kontrak diatur
     * di aplikasi sehingga aturan input di AK tidak ikut tersalin.
     */
    public function copyRowFormat(string $year, int $sourceRow, int $targetRow): void
    {
        $this->ensureStandardSheet($year);
        $sheetId = $this->getSheetIdByTitle($year);
        if ($sheetId === null) {
            throw new SheetsUserException("Sheet tahun {$year} tidak ditemukan.");
        }

        $gridRange = fn (int $row) => [
            'sheetId'          => $sheetId,
            'startRowIndex'    => $row - 1,
            'endRowIndex'      => $row,
            'startColumnIndex' => 0,
            'endColumnIndex'   => self::AK,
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

    /** Tab lama hanya menerima "SPP- LS" dan "SPP LS". Pertahankan keduanya untuk data lama. */
    private function ensureSppLsAllowed(string $year, mixed $jenis): void
    {
        if ($jenis !== 'SPP-LS') {
            return;
        }

        $sheetId = $this->getSheetIdByTitle($year);
        if ($sheetId === null) {
            throw new YearSheetNotFoundException($year);
        }

        Cache::remember("spp-ls:{$this->spreadsheetId}:{$sheetId}", now()->addDay(), function () use ($year) {
            $this->addJenisSppToSheetValidation('SPP-LS', $year);

            return true;
        });
    }

    /** Hanya perluas daftar yang sudah ada. Dua petugas bisa menambah pilihan bersamaan. */
    public function addJenisSppToSheetValidation(string $nama, ?string $year = null): void
    {
        Cache::lock("jenis-spp:{$this->spreadsheetId}", 120)->block(10, function () use ($nama, $year) {
            $api = $this->getSheetsService()->spreadsheets;
            $ranges = [];
            if ($year !== null) {
                $ranges[] = "'{$year}'!Z1:Z";
            } else {
                $meta = $api->get($this->spreadsheetId, [
                    'fields' => 'sheets(properties(title,gridProperties(columnCount)))',
                ]);
                foreach ($meta->getSheets() as $sheet) {
                    $props = $sheet->getProperties();
                    $title = $props->getTitle();
                    if (preg_match('/^\d{4}$/D', $title) && $props->getGridProperties()?->getColumnCount() > self::JENIS_SPP) {
                        $ranges[] = "'{$title}'!Z1:Z";
                    }
                }
            }
            if (! $ranges) {
                return;
            }

            $grid = $api->get($this->spreadsheetId, [
                'ranges' => $ranges,
                'fields' => 'sheets(properties(sheetId),data(rowData(values(formattedValue,dataValidation))))',
            ]);
            $requests = [];
            foreach ($grid->getSheets() as $sheet) {
                $data = $sheet->getData()[0] ?? null;
                $rows = $data?->getRowData() ?? [];
                $header = ($rows[0] ?? null)?->getValues()[0] ?? null;
                if (strtoupper(trim((string) $header?->getFormattedValue())) !== self::HEADERS[self::JENIS_SPP]) {
                    continue;
                }
                $sheetId = $sheet->getProperties()->getSheetId();
                array_push($requests, ...$this->jenisSppValidationRequests($sheetId, $rows, $nama));
            }
            if ($requests) {
                $api->batchUpdate($this->spreadsheetId, new BatchUpdateSpreadsheetRequest(['requests' => $requests]));
            }
        });
    }

    /** Kelompokkan baris berurutan dengan aturan identik, tanpa menyentuh sel kosong atau aturan lain. */
    private function jenisSppValidationRequests(int $sheetId, array $rows, string $nama): array
    {
        $requests = [];
        $ruleAt = static fn ($row) => ($row->getValues()[0] ?? null)?->getDataValidation();
        for ($i = 1, $count = count($rows); $i < $count; $i = $end) {
            $rule = $ruleAt($rows[$i]);
            $end = $i + 1;
            while ($end < $count && $ruleAt($rows[$end]) == $rule) {
                $end++;
            }
            if ($rule?->getCondition()?->getType() !== 'ONE_OF_LIST') {
                continue;
            }
            $condition = clone $rule->getCondition();
            $values = $condition->getValues() ?? [];
            if (in_array($nama, array_map(fn ($v) => $v->getUserEnteredValue(), $values), true)) {
                continue;
            }
            $values[] = new ConditionValue(['userEnteredValue' => $nama]);
            $condition->setValues($values);
            $updated = clone $rule;
            $updated->setCondition($condition);
            $requests[] = new Google_Service_Sheets_Request(['setDataValidation' => [
                'range' => [
                    'sheetId' => $sheetId, 'startRowIndex' => $i, 'endRowIndex' => $end,
                    'startColumnIndex' => self::JENIS_SPP, 'endColumnIndex' => self::JENIS_SPP + 1,
                ],
                'rule' => $updated,
            ]]);
        }

        return $requests;
    }

    /**
     * Ambil nomor baris + isi baris untuk NO SPP. Bila $rowHint (nomor baris dari pembacaan
     * sebelumnya) masih berisi NO SPP yang sama, langsung dipakai tanpa mencari ulang.
     *
     * Dengan $sidik, baris $rowHint dipakai hanya bila isinya masih persis sama
     * dengan saat halaman dimuat (SppKey::sidik); kalau tidak, ditolak supaya tidak salah menimpa baris.
     *
     * @return array{0: int, 1: array}
     */
    protected function locateRow(string $year, string $noSpp, ?int $rowHint = null, ?string $sidik = null): array
    {
        $service = $this->getSheetsService();
        $last = $this->lastColumn($year);
        $readRow = fn (int $idx) => $service->spreadsheets_values->get(
            $this->spreadsheetId,
            "{$year}!A{$idx}:{$last}{$idx}"
        )->getValues()[0] ?? [];

        if ($sidik !== null) {
            $row = $rowHint !== null && $rowHint >= 2 ? $readRow($rowHint) : [];
            if ($row === [] || SppKey::sidik($this->readFields($year, $rowHint, $row)) !== $sidik) {
                throw new SheetsUserException(self::PESAN_BARIS_BERUBAH, 409);
            }

            return [$rowHint, $row];
        }

        if ($rowHint !== null && $rowHint >= 2) {
            $row = $readRow($rowHint);
            if (SppKey::matches($this->readFields($year, $rowHint, $row), $noSpp)) {
                return [$rowHint, $row];
            }
        }

        $rowIndex = $this->findRowIndexByNoSpp($year, $noSpp);
        if (!$rowIndex) {
            throw new SheetsUserException("Data dengan NO SPP/SPM '{$noSpp}' tidak ditemukan pada sheet tahun {$year}.");
        }

        return [$rowIndex, $readRow($rowIndex)];
    }

    public function updateRowByNoSpp(string $year, string $noSpp, array $data, ?int $rowHint = null, ?string $sidik = null): bool
    {
        $this->ensureStandardSheet($year);
        $this->checkJenisKontrak($year, $data);
        [$rowIndex, $existingRow] = $this->locateRow($year, $noSpp, $rowHint, $sidik);

        // Hanya kolom yang dikirim yang ditulis. Kolom lain tidak ditulis ulang dari nilai tampilannya,
        // supaya rumus & format di sheet tidak berubah jadi nilai mati.
        $cells = $this->changedCells($existingRow, $data);
        if ($cells !== []) {
            $this->writeCells($year, $rowIndex, $cells);
        }

        return true;
    }

    /**
     * Update milestome (tahapan alur) secara cepat
     */
    public function updateMilestone(string $year, string $noSpp, string $stageField, string $date, bool $isSP2D = false, array $extraSp2d = [], ?int $rowHint = null, ?string $sidik = null): bool
    {
        $this->ensureStandardSheet($year);
        [$rowIndex] = $this->locateRow($year, $noSpp, $rowHint, $sidik);

        // Hanya sel tahap (dan kolom SP2D) yang ditulis; kolom lain di baris itu tidak disentuh
        $cells = [];
        $stageIndex = array_search($stageField, self::FIELD_KEYS, true);
        if ($stageIndex !== false) {
            $cells[$stageIndex] = $date;
        }

        if ($isSP2D) {
            $cells[35] = 'SP2D'; // KET
            foreach ([15 => 'no_sp2d', 16 => 'tgl_sp2d', 20 => 'nilai_sp2d'] as $idx => $key) {
                if (trim((string) ($extraSp2d[$key] ?? '')) !== '') {
                    $cells[$idx] = $extraSp2d[$key];
                }
            }
        }

        if ($cells !== []) {
            $this->writeCells($year, $rowIndex, $cells);
        }

        return true;
    }

    /**
     * Menghapus baris berdasarkan NO SPP/SPM
     */
    public function deleteRowByNoSpp(string $year, string $noSpp, ?int $rowHint = null, ?string $sidik = null): bool
    {
        $this->ensureStandardSheet($year);
        $service = $this->getSheetsService();
        // Periksa kembali isi baris sesaat sebelum menghapus, termasuk untuk NO SPP unik.
        $rowIndex = $sidik !== null
            ? $this->locateRow($year, $noSpp, $rowHint, $sidik)[0]
            : $this->findRowIndexByNoSpp($year, $noSpp);

        if (!$rowIndex) {
            throw new SheetsUserException("Data dengan NO SPP/SPM '{$noSpp}' tidak ditemukan pada sheet tahun {$year}.");
        }

        $sheetId = $this->getSheetIdByTitle($year);
        if ($sheetId === null) {
            throw new SheetsUserException("Sheet tahun {$year} tidak ditemukan.");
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

    /** @var array<string, int> Jumlah kolom terverifikasi per tab dalam satu request. */
    protected array $standardSheets = [];

    public function hasJenisKontrak(string $year): bool
    {
        return ($this->standardSheets[$year] ?? 0) > self::AK;
    }

    private function lastColumn(string $year): string
    {
        return $this->hasJenisKontrak($year) ? 'AK' : 'AJ';
    }

    private function checkJenisKontrak(string $year, array $data): void
    {
        if (!$this->hasJenisKontrak($year) && trim((string) ($data['jenis_kontrak'] ?? '')) !== '') {
            throw new SheetsUserException("Tab {$year} belum memiliki kolom JENIS KONTRAK di AK.");
        }
    }

    /**
     * Tab harus berjudul sesuai HEADERS (kolom B–AJ; kolom A boleh "NO"/"1"). Tab lama yang beda
     * format ditolak, supaya tidak salah baca dan tidak ditimpa baris 36 kolom.
     */
    protected function assertStandardHeader(string $year, array $header): void
    {
        $norm = fn ($v) => mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 'UTF-8');
        $header = array_pad($header, count(self::HEADERS), '');
        for ($i = 1; $i < self::AK; $i++) {
            if ($norm($header[$i]) !== $norm(self::HEADERS[$i])) {
                throw new YearSheetFormatException($year);
            }
        }
        // AK kosong atau berisi kolom lain pada tab lama tidak boleh ditimpa.
        $this->standardSheets[$year] = $norm($header[self::AK]) === self::HEADERS[self::AK]
            ? count(self::HEADERS) : self::AK;
    }

    /**
     * Terjemahkan error Google API saat membaca tab tahun. Hanya "Unable to parse range" yang berarti
     * tab tahunnya belum ada. "Requested entity was not found" (404) berarti spreadsheet-nya sendiri
     * tidak ditemukan (SPREADSHEET_ID salah), jadi jangan disuruh "Tambah tahun".
     */
    protected function rethrowApiError(Exception $e, string $year): never
    {
        $message = $e->getMessage();

        if (str_contains($message, 'Unable to parse range')) {
            throw new YearSheetNotFoundException($year);
        }
        if ($e->getCode() === 404 || str_contains($message, 'Requested entity was not found')) {
            throw new SheetsUserException('Spreadsheet tidak ditemukan. Periksa SPREADSHEET_ID di file .env.', 404, $e);
        }
        if ($e->getCode() === 403 || str_contains($message, 'PERMISSION_DENIED')) {
            throw new SheetsUserException('Akun layanan (service account) belum punya akses ke spreadsheet. Bagikan spreadsheet ke email service account sebagai Editor.', 403, $e);
        }

        throw $e;
    }

    /** Cek judul tab sebelum menulis (sekali per request). */
    protected function ensureStandardSheet(string $year): void
    {
        if (isset($this->standardSheets[$year])) {
            return;
        }

        try {
            $response = $this->getSheetsService()->spreadsheets_values->get($this->spreadsheetId, "{$year}!A1:AK1");
        } catch (Exception $e) {
            $this->rethrowApiError($e, $year);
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
            $this->rethrowApiError($e, $year);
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
        return Rupiah::parse($value) ?? 0.0;
    }

    /**
     * Memetakan data request sesuai urutan FIELD_KEYS.
     */
    public function mapDataToColumns(array $data, string $year = '2026'): array
    {
        $row = [];

        // Auto hitung No Urut jika kosong
        if (empty($data['no_urut'])) {
            // Nomor terbesar + 1 (bukan jumlah baris + 1, yang bisa dobel bila ada baris dihapus/terlewat)
            $nomor = array_map(fn ($r) => (int) preg_replace('/\D/', '', (string) ($r['no_urut'] ?? '')), $this->getAllRows($year));
            $data['no_urut'] = ($nomor === [] ? 0 : max($nomor)) + 1;
        }

        $data['sisa_kontrak'] = $this->hitungSisaKontrak(
            $this->parseCurrency($data['nilai_kontrak'] ?? 0),
            $this->parseCurrency($data['nilai_tagihan'] ?? 0)
        );

        foreach (self::FIELD_KEYS as $idx => $key) {
            if (array_key_exists($key, $data)) {
                $row[$idx] = $data[$key] === null ? '' : $data[$key];
            }
        }

        return $this->normalizeRow($row);
    }

    /** Kosong selama nilai kontrak belum diisi: "Rp 0" akan terbaca seolah kontraknya sudah habis. */
    protected function hitungSisaKontrak(float $nilaiKontrak, float $nilaiTagihan): string
    {
        return $nilaiKontrak > 0 ? Rupiah::format(max(0, $nilaiKontrak - $nilaiTagihan)) : '';
    }

    /**
     * Sel yang perlu ditulis saat edit (index kolom => nilai baru): hanya kolom yang ada di $data,
     * ditambah SISA KONTRAK bila nilai kontrak/tagihan ikut diubah.
     */
    protected function changedCells(array $existing, array $data): array
    {
        $row = $this->normalizeRow($existing);

        // Auto hitung ulang Sisa Kontrak jika ada perubahan nilai kontrak atau tagihan
        if (array_key_exists('nilai_kontrak', $data) || array_key_exists('nilai_tagihan', $data)) {
            $nilaiKontrak = array_key_exists('nilai_kontrak', $data)
                ? $this->parseCurrency($data['nilai_kontrak'] ?? 0)
                : $this->parseCurrency($row[7] ?? 0);

            $nilaiTagihan = array_key_exists('nilai_tagihan', $data)
                ? $this->parseCurrency($data['nilai_tagihan'] ?? 0)
                : $this->parseCurrency($row[8] ?? 0);

            $data['sisa_kontrak'] = $this->hitungSisaKontrak($nilaiKontrak, $nilaiTagihan);
        }

        $cells = [];
        foreach (self::FIELD_KEYS as $idx => $key) {
            if (array_key_exists($key, $data)) {
                $cells[$idx] = $data[$key] === null ? '' : $data[$key];
            }
        }

        return $cells;
    }

    /**
     * Memastikan baris selalu berupa array berurutan tanpa nilai null
     * agar tidak diserialisasi sebagai JSON object oleh Google API client.
     */
    protected function normalizeRow(array $row): array
    {
        $normalized = [];
        foreach (self::FIELD_KEYS as $i => $key) {
            $cell = $row[$i] ?? '';
            $normalized[] = ($cell === null) ? '' : $cell;
        }
        return $normalized;
    }
}
