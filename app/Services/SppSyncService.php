<?php

namespace App\Services;

use App\Models\DokumenKontrak;
use App\Models\JenisAlat;
use App\Models\SppCatatan;
use App\Models\SppRecord;
use App\Support\NamaPt;
use App\Support\SppKey;
use App\Support\PajakSpp;
use App\Models\Supplier;
use App\Exceptions\SheetsUserException;
use App\Exceptions\YearSheetChangedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menyinkronkan salinan data SPP di database (tabel spp_records) dengan Google Sheets.
 *
 * Google Sheets tetap sumber utama. Setiap kali data dibaca, isi sheet dibandingkan dengan
 * salinan di database: perbedaan yang tidak berasal dari web dicatat sebagai
 * "diubah langsung di spreadsheet" di activity_logs, lalu salinannya disamakan.
 */
class SppSyncService
{
    public function __construct(
        protected GoogleSheetsService $sheets,
        protected ActivityLogger $logger,
    ) {}

    /**
     * Baca semua baris dari Google Sheets lalu sinkronkan salinannya. Mengembalikan baris dari sheet.
     */
    public function fetchAndSync(string $year, ?string $expectedTab = null): array
    {
        $rows = $this->sheets->getAllRows($year);
        $tabId = $this->sheets->loadedTabId($year);
        if ($expectedTab !== null && (string) $tabId !== $expectedTab) {
            throw new YearSheetChangedException($year);
        }
        $this->syncYear($year, $rows);

        return $rows;
    }

    /**
     * Sinkronkan baris dan identitas tab dalam satu transaksi agar catatan tetap di tab asal.
     */
    public function syncYear(string $year, array $rows): void
    {
        $tabId = $this->sheets->loadedTabId($year);
        try {
            Cache::lock("spp-sync-{$year}", 60)->block(5, function () use ($year, $rows, $tabId) {
                DB::transaction(function () use ($year, $rows, $tabId) {
                    if ($tabId !== null) {
                        $this->checkTabSource($year, $this->sheets->getSpreadsheetId().':'.$tabId);
                    }
                    $this->doSync($year, $rows);
                });
            });
        } catch (Throwable $e) {
            Log::warning("Sinkron salinan SPP tahun {$year} gagal: ".$e->getMessage());
            if ($tabId !== null || $e instanceof SheetsUserException) {
                throw new SheetsUserException("Sinkronisasi tahun {$year} tertunda. Coba lagi sebelum mengubah data.", 0, $e);
            }
        }
    }

    // Jika ID tab berganti, tandai baris lama di tempat agar catatan tidak ikut
    // berpindah ke tab baru yang kebetulan memakai nomor berkas yang sama.
    private function checkTabSource(string $year, string $source): void
    {
        $current = DB::table('spp_tab_versions')->where('tahun', $year)
            ->whereNull('archived_at')->lockForUpdate()->first();
        if ($current && $current->sumber === $source) {
            return;
        }
        if ($current) {
            foreach (['spp_records', 'spp_catatan'] as $table) {
                DB::table($table)->where('tahun', $year)->where('versi_lama', 0)
                    ->update(['versi_lama' => $current->id]);
            }
            DB::table('spp_tab_versions')->where('id', $current->id)
                ->update(['archived_at' => now()]);
            $this->logger->log('sheet_replaced', "Tab {$year} berganti. Catatan lama dipisahkan.", [
                'tahun' => $year, 'source' => 'sistem', 'subject_key' => $year,
            ]);
        }
        DB::table('spp_tab_versions')->insert(['tahun' => $year, 'sumber' => $source]);
    }

