<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilihan_spp', function (Blueprint $table) {
            $table->id();
            $table->string('kategori', 16);
            $table->string('nama');
            $table->timestamps();
            $table->unique(['kategori', 'nama']);
        });

        $now = now();
        $awal = [
            'jenis_spp' => ['SPP-LS', 'KONTRAKTUAL'],
            'sumber' => ['RM', 'RK', 'PNBP', 'PHLN'],
        ];
        foreach ($awal as $kategori => $pilihan) {
            foreach ($pilihan as $nama) {
                DB::table('pilihan_spp')->insert([
                    'kategori' => $kategori, 'nama' => $nama,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pilihan_spp');
    }
};
