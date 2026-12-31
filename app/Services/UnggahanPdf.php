<?php

namespace App\Services;

use App\Models\DokumenKontrak;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class UnggahanPdf
{
    public const TTL_JAM = 24;

    public function ambil(string $id, int $userId): DokumenKontrak
    {
        return DokumenKontrak::whereKey($id)->where('user_id', $userId)
            ->whereNull('published_at')->where('updated_at', '>', now()->subHours(self::TTL_JAM))
            ->lockForUpdate()->firstOrFail();
    }

    /** Dipanggil sesudah baris sesi dikunci. Ukuran berkas tidak menentukan konsumsi memori PHP. */
    public function tulis(DokumenKontrak $pdf, UploadedFile $bagian, int $offset): void
    {
        $panjang = $bagian->getSize();
        abort_if($panjang < 1 || $offset > $pdf->diterima || $panjang > $pdf->ukuran - $offset,
            422, 'Posisi atau ukuran potongan PDF tidak sesuai.');

        if ($offset < $pdf->diterima) {
            // Respons potongan sebelumnya dapat hilang saat internet terputus.
            abort_if($offset + $panjang > $pdf->diterima, 409, 'Posisi unggahan sudah berubah.');
            return;
        }

        if ($offset === 0) {
            $awal = file_get_contents($bagian->getRealPath(), false, null, 0, 1024);
            abort_unless(preg_match('/^%PDF-\d\.\d/', $awal), 422, 'File tidak memiliki penanda PDF yang valid.');
        }

        try {
            $folder = dirname($pdf->lokasi());
            $disk = Storage::disk('local');
            if (!$disk->directoryExists($folder)) {
                $disk->makeDirectory($folder);
            }
            $path = $pdf->path();
            $sisa = disk_free_space(dirname($path));
            abort_if($sisa !== false && $sisa < $panjang + 1024 * 1024, 507, 'Ruang penyimpanan server tidak cukup.');
            $out = fopen($path, 'c+b');
            try {
                abort_if(fstat($out)['size'] < $offset, 409, 'Bagian awal hilang. Batalkan lalu pilih ulang PDF.');
                // Hapus hanya ekor yang belum tercatat jika transaksi sebelumnya terputus.
                if (!ftruncate($out, $offset) || fseek($out, $offset) !== 0) {
                    abort(507, 'Tidak dapat melanjutkan unggahan di server.');
                }
                $in = fopen($bagian->getRealPath(), 'rb');
                try {
                    $terkirim = stream_copy_to_stream($in, $out);
                } finally {
                    fclose($in);
                }
                abort_unless($terkirim === $panjang && fflush($out), 507, 'Potongan PDF gagal disimpan.');
                $pdf->diterima = $offset + $panjang;
                if ($pdf->diterima === $pdf->ukuran) {
                    rewind($out);
                    $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer(fread($out, 8192));
                    fseek($out, max(0, $pdf->ukuran - 4096));
                    $akhir = stream_get_contents($out);
                    abort_unless($mime === 'application/pdf' && preg_match('/startxref\s+\d+\s+%%EOF\s*$/s', $akhir),
                        422, 'Isi PDF tidak valid atau belum lengkap. Periksa file lalu pilih ulang.');
                    $pdf->sha256 = hash_file('sha256', $path);
                }
            } finally {
                fclose($out);
            }
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            abort(507, 'Gagal menyimpan PDF. Periksa kapasitas dan izin storage server.');
        }
        $pdf->save();
    }

    public function buang(DokumenKontrak $pdf): void
    {
        abort_if($pdf->published_at, 409);
        abort_unless(Storage::disk('local')->delete($pdf->lokasi()), 500, 'Gagal membersihkan PDF sementara.');
        $pdf->delete();
    }

    /** Jika storage sedang sibuk, pertahankan penanda agar scheduler bisa mencoba lagi. */
    public function selesaikanHapus(string $id): bool
    {
        try {
            return DB::transaction(function () use ($id) {
                $pdf = DokumenKontrak::menungguHapus()->whereKey($id)->lockForUpdate()->first();
                if (!$pdf) {
                    return true; // Sudah diselesaikan oleh proses lain.
                }
                if (!Storage::disk('local')->delete($pdf->lokasi())) {
                    Log::warning('Penghapusan file PDF tertunda.', ['id' => $id]);
                    return false;
                }

                return (bool) $pdf->delete();
            });
        } catch (Throwable $e) {
            report($e);
            return false;
        }
    }

    public function bersihkan(int $batas = 100): int
    {
        $lama = DokumenKontrak::whereNull('published_at')->where('updated_at', '<=', now()->subHours(self::TTL_JAM));
        $jumlah = 0;
        foreach (DokumenKontrak::menungguHapus()->oldest('updated_at')->limit($batas)->pluck('id') as $id) {
            $jumlah += (int) $this->selesaikanHapus($id);
        }
        foreach ((clone $lama)->oldest('updated_at')->limit($batas)->pluck('id') as $id) {
            $jumlah += DB::transaction(function () use ($lama, $id) {
                $pdf = (clone $lama)->whereKey($id)->lockForUpdate()->first();
                if (!$pdf) {
                    return 0;
                }
                $this->buang($pdf);

                return 1;
            });
        }

        return $jumlah;
    }
}
