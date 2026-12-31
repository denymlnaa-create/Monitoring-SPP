<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dokumen_kontrak', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('tab_version_id')->constrained('spp_tab_versions')->restrictOnDelete();
            $table->string('tahun', 4);
            $table->char('kontrak_key', 64);
            $table->string('nama_supplier');
            $table->string('nomor_kontrak');
            $table->string('jenis', 12);
            $table->string('nama_file');
            $table->unsignedBigInteger('ukuran');
            $table->unsignedBigInteger('diterima')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pengunggah');
            $table->uuid('ganti_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // Hanya dokumen aktif yang menempati slot utama atau slot adendum.
            $table->string('slot', 36)->nullable();
            $table->unique(['kontrak_key', 'slot']);
            $table->index(['published_at', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_kontrak');
    }
};
