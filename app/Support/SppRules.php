<?php

namespace App\Support;

use App\Services\GoogleSheetsService;
use Carbon\CarbonImmutable;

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

    public static function nomorKosong(string $nomor): bool
    {
        return preg_match('~^(?:[-–—\s]*|n\s*/\s*a)$~iu', trim($nomor)) === 1;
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

        // Pengenal pertama yang terisi akan menjadi kunci, termasuk saat NO SPP dikosongkan.
        $nomor = ['no_spp' => 'NO SPP', 'no_bap' => 'No BAP', 'no_bast' => 'No BAST', 'no_bapp' => 'No BAPP'];
        if ($touches(array_keys($nomor))) {
            foreach ($nomor as $field => $label) {
                if ($get($field) === '') {
                    continue;
                }
                if (self::nomorKosong($get($field))) {
                    $errors[$field] = "Isi {$label} dengan nomor sebenarnya atau kosongkan kolom ini.";
                }
                break;
            }
        }

        // Nilai tagihan tidak boleh melebihi nilai kontrak
        if ($touches(['nilai_kontrak', 'nilai_tagihan'])
            && $get('nilai_kontrak') !== '' && $get('nilai_tagihan') !== ''
            && $money('nilai_tagihan') > $money('nilai_kontrak')) {
            $errors['nilai_tagihan'] = 'Nilai tagihan tidak boleh melebihi nilai kontrak.';
        }

        // Status SP2D wajib disertai nomor, tanggal, dan nilai SP2D
        $isSp2d = strtoupper($get('ket')) === 'SP2D';
        if (strtoupper($get('ket')) === 'DITOLAK' && $touches(['ket', 'no_sp2d', 'tgl_sp2d', 'nilai_sp2d'])) {
            foreach (['no_sp2d', 'tgl_sp2d', 'nilai_sp2d'] as $field) {
                if ($get($field) !== '') {
                    $errors[$field] = 'Berkas Ditolak masih berisi data SP2D. Periksa status atau kosongkan nomor, tanggal, dan nilai SP2D.';
                    break;
                }
            }
        }
        if ($isSp2d && $touches(['ket', 'no_sp2d', 'tgl_sp2d', 'nilai_sp2d'])) {
            if (self::nomorKosong($get('no_sp2d'))) {
                $errors['no_sp2d'] = 'Nomor SP2D wajib diisi dan tidak boleh hanya berupa tanda hubung atau N/A.';
            }
            if (!self::parseDate($get('tgl_sp2d'))) {
                $errors['tgl_sp2d'] = 'Status SP2D wajib disertai Tanggal SP2D yang valid.';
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
            if ($touches(['tgl_mulai']) && $get('tgl_mulai') !== '' && !$mulai) {
                $errors['tgl_mulai'] = 'Tanggal mulai kontrak tidak valid.';
            }
            if ($touches(['tgl_selesai']) && $get('tgl_selesai') !== '' && !$selesai) {
                $errors['tgl_selesai'] = 'Tanggal selesai kontrak tidak valid.';
            }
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
    public static function parseDate(string $value): ?CarbonImmutable
    {
        return TanggalIndonesia::parse($value);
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
