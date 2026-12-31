<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Exceptions\YearSheetNotFoundException;
use App\Http\Requests\StoreSPPRequest;
use App\Models\SppCatatan;
use App\Models\SppRecord;
use App\Services\ActivityLogger;
use App\Services\GoogleSheetsService;
use App\Services\SppSyncService;
use App\Support\NamaPt;
use App\Support\PajakSpp;
use App\Support\RekapKontrak;
use App\Support\Rupiah;
use App\Support\SppKey;
use App\Support\SppRules;
use App\Support\TanggalIndonesia;
use Illuminate\Validation\Rule;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Support\Facades\Log;
use Throwable;

class SPPController extends Controller
{
    protected GoogleSheetsService $sheetsService;
    protected SppSyncService $syncService;

    public function __construct(GoogleSheetsService $sheetsService, SppSyncService $syncService, protected ActivityLogger $logger)
    {
        $this->sheetsService = $sheetsService;
        $this->syncService = $syncService;
    }

    /**
     * Simpan / ubah / hapus (jika kosong) catatan satu berkas. Perubahan dicatat di riwayat.
     */
    protected function saveCatatan(string $year, string $noSpp, ?string $catatan): void
    {
        $catatan = trim((string) $catatan);
        $existing = SppCatatan::findFor($year, $noSpp);
        $old = $existing?->catatan ?? '';
        if ($old === $catatan) {
            return;
        }

        if ($catatan === '') {
            $existing?->delete();
        } else {
            $user = auth()->user();
            SppCatatan::updateOrCreate(
                ['tahun' => $year, 'no_spp_key' => SppRecord::keyOf($noSpp)],
                ['no_spp' => mb_substr(trim($noSpp), 0, 191), 'catatan' => $catatan, 'user_id' => $user?->id, 'user_name' => $user?->name]
            );
        }

        $this->logger->log('spp_catatan', $catatan === ''
            ? "Menghapus catatan berkas SPP '{$noSpp}'"
            : "Mengubah catatan berkas SPP '{$noSpp}'", [
                'tahun' => $year,
                'subject_type' => 'spp',
                'subject_key' => $noSpp,
                'old' => $old !== '' ? ['catatan' => $old] : null,
                'new' => $catatan !== '' ? ['catatan' => $catatan] : null,
            ]);
    }

    /**
     * Status Ditolak wajib disertai catatan alasannya.
     */
    protected function ditolakTanpaCatatan(Request $request, ?string $existingCatatan, ?string $currentKet = null): bool
    {
        // Status yang berlaku setelah disimpan: yang dikirim, atau yang sudah ada di sheet
        $ket = $request->has('ket') ? (string) $request->input('ket') : (string) $currentKet;
        if (strtoupper(trim($ket)) !== 'DITOLAK') {
            return false;
        }
        $catatan = $request->has('catatan') ? (string) $request->input('catatan') : (string) $existingCatatan;

        return trim($catatan) === '';
    }

    /**
     * Pesan bila kunci berkas $key sudah dipakai berkas lain (selain berkas $ignoreKey, atau baris $ignoreBaris).
     * Kunci NO SPP: tidak boleh ada NO SPP sama; spasi, huruf besar/kecil dan nol di depan diabaikan
     * ("02088 T" = "2088t"). Kunci BA: nomor BA itu tidak boleh dipakai berkas lain.
     */
    protected function keyConflict(string $year, string $key, array $rows, ?string $ignoreKey = null, ?int $ignoreBaris = null): ?string
    {
        $ba = SppKey::baPart($key);

        foreach ($rows as $row) {
            if ($ignoreKey !== null && SppKey::matches($row, $ignoreKey)) {
                continue;
            }
            if ($ignoreBaris !== null && (int) ($row['_row_index'] ?? 0) === $ignoreBaris) {
                continue;
            }
            if ($ba === null) {
                $lain = trim((string) ($row['no_spp'] ?? ''));
                if ($lain !== '' && SppKey::normalNoSpp($lain) === SppKey::normalNoSpp($key)) {
                    $tertulis = SppRecord::keyOf($lain) === SppRecord::keyOf($key) ? '' : " (tertulis '{$lain}')";

                    return "NO SPP/SPM '{$key}' sudah dipakai berkas lain pada tahun {$year}{$tertulis} di baris "
                        .(int) ($row['_row_index'] ?? 0).'. Gunakan nomor lain.';
                }
            } elseif (SppKey::normalizeBa($row[$ba[0]] ?? '') === SppKey::normalizeBa($ba[1])) {
                $label = SppKey::BA_FIELDS[$ba[0]];

                return "No {$label} '{$ba[1]}' sudah dipakai berkas lain pada tahun {$year}. Periksa kembali nomornya.";
            }
        }

        return null;
    }

    /**
     * Berkas baru yang nomor BA-nya adalah pengenal berkas yang belum punya NO SPP: itu berkas yang sama,
     * jadi harus dilengkapi lewat Ubah, bukan ditambah lagi. Mengembalikan [kolom, pesan].
     *
     * @return array{0: string, 1: string}|null
     */
    protected function berkasMenungguNoSpp(array $data, array $rows): ?array
    {
        foreach ($rows as $row) {
            $ba = SppKey::baPart(SppKey::of($row));
            if ($ba === null || trim((string) ($row['no_spp'] ?? '')) !== ''
                || SppKey::normalizeBa($data[$ba[0]] ?? '') !== SppKey::normalizeBa($ba[1])) {
                continue;
            }

            return [$ba[0], 'No '.SppKey::BA_FIELDS[$ba[0]]." '{$ba[1]}' sudah dipakai berkas di baris ".(int) ($row['_row_index'] ?? 0)
                .' yang belum punya NO SPP. Lengkapi berkas itu lewat tombol Ubah, jangan ditambah lagi.'];
        }

        return null;
    }

    protected function keyConflictResponse(string $message, string $key): JsonResponse
    {
        $field = SppKey::baPart($key)[0] ?? 'no_spp';

        return response()->json(['success' => false, 'message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    protected function berkasHilangResponse(string $noSpp): JsonResponse
    {
        return response()->json([
            'success' => false,
            'baris_berubah' => true,
            'message' => "Berkas '{$noSpp}' tidak ditemukan. Mungkin sudah dihapus atau NO SPP-nya diubah orang lain. Muat ulang halaman.",
        ], 404);
    }

    protected function ditolakResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Status Ditolak wajib disertai catatan alasan penolakan.',
            'errors' => ['catatan' => ['Isi alasan penolakan di kolom Catatan.']],
        ], 422);
    }

