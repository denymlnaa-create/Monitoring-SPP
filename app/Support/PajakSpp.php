<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Periksa hasil formulir terhadap tagihan terbaru tanpa menghitung ulang nominal manual. */
class PajakSpp
{
    public static function otomatis(?array $pilihan): bool
    {
        return isset($pilihan['ppn']) || isset($pilihan['pph']);
    }

    private static function uang(mixed $raw): ?BigDecimal
    {
        $text = trim((string) $raw);
        if (preg_match(Rupiah::INPUT, $text)) {
            return BigDecimal::of(str_replace(',', '.', preg_replace('/^rp\.?\s*|[. ]/iu', '', $text)));
        }

        return preg_match('/^\d+\.\d{1,2}$/D', $text) ? BigDecimal::of($text) : null;
    }

    public static function errors(array $row, ?array $pilihan, bool $cekNetto = false): array
    {
        if ($cekNetto) {
            $bruto = self::uang($row['nilai_tagihan'] ?? null);
            $ppn = self::uang($row['ppn'] ?? null);
            $pph = self::uang($row['pph'] ?? null);
            $netto = self::uang($row['nilai_sp2d'] ?? null);
            if (!$bruto || !$ppn || !$pph || !$netto?->isPositive()
                || !$netto->isEqualTo($bruto->minus($ppn)->minus($pph))) {
                return ['nilai_sp2d' => 'Netto tidak sesuai tagihan dikurangi PPN dan PPh. Periksa data terbaru atau isi manual sesuai dokumen.'];
            }
        }
        if (!self::otomatis($pilihan)) {
            return [];
        }

        $tagihan = self::uang($row['nilai_tagihan'] ?? null);
        if (!$tagihan?->isPositive()) {
            return ['nilai_tagihan' => 'Isi nilai tagihan untuk menghitung pajak otomatis atau pilih Manual.'];
        }

        if (($pilihan['metode'] ?? 'termasuk') !== 'termasuk') {
            // Data metode lama ditampilkan manual sampai petugas memilih tarif baru.
            return ['ppn' => 'Metode lama tidak diterapkan pada tagihan bruto.'];
        }
        $ppn = self::uang($row['ppn'] ?? null);
        if (isset($pilihan['ppn'])) {
            $tarif = BigDecimal::of($pilihan['ppn']);
            $pembagi = $tarif->plus(100);
            $hitung = $tagihan->multipliedBy($tarif)->dividedBy($pembagi, 0, RoundingMode::HalfUp);
            if (!$ppn?->isEqualTo($hitung)) {
                return ['ppn' => 'Nominal PPN tidak sesuai dengan tagihan dan tarif. Periksa kembali sebelum menyimpan.'];
            }
        }

        if (isset($pilihan['pph'])) {
            if (!$ppn || $ppn->isGreaterThan($tagihan)) {
                return ['ppn' => 'Isi PPN antara Rp 0 dan nilai tagihan untuk menghitung PPh. Pilih 0% jika tidak ada PPN.'];
            }
            $dasar = $tagihan->minus($ppn);
            $hitung = $dasar->multipliedBy($pilihan['pph'])->dividedBy(100, 0, RoundingMode::HalfUp);
            if (!self::uang($row['pph'] ?? null)?->isEqualTo($hitung)) {
                return ['pph' => 'Nominal PPh tidak sesuai dengan dasar hitung dan tarif. Periksa kembali sebelum menyimpan.'];
            }
        }

        return [];
    }
}
