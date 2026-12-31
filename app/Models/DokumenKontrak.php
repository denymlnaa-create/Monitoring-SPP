<?php

namespace App\Models;

use App\Support\SppKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class DokumenKontrak extends Model
{
    use HasUuids;

    protected $table = 'dokumen_kontrak';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
            'diterima' => 'integer',
            'spp_record_id' => 'integer',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** Sidik identitas untuk memeriksa tujuan unggahan sebelum SPP baru memiliki ID. */
    public static function sidikBerkas(int $tab, array $row): ?string
    {
        $penyedia = (string) ($row['nama_supplier'] ?? '');
        $berkas = SppKey::of($row);
        // Untuk PDF, pertahankan nama cabang dan keterangan dalam kurung meskipun rekap menggabungkannya.
        $pt = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $penyedia) ?? $penyedia), 'UTF-8');
        $pt = preg_replace('/^(pt|cv)\.\s*/u', '$1 ', $pt) ?? $pt;
        $nomor = SppKey::normalKontrak($row['nomor_kontrak'] ?? '');
        // Beberapa SPP lama tidak memiliki nomor kontrak. Hanya pengenal berkas yang wajib unik.
        $nilai = SppKey::baPart($berkas)[1] ?? $berkas;
        if (!preg_match('/[\pL\pN]/u', $nilai) || in_array(strtoupper($nilai), ['N/A', 'NULL'], true)) {
            return null;
        }

        return hash('sha256', json_encode([$tab, $pt, $nomor, SppRecord::keyOf($berkas)], JSON_THROW_ON_ERROR));
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNotNull('spp_record_id')->whereNotNull('published_at')
            ->whereNotNull('slot')->whereNull('archived_at');
    }

    /** Slot dilepas dalam transaksi. Berkas fisik baru dihapus sesudah transaksi berhasil. */
    public function scopeMenungguHapus(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->whereNull('slot')->whereNull('archived_at');
    }

    public function lokasi(): string
    {
        // Nama asli hanya untuk tampilan. Berkas parsial tidak mempunyai rute baca.
        return "dokumen-spp/{$this->tahun}/{$this->id}.pdf";
    }

    public function path(): string
    {
        return Storage::disk('local')->path($this->lokasi());
    }

    public function ringkas(): array
    {
        return [
            'id' => $this->id,
            'jenis' => $this->jenis,
            'nama_file' => $this->nama_file,
            'ukuran' => $this->ukuran,
            'pengunggah' => $this->pengunggah,
            'waktu' => $this->published_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
        ];
    }
}