    /**
     * Baca ulang satu baris dari sheet setelah ditulis, agar yang dicatat & disalin persis seperti di sheet.
     */
    /** Nomor baris sheet semua berkas yang kuncinya sama dengan $key (lebih dari satu = dobel). */
    protected function barisDenganKunci(array $rows, string $key): array
    {
        $target = SppRecord::keyOf($key);
        $baris = [];
        foreach ($rows as $row) {
            if (SppRecord::keyOf(SppKey::of($row)) === $target) {
                $baris[] = (int) ($row['_row_index'] ?? 0);
            }
        }

        return $baris;
    }

    /**
     * Berkas dobel tidak boleh diubah/dihapus lewat kuncinya saja: kunci itu cocok dengan lebih dari satu baris.
     * Halaman web mengirim nomor baris + sidik jari untuk berkas seperti ini (lihat resolveBerkas).
     */
    protected function dobelResponse(string $key, array $baris): JsonResponse
    {
        $daftar = implode(', ', array_slice($baris, 0, -1)) . ' dan ' . end($baris);
        $msg = "Berkas '{$key}' tercatat dobel di spreadsheet (baris {$daftar}). "
            . 'Muat ulang halaman, lalu buka berkas dari barisnya di tabel supaya baris yang diubah tepat.';

        return response()->json(['success' => false, 'dobel' => true, 'message' => $msg], 409);
    }

    /**
     * Nomor baris + sidik jari yang dikirim halaman web untuk berkas tanpa kunci unik.
     *
     * @return array{0: int, 1: string}|null
     */
    protected function barisTarget(Request $request): ?array
    {
        $baris = filter_var($request->input('baris'), FILTER_VALIDATE_INT);
        $sidik = trim((string) $request->input('sidik', ''));

        return $baris !== false && $baris >= 2 && $sidik !== '' ? [$baris, $sidik] : null;
    }

    protected function rowAtIndex(array $rows, int $baris): ?array
    {
        foreach ($rows as $row) {
            if ((int) ($row['_row_index'] ?? 0) === $baris) {
                return $row;
            }
        }

        return null;
    }

    private function versiTerkini(string $year, string $key, string $sidik): string
    {
        $catatan = $key === '' ? null : SppCatatan::findFor($year, $key)?->catatan;
        $tarif = $key === '' ? null : SppRecord::where('tahun', $year)
            ->where('no_spp_key', SppRecord::keyOf($key))->first(['pengaturan_pajak'])?->pengaturan_pajak;

        return SppKey::versi($year, $this->sheetsService->loadedTabId($year), $sidik, $catatan, $tarif);
    }

    /** Pilih baris dahulu, lalu cocokkan versi saat petugas membuka berkas dengan keadaan terkini. */
    protected function resolveBerkas(Request $request, string $year, array $allRows, string $key): array|JsonResponse
    {
        $target = $this->barisTarget($request);
        if ($target) {
            [$baris, $sidikAwal] = $target;
            $row = $this->rowAtIndex($allRows, $baris);
            if ($row === null || SppKey::sidik($row) !== $sidikAwal) {
                return $this->barisBerubahResponse();
            }
            $key = SppKey::of($row);
        } else {
            $row = $this->syncService->findRow($allRows, $key);
            if ($row === null) {
                return $this->berkasHilangResponse($key);
            }
            $baris = (int) ($row['_row_index'] ?? 0);
        }

        $matches = $key === '' ? [] : $this->barisDenganKunci($allRows, $key);
        if (!$target && count($matches) > 1) {
            return $this->dobelResponse($key, $matches);
        }
        $sidik = SppKey::sidik($row);
        if ($request->input('versi') !== $this->versiTerkini($year, $key, $sidik)) {
            return $this->barisBerubahResponse();
        }

        return [
            'row' => $row,
            'key' => $key,
            'label' => $key !== '' ? $key : "baris {$baris}",
            'baris' => $baris,
            'sidik' => $sidik,
            'lewat_baris' => $target !== null,
            'dobel' => count($matches) > 1,
        ];
    }

    /**
     * Baris sesudah ditulis untuk dicatat di riwayat: [baris berkas, semua baris sheet].
     * Berkas lewat nomor baris dibaca dari nomor barisnya (kuncinya bisa kosong atau dobel).
     *
     * @return array{0: ?array, 1: ?array}
     */
    protected function sesudahDitulis(string $year, array $berkas, string $newKey, bool $dihapus = false): array
    {
        if (!$berkas['lewat_baris']) {
            return [$dihapus ? null : $this->rereadRow($year, $newKey), null];
        }

        try {
            $rows = $this->sheetsService->getAllRows($year);
        } catch (Throwable $e) {
            Log::warning("Gagal membaca ulang {$berkas['label']} setelah disimpan: " . $e->getMessage());

            return [null, null];
        }

        return [$dihapus ? null : $this->rowAtIndex($rows, (int) $berkas['baris']), $rows];
    }

    /**
     * Peringatan (tidak memblokir) saat menambah berkas yang mirip berkas lain:
     * NO SPP dengan angka sama tapi akhiran beda ("1921" vs "01921T"), No BAP sama, kontrak + nilai tagihan sama,
     * atau kontrak sama dengan berkas proses yang tagihannya masih kosong (mungkin tinggal dilengkapi).
     *
     * @return list<string>
     */
    protected function peringatanDuplikat(array $data, array $rows): array
    {
        $angka = SppKey::angkaNoSpp($data['no_spp'] ?? '');
        $kontrak = SppKey::normalKontrak($data['nomor_kontrak'] ?? '');
        $tagihan = $this->parseCurrency($data['nilai_tagihan'] ?? '');
        $bap = SppKey::normalizeBa($data['no_bap'] ?? '');

        $hasil = [];
        foreach ($rows as $row) {
            $baris = (int) ($row['_row_index'] ?? 0);
            $noLain = trim((string) ($row['no_spp'] ?? ''));
            $supplier = trim((string) ($row['nama_supplier'] ?? '')) ?: 'tanpa nama PT';

            if ($angka !== '' && $noLain !== '' && SppKey::angkaNoSpp($noLain) === $angka) {
                $hasil[] = "NO SPP mirip dengan '{$noLain}' di baris {$baris} ({$supplier}).";
            } elseif ($bap !== '' && SppKey::normalizeBa($row['no_bap'] ?? '') === $bap) {
                $hasil[] = "No BAP sama dengan berkas di baris {$baris} (NO SPP ".($noLain !== '' ? $noLain : 'kosong').", {$supplier}).";
            } elseif ($kontrak !== '' && SppKey::normalKontrak($row['nomor_kontrak'] ?? '') === $kontrak) {
                $tagihanLain = $this->parseCurrency($row['nilai_tagihan'] ?? '');
                $diproses = ! in_array(strtoupper(trim((string) ($row['ket'] ?? ''))), ['SP2D', 'DITOLAK'], true);
                $alasan = match (true) {
                    $tagihan > 0 && $tagihanLain === $tagihan => 'dengan nilai tagihan sama',
                    $tagihanLain <= 0 && ($diproses || $tagihan <= 0) => 'yang nilai tagihannya masih kosong (mungkin tinggal dilengkapi lewat Ubah)',
                    default => null,
                };
                if ($alasan !== null) {
                    $hasil[] = 'Kontrak '.trim((string) $row['nomor_kontrak'])." sudah punya berkas {$alasan} di baris {$baris} "
                        .'(NO SPP '.($noLain !== '' ? $noLain : 'kosong').').';
                }
            }
        }

        return array_slice($hasil, 0, 5);
    }

