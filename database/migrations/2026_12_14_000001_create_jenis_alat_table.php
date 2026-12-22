<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar jenis alat / barang bantuan untuk pilihan dropdown di form SPP.
     * Diisi dari data yang sudah ada, lalu bertambah lewat tombol "Tambah" di form
     * atau otomatis saat sinkron menemukan jenis alat baru di spreadsheet.
     */
    public function up(): void
    {
        Schema::create('jenis_alat', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            // Huruf kecil + spasi dirapikan, agar "Pompa  Air" dan "POMPA AIR" dianggap sama
            $table->string('nama_normalized', 191)->unique();
            $table->timestamps();
        });

        // Isi awal dari salinan data SPP yang sudah ada
        $now = now();
        $seen = [];
        $names = DB::table('spp_records')->whereNotNull('jenis_alat')->distinct()->pluck('jenis_alat');
        foreach ($names as $name) {
            $clean = preg_replace('/\s+/u', ' ', trim((string) $name)) ?? trim((string) $name);
            $normalized = mb_substr(mb_strtolower($clean, 'UTF-8'), 0, 191);
            if ($clean === '' || isset($seen[$normalized])) {
                continue;
            }
            $seen[$normalized] = true;
            DB::table('jenis_alat')->insert([
                'nama' => mb_substr($clean, 0, 255),
                'nama_normalized' => $normalized,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_alat');
    }
};
