<?php

namespace App\Support;

class Rupiah
{
    // Input web memakai format Indonesia. Pemisah ribuan harus konsisten.
    public const INPUT = '/^(?:rp\.?\s*)?(?:\d+|\d{1,3}(?:\.\d{3})+|\d{1,3}(?: \d{3})+)(?:,\d{1,2})?$/iDu';

    public static function parse(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite($value) ? (float) $value : null;
        }
        if (!is_string($value)) {
            return null;
        }

        $raw = trim($value);
        $negative = str_starts_with($raw, '-');
        $raw = $negative ? ltrim(substr($raw, 1)) : $raw;
        if (preg_match(self::INPUT, $raw)) {
            $digits = preg_replace('/^rp\.?\s*|[. ]/iu', '', $raw);
            $amount = (float) str_replace(',', '.', $digits);
        } elseif (preg_match('/^\d+\.\d{1,2}$/D', $raw)) {
            // Nilai numerik lama yang dikembalikan sebagai string desimal.
            $amount = (float) $raw;
        } else {
            return null;
        }

        return is_finite($amount) ? ($negative ? -$amount : $amount) : null;
    }

    public static function format(float $amount): string
    {
        $amount = round($amount, 2);

        return 'Rp ' . number_format($amount, floor($amount) === $amount ? 0 : 2, ',', '.');
    }
}