    /** Peringatan memakai baris terbaru di tahun aktif. Konfirmasi tidak melewati validasi wajib. */
    private function konfirmasiPembayaran(Request $request, array $data, array $rows, ?int $baris = null, ?array $changed = null): ?JsonResponse
    {
        if ($request->boolean('abaikan_peringatan')) {
            return null;
        }

        $baru = $baris === null;
        $cek = fn (array $fields) => $baru || array_intersect($fields, $changed ?? []);
        $normalSp2d = static fn ($nomor) => mb_strtoupper(preg_replace('/\s+/u', '', (string) $nomor), 'UTF-8');
        $sp2d = $normalSp2d($data['no_sp2d'] ?? '');
        $cekSp2d = $cek(['no_sp2d', 'ket']) && !SppRules::nomorKosong($sp2d);
        $kontrak = SppKey::normalKontrak($data['nomor_kontrak'] ?? '');
        $pt = NamaPt::kunci((string) ($data['nama_supplier'] ?? ''));
        $pagu = $this->parseCurrency($data['nilai_kontrak'] ?? '');
        $tagihan = $this->parseCurrency($data['nilai_tagihan'] ?? '');
        $cekTermin = $cek(['nama_supplier', 'nomor_kontrak', 'nilai_tagihan', 'nilai_kontrak', 'ket'])
            && $pt !== '' && !in_array($kontrak, ['', '-'], true) && $tagihan > 0
            && strtoupper(trim((string) ($data['ket'] ?? ''))) !== 'DITOLAK';

        $peringatan = [];
        $tagihanLain = 0.0;
        if ($cekSp2d || $cekTermin) {
            foreach ($rows as $row) {
                $index = (int) ($row['_row_index'] ?? 0);
                if ($baris === $index) {
                    continue;
                }
                if ($cekSp2d && $normalSp2d($row['no_sp2d'] ?? '') === $sp2d) {
                    $nama = trim((string) ($row['nama_supplier'] ?? '')) ?: 'tanpa nama penyedia';
                    $peringatan[] = "Nomor SP2D {$sp2d} juga dipakai di baris {$index} ({$nama}).";
                    $cekSp2d = false;
                }
                if ($cekTermin && SppKey::normalKontrak($row['nomor_kontrak'] ?? '') === $kontrak
                    && NamaPt::kunci((string) ($row['nama_supplier'] ?? '')) === $pt
                    && strtoupper(trim((string) ($row['ket'] ?? ''))) !== 'DITOLAK') {
                    $tagihanLain += $this->parseCurrency($row['nilai_tagihan'] ?? '');
                    if ($pagu <= 0) {
                        $pagu = $this->parseCurrency($row['nilai_kontrak'] ?? '');
                    }
                }
            }
        }
        $total = round($tagihanLain + $tagihan, 2);
        if ($cekTermin && $pagu > 0 && $total > $pagu) {
            $peringatan[] = "Total tagihan kontrak {$kontrak} untuk penyedia ini menjadi ".Rupiah::format($total)
                .', melebihi nilai kontrak '.Rupiah::format($pagu).' sebesar '.Rupiah::format($total - $pagu).'. Periksa termin atau adendum.';
        }
        if ($baru) {
            $peringatan = array_merge($peringatan, $this->peringatanDuplikat($data, $rows));
        }

        return $peringatan ? response()->json([
            'success' => false,
            'perlu_konfirmasi' => true,
            'peringatan' => $peringatan,
            'message' => 'Periksa kembali data berkas sebelum menyimpan.',
        ], 409) : null;
    }

    protected function rereadRow(string $year, string $noSpp): ?array
    {
        try {
            return $this->syncService->findRow($this->sheetsService->getAllRows($year), $noSpp);
        } catch (Throwable $e) {
            Log::warning("Gagal membaca ulang SPP '{$noSpp}' setelah disimpan: " . $e->getMessage());
            return null;
        }
    }

    /** Contoh: "Rp1.666.666.666,00" atau "1.500". Satu aturan untuk seluruh aplikasi, lihat GoogleSheetsService. */
    protected function parseCurrency(mixed $value): float
    {
        return $this->sheetsService->parseCurrency($value);
    }

    /**
     * Format float back to readable Rupiah string
     */
    protected function formatRupiah(float $value): string
    {
        return Rupiah::format($value);
    }

    /**
     * Tentukan satu posisi tahap aktif saat ini pada Pipeline 7 tahap menuju SP2D.
     * Mencegah satu berkas SPP terhitung ganda di tahap sebelumnya setelah naik tahap
     * atau setelah berstatus SP2D / Ditolak.
     */
    protected function resolvePipelineStage(array $row, bool $isSP2D, bool $isDitolak): ?string
    {
        if ($isSP2D) {
            return 'sp2d';
        }

        if ($isDitolak) {
            return null;
        }

        foreach (self::STAGE_FIELDS as $pipelineKey => $fieldKey) {
            if (trim((string) ($row[$fieldKey] ?? '')) !== '') {
                return $pipelineKey;
            }
        }

        // Berkas yang tercatat pasti sudah masuk: yang masih diproses tanpa tanggal tahap apa pun
        // (biasanya diisi langsung di spreadsheet) dihitung di tahap 1. Sheet tidak diubah.
        return 'tahap_1';
    }

    /** Kolom tanggal tiap tahap, urut dari tahap tertinggi. */
    protected const STAGE_FIELDS = [
        'tahap_7' => 'ke_spm',
        'tahap_6' => 'otp_ppk',
        'tahap_5' => 'berkas_kembali',
        'tahap_4' => 'ktu_ttd_ppk',
        'tahap_3' => 'buat_spp',
        'tahap_2' => 'cek_kelengkapan',
        'tahap_1' => 'tgl_masuk_berkas',
    ];