    protected function doSync(string $year, array $rows): void
    {
        $sheetRows = $this->groupRowsByKey($rows);
        $mirror = SppRecord::where('tahun', $year)->get()->keyBy('no_spp_key');

        // Pengaman: sheet terbaca kosong padahal salinan ada isinya. Kemungkinan besar error baca
        // atau sheet terhapus tidak sengaja, jadi salinan TIDAK dihapus (tetap jadi cadangan).
        if ($sheetRows === [] && $mirror->isNotEmpty()) {
            Log::warning("Sheet tahun {$year} terbaca kosong; salinan database ({$mirror->count()} berkas) dibiarkan.");

            return;
        }

        $isInitial = $mirror->isEmpty();

        // BA hanya dapat mengidentifikasi perpindahan bila dipakai tepat satu baris.
        $baCounts = [];
        foreach ($rows as $row) {
            foreach (SppKey::BA_FIELDS as $field => $label) {
                $ba = SppKey::normalizeBa($row[$field] ?? '');
                if ($ba !== '') {
                    $baCounts[$field][$ba] = ($baCounts[$field][$ba] ?? 0) + 1;
                }
            }
        }
        $movedKeys = [];
        foreach ($sheetRows as $key => $group) {
            $existing = $mirror->get($key);
            // Saat nomor dobel, posisi baris pertama tidak menentukan pemilik catatan.
            if ($existing && count($group) > 1) {
                continue;
            }
            $row = $group[0];
            $data = $this->extractData($row);

            // Nomor bisa langsung dipakai ulang di Sheets tanpa aplikasi sempat melihat tab kosong.
            if ($existing && $this->archiveIfReplaced($existing, $data)) {
                $existing = null;
            }

            // Kunci berubah (mis. berkas BAP diberi NO SPP langsung di sheet): cocokkan lewat nomor BA,
            // pindahkan salinan & catatannya, lalu catat sebagai perubahan biasa (bukan hapus + tambah).
            if (! $existing && count($group) === 1 && ($moved = $this->findMovedRecord($row, $mirror, $sheetRows, $baCounts))) {
                $movedKeys[$moved->no_spp_key] = true;
                $this->moveCatatan($year, $moved->no_spp_key, $key, SppKey::of($row));
                $moved->update(['no_spp_key' => $key, 'no_spp' => mb_substr(SppKey::of($row), 0, 191)]);
                $existing = $moved;
            }

            if (! $existing) {
                $this->upsertRecord($year, $row);
                if (! $isInitial) {
                    $this->logger->log('sheet_create', "Berkas SPP '".SppKey::of($data)."' ditambahkan langsung di spreadsheet.", [
                        'source' => 'spreadsheet',
                        'tahun' => $year,
                        'subject_type' => 'spp',
                        'subject_key' => SppKey::of($data),
                        'new' => $this->nonEmpty($data),
                    ]);
                }

                continue;
            }

            [$old, $new] = $this->diff($existing->data ?? [], $data);
            if ($new !== []) {
                $this->upsertRecord($year, $row);
                $this->logger->log('sheet_update', "Berkas SPP '".SppKey::of($data)."' diubah langsung di spreadsheet ("
                    .$this->describeFields(array_keys($new)).').', [
                        'source' => 'spreadsheet',
                        'tahun' => $year,
                        'subject_type' => 'spp',
                        'subject_key' => SppKey::of($data),
                        'old' => $old,
                        'new' => $new,
                    ]);
            } elseif ((int) $existing->row_index !== (int) ($row['_row_index'] ?? 0)) {
                // Hanya posisi baris yang bergeser (misal ada baris lain dihapus): perbarui tanpa log
                $existing->update(['row_index' => $row['_row_index'] ?? null, 'synced_at' => now()]);
            }
        }

        foreach ($mirror as $key => $record) {
            if (! isset($sheetRows[$key]) && ! isset($movedKeys[$key])) {
                $this->archivePrevious($record, SppCatatan::findFor($year, $record->no_spp), false);
            }
        }

        if ($isInitial && $sheetRows !== []) {
            $this->logger->log('sync_initial', 'Sinkron awal: '.count($sheetRows)." berkas SPP tahun {$year} disalin dari spreadsheet ke database.", [
                'source' => 'sistem',
                'tahun' => $year,
                'user' => null,
            ]);
        }
    }

