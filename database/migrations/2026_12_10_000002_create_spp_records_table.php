<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Salinan (mirror) data SPP dari Google Sheets.
     * Google Sheets tetap sumber utama; tabel ini dipakai untuk mendeteksi perubahan,
     * riwayat aktivitas, dan cadangan. Dashboard TIDAK membaca dari tabel ini.
     */
    public function up(): void
    {
        Schema::create('spp_records', function (Blueprint $table) {
            $table->id();
            $table->string('tahun', 4);
            $table->string('no_spp', 191);
            // NO SPP huruf kecil tanpa spasi tepi, sama seperti pencocokan di Google Sheets
            $table->string('no_spp_key', 191);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();

            // Kolom ringkas untuk kebutuhan laporan / query
            $table->string('nama_supplier')->nullable();
            $table->string('nomor_kontrak')->nullable();
            $table->string('jenis_alat')->nullable();
            $table->decimal('nilai_kontrak', 18, 2)->default(0);
            $table->decimal('nilai_tagihan', 18, 2)->default(0);
            $table->decimal('nilai_sp2d', 18, 2)->default(0);
            $table->string('status', 20)->default('proses'); // proses | sp2d | ditolak
            $table->string('tahap', 20)->nullable();          // tahap_1 .. tahap_7 | sp2d

            // Posisi baris di sheet (bisa bergeser bila ada baris dihapus)
            $table->unsignedInteger('row_index')->nullable();
            // Seluruh 36 kolom persis seperti terbaca dari Google Sheets
            $table->json('data');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tahun', 'no_spp_key']);
            $table->index(['tahun', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spp_records');
    }
};