    /**
     * Berapa hari berkas sudah berada di tahap aktifnya (dihitung dari tanggal tahap tersebut).
     * Null bila berkas sudah SP2D/ditolak, belum masuk tahap mana pun, atau tanggalnya tidak terbaca.
     */
    protected function daysInStage(array $row, ?string $activeStage): ?int
    {
        if ($activeStage === null || !isset(self::STAGE_FIELDS[$activeStage])) {
            return null;
        }

        $tanggal = TanggalIndonesia::parse((string) ($row[self::STAGE_FIELDS[$activeStage]] ?? ''));
        if ($tanggal === null) {
            return null;
        }

        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        return max(0, (int) $tanggal->diffInDays($today, false));
    }

    protected function resolveSp2dAmount(array $row, bool $isSP2D): float
    {
        if (!$isSP2D) {
            return 0.0;
        }

        // Nilai tagihan bisa berbeda dari pencairan.
        return max(0.0, $this->parseCurrency($row['nilai_sp2d'] ?? 0));
    }

    /**
     * GET /api/spp
     * Mengambil daftar berkas SPP dan menghitung ringkasan metrik KPI
     */
    public function listSPP(Request $request): JsonResponse
    {
        $year = (string) $request->query('year', '2026');

        try {
            // Data tetap dibaca dari Google Sheets; salinan di database ikut disinkronkan
            $rows = $this->syncService->fetchAndSync($year);

            $total = count($rows);
            $goalCount = 0;
            $inProcessCount = 0;
            $ditolakCount = 0;
            $totalNilaiKontrak = 0.0;
            $totalKontrakPerBaris = 0.0;
            $totalNilaiTagihan = 0.0;
            $totalSisaKontrak = 0.0;
            $totalNilaiSp2d = 0.0;
            $sp2dTanpaNilai = 0;
            $nominalBermasalah = [];
            $ptGroups = [];
            $kontrakPerPt = [];
            $kontrakBerulang = $kontrakBerbeda = $kontrakMelebihi = 0;
            $tertahanCount = 0;
            $batasTertahan = max(1, (int) config('spp.batas_tertahan_hari', 3));

            // Pipeline stages counts
            $pipelineCounts = [
                'tahap_1' => 0, // TGL MASUK BERKAS
                'tahap_2' => 0, // CEK KELENGKAPAN
                'tahap_3' => 0, // BUAT SPP
                'tahap_4' => 0, // KTU-TTD PPK
                'tahap_5' => 0, // BERKAS KEMBALI
                'tahap_6' => 0, // OTP PPK
                'tahap_7' => 0, // KE SPM
                'sp2d'    => 0, // KET SP2D
            ];

            $catatanMap = SppCatatan::where('tahun', $year)->get()->keyBy('no_spp_key');
            $salinan = SppRecord::where('tahun', $year)
                ->get(['id', 'no_spp_key', 'pengaturan_pajak'])->keyBy('no_spp_key');
            $tabId = $this->sheetsService->loadedTabId($year);

            foreach ($rows as $rowIdx => $row) {
                $rows[$rowIdx]['_key'] = SppKey::of($row);
                $rows[$rowIdx]['_sidik'] = SppKey::sidik($row);
                $kunci = SppRecord::keyOf($rows[$rowIdx]['_key']);
                $catatan = $catatanMap->get($kunci);
                // Abaikan tarif yang tidak cocok lagi setelah nominal di sheet diubah.
                $record = $salinan->get($kunci);
                $rows[$rowIdx]['_spp_id'] = $record?->id;
                $pilihan = $record?->pengaturan_pajak;
                $rows[$rowIdx]['_versi'] = SppKey::versi($year, $tabId, $rows[$rowIdx]['_sidik'], $catatan?->catatan, $pilihan);
                if ($pilihan && !PajakSpp::errors($row, $pilihan)) {
                    $rows[$rowIdx]['_pajak'] = $pilihan;
                }
                $rows[$rowIdx]['_catatan'] = $catatan?->catatan;
                $rows[$rowIdx]['_catatan_oleh'] = $catatan?->user_name;
                $rows[$rowIdx]['_catatan_waktu'] = $catatan?->updated_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i');

                $ketUpper = strtoupper(trim((string) ($row['ket'] ?? '')));
                $isSP2D = $ketUpper === 'SP2D';
                $isDitolak = $ketUpper === 'DITOLAK';

                $nilaiKontrak = $this->parseCurrency($row['nilai_kontrak'] ?? 0);
                $nilaiTagihan = $this->parseCurrency($row['nilai_tagihan'] ?? 0);
                $sisaKontrak  = $this->parseCurrency($row['sisa_kontrak'] ?? 0);
                $nilaiSp2d    = $this->resolveSp2dAmount($row, $isSP2D);

                foreach (['nilai_kontrak', 'nilai_tagihan', 'nilai_sp2d'] as $field) {
                    $raw = trim((string) ($row[$field] ?? ''));
                    if ($raw !== '' && !preg_match('/^(?:rp\.?\s*)?-$/i', $raw) && Rupiah::parse($raw) === null) {
                        $nominalBermasalah[] = (int) ($row['_row_index'] ?? 0);
                        break;
                    }
                }
                if ($isSP2D) {
                    $goalCount++;
                    $totalNilaiSp2d += $nilaiSp2d;
                    if ($nilaiSp2d <= 0) {
                        $sp2dTanpaNilai++;
                    }
                } elseif ($isDitolak) {
                    $ditolakCount++;
                } else {
                    $inProcessCount++;
                }

                $totalKontrakPerBaris += $nilaiKontrak;
                $totalNilaiTagihan += $nilaiTagihan;

                // Kelompokkan akumulasi nilai kontrak & SP2D per perusahaan (PT / Supplier)
                $rawSupplier = trim((string) ($row['nama_supplier'] ?? ''));
                $displaySupplier = $rawSupplier !== ''
                    ? (preg_replace('/\s+/', ' ', $rawSupplier) ?? $rawSupplier)
                    : 'Tanpa Nama Perusahaan';
                // Variasi penulisan PT yang sama ("PT. RUTAN", "RUTAN") dihitung sebagai satu perusahaan
                $groupKey = NamaPt::kunci($displaySupplier);
                $barisPerPt[$groupKey][] = $rowIdx;
                $variasiPt[$groupKey][$displaySupplier] = ($variasiPt[$groupKey][$displaySupplier] ?? 0) + 1;

                if (!isset($ptGroups[$groupKey])) {
                    $kontrakPerPt[$groupKey] = new RekapKontrak();
                    $ptGroups[$groupKey] = [
                        'nama_supplier'       => $displaySupplier,
                        'total_berkas'        => 0,
                        'sp2d_count'          => 0,
                        'proses_count'        => 0,
                        'ditolak_count'       => 0,
                        'total_nilai_kontrak' => 0.0,
                        'total_nilai_tagihan' => 0.0,
                        'total_nilai_sp2d'    => 0.0,
                        'items'               => [],
                    ];
                }

                $ptGroups[$groupKey]['total_berkas']++;
                if ($isSP2D) {
                    $ptGroups[$groupKey]['sp2d_count']++;
                } elseif ($isDitolak) {
                    $ptGroups[$groupKey]['ditolak_count']++;
                } else {
                    $ptGroups[$groupKey]['proses_count']++;
                }
                $kontrakPerPt[$groupKey]->tambah($row, $nilaiKontrak, $nilaiTagihan, $sisaKontrak);
                $ptGroups[$groupKey]['total_nilai_tagihan'] += $nilaiTagihan;
                $ptGroups[$groupKey]['total_nilai_sp2d']    += $nilaiSp2d;
                $ptGroups[$groupKey]['items'][] = [
                    'no_spp'           => (string) ($row['no_spp'] ?? ''),
                    'key'              => $rows[$rowIdx]['_key'],
                    'baris'            => (int) ($row['_row_index'] ?? 0),
                    'sidik'            => $rows[$rowIdx]['_sidik'],
                    'nomor_kontrak'    => (string) ($row['nomor_kontrak'] ?? ''),
                    'jenis_alat'       => (string) ($row['jenis_alat'] ?? ''),
                    'no_sp2d'          => (string) ($row['no_sp2d'] ?? ''),
                    'tgl_sp2d'         => (string) ($row['tgl_sp2d'] ?? ''),
                    'ket'              => (string) ($row['ket'] ?? ''),
                    'is_sp2d'          => $isSP2D,
                    'is_ditolak'       => $isDitolak,
                    'nilai_kontrak'    => $nilaiKontrak,
                    'nilai_kontrak_rp' => $this->formatRupiah($nilaiKontrak),
                    'nilai_sp2d'       => $nilaiSp2d,
                    'nilai_sp2d_rp'    => $this->formatRupiah($nilaiSp2d),
                ];

                $activeStage = $this->resolvePipelineStage($row, $isSP2D, $isDitolak);
                if ($activeStage !== null) {
                    $pipelineCounts[$activeStage]++;
                }

                // Info tambahan untuk tabel: tahap aktif & penanda berkas tertahan
                $daysInStage = $this->daysInStage($row, $activeStage);
                $isTertahan = $daysInStage !== null && $daysInStage > $batasTertahan;
                if ($isTertahan) {
                    $tertahanCount++;
                }
                $rows[$rowIdx]['_tahap_aktif'] = $activeStage;
                $rows[$rowIdx]['_hari_di_tahap'] = $daysInStage;
                $rows[$rowIdx]['_tertahan'] = $isTertahan;
                // Kolom yang masih harus disusulkan; berkas SP2D/ditolak sudah selesai, tidak perlu diingatkan
                $rows[$rowIdx]['_belum_lengkap'] = ($isSP2D || $isDitolak) ? [] : array_values(SppRules::belumLengkap($row));
            }

            $namaResmi = NamaPt::daftarResmi();
            foreach ($ptGroups as $groupKey => $pt) {
                $kontrak = $kontrakPerPt[$groupKey]->ringkasan();
                $ptGroups[$groupKey]['total_nilai_kontrak'] = $kontrak['total'];
                $ptGroups[$groupKey]['kontrak_berbeda'] = $kontrak['berbeda'];
                $ptGroups[$groupKey]['kontrak_melebihi'] = $kontrak['melebihi'];
                $totalNilaiKontrak += $kontrak['total'];
                $totalSisaKontrak += $kontrak['sisa'];
                $kontrakBerulang += $kontrak['berulang'];
                $kontrakBerbeda += $kontrak['berbeda'];
                $kontrakMelebihi += $kontrak['melebihi'];
                $nama = NamaPt::tampil((string) $groupKey, $variasiPt[$groupKey], $namaResmi);
                $ptGroups[$groupKey]['nama_supplier'] = $nama;
                foreach ($barisPerPt[$groupKey] as $i) {
                    $rows[$i]['_nama_pt'] = $nama;
                }
            }

            // Berkas dengan kunci (NO SPP / nomor BA) yang sama di lebih dari satu baris
            $barisPerKunci = [];
            $jumlahKunci = [];
            foreach ($rows as $rowIdx => $row) {
                if ($row['_key'] !== '') {
                    // Peringatan mengikuti validasi input. Catatan tetap milik kunci asli.
                    $key = SppRecord::keyOf($row['_key']);
                    $jumlahKunci[$key] = ($jumlahKunci[$key] ?? 0) + 1;
                    $no = SppKey::normalNoSpp($row['no_spp'] ?? '');
                    $barisPerKunci[$no !== '' ? 'spp:'.$no : $key][] = $rowIdx;
                }
            }
            $dobel = [];
            foreach ($barisPerKunci as $idxList) {
                if (count($idxList) < 2) {
                    continue;
                }
                $baris = array_map(fn ($i) => (int) ($rows[$i]['_row_index'] ?? 0), $idxList);
                foreach ($idxList as $i) {
                    $rows[$i]['_dobel_baris'] = $baris;
                    $rows[$i]['_spp_id'] = null;
                    unset($rows[$i]['_pajak']);
                    if ($jumlahKunci[SppRecord::keyOf($rows[$i]['_key'])] > 1) {
                        $rows[$i]['_catatan'] = null;
                        $rows[$i]['_catatan_oleh'] = null;
                        $rows[$i]['_catatan_waktu'] = null;
                        $rows[$i]['_catatan_ambigu'] = true;
                    }
                }
                $dobel[] = ['key' => $rows[$idxList[0]]['_key'], 'baris' => $baris];
            }

            $goalPct = $total > 0 ? round(($goalCount / $total) * 100, 1) : 0;
            $realisasiSp2dPct = $totalNilaiKontrak > 0 ? round(($totalNilaiSp2d / $totalNilaiKontrak) * 100, 1) : 0.0;

            $rekapPt = array_values(array_map(function (array $pt) use ($totalNilaiSp2d) {
                $pt['total_nilai_kontrak_rp'] = $this->formatRupiah($pt['total_nilai_kontrak']);
                $pt['total_nilai_tagihan_rp'] = $this->formatRupiah($pt['total_nilai_tagihan']);
                $pt['total_nilai_sp2d_rp']    = $this->formatRupiah($pt['total_nilai_sp2d']);
                $pt['share_sp2d_pct']         = $totalNilaiSp2d > 0
                    ? round(($pt['total_nilai_sp2d'] / $totalNilaiSp2d) * 100, 1)
                    : 0.0;
                $pt['realisasi_kontrak_pct']  = $pt['total_nilai_kontrak'] > 0
                    ? round(($pt['total_nilai_sp2d'] / $pt['total_nilai_kontrak']) * 100, 1)
                    : 0.0;
                return $pt;
            }, $ptGroups));

            usort($rekapPt, function (array $a, array $b) {
                $cmpSp2d = $b['total_nilai_sp2d'] <=> $a['total_nilai_sp2d'];
                if ($cmpSp2d !== 0) {
                    return $cmpSp2d;
                }
                $cmpKontrak = $b['total_nilai_kontrak'] <=> $a['total_nilai_kontrak'];
                if ($cmpKontrak !== 0) {
                    return $cmpKontrak;
                }
                return strcasecmp($a['nama_supplier'], $b['nama_supplier']);
            });

            $totalPt = count($rekapPt);
            $totalPtSp2d = count(array_filter($rekapPt, fn (array $pt) => $pt['sp2d_count'] > 0));

            return response()->json([
                'success' => true,
                'year'    => $year,
                'sheet_id' => $tabId,
                'years' => array_values(array_filter(array_column($this->sheetsService->loadedTabs(), 'title'),
                    static fn ($title) => preg_match('/^\d{4}$/D', $title))),
                'total'   => $total,
                'metrics' => [
                    'total_berkas'        => $total,
                    'goal_count'          => $goalCount,
                    'in_process_count'    => $inProcessCount,
                    'ditolak_count'       => $ditolakCount,
                    'tertahan_count'      => $tertahanCount,
                    'batas_tertahan_hari' => $batasTertahan,
                    'goal_pct'            => $goalPct,
                    'total_nilai_kontrak' => $totalNilaiKontrak,
                    'total_nilai_kontrak_rp' => $this->formatRupiah($totalNilaiKontrak),
                    'kontrak_berulang'       => $kontrakBerulang,
                    'kontrak_berbeda'        => $kontrakBerbeda,
                    'kontrak_melebihi'       => $kontrakMelebihi,
                    'kontrak_per_baris_rp'   => $this->formatRupiah($totalKontrakPerBaris),
                    'realisasi_per_baris_pct' => $totalKontrakPerBaris > 0
                        ? round($totalNilaiSp2d / $totalKontrakPerBaris * 100, 1) : 0.0,
                    'total_nilai_tagihan' => $totalNilaiTagihan,
                    'total_nilai_tagihan_rp' => $this->formatRupiah($totalNilaiTagihan),
                    'total_sisa_kontrak'  => $totalSisaKontrak,
                    'total_sisa_kontrak_rp'  => $this->formatRupiah($totalSisaKontrak),
                    'total_nilai_sp2d'    => $totalNilaiSp2d,
                    'total_nilai_sp2d_rp'    => $this->formatRupiah($totalNilaiSp2d),
                    'sp2d_tanpa_nilai'       => $sp2dTanpaNilai,
                    'baris_nominal_invalid'  => $nominalBermasalah,
                    'realisasi_sp2d_pct'  => $realisasiSp2dPct,
                    'total_pt'            => $totalPt,
                    'total_pt_sp2d'       => $totalPtSp2d,
                    'rekap_sp2d_pt'       => $rekapPt,
                    'pipeline_counts'     => $pipelineCounts,
                    'dobel'               => $dobel,
                ],
                'data' => $rows,
            ]);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal mengambil data SPP', $e);
        }
    }