    /**
     * Dipanggil setelah pemeriksaan nomor di sheet. Salinan bisa masih ada karena
     * tab sempat kosong. Jika penulisan gagal, batalkan pula pengarsipan lokal.
     */
    public function writeWithNewKey(string $year, string $key, \Closure $write): void
    {
        $record = SppRecord::where('tahun', $year)->where('no_spp_key', SppRecord::keyOf($key))->first();
        $note = SppCatatan::findFor($year, $key);
        if (! $record && ! $note) {
            $write();

            return;
        }

        DB::transaction(function () use ($record, $note, $write) {
            $this->archivePrevious($record, $note, true);
            $write();
        });
    }

    private function archiveIfReplaced(SppRecord $record, array $row): bool
    {
        if (! $this->identityConflicts($record->data, $row)) {
            return false;
        }
        $note = SppCatatan::findFor($record->tahun, $record->no_spp);
        if (! $note && ! $record->pengaturan_pajak
            && ! DokumenKontrak::where('spp_record_id', $record->id)->exists()) {
            return false;
        }

        $this->archivePrevious($record, $note, true);

        return true;
    }

    /** Hanya bandingkan identitas yang terisi di kedua baris. Kolom yang menyusul tetap boleh dilengkapi. */
    private function identityConflicts(array $old, array $new): bool
    {
        $before = $this->identity($old);
        $after = $this->identity($new);
        foreach (array_intersect_key($before, $after) as $field => $value) {
            if ($value !== $after[$field]) {
                return true;
            }
        }

        return false;
    }

    private function identity(array $row): array
    {
        $identity = [
            'pt' => NamaPt::kunci((string) ($row['nama_supplier'] ?? '')),
            'kontrak' => SppKey::normalKontrak($row['nomor_kontrak'] ?? ''),
        ];
        // Gunakan BA utama saja. Dua termin dengan BAP berbeda bisa memakai BAST yang sama.
        foreach (array_keys(SppKey::BA_FIELDS) as $field) {
            $ba = SppKey::normalizeBa($row[$field] ?? '');
            if ($ba !== '' && $ba !== '-') {
                $identity[$field] = $ba;
                break;
            }
        }

        return array_filter($identity, static fn ($value) => $value !== '' && $value !== '-');
    }

    private function archivePrevious(?SppRecord $record, ?SppCatatan $note, bool $reused): void
    {
        $owner = $record ?? $note;
        $old = $this->nonEmpty($record?->data ?? []);
        if ($note) {
            $old['catatan'] = $note->catatan;
        }
        $tarif = $record?->pengaturan_pajak;
        foreach (['ppn', 'pph'] as $jenis) {
            if (isset($tarif[$jenis])) {
                $old['tarif_'.$jenis] = str_replace('.', ',', $tarif[$jenis]).'%';
            }
        }
        $description = $reused
            ? "Berkas lama '{$owner->no_spp}' diarsipkan karena nomornya digunakan kembali."
            : "Berkas SPP '{$owner->no_spp}' tidak ada lagi di spreadsheet (dihapus atau NO SPP-nya diganti).";
        $logged = $this->logger->log('sheet_delete', $description, [
            'source' => 'spreadsheet',
            'tahun' => $owner->tahun,
            'subject_type' => 'spp',
            'subject_key' => $owner->no_spp,
            'old' => $old,
        ]);
        if (! $logged && ($note || $tarif)) {
            throw new SheetsUserException('Catatan dan tarif lama belum bisa diarsipkan. Coba lagi.');
        }
        $note?->delete();
        $record?->delete();
    }

