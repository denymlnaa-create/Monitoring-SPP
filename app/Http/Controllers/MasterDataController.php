<?php

namespace App\Http\Controllers;

use App\Models\JenisAlat;
use App\Models\JenisKontrak;
use App\Models\PilihanSpp;
use App\Models\SppRecord;
use App\Models\Supplier;
use App\Models\TarifPajak;
use App\Services\ActivityLogger;
use App\Services\GoogleSheetsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daftar pilihan bersama di form SPP.
 *
 * - PT: dropdown dimulai kosong; PT masuk daftar saat pertama kali ditambahkan lewat tombol "Tambah".
 * - Jenis alat: daftar tetap (sama dengan dropdown kolom JENIS ALAT di spreadsheet); alat baru
 *   yang ditambah dari web ikut dimasukkan ke dropdown spreadsheet.
 */
class MasterDataController extends Controller
{
    public function __construct(
        protected ActivityLogger $logger,
        protected GoogleSheetsService $sheets,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'suppliers' => Supplier::where('tampil_di_pilihan', true)->orderBy('nama')->pluck('nama'),
            'alat' => JenisAlat::orderBy('nama')->pluck('nama'),
            'kontrak' => JenisKontrak::orderBy('id')->pluck('nama'),
            'jenis_spp' => PilihanSpp::where('kategori', 'jenis_spp')->orderBy('id')->pluck('nama'),
            'sumber' => PilihanSpp::where('kategori', 'sumber')->orderBy('id')->pluck('nama'),
            'tarif' => TarifPajak::pilihan(),
        ]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
        ], [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 255 karakter.',
        ]);

        $nama = preg_replace('/\s+/u', ' ', trim($validated['nama'])) ?? trim($validated['nama']);
        if ($nama === '') {
            return response()->json(['success' => false, 'message' => 'Nama wajib diisi.'], 422);
        }

        return match ($type) {
            'ppn', 'pph' => $this->storeTarif($type, $nama),
            'supplier' => $this->storeSupplier($nama),
            'alat' => $this->storeAlat($nama),
            'kontrak' => $this->storeKontrak($nama),
            'jenis_spp', 'sumber' => $this->storePilihanSpp($type, $nama),
            default => abort(404),
        };
    }

    protected function storePilihanSpp(string $kategori, string $nama): JsonResponse
    {
        $nama = mb_strtoupper(trim($nama), 'UTF-8');
        if ($nama === '' || str_starts_with($nama, '=') || mb_strlen($nama) > 255) {
            return response()->json(['success' => false, 'message' => 'Isi nama pilihan yang valid.'], 422);
        }

        if ($kategori === 'jenis_spp') {
            $nama = PilihanSpp::jenisSpp($nama);
            $existing = PilihanSpp::where(compact('kategori', 'nama'))->first();
            if ($existing) {
                return $this->alreadyExists($existing->nama);
            }
            // Jangan tawarkan pilihan baru jika dropdown ketat di Z belum menerimanya.
            try {
                $this->sheets->addJenisSppToSheetValidation($nama);
            } catch (Throwable $e) {
                Log::warning('Gagal memperbarui dropdown jenis SPP.', ['error' => $e->getMessage()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Dropdown jenis SPP di spreadsheet belum bisa diperbarui. Coba simpan pilihan lagi.',
                ], 503);
            }
        }

        $pilihan = PilihanSpp::firstOrCreate(compact('kategori', 'nama'));
        if (! $pilihan->wasRecentlyCreated) {
            return $this->alreadyExists($pilihan->nama);
        }

        $label = $kategori === 'jenis_spp' ? 'jenis SPP' : 'sumber dana';
        $this->logCreated($label, $nama);

        return $this->created($nama, "'{$nama}' ditambahkan ke daftar {$label}.");
    }

    protected function storeTarif(string $jenis, string $nama): JsonResponse
    {
        $angka = str_replace(',', '.', $nama);
        if (!preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $angka) || (float) $angka > 100) {
            return response()->json(['success' => false, 'message' => 'Isi tarif 0 sampai 100 dengan maksimal 4 angka desimal, misalnya 1,5.'], 422);
        }

        $persen = (string) (float) $angka;
        $tarif = TarifPajak::firstOrCreate(compact('jenis', 'persen'));
        $label = ($jenis === 'ppn' ? 'PPN ' : 'PPh ').str_replace('.', ',', $persen).'%';
        if (!$tarif->wasRecentlyCreated) {
            return $this->alreadyExists($persen);
        }

        $this->logCreated('tarif pajak', $label);

        return $this->created($persen, "{$label} ditambahkan dan langsung dipilih.");
    }

    protected function storeKontrak(string $nama): JsonResponse
    {
        $kontrak = JenisKontrak::firstOrCreate(
            ['nama_normalized' => mb_strtolower($nama, 'UTF-8')],
            ['nama' => $nama]
        );
        if (!$kontrak->wasRecentlyCreated) {
            return $this->alreadyExists($kontrak->nama);
        }

        $this->logCreated('jenis kontrak', $kontrak->nama);

        return $this->created($kontrak->nama, "'{$kontrak->nama}' ditambahkan ke daftar jenis kontrak.");
    }

    protected function storeSupplier(string $nama): JsonResponse
    {
        $supplier = Supplier::firstOrCreate(
            ['nama_normalized' => Supplier::normalizeName($nama)],
            ['nama' => $nama]
        );

        if ($supplier->tampil_di_pilihan) {
            return $this->alreadyExists($supplier->nama);
        }

        // PT yang sebelumnya hanya tercatat dari spreadsheet: tampilkan di dropdown
        $supplier->update(['tampil_di_pilihan' => true]);

        // Sambungkan berkas yang sudah ada dengan nama PT yang sama ke PT ini
        SppRecord::whereNull('supplier_id')
            ->whereRaw('LOWER(TRIM(nama_supplier)) = ?', [$supplier->nama_normalized])
            ->update(['supplier_id' => $supplier->id]);
        $this->logCreated('PT / supplier', $supplier->nama);

        return $this->created($supplier->nama, "'{$supplier->nama}' ditambahkan ke daftar PT / supplier.");
    }

    protected function storeAlat(string $nama): JsonResponse
    {
        $alat = JenisAlat::firstOrCreate(
            ['nama_normalized' => JenisAlat::normalizeName($nama)],
            ['nama' => $nama]
        );

        // Masukkan juga ke dropdown spreadsheet (aturannya ketat). Gagal di sini tidak membatalkan.
        $sheetNote = '';
        try {
            $this->sheets->addJenisAlatToSheetValidation($alat->nama);
        } catch (Throwable $e) {
            Log::warning("Gagal menambah '{$alat->nama}' ke dropdown JENIS ALAT di spreadsheet: ".$e->getMessage());
            $sheetNote = ' (Catatan: dropdown di spreadsheet belum ikut diperbarui, tambahkan manual.)';
        }

        if (! $alat->wasRecentlyCreated) {
            return $this->alreadyExists($alat->nama, $sheetNote);
        }

        $this->logCreated('jenis alat / barang', $alat->nama);

        return $this->created($alat->nama, "'{$alat->nama}' ditambahkan ke daftar jenis alat / barang.".$sheetNote);
    }

    protected function logCreated(string $label, string $nama): void
    {
        $this->logger->log('master_create', "Menambahkan {$label} baru '{$nama}' ke daftar pilihan.", [
            'subject_type' => 'master',
            'subject_key' => $nama,
            'new' => ['nama' => $nama],
        ]);
    }

    protected function created(string $nama, string $message): JsonResponse
    {
        return response()->json(['success' => true, 'created' => true, 'nama' => $nama, 'message' => $message], 201);
    }

    protected function alreadyExists(string $nama, string $note = ''): JsonResponse
    {
        return response()->json([
            'success' => true,
            'created' => false,
            'nama' => $nama,
            'message' => "'{$nama}' sudah ada di daftar, langsung dipilih.".$note,
        ]);
    }
}
