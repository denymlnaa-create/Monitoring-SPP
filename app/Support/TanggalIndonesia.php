<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Membaca tanggal dari Google Sheets yang formatnya campur:
 * "23/04/2026", "23-04-2026", "2026-12-03", "4 Mei 2026", "08 Juni 2026", "4 Agt 2026".
 */
class TanggalIndonesia
{
    protected const BULAN = [
        'jan' => 1, 'januari' => 1,
        'feb' => 2, 'februari' => 2, 'pebruari' => 2,
        'mar' => 3, 'maret' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5,
        'jun' => 6, 'juni' => 6,
        'jul' => 7, 'juli' => 7,
        'agu' => 8, 'agt' => 8, 'ags' => 8, 'agustus' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10,
        'nov' => 11, 'nopember' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12,
    ];

    public static function parse(?string $value): ?CarbonImmutable
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $text, $m)) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $text, $m)) {
            return self::make((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2})\s+([a-z]+)\.?\s+(\d{4})$/iu', $text, $m)) {
            $bulan = self::BULAN[mb_strtolower($m[2])] ?? null;

            return $bulan ? self::make((int) $m[3], $bulan, (int) $m[1]) : null;
        }

        return null;
    }

    protected static function make(int $tahun, int $bulan, int $hari): ?CarbonImmutable
    {
        if (! checkdate($bulan, $hari, $tahun)) {
            return null;
        }

        return CarbonImmutable::create($tahun, $bulan, $hari, 0, 0, 0, 'Asia/Jakarta');
    }
}