    /**
     * GET /api/spp/{no_spp}
     * Detail 1 dokumen
     */
    public function getSPP(string $no_spp, Request $request): JsonResponse
    {
        $year = (string) $request->query('year', '2026');

        try {
            $no_spp = SppKey::fromParam($no_spp);
            $rows = $this->syncService->fetchAndSync($year);

            foreach ($rows as $row) {
                if (SppKey::matches($row, $no_spp)) {
                    $row['_sidik'] = SppKey::sidik($row);
                    $row['_versi'] = $this->versiTerkini($year, $no_spp, $row['_sidik']);
                    return response()->json([
                        'success' => true,
                        'data'    => $row,
                    ]);
                }
            }

            return response()->json([
                'success' => false,
                'message' => "Berkas dengan NO SPP {$no_spp} tidak ditemukan pada tahun {$year}.",
            ], 404);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal mengambil detail SPP', $e);
        }
    }

    /**
     * POST /api/spp
     * Tambah data baris SPP baru
     */
    public function createSPP(StoreSPPRequest $request): JsonResponse
    {
        $year = (string) ($request->input('year') ?? '2026');
        $data = $request->validated();
        $pajak = $data['pajak'] ?? null;
        unset($data['pajak'], $data['sp2d_otomatis']);
        if ($errors = PajakSpp::errors($data, $pajak, $request->boolean('sp2d_otomatis'))) {
            return SppRules::response($errors);
        }
        // Kunci berkas: NO SPP, atau No BAP/BAST/BAPP bila NO SPP belum ada
        $noSpp = SppKey::of($data);

        try {
            $rows = $this->syncService->fetchAndSync($year, $request->header('X-SPP-Tab'));
            if ($conflict = $this->keyConflict($year, $noSpp, $rows)) {
                return $this->keyConflictResponse($conflict, $noSpp);
            }
            if ($sama = $this->berkasMenungguNoSpp($data, $rows)) {
                return SppRules::response([$sama[0] => $sama[1]]);
            }

            if ($this->ditolakTanpaCatatan($request, null)) {
                return $this->ditolakResponse();
            }

            if ($errors = SppRules::crossFieldErrors($data)) {
                return SppRules::response($errors);
            }

            if ($konfirmasi = $this->konfirmasiPembayaran($request, $data, $rows)) {
                return $konfirmasi;
            }

            // Berkas yang diinput pasti sudah masuk: tanggal masuk berkas kosong = tanggal hari ini (WIB),
            // supaya berkas baru langsung tercatat di tahap 1 pipeline
            if (trim((string) ($data['tgl_masuk_berkas'] ?? '')) === '') {
                $data['tgl_masuk_berkas'] = now('Asia/Jakarta')->toDateString();
            }
            $this->syncService->writeWithNewKey($year, $noSpp, fn () => $this->sheetsService->addRow($year, $data));
            if ($request->filled('catatan')) {
                $this->saveCatatan($year, $noSpp, $request->input('catatan'));
            }

            $this->syncService->recordWebChange(
                $year, 'spp_create', $noSpp, null, $this->rereadRow($year, $noSpp),
                "Menambah berkas SPP '{$noSpp}'", pajak: $pajak
            );

            $message = "Berkas SPP '{$noSpp}' berhasil ditambahkan ke Google Sheets.";
            if ($kosong = SppRules::belumLengkap($data)) {
                $message .= ' Masih perlu dilengkapi: ' . implode(', ', $kosong) . '.';
            }

            return response()->json(['success' => true, 'message' => $message], 201);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal menambah data SPP', $e);
        }
    }

