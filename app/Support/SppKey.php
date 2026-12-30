<?php

namespace App\Support;

use App\Models\SppRecord;
use App\Services\GoogleSheetsService;

/**
 * Kunci (pengenal) satu berkas SPP.
 *
 * Urutan: NO SPP → No BAP → No BAST → No BAPP. Berkas yang masih diproses sering belum punya
 * NO SPP (nomor baru ada setelah SPP dibuat), jadi berkas seperti itu dikenali lewat nomor BA,
 * yang dibuat per pembayaran. Nomor kontrak sengaja TIDAK dipakai: satu kontrak bisa punya
 * beberapa termin (beberapa berkas).
 *
 * Bentuk kunci: "00155T" (NO SPP apa adanya) atau "BAP: 03/PPKPSP06/BAP/02/2025".
 */
class SppKey
{
    /** Kolom nomor BA cadangan, sesuai urutan prioritas => label di kunci */
    public const BA_FIELDS = ['no_bap' => 'BAP', 'no_bast' => 'BAST', 'no_bapp' => 'BAPP'];

    private const BA_PATTERN = '/^(BAP|BAST|BAPP): (.+)$/s';

    /** Kunci berkas dari satu baris. String kosong bila tak punya pengenal sama sekali. */
    public static function of(array $row): string
    {
        $noSpp = trim((string) ($row['no_spp'] ?? ''));
        if ($noSpp !== '') {
            return $noSpp;
        }

        foreach (self::BA_FIELDS as $field => $label) {
            $value = self::clean($row[$field] ?? '');
            if ($value !== '') {
                return "{$label}: {$value}";
            }
        }

        return '';
    }

    /** Apakah baris ini adalah berkas dengan kunci $key (tidak peka huruf besar/kecil). */
    public static function matches(array $row, string $key): bool
    {
        $own = self::of($row);

        return $own !== '' && SppRecord::keyOf($own) === SppRecord::keyOf($key);
    }

    /**
     * Bila kunci berbasis BA: [kolom, nilai], mis. ['no_bap', '03/PPKPSP06/BAP/02/2025']. Null untuk NO SPP.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function baPart(string $key): ?array
    {
        if (!preg_match(self::BA_PATTERN, $key, $m)) {
            return null;
        }

        return [array_search($m[1], self::BA_FIELDS, true), $m[2]];
    }

    /** Nilai BA dinormalkan untuk dibandingkan: spasi dirapikan, huruf kecil. */
    public static function normalizeBa(mixed $value): string
    {
        return mb_strtolower(self::clean($value), 'UTF-8');
    }

    /**
     * Kunci dari parameter URL. Kunci berisi karakter khusus (mis. "/" di nomor BA) dikirim
     * browser sebagai "k_" + base64url, karena Apache menolak "/" yang disandikan di alamat.
     */
    public static function fromParam(string $param): string
    {
        if (str_starts_with($param, 'k_')) {
            $b64 = strtr(substr($param, 2), '-_', '+/');
            $decoded = base64_decode(str_pad($b64, (int) (ceil(strlen($b64) / 4) * 4), '='), true);
            if ($decoded !== false && mb_check_encoding($decoded, 'UTF-8')) {
                return $decoded;
            }
        }

        return $param;
    }

    /**
     * Sidik jari seluruh kolom satu baris untuk pemeriksaan terakhir sebelum menulis ke Sheets.
     */
    public static function sidik(array $row): string
    {
        $values = [];
        foreach (GoogleSheetsService::FIELD_KEYS as $field) {
            $values[] = (string) ($row[$field] ?? '');
        }

        return substr(hash('sha256', (string) json_encode($values, JSON_UNESCAPED_UNICODE)), 0, 20);
    }

    /** Catatan dan pilihan tarif disimpan terpisah dari sel Google Sheets. */
    public static function versi(string $year, ?int $tabId, string $sidik, ?string $catatan, ?array $pajak): string
    {
        return hash('sha256', json_encode([$year, $tabId, $sidik, $catatan, $pajak], JSON_THROW_ON_ERROR));
    }

    /**
     * NO SPP untuk dibandingkan saat mencegah nomor dobel: tanpa spasi, huruf kecil, tanpa nol di depan.
     * "02088 T", "02088t" dan "2088T" dianggap nomor yang sama.
     */
    public static function normalNoSpp(mixed $value): string
    {
        $s = is_scalar($value) ? mb_strtolower((string) preg_replace('/\s+/u', '', (string) $value), 'UTF-8') : '';
        $t = ltrim($s, '0');

        return $t === '' && $s !== '' ? '0' : $t;
    }

    /** Bagian angka NO SPP ("01921T" → "1921"), untuk peringatan nomor yang mirip. Kosong bila bukan pola angka+huruf. */
    public static function angkaNoSpp(mixed $value): string
    {
        return preg_match('/^(\d+)[a-z]*$/u', self::normalNoSpp($value), $m) ? $m[1] : '';
    }

    /** Nomor kontrak untuk dibandingkan: tanpa spasi, huruf besar. */
    public static function normalKontrak(mixed $value): string
    {
        return is_scalar($value) ? mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $value), 'UTF-8') : '';
    }

    private static function clean(mixed $value): string
    {
        return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }
}
