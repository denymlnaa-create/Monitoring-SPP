<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar perusahaan / PT penyedia, diisi otomatis dari kolom NAMA SUPPLIER saat sinkron.
     */
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            // Nama huruf kecil + spasi dirapikan, agar "PT  ABC" dan "pt abc" dianggap sama
            $table->string('nama_normalized', 191)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