    /**
     * PUT /api/spp/{no_spp}
     * Update data baris berkas SPP
     */
    public function updateSPP(string $no_spp, StoreSPPRequest $request): JsonResponse
    {
        $data = $request->validated();
        $pajak = $data['pajak'] ?? null;
        unset($data['pajak'], $data['sp2d_otomatis']);
        $year = (string) ($request->input('year') ?? $request->query('year', '2026'));
        $no_spp = SppKey::fromParam($no_spp);

        try {
            // Sinkron dulu agar edit langsung di spreadsheet sebelumnya tercatat terpisah
            $allRows = $this->syncService->fetchAndSync($year, $request->header('X-SPP-Tab'));
            $berkas = $this->resolveBerkas($request, $year, $allRows, $no_spp);
            if ($berkas instanceof JsonResponse) {
                return $berkas;
            }
            $oldRow = $berkas['row'];
            $no_spp = $berkas['key'];
            $lewatBaris = $berkas['lewat_baris'];

            // Kunci setelah disimpan (mis. berkas BAP yang kini diberi NO SPP): harus ada & tidak dobel
            $newNoSpp = SppKey::of(array_merge($oldRow, array_intersect_key($data, array_flip(GoogleSheetsService::FIELD_KEYS))));
            if ($newNoSpp === '') {
                $msg = 'Berkas harus punya NO SPP, atau No BAP / BAST / BAPP bila NO SPP belum ada.';

                return response()->json(['success' => false, 'message' => $msg, 'errors' => ['no_spp' => [$msg]]], 422);
            }
            if (SppRecord::keyOf($newNoSpp) !== SppRecord::keyOf($no_spp)
                && ($conflict = $this->keyConflict(
                    $year, $newNoSpp, $allRows,
                    $lewatBaris ? null : $no_spp,
                    $lewatBaris ? $berkas['baris'] : null
                ))) {
                return $this->keyConflictResponse($conflict, $newNoSpp);
            }

            if ($berkas['dobel'] && $request->has('catatan')
                && SppRecord::keyOf($newNoSpp) === SppRecord::keyOf($no_spp)) {
                return SppRules::response(['catatan' => 'Perbaiki nomor berkas yang dobel sebelum mengubah catatan.']);
            }
            $existingCatatan = $no_spp !== '' && !$berkas['dobel'] ? SppCatatan::findFor($year, $no_spp) : null;
            if ($this->ditolakTanpaCatatan($request, $existingCatatan?->catatan, $oldRow['ket'] ?? null)) {
                return $this->ditolakResponse();
            }

            // Aturan antar-kolom: data lama + yang dikirim, hanya aturan yang kolomnya ikut diubah
            $changed = array_values(array_intersect(array_keys($data), GoogleSheetsService::FIELD_KEYS));
            $effective = array_merge($oldRow ?? [], array_intersect_key($data, array_flip($changed)));
            if ($errors = PajakSpp::errors($effective, $pajak, $request->boolean('sp2d_otomatis'), $changed)) {
                return SppRules::response($errors);
            }
            if ($errors = SppRules::crossFieldErrors($effective, $changed)) {
                return SppRules::response($errors);
            }
            if ($konfirmasi = $this->konfirmasiPembayaran($request, $effective, $allRows, $berkas['baris'], $changed)) {
                return $konfirmasi;
            }

            $keyChanged = SppRecord::keyOf($newNoSpp) !== SppRecord::keyOf($no_spp);
            $write = fn () => $this->sheetsService->updateRowByNoSpp($year, $no_spp, $data, $berkas['baris'], $berkas['sidik']);
            if ($keyChanged) {
                $this->syncService->writeWithNewKey($year, $newNoSpp, $write);
            } else {
                $write();
            }

            // Kunci berkas berubah lewat web (NO SPP diganti / baru diisi): catatan ikut pindah.
            // Berkas dobel tidak: catatannya tetap milik baris kembaran yang masih memakai nomor lama.
            if ($existingCatatan && !$berkas['dobel'] && $keyChanged) {
                $existingCatatan->update(['no_spp' => mb_substr($newNoSpp, 0, 191), 'no_spp_key' => SppRecord::keyOf($newNoSpp)]);
            }
            if ($request->has('catatan')) {
                $this->saveCatatan($year, $newNoSpp, $request->input('catatan'));
            }
            [$newRow, $rowsAfter] = $this->sesudahDitulis($year, $berkas, $newNoSpp);
            // Penulisan sudah berhasil. Jika pembacaan ulang gagal, simpan koreksi berkas
            // unik pada ID yang sama agar sinkronisasi berikutnya tidak melepas lampirannya.
            $sementara = $newRow === null && $no_spp !== '' && !$berkas['dobel'];
            $deskripsi = $no_spp === '' ? "Mengubah berkas SPP di {$berkas['label']} (kini '{$newNoSpp}')" : "Mengubah berkas SPP '{$newNoSpp}'";
            $this->syncService->recordWebChange(
                $year, 'spp_update', $berkas['label'], $oldRow, $sementara ? $effective : $newRow,
                $deskripsi.($sementara ? ' (menunggu konfirmasi baca ulang)' : ''), $rowsAfter, $pajak
            );

            return response()->json([
                'success' => true,
                'sidik_tersimpan' => $newRow ? SppKey::sidik($newRow) : null,
                'message' => $newRow ? "Berkas SPP '{$berkas['label']}' berhasil diperbarui."
                    : 'Perubahan tersimpan di spreadsheet. Pembacaan ulang tertunda, periksa setelah sinkronisasi.',
            ]);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal memperbarui SPP', $e);
        }
    }

