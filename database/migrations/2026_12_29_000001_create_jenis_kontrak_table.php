<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jenis_kontrak', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('nama_normalized')->unique();
            $table->timestamps();
        });

        $now = now();
        foreach (['Reguler', 'RPATA', 'Kontrak Lainnya'] as $nama) {
            DB::table('jenis_kontrak')->insert([
                'nama' => $nama,
                'nama_normalized' => mb_strtolower($nama, 'UTF-8'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_kontrak');
    }
};
