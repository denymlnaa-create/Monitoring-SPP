<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarif_pajak', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 3);
            $table->decimal('persen', 7, 4);
            $table->unique(['jenis', 'persen']);
        });
        foreach (['ppn' => [0, 11, 12], 'pph' => [0, 1.5, 2]] as $jenis => $opsi) {
            foreach ($opsi as $persen) {
                DB::table('tarif_pajak')->insert(compact('jenis', 'persen'));
            }
        }

        Schema::table('spp_records', function (Blueprint $table) {
            $table->json('pengaturan_pajak')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('spp_records', fn (Blueprint $table) => $table->dropColumn('pengaturan_pajak'));
        Schema::dropIfExists('tarif_pajak');
    }
};
