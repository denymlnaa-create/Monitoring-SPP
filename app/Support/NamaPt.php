<?php

namespace App\Support;

use App\Models\Supplier;

/**
 * Menyamakan variasi penulisan nama perusahaan untuk rekap ("PT. RUTAN", "RUTAN", "PT RUTAN TUNDA BAYAR").
 * Hanya untuk pengelompokan di tampilan; nama di spreadsheet tidak diubah.
 */
class NamaPt
{
    /** Penulisan lain yang sudah dipastikan perusahaan yang sama (kunci => kunci). */
    private const ALIAS = [
        'altrak 1978' => 'altrak',
        'harfia contruction machinery' => 'harfia construction machinery',
        'harfia machinery contruction' => 'harfia construction machinery',
        'ptharfia contruction machinery' => 'harfia construction machinery',
    ];

    /** Nama tanpa awalan tetap dapat cocok dengan PT. CV dipisahkan dari PT bernama sama. */
    public static function kunci(string $nama): string
    {
        $asli = Supplier::normalizeName($nama);
        $s = preg_replace(['/\([^)]*\)/u', '/\btunda bayar\b/u', '/[^\p{L}\p{N}]+/u'], ' ', $asli) ?? $asli;
        $cv = preg_match('/^\s*cv\s+|\s+cv\s*$/u', $s);
        $s = trim(preg_replace('/^\s*(pt|cv)\s+|\s+(pt|cv)\s*$/u', ' ', $s) ?? $s);

        return $s === '' ? $asli : ($cv ? 'cv:' : '') . (self::ALIAS[$s] ?? $s);
    }

    /**
     * Nama resmi dari daftar pilihan PT, per kunci.
     *
     * @return array<string, string>
     */
    public static function daftarResmi(): array
    {
        return Supplier::where('tampil_di_pilihan', true)->orderBy('id')->pluck('nama')
            ->mapWithKeys(fn (string $nama) => [self::kunci($nama) => $nama])->all();
    }

    /**
     * Nama yang ditampilkan untuk satu kelompok: nama di daftar pilihan, atau penulisan yang paling sering dipakai.
     *
     * @param  array<string, int>  $variasi  nama => jumlah berkas
     */
    public static function tampil(string $kunci, array $variasi, array $resmi): string
    {
        if (isset($resmi[$kunci])) {
            return $resmi[$kunci];
        }
        arsort($variasi);

        return (string) array_key_first($variasi);
    }
}