    /**
     * Catat perubahan yang dilakukan lewat web (tambah / ubah / update tahap / hapus) dan
     * perbarui salinannya, supaya sinkron berikutnya tidak menganggapnya perubahan dari spreadsheet.
     *
     * @param  string  $action  spp_create | spp_update | spp_milestone | spp_delete
     * @param  array|null  $oldRow  baris sebelum diubah (null untuk tambah)
     * @param  array|null  $newRow  baris setelah diubah, dibaca ulang dari sheet (null untuk hapus)
     * @param  array|null  $rowsAfter  semua baris sheet setelah ditulis. Dipakai untuk berkas yang diubah lewat
     *                                 nomor baris (dobel / tanpa kunci): salinan kunci lama & baru disamakan dengan
     *                                 isi sheet, karena kunci lama bisa masih dipakai baris kembarannya.
     */
    public function recordWebChange(string $year, string $action, string $noSpp, ?array $oldRow, ?array $newRow, string $description, ?array $rowsAfter = null, ?array $pajak = null): void
    {
        try {
            $oldData = $oldRow ? $this->extractData($oldRow) : null;
            $newData = $newRow ? $this->extractData($newRow) : null;

            if ($oldData && $newData) {
                [$oldValues, $newValues] = $this->diff($oldData, $newData);
                if ($newValues === []) {
                    $description .= ' (tidak ada nilai yang berubah)';
                } else {
                    $description .= ' ('.$this->describeFields(array_keys($newValues)).')';
                }
            } else {
                $oldValues = $oldData ? $this->nonEmpty($oldData) : null;
                $newValues = $newData ? $this->nonEmpty($newData) : null;
            }

            $readFailed = $newRow === null && $action !== 'spp_delete';
            if ($readFailed) {
                $description .= ' (belum dapat membaca ulang hasil simpan)';
            }
            DB::transaction(function () use ($year, $oldData, $newData, $newRow, $rowsAfter, $readFailed, $pajak) {
                if ($readFailed) {
                    return;
                }
                if ($rowsAfter !== null) {
                    $groups = $this->groupRowsByKey($rowsAfter);
                    // Terapkan tarif hanya pada berkas yang setelah koreksi punya kunci unik.
                    $target = $newRow ? SppRecord::keyOf(SppKey::of($newRow)) : null;
                    $keys = array_filter([$oldData ? SppKey::of($oldData) : '', $newData ? SppKey::of($newData) : ''], 'strlen');
                    foreach (array_unique(array_map(fn ($k) => SppRecord::keyOf($k), $keys)) as $key) {
                        $group = $groups[$key] ?? [];
                        if (! $group) {
                            SppRecord::where('tahun', $year)->where('no_spp_key', $key)->delete();
                        } elseif (count($group) === 1) {
                            // Nomor lama kini tinggal dipakai satu berkas. Jangan wariskan catatan kembarannya.
                            if ($key !== $target && ($existing = SppRecord::where('tahun', $year)->where('no_spp_key', $key)->first())) {
                                $this->archiveIfReplaced($existing, $group[0]);
                            }
                            $this->upsertRecord($year, $group[0], $key === $target ? $pajak : null);
                        }
                    }

                    return;
                }

                // Untuk berkas unik, pemberian atau koreksi nomor tidak mengganti pemilik lampiran.
                if ($oldData) {
                    $asal = SppRecord::keyOf(SppKey::of($oldData));
                    $lama = SppRecord::where('tahun', $year)->where('no_spp_key', $asal);
                    if (! $newData) {
                        $lama->delete();
                    } elseif (($tujuan = SppRecord::keyOf(SppKey::of($newData))) !== $asal) {
                        $lama->update(['no_spp_key' => $tujuan]);
                    }
                }
                if ($newRow && SppKey::of($newRow) !== '') {
                    $this->upsertRecord($year, $newRow, $pajak);
                }
            });

            $this->logger->log($action, $description, [
                'source' => 'web',
                'tahun' => $year,
                'subject_type' => 'spp',
                'subject_key' => ($newData ? SppKey::of($newData) : '') ?: $noSpp,
                'old' => $oldValues ?: null,
                'new' => $newValues ?: null,
            ]);
        } catch (Throwable $e) {
            Log::error("Gagal mencatat perubahan web untuk SPP '{$noSpp}': ".$e->getMessage());
        }
    }

