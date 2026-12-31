<?php

namespace App\Http\Controllers;

use App\Exceptions\YearSheetChangedException;
use App\Models\DokumenKontrak;
use App\Models\SppRecord;
use App\Services\ActivityLogger;
use App\Services\GoogleSheetsService;
use App\Services\SppSyncService;
use App\Services\UnggahanPdf;
use App\Support\SppKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class DokumenKontrakController extends Controller
{
    public function __construct(
        private GoogleSheetsService $sheets,
        private SppSyncService $sync,
        private UnggahanPdf $unggahan,
        private ActivityLogger $logger,
    ) {}

    /** Saat menambah SPP, berkas belum memiliki ID hingga penyimpanan di Sheets berhasil. */
    private function identitas(Request $request): array
    {
        $data = $request->validate([
            'year' => 'required|string|digits:4',
            'tab' => 'required|integer|min:0',
            'spp_record_id' => 'required_unless:baru,1|nullable|integer|min:1',
            'baru' => 'sometimes|in:1',
            'nama_supplier' => 'required_if:baru,1|nullable|string|max:255',
            'nomor_kontrak' => 'required_if:baru,1|nullable|string|max:255',
            'no_spp' => 'nullable|string|max:191',
            'no_bap' => 'nullable|string|max:185',
            'no_bast' => 'nullable|string|max:185',
            'no_bapp' => 'nullable|string|max:185',
        ]);
        $tab = DB::table('spp_tab_versions')->whereNull('archived_at')
            ->where('tahun', $data['year'])
            ->where('sumber', $this->sheets->getSpreadsheetId().':'.$data['tab'])->value('id');
        abort_unless($tab !== null, 409, 'Tab tahun berubah. Muat ulang dashboard.');

        $record = null;
        if (!isset($data['baru'])) {
            $record = SppRecord::where('tahun', $data['year'])->find($data['spp_record_id']);
            abort_unless($record instanceof SppRecord, 409, 'Berkas SPP berubah. Muat ulang dashboard.');
        }
        $row = $record?->data ?? $data;
        $key = DokumenKontrak::sidikBerkas($tab, $row);
        abort_unless($key !== null, 422, 'Isi NO SPP atau salah satu nomor BAP, BAST, atau BAPP yang valid.');

        return [[
            'tahun' => $data['year'], 'tab_version_id' => $tab, 'kontrak_key' => $key,
            'spp_record_id' => $record?->id,
            'nama_supplier' => (string) ($row['nama_supplier'] ?? ''), 'nomor_kontrak' => (string) ($row['nomor_kontrak'] ?? ''),
        ], SppKey::of($row)];
    }

    public function daftar(Request $request): JsonResponse
    {
        [$scope] = $this->identitas($request);
        abort_unless($scope['spp_record_id'] !== null, 422, 'Pilih berkas SPP yang sudah tersimpan.');
        $dokumen = DokumenKontrak::aktif()->where('spp_record_id', $scope['spp_record_id'])
            ->where('tab_version_id', $scope['tab_version_id'])
            ->orderByDesc('jenis')->orderBy('published_at')->get()->map->ringkas();

        return response()->json(['success' => true, 'dokumen' => $dokumen]);
    }

    public function mulai(Request $request): JsonResponse
    {
        [$scope] = $this->identitas($request);
        $max = config('spp.pdf_max_mb') * 1024 * 1024;
        $data = $request->validate([
            'nama_file' => ['required', 'string', 'max:255', 'regex:/\.pdf\z/i', 'not_regex:~[\x00-\x1f\x7f/\\\\]~'],
            'ukuran' => ['required', 'integer', 'min:1', "max:{$max}"],
            'jenis' => 'required|in:kontrak,adendum',
            'ganti_id' => 'nullable|uuid',
        ], [
            'nama_file.*' => 'Pilih berkas dengan nama dan ekstensi .pdf yang valid.',
            'ukuran.max' => 'PDF melebihi batas '.config('spp.pdf_max_mb').' MB.',
        ]);

        $aktif = DokumenKontrak::aktif()->where('spp_record_id', $scope['spp_record_id'])->where('jenis', $data['jenis']);
        if (!empty($data['ganti_id'])) {
            abort_unless($aktif->whereKey($data['ganti_id'])->exists(), 409, 'Dokumen sudah berubah. Buka kembali detail.');
        } elseif ($data['jenis'] === 'kontrak') {
            abort_if($aktif->exists(), 409, 'PDF kontrak sudah tersedia. Gunakan Ganti di detail berkas.');
        }

        $this->unggahan->bersihkan(3);
        $user = $request->user();
        abort_if(DokumenKontrak::whereNull('published_at')->where('user_id', $user->id)
            ->where('updated_at', '>', now()->subHours(UnggahanPdf::TTL_JAM))->count() >= 20,
            429, 'Terlalu banyak unggahan sementara. Selesaikan atau batalkan unggahan lain.');
        $pdf = DokumenKontrak::create($scope + $data + ['user_id' => $user->id, 'pengunggah' => $user->name]);

        return response()->json(['success' => true, 'id' => $pdf->id, 'chunk' => config('spp.pdf_chunk_kb') * 1024], 201);
    }

    public function bagian(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'offset' => 'required|integer|min:0',
            'bagian' => ['required', 'file', 'max:'.config('spp.pdf_chunk_kb')],
        ], ['bagian.*' => 'Potongan PDF gagal diterima. Periksa batas unggahan server.']);

        return DB::transaction(function () use ($request, $id, $data) {
            $pdf = $this->unggahan->ambil($id, $request->user()->id);
            $this->unggahan->tulis($pdf, $data['bagian'], (int) $data['offset']);

            return response()->json(['success' => true, 'diterima' => $pdf->diterima, 'siap' => $pdf->sha256 !== null]);
        });
    }

    public function batal(Request $request, string $id): JsonResponse
    {
        DB::transaction(function () use ($request, $id) {
            $this->unggahan->buang($this->unggahan->ambil($id, $request->user()->id));
        });

        return response()->json(['success' => true]);
    }

    /** Terpisah dari penulisan SPP agar percobaan ulang tidak membuat baris baru di Sheets. */
    public function pasang(Request $request): JsonResponse
    {
        [$scope, $berkas] = $this->identitas($request);
        $ids = $request->validate(['ids' => 'required|array|min:1|max:20', 'ids.*' => 'required|uuid|distinct'])['ids'];
        try {
            $rows = $this->sync->fetchAndSync($scope['tahun'], (string) $request->input('tab'));
        } catch (YearSheetChangedException $e) {
            return $e->render();
        } catch (Throwable $e) {
            return $this->sheetsErrorResponse('Gagal memeriksa berkas SPP', $e);
        }

        // Samakan aturan nomor ganda dengan dashboard. Jangan memilih sembarang termin.
        $cocok = collect($rows)->filter(fn ($row) => SppKey::matches($row, $berkas)
            || (SppKey::baPart($berkas) === null && SppKey::normalNoSpp($row['no_spp'] ?? '') === SppKey::normalNoSpp($berkas)));
        abort_if($cocok->count() > 1, 409, 'Nomor berkas ganda. Perbaiki nomor di spreadsheet sebelum memasang PDF.');
        abort_unless($cocok->count() === 1 && DokumenKontrak::sidikBerkas($scope['tab_version_id'], $cocok->first()) === $scope['kontrak_key'],
            409, 'Berkas SPP tidak ditemukan atau identitasnya berubah. Periksa kembali data.');

        $hapus = DB::transaction(function () use ($scope, $berkas, $ids, $request) {
            $hapus = [];
            $record = SppRecord::where('tahun', $scope['tahun'])->where('no_spp_key', SppRecord::keyOf($berkas))
                ->lockForUpdate()->first();
            abort_unless($record && (!$scope['spp_record_id'] || $scope['spp_record_id'] === $record->id)
                && DokumenKontrak::sidikBerkas($scope['tab_version_id'], $record->data) === $scope['kontrak_key'],
                409, 'Pemilik PDF berubah. Periksa kembali berkas SPP.');
            foreach ($ids as $id) {
                $pdf = DokumenKontrak::whereKey($id)->where('tab_version_id', $scope['tab_version_id'])
                    ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
                // Unggahan di formulir Tambah dikunci ke identitas calon SPP. Ubah dan Detail sudah punya ID.
                if ($pdf->spp_record_id !== null) {
                    abort_unless($pdf->spp_record_id === $record->id, 409, 'PDF ini milik SPP lain.');
                } else {
                    abort_if($pdf->published_at || $scope['spp_record_id'] || $pdf->kontrak_key !== $scope['kontrak_key'],
                        409, 'Tujuan unggahan tidak cocok dengan berkas SPP.');
                }
                abort_if($pdf->published_at && !$pdf->slot, 409, 'Lampiran ini sudah dilepas. Buka kembali detail SPP.');
                if ($pdf->published_at && !$pdf->archived_at) {
                    continue; // Balasan pemasangan sebelumnya hilang.
                }
                abort_if($pdf->archived_at || $pdf->updated_at->lte(now()->subHours(UnggahanPdf::TTL_JAM)),
                    409, 'Unggahan kedaluwarsa. Pilih kembali PDF.');
                abort_if(!$pdf->sha256 || $pdf->diterima !== $pdf->ukuran || !is_file($pdf->path())
                    || filesize($pdf->path()) !== $pdf->ukuran, 422, 'PDF belum selesai diunggah.');

                $aktif = DokumenKontrak::aktif()->where('spp_record_id', $record->id);
                abort_if((clone $aktif)->where('sha256', $pdf->sha256)->exists(), 409, 'File PDF yang sama sudah terpasang.');
                $lama = null;
                if ($pdf->ganti_id) {
                    $lama = (clone $aktif)->whereKey($pdf->ganti_id)->where('jenis', $pdf->jenis)->lockForUpdate()->first();
                    abort_unless($lama instanceof DokumenKontrak, 409, 'Dokumen yang akan diganti sudah berubah. Buka kembali detail.');
                    $lama->update(['slot' => null]);
                    $hapus[] = $lama->id;
                }
                abort_if($pdf->jenis === 'kontrak' && (clone $aktif)->where('slot', 'utama')->exists(),
                    409, 'PDF kontrak sudah ada. Buka detail untuk menggantinya.');
                $pdf->update(['spp_record_id' => $record->id, 'published_at' => now(), 'slot' => $pdf->jenis === 'kontrak' ? 'utama' : $pdf->id]);
                $this->catat($pdf, $lama ? 'pdf_replace' : 'pdf_upload', $lama);
            }

            return $hapus;
        });

        // Jangan menghapus satu pun file lama bila salah satu lampiran di batch gagal.
        $tertunda = false;
        foreach ($hapus as $id) {
            if (!$this->unggahan->selesaikanHapus($id)) {
                $tertunda = true;
            }
        }

        return response()->json(['success' => true, 'hapus_tertunda' => $tertunda]);
    }

    private function periksaTab(DokumenKontrak $pdf): void
    {
        $tab = DB::table('spp_tab_versions')->where('id', $pdf->tab_version_id)->whereNull('archived_at')->first();
        abort_unless($tab && str_starts_with($tab->sumber, $this->sheets->getSpreadsheetId().':'), 404);
    }

    public function buka(Request $request, string $id): BinaryFileResponse
    {
        $pdf = DokumenKontrak::aktif()->whereKey($id)->firstOrFail();
        $this->periksaTab($pdf);
        abort_unless(is_file($pdf->path()), 404);
        $response = response()->file($pdf->path(), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
        $response->setPrivate();
        $fallback = str_replace(['%', '/', '\\'], '_', Str::ascii($pdf->nama_file));
        $response->setContentDisposition($request->boolean('unduh') ? 'attachment' : 'inline', $pdf->nama_file, $fallback);

        return $response;
    }

    public function hapus(Request $request, string $id): JsonResponse
    {
        // Halaman lama yang masih menampilkan "Arsipkan" tidak boleh menghapus permanen.
        $data = $request->validate([
            'hapus_permanen' => 'required|accepted',
            'spp_record_id' => 'required|integer|min:1',
        ]);
        DB::transaction(function () use ($id, $data) {
            $pdf = DokumenKontrak::aktif()->whereKey($id)->where('spp_record_id', $data['spp_record_id'])
                ->lockForUpdate()->firstOrFail();
            $this->periksaTab($pdf);
            $pdf->update(['slot' => null]);
            $this->catat($pdf, 'pdf_delete', $pdf);
        });

        $selesai = $this->unggahan->selesaikanHapus($id);

        return response()->json(['success' => true, 'hapus_tertunda' => !$selesai], $selesai ? 200 : 202);
    }

    private function catat(DokumenKontrak $pdf, string $aksi, ?DokumenKontrak $lama): void
    {
        $kata = ['pdf_upload' => 'Mengunggah', 'pdf_replace' => 'Mengganti', 'pdf_delete' => 'Menghapus permanen'][$aksi];
        $berkas = SppRecord::find($pdf->spp_record_id)?->no_spp;
        $tercatat = $this->logger->log($aksi, "{$kata} PDF {$pdf->jenis} untuk berkas {$berkas} milik {$pdf->nama_supplier} ({$pdf->nomor_kontrak}).", [
            'tahun' => $pdf->tahun, 'subject_type' => 'dokumen', 'subject_key' => $berkas,
            'old' => $lama ? ['dokumen' => $lama->nama_file] : null,
            'new' => $aksi === 'pdf_delete' ? null : ['dokumen' => $pdf->nama_file],
        ]);
        abort_if($lama !== null && !$tercatat, 503, 'Riwayat belum dapat disimpan. PDF lama tetap tersedia.');
    }
}