    /**
     * POST /api/spp/milestone
     * Update kilat tanggal satu tahap alur / tandai SP2D
     */
    public function updateMilestone(Request $request): JsonResponse
    {
        $request->validate([
            // Berkas tanpa kunci unik dikirim lewat nomor baris + sidik jari, tanpa no_spp
            'no_spp'      => 'nullable|string|required_without:baris',
            'baris'       => 'nullable|integer|min:2',
            'sidik'       => 'nullable|string|required_with:baris',
            'stage'       => 'required|string|in:tgl_masuk_berkas,cek_kelengkapan,buat_spp,ktu_ttd_ppk,berkas_kembali,otp_ppk,ke_spm,sp2d',
            'date'        => 'nullable|string',
            'is_sp2d'     => 'nullable|boolean',
            'sp2d_otomatis' => 'sometimes|boolean',
            'year'        => 'nullable|string',
            'no_sp2d'     => ['nullable', 'string', Rule::requiredIf(fn () => $request->boolean('is_sp2d'))],
            'tgl_sp2d'    => ['nullable', 'string', Rule::requiredIf(fn () => $request->boolean('is_sp2d'))],
            'nilai_sp2d'  => ['nullable', 'string', Rule::requiredIf(fn () => $request->boolean('is_sp2d')), 'regex:' . StoreSPPRequest::CURRENCY_PATTERN],
        ], [
            'no_sp2d.required'   => 'Nomor SP2D wajib diisi untuk menandai SP2D terbit.',
            'tgl_sp2d.required'  => 'Tanggal SP2D wajib diisi untuk menandai SP2D terbit.',
            'nilai_sp2d.required' => 'Nilai SP2D wajib diisi untuk menandai SP2D terbit.',
            'nilai_sp2d.regex'   => 'Nilai SP2D harus berupa angka, mis. Rp 1.500.000.',
        ]);

        $year = (string) ($request->input('year') ?? '2026');
        $noSpp = (string) ($request->input('no_spp') ?? '');
        $stage = (string) $request->input('stage');
        $date = (string) ($request->input('date') ?? '');
        $isSP2D = $request->boolean('is_sp2d');
        if (($stage === 'sp2d') !== $isSP2D) {
            return SppRules::response(['is_sp2d' => 'Penanda SP2D harus sesuai dengan tahap penerbitan SP2D.']);
        }

        $extraSp2d = [
            'no_sp2d'    => $request->input('no_sp2d'),
            'tgl_sp2d'   => $request->input('tgl_sp2d'),
            'nilai_sp2d' => $request->input('nilai_sp2d'),
        ];

        try {
            $allRows = $this->syncService->fetchAndSync($year, $request->header('X-SPP-Tab'));
            $berkas = $this->resolveBerkas($request, $year, $allRows, $noSpp);
            if ($berkas instanceof JsonResponse) {
                return $berkas;
            }
            $oldRow = $berkas['row'];
            $noSpp = $berkas['key'];
            $label = $berkas['label'];

            if ($noSpp === '') {
                return SppRules::response(['no_spp' => 'Lengkapi NO SPP atau nomor BA lewat Ubah sebelum menyimpan tahapan.']);
            }
            if ($isSP2D) {
                if (strtoupper(trim((string) ($oldRow['ket'] ?? ''))) === 'SP2D') {
                    return $this->barisBerubahResponse();
                }
                if (strtoupper(trim((string) ($oldRow['ket'] ?? ''))) === 'DITOLAK') {
                    return SppRules::response(['ket' => 'Perbaiki berkas yang ditolak lewat Ubah sebelum menerbitkan SP2D.']);
                }
                $effective = array_merge($oldRow, $extraSp2d, ['ket' => 'SP2D']);
                if ($errors = PajakSpp::errors($effective, null, $request->boolean('sp2d_otomatis'))) {
                    return SppRules::response($errors);
                }
                if ($errors = SppRules::crossFieldErrors($effective, ['ket', 'no_sp2d', 'tgl_sp2d', 'nilai_sp2d'])) {
                    return SppRules::response($errors);
                }
                if ($konfirmasi = $this->konfirmasiPembayaran($request, $effective, $allRows, $berkas['baris'], ['ket', 'no_sp2d'])) {
                    return $konfirmasi;
                }
            }

            $this->sheetsService->updateMilestone($year, $noSpp, $stage, $date, $isSP2D, $extraSp2d, $berkas['baris'], $berkas['sidik']);

            $stageLabel = $stage === 'sp2d' ? 'SP2D' : SppSyncService::fieldLabel($stage);
            $logDescription = match (true) {
                $isSP2D      => "Menandai berkas SPP '{$label}' SP2D Terbit",
                $date === '' => "Membatalkan tahap {$stageLabel} berkas SPP '{$label}'",
                default      => "Menyelesaikan tahap {$stageLabel} berkas SPP '{$label}'",
            };
            [$newRow, $rowsAfter] = $this->sesudahDitulis($year, $berkas, $noSpp);
            $this->syncService->recordWebChange(
                $year, 'spp_milestone', $label, $oldRow, $newRow, $logDescription, $rowsAfter
            );

            $message = "Tahapan berkas '{$label}' berhasil diperbarui.";
            if ($isSP2D) {
                $message = "Berkas '{$label}' berhasil ditandai SP2D Terbit.";
            } elseif ($date === '') {
                $message = "Tahapan berkas '{$label}' berhasil dibatalkan.";
            }

            return response()->json([
                'success' => true,
                'sidik_tersimpan' => $newRow ? SppKey::sidik($newRow) : null,
                'message' => $message,
            ]);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal memperbarui tahapan', $e);
        }
    }

