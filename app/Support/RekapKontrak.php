<?php

namespace App\Support;

/** Akumulasi satu tahun per penyedia, tanpa mengubah nilai asli pada baris termin. */
class RekapKontrak
{
    private array $kontrak = [];

    public function tambah(array $row, float $nilai, float $tagihan, float $sisa): void
    {
        $nomor = SppKey::normalKontrak($row['nomor_kontrak'] ?? '');
        if ($nomor === '' || $nomor === '-' || trim((string) ($row['nama_supplier'] ?? '')) === '') {
            // Tanpa identitas kontrak, setiap baris berdiri sendiri.
            $this->kontrak[] = [['nilai' => $nilai, 'tagihan' => $tagihan, 'sisa' => $sisa]];
            return;
        }
        $tagihanAktif = strtoupper(trim((string) ($row['ket'] ?? ''))) === 'DITOLAK' ? 0.0 : $tagihan;
        $this->kontrak['kontrak:'.$nomor][] = compact('nilai', 'tagihan', 'sisa', 'tagihanAktif');
    }

    public function ringkasan(): array
    {
        $total = $sisa = 0.0;
        $berulang = $berbeda = $melebihi = 0;
        foreach ($this->kontrak as $termin) {
            $nilai = array_column($termin, 'nilai');
            $positif = array_filter($nilai, fn ($v) => $v > 0);
            $unik = array_unique($positif, SORT_NUMERIC);
            if (count($termin) > 1 && count($unik) === 1) {
                $pagu = reset($unik);
                $total += $pagu;
                $sisa += max(0, $pagu - array_sum(array_column($termin, 'tagihan')));
                if (round(array_sum(array_column($termin, 'tagihanAktif')), 2) > $pagu) {
                    $melebihi++;
                }
                if (count($positif) > 1) {
                    $berulang++;
                }
            } else {
                // Nilai berbeda mungkin porsi termin atau adendum. Jangan pilih salah satu diam-diam.
                $total += array_sum($nilai);
                $sisa += array_sum(array_column($termin, 'sisa'));
                if (count($unik) > 1) {
                    $berbeda++;
                }
            }
        }

        return compact('total', 'sisa', 'berulang', 'berbeda', 'melebihi');
    }
}
