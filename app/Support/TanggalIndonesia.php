<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Membaca tanggal dari Google Sheets yang formatnya campur:
 * "23/04/2026", "17/05/26", "17-05-26", "2026-12-03", "4 Mei 2026", "08 Juni 2026", "4 Agt 2026",
 * "21, Sep 2026", "22, Sep 2026  084849" (ada jam), "21sept 2026", "03-Des-2026", "16-Apr-26".
 * Logika yang sama ada di formatDateForInput() pada public/js/dashboard.js.
 */
class TanggalIndonesia
{
    protected const BULAN = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'february' => 2, 'peb' => 2, 'pebruari' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'agt' => 8, 'ags' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'nop' => 11, 'nopember' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    public static function parse(?string $value): ?CarbonImmutable
    {
        $text = self::normalize((string) $value);
        if ($text === '') {
            return null;
        }

        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $text, $m)) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4}|\d{2})$/', $text, $m)) {
            $bulan = (int) $m[2];
        } elseif (preg_match('/^(\d{1,2})[\s\-.]*([a-z]+)\.?[\s\-.]*(\d{4}|\d{2})$/iu', $text, $m)) {
            $bulan = self::BULAN[mb_strtolower($m[2])] ?? null;
        } else {
            return null;
        }

        $tahun = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

        return $bulan ? self::make($tahun, $bulan, (int) $m[1]) : null;
    }

    /**
     * Rapikan isian sheet sebelum dibaca: buang tanda di depan ("-08 Desember 2026"), jam di belakang
     * ("22, Sep 2026  084849", "29/09/2026 13:45"), dan koma ("21, Sep 2026").
     */
    protected static function normalize(string $value): string
    {
        $text = trim(ltrim(trim($value), "-–.,' "));
        $text = (string) preg_replace('/^(.*?\d{2,4})[\s,]+\d{1,2}[:.]?\d{2}(?:[:.]?\d{2})?$/u', '$1', $text);
        $text = str_replace(',', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    protected static function make(int $tahun, int $bulan, int $hari): ?CarbonImmutable
    {
        if (! checkdate($bulan, $hari, $tahun)) {
            return null;
        }

        return CarbonImmutable::create($tahun, $bulan, $hari, 0, 0, 0, 'Asia/Jakarta');
    }
}
