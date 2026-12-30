<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spp_tab_versions', function (Blueprint $table) {
            $table->id();
            $table->string('tahun', 4)->index();
            $table->string('sumber');
            $table->timestamp('archived_at')->nullable();
        });
        foreach (['spp_records', 'spp_catatan'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('versi_lama')->default(0);
                $table->unique(['tahun', 'no_spp_key', 'versi_lama']);
                $table->dropUnique(['tahun', 'no_spp_key']);
            });
        }
    }

    public function down(): void
    {
        foreach (['spp_records', 'spp_catatan'] as $name) {
            if (\Illuminate\Support\Facades\DB::table($name)->where('versi_lama', '!=', 0)->exists()) {
                throw new RuntimeException('Masih ada catatan tab terdahulu. Pisahkan dahulu sebelum membatalkan migrasi.');
            }
        }
        foreach (['spp_records', 'spp_catatan'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unique(['tahun', 'no_spp_key']);
                $table->dropUnique(['tahun', 'no_spp_key', 'versi_lama']);
                $table->dropColumn('versi_lama');
            });
        }
        Schema::dropIfExists('spp_tab_versions');
    }
};