    /**
     * DELETE /api/spp/{no_spp}
     * Hapus baris berkas SPP
     */
    public function deleteSPP(string $no_spp, Request $request): JsonResponse
    {
        $year = (string) ($request->input('year') ?? $request->query('year', '2026'));
        $no_spp = SppKey::fromParam($no_spp);

        try {
            $allRows = $this->syncService->fetchAndSync($year, $request->header('X-SPP-Tab'));
            $berkas = $this->resolveBerkas($request, $year, $allRows, $no_spp);
            if ($berkas instanceof JsonResponse) {
                return $berkas;
            }
            $oldRow = $berkas['row'];
            $no_spp = $berkas['key'];

            $this->sheetsService->deleteRowByNoSpp($year, $no_spp, $berkas['baris'], $berkas['sidik']);
            // Catatan berkas dobel tetap disimpan: baris kembarannya masih memakai nomor yang sama
            if ($no_spp !== '' && !$berkas['dobel']) {
                SppCatatan::where('tahun', $year)->where('no_spp_key', SppRecord::keyOf($no_spp))->delete();
            }

            [, $rowsAfter] = $this->sesudahDitulis($year, $berkas, $no_spp, true);
            $this->syncService->recordWebChange(
                $year, 'spp_delete', $berkas['label'], $oldRow, null,
                $no_spp === ''
                    ? "Menghapus berkas SPP di {$berkas['label']} (" . (trim((string) ($oldRow['nama_supplier'] ?? '')) ?: 'tanpa nama PT') . ')'
                    : "Menghapus berkas SPP '{$no_spp}'" . ($berkas['dobel'] ? " (baris {$berkas['baris']} dari nomor yang dobel)" : ''),
                $rowsAfter
            );

            return response()->json([
                'success' => true,
                'message' => "Berkas SPP '{$berkas['label']}' berhasil dihapus dari sheet {$year}.",
            ]);
        } catch (YearSheetNotFoundException $e) {
            return $e->render();
        } catch (Exception $e) {
            return $this->sheetsErrorResponse('Gagal menghapus berkas SPP', $e);
        }
    }
}
