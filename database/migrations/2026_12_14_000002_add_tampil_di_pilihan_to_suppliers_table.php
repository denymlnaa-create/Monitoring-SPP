<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data PT di spreadsheet belum pasti, jadi dropdown PT di form dimulai kosong.
     * Hanya PT yang ditambahkan lewat tombol "Tambah PT" (tampil_di_pilihan = true) yang muncul.
     * PT yang tercatat otomatis dari sinkron spreadsheet tetap disimpan, tapi tidak ditampilkan.
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('tampil_di_pilihan')->default(false)->after('nama_normalized');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('tampil_di_pilihan');
        });
    }
};
