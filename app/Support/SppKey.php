<?php

namespace App\Support;

use App\Models\SppRecord;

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

    /** Kunci berkas dari satu baris (array kolom 36). String kosong bila tak punya pengenal sama sekali. */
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

    private static function clean(mixed $value): string
    {
        return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }
}
