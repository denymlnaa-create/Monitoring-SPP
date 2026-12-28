<?php

namespace App\Support;

use App\Services\GoogleSheetsService;
use Carbon\Carbon;

/**
 * Aturan antar-kolom berkas SPP (mis. tagihan ≤ kontrak, status SP2D wajib disertai data SP2D).
 *
 * Saat edit, $row adalah gabungan data lama di sheet + kolom yang dikirim, dan sebuah aturan
 * hanya dicek bila salah satu kolomnya ikut diubah. Jadi data lama yang memang belum lengkap
 * tidak menghalangi perubahan kolom lain.
 */
class SppRules
{
    /** Boleh kosong saat input awal dan dilengkapi kemudian, tapi wajib terisi sebelum berkas ditandai SP2D. */
    public const KOLOM_MENYUSUL = [
        'nilai_kontrak' => 'Nilai kontrak',
        'nilai_tagihan' => 'Nilai tagihan',
        'jenis_alat'    => 'Jenis alat',
        'unit'          => 'Jumlah unit',
        'uraian'        => 'Uraian pembayaran',
    ];

    private const BULAN = [
        'jan' => 1, 'januari' => 1, 'feb' => 2, 'februari' => 2, 'mar' => 3, 'maret' => 3,
        'apr' => 4, 'april' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'juni' => 6,
        'jul' => 7, 'juli' => 7, 'agu' => 8, 'agt' => 8, 'agustus' => 8, 'aug' => 8,
        'sep' => 9, 'september' => 9, 'okt' => 10, 'oktober' => 10, 'oct' => 10,
        'nov' => 11, 'november' => 11, 'des' => 12, 'desember' => 12, 'dec' => 12,
    ];

    /**
     * Kolom menyusul yang masih kosong ("-" dan "Rp 0" dianggap kosong).
     *
     * @return array<string, string>  field => label
     */
    public static function belumLengkap(array $row): array
    {
        return array_filter(self::KOLOM_MENYUSUL, function (string $label, string $field) use ($row): bool {
            $nilai = trim((string) ($row[$field] ?? ''));
            if ($nilai === '' || $nilai === '-') {
                return true;
            }

            return str_starts_with($field, 'nilai_') && app(GoogleSheetsService::class)->parseCurrency($nilai) <= 0;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, mixed>  $row      Nilai yang berlaku setelah disimpan
     * @param  string[]|null         $changed  Kolom yang diubah; null = berkas baru (cek semua)
     * @return array<string, string>           field => pesan
     */
    public static function crossFieldErrors(array $row, ?array $changed = null): array
    {
        $get = fn (string $k): string => trim((string) ($row[$k] ?? ''));
        $touches = fn (array $keys): bool => $changed === null || array_intersect($keys, $changed) !== [];
        $money = fn (string $k): float => app(GoogleSheetsService::class)->parseCurrency($get($k));
        $errors = [];

        // Nilai tagihan tidak boleh melebihi nilai kontrak
        if ($touches(['nilai_kontrak', 'nilai_tagihan'])
            && $get('nilai_kontrak') !== '' && $get('nilai_tagihan') !== ''
            && $money('nilai_tagihan') > $money('nilai_kontrak')) {
            $errors['nilai_tagihan'] = 'Nilai tagihan tidak boleh melebihi nilai kontrak.';
        }

        // Status SP2D wajib disertai nomor, tanggal, dan nilai SP2D
        $isSp2d = strtoupper($get('ket')) === 'SP2D';
        if ($isSp2d && $touches(['ket', 'no_sp2d', 'tgl_sp2d', 'nilai_sp2d'])) {
            if ($get('no_sp2d') === '') {
                $errors['no_sp2d'] = 'Status SP2D wajib disertai Nomor SP2D.';
            }
            if ($get('tgl_sp2d') === '') {
                $errors['tgl_sp2d'] = 'Status SP2D wajib disertai Tanggal SP2D.';
            }
            if ($get('nilai_sp2d') === '' || $money('nilai_sp2d') <= 0) {
                $errors['nilai_sp2d'] = 'Status SP2D wajib disertai Nilai SP2D lebih dari Rp 0.';
            }
        }

        // Kolom yang boleh menyusul harus sudah lengkap saat berkas ditandai SP2D
        if ($isSp2d) {
            foreach (self::belumLengkap($row) as $field => $label) {
                if ($touches(['ket', $field])) {
                    $errors[$field] ??= "{$label} wajib diisi sebelum berkas ditandai SP2D.";
                }
            }
        }

        // Nilai SP2D tidak boleh melebihi nilai tagihan
        if (!isset($errors['nilai_sp2d']) && $touches(['nilai_sp2d', 'nilai_tagihan'])
            && $get('nilai_sp2d') !== '' && $get('nilai_tagihan') !== ''
            && $money('nilai_sp2d') > $money('nilai_tagihan')) {
            $errors['nilai_sp2d'] = 'Nilai SP2D tidak boleh melebihi nilai tagihan.';
        }

        // Tanggal selesai kontrak tidak boleh sebelum tanggal mulai
        if ($touches(['tgl_mulai', 'tgl_selesai'])) {
            $mulai = self::parseDate($get('tgl_mulai'));
            $selesai = self::parseDate($get('tgl_selesai'));
            if ($mulai && $selesai && $selesai->lt($mulai)) {
                $errors['tgl_selesai'] = 'Tanggal selesai kontrak tidak boleh sebelum tanggal mulai.';
            }
        }

        // Nomor dan tanggal adendum wajib berpasangan
        if ($touches(['nomor_adendum', 'tgl_adendum'])) {
            if ($get('nomor_adendum') !== '' && $get('tgl_adendum') === '') {
                $errors['tgl_adendum'] = 'Tanggal adendum wajib diisi jika ada nomor adendum.';
            } elseif ($get('tgl_adendum') !== '' && $get('nomor_adendum') === '') {
                $errors['nomor_adendum'] = 'Nomor adendum wajib diisi jika ada tanggal adendum.';
            }
        }

        return $errors;
    }

    /**
     * Baca tanggal format web (2026-04-23) maupun format yang ada di sheet
     * (23/04/2026, "04 Mei 2026", "14-Apr-26"). Null bila tidak dikenali.
     */
    public static function parseDate(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\s\-]+([a-z]+)[\s\-]+(\d{2,4})$/i', $value, $m)
            && isset(self::BULAN[strtolower($m[2])])) {
            [$d, $mo, $y] = [(int) $m[1], self::BULAN[strtolower($m[2])], (int) $m[3]];
            if ($y < 100) {
                $y += 2000;
            }
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? Carbon::create($y, $mo, $d)->startOfDay() : null;
    }

    public static function response(array $errors): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => implode(' ', array_values($errors)),
            'errors' => array_map(fn ($m) => [$m], $errors),
        ], 422);
    }
}
