<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu catatan per berkas SPP (mis. alasan ditolak / kenapa tertunda).
     * Hanya disimpan di database, kolom spreadsheet tidak berubah.
     * Riwayat perubahan catatan tercatat di activity_logs.
     */
    public function up(): void
    {
        Schema::create('spp_catatan', function (Blueprint $table) {
            $table->id();
            $table->string('tahun', 4);
            $table->string('no_spp', 191);
            // NO SPP huruf kecil tanpa spasi tepi, sama dengan SppRecord::keyOf()
            $table->string('no_spp_key', 191);
            $table->text('catatan');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->timestamps();

            $table->unique(['tahun', 'no_spp_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spp_catatan');
    }
};
