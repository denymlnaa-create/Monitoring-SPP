<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen_kontrak', function (Blueprint $table) {
            // SPP baru belum ada saat transfer dimulai. PDF lama tanpa pemilik tidak dibagikan otomatis.
            $table->foreignId('spp_record_id')->nullable()->constrained('spp_records')->nullOnDelete();
            $table->unique(['spp_record_id', 'slot']);
            $table->dropUnique(['kontrak_key', 'slot']);
        });
    }

    public function down(): void
    {
        if (DB::table('dokumen_kontrak')->whereNotNull('spp_record_id')->exists()) {
            throw new RuntimeException('Masih ada PDF per SPP. Pemisahan lampiran tidak dapat dibatalkan otomatis.');
        }
        Schema::table('dokumen_kontrak', function (Blueprint $table) {
            $table->dropForeign(['spp_record_id']);
            $table->dropUnique(['spp_record_id', 'slot']);
            $table->dropColumn('spp_record_id');
            $table->unique(['kontrak_key', 'slot']);
        });
    }
};
