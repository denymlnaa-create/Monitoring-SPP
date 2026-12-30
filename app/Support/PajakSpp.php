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

    /** $changed berisi kolom yang dikirim saat edit. Data lama tidak menghalangi edit kolom lain. */
    public static function errors(array $row, ?array $pilihan, bool $cekNetto = false, ?array $changed = null): array
    {
        $tagihan = self::uang($row['nilai_tagihan'] ?? null);
        $ppn = self::uang($row['ppn'] ?? null);
        $pph = self::uang($row['pph'] ?? null);
        $kolom = ['nilai_tagihan', 'ppn', 'pph'];
        $diubah = $changed === null ? $kolom : array_intersect($kolom, $changed);
        $terbit = in_array('ket', $changed ?? [], true) && strtoupper(trim((string) ($row['ket'] ?? ''))) === 'SP2D';

        // Bandingkan hanya nominal yang diketahui. Isian kosong tetap kosong di spreadsheet.
        if (($diubah || $terbit) && $tagihan && ($ppn ?? BigDecimal::zero())->plus($pph ?? 0)->isGreaterThan($tagihan)) {
            $field = count($diubah) === 1 ? reset($diubah) : ($ppn?->isGreaterThan($tagihan) ? 'ppn' : 'pph');

            return [$field => 'Total PPN dan PPh tidak boleh melebihi nilai tagihan.'];
        }

        if ($cekNetto) {
            $netto = self::uang($row['nilai_sp2d'] ?? null);
            if (!$tagihan || !$ppn || !$pph || !$netto?->isPositive()
                || !$netto->isEqualTo($tagihan->minus($ppn)->minus($pph))) {
                return ['nilai_sp2d' => 'Netto tidak sesuai tagihan dikurangi PPN dan PPh. Periksa data terbaru atau isi manual sesuai dokumen.'];
            }
        }
        if (!self::otomatis($pilihan)) {
            return [];
        }

        if (!$tagihan?->isPositive()) {
            return ['nilai_tagihan' => 'Isi nilai tagihan untuk menghitung pajak otomatis atau pilih Manual.'];
        }

        if (($pilihan['metode'] ?? 'termasuk') !== 'termasuk') {
            // Data metode lama ditampilkan manual sampai petugas memilih tarif baru.
            return ['ppn' => 'Metode lama tidak diterapkan pada tagihan bruto.'];
        }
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
            if (!$pph?->isEqualTo($hitung)) {
                return ['pph' => 'Nominal PPh tidak sesuai dengan dasar hitung dan tarif. Periksa kembali sebelum menyimpan.'];
            }
        }

        return [];
    }
}