    /**
     * Cari satu baris berdasarkan NO SPP (tidak peka huruf besar/kecil), sama seperti di Google Sheets.
     */
    public function findRow(array $rows, string $key): ?array
    {
        foreach ($rows as $row) {
            if (SppKey::matches($row, $key)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Hanya cocokkan pengenal BA utama dari berkas yang belum punya NO SPP.
     * Beberapa termin berbeda dapat memiliki BAST yang sama.
     */
    protected function findMovedRecord(array $row, $mirror, array $sheetRows, array $baCounts): ?SppRecord
    {
        $candidate = null;
        foreach (SppKey::BA_FIELDS as $field => $label) {
            $ba = SppKey::normalizeBa($row[$field] ?? '');
            if ($ba === '' || ($baCounts[$field][$ba] ?? 0) !== 1) {
                continue;
            }
            $key = SppRecord::keyOf("{$label}: {$ba}");
            $old = $mirror->get($key);
            if (!$old || isset($sheetRows[$key]) || trim((string) ($old->data['no_spp'] ?? '')) !== ''
                || $this->identityConflicts($old->data, $row)) {
                continue;
            }
            if ($candidate !== null) {
                return null; // Beberapa berkas lama cocok. Jangan menebak pemilik catatan.
            }
            $candidate = $old;
        }

        return $candidate;
    }

    protected function moveCatatan(string $year, string $fromKey, string $toKey, string $toLabel): void
    {
        if (SppCatatan::where('tahun', $year)->where('no_spp_key', $toKey)->exists()) {
            return;
        }
        SppCatatan::where('tahun', $year)->where('no_spp_key', $fromKey)
            ->update(['no_spp_key' => $toKey, 'no_spp' => mb_substr($toLabel, 0, 191)]);
    }

    /**
     * Kelompokkan baris sheet per kunci berkas (NO SPP → BAP → BAST → BAPP). Baris tanpa pengenal
     * sama sekali tidak disalin. Pertahankan semua baris dengan nomor sama untuk mendeteksi nomor ganda.
     */
    protected function groupRowsByKey(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $berkasKey = SppKey::of($row);
            if ($berkasKey === '') {
                continue;
            }
            $key = SppRecord::keyOf($berkasKey);
            $indexed[$key][] = $row;
        }

        return $indexed;
    }

    /**
     * Ambil seluruh kolom sebagai string apa adanya.
     */
    protected function extractData(array $row): array
    {
        $data = [];
        foreach (GoogleSheetsService::FIELD_KEYS as $field) {
            $value = $row[$field] ?? '';
            $data[$field] = is_scalar($value) ? (string) $value : '';
        }

        return $data;
    }

    /**
     * Bandingkan dua set data. Mengembalikan [nilai_lama, nilai_baru] hanya untuk kolom yang berbeda.
     */
    protected function diff(array $old, array $new): array
    {
        $oldValues = [];
        $newValues = [];
        foreach (GoogleSheetsService::FIELD_KEYS as $field) {
            $before = trim((string) ($old[$field] ?? ''));
            $after = trim((string) ($new[$field] ?? ''));
            if ($before !== $after) {
                $oldValues[$field] = $before;
                $newValues[$field] = $after;
            }
        }

        return [$oldValues, $newValues];
    }

    protected function nonEmpty(array $data): array
    {
        return array_filter($data, fn ($value) => trim((string) $value) !== '');
    }

    /**
     * Ringkas nama kolom yang berubah untuk keterangan log, misal "NILAI KONTRAK, KET".
     */
    protected function describeFields(array $fields): string
    {
        $labels = array_map(fn ($field) => self::fieldLabel($field), $fields);
        if (count($labels) > 3) {
            return implode(', ', array_slice($labels, 0, 3)).' +'.(count($labels) - 3).' kolom lain';
        }

        return implode(', ', $labels);
    }

    public static function fieldLabel(string $field): string
    {
        $index = array_search($field, GoogleSheetsService::FIELD_KEYS, true);
        if ($index === false) {
            return match ($field) {
                "catatan" => "CATATAN",
                "tarif_ppn" => "TARIF PPN",
                "tarif_pph" => "TARIF PPh",
                "nama" => "NAMA",
                default => $field,
            };
        }

        return $index === 0 ? 'NO URUT' : GoogleSheetsService::HEADERS[$index];
    }

    protected function upsertRecord(string $year, array $row, ?array $pajak = null): SppRecord
    {
        $data = $this->extractData($row);
        $ket = strtoupper(trim($data['ket']));
        $status = match ($ket) {
            'SP2D' => 'sp2d',
            'DITOLAK' => 'ditolak',
            default => 'proses',
        };

        $supplierName = trim($data['nama_supplier']);
        $supplierId = $supplierName !== '' ? $this->supplierId($supplierName) : null;
        $this->registerJenisAlat($data['jenis_alat']);
        // Tanpa pilihan yang dikirim, sinkronisasi biasa tidak mengubah pengaturan.
        $opsi = [];
        if ($pajak !== null) {
            $opsi['pengaturan_pajak'] = PajakSpp::otomatis($pajak) && !PajakSpp::errors($row, $pajak) ? $pajak : null;
        }

        return SppRecord::updateOrCreate(
            ['tahun' => $year, 'no_spp_key' => SppRecord::keyOf(SppKey::of($data))],
            [
                ...$opsi,
                'no_spp' => mb_substr(SppKey::of($data), 0, 191),
                'supplier_id' => $supplierId,
                'nama_supplier' => $this->limit($supplierName),
                'nomor_kontrak' => $this->limit($data['nomor_kontrak']),
                'jenis_alat' => $this->limit($data['jenis_alat']),
                'nilai_kontrak' => $this->sheets->parseCurrency($data['nilai_kontrak']),
                'nilai_tagihan' => $this->sheets->parseCurrency($data['nilai_tagihan']),
                'nilai_sp2d' => $this->sheets->parseCurrency($data['nilai_sp2d']),
                'status' => $status,
                'tahap' => $this->resolveStage($data, $status),
                'row_index' => $row['_row_index'] ?? null,
                'data' => $data,
                'synced_at' => now(),
            ]
        );
    }

    /**
     * Tahap tertinggi yang sudah terisi tanggalnya (sama dengan SPPController::resolvePipelineStage).
     */
    protected function resolveStage(array $data, string $status): ?string
    {
        if ($status === 'sp2d') {
            return 'sp2d';
        }
        if ($status === 'ditolak') {
            return null;
        }

        $stageFields = [
            'tahap_7' => 'ke_spm',
            'tahap_6' => 'otp_ppk',
            'tahap_5' => 'berkas_kembali',
            'tahap_4' => 'ktu_ttd_ppk',
            'tahap_3' => 'buat_spp',
            'tahap_2' => 'cek_kelengkapan',
            'tahap_1' => 'tgl_masuk_berkas',
        ];
        foreach ($stageFields as $stage => $field) {
            if (trim($data[$field] ?? '') !== '') {
                return $stage;
            }
        }

        // Berkas yang tercatat pasti sudah masuk: tanpa tanggal tahap = tahap 1
        return 'tahap_1';
    }

    /** @var array<string, int|null> */
    protected array $supplierIds = [];

    /**
     * Daftar PT hanya diisi lewat tombol "Tambah PT" di form (bukan dari spreadsheet).
     * Di sini berkas hanya disambungkan ke PT yang namanya sudah ada di daftar.
     */
    protected function supplierId(string $name): ?int
    {
        $normalized = Supplier::normalizeName($name);
        if (! array_key_exists($normalized, $this->supplierIds)) {
            $this->supplierIds[$normalized] = Supplier::where('nama_normalized', $normalized)->value('id');
        }

        return $this->supplierIds[$normalized];
    }

    /** @var array<string, true> */
    protected array $jenisAlatSeen = [];

    /**
     * Jenis alat baru dari spreadsheet / web otomatis masuk daftar pilihan dropdown.
     */
    protected function registerJenisAlat(string $name): void
    {
        $display = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
        if ($display === '') {
            return;
        }
        $normalized = JenisAlat::normalizeName($display);
        if (! isset($this->jenisAlatSeen[$normalized])) {
            JenisAlat::firstOrCreate(['nama_normalized' => $normalized], ['nama' => mb_substr($display, 0, 255)]);
            $this->jenisAlatSeen[$normalized] = true;
        }
    }

    protected function limit(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }
}
