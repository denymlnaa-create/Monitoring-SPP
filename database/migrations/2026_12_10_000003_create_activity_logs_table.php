<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat aktivitas pengguna & perubahan data SPP (dari web maupun langsung di spreadsheet).
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Nama disimpan juga agar riwayat tetap terbaca walau akunnya sudah dihapus
            $table->string('user_name')->nullable();
            $table->string('action', 40);                 // contoh: spp_create, spp_update, login
            $table->string('source', 20)->default('web'); // web | spreadsheet | sistem
            $table->string('tahun', 4)->nullable();
            $table->string('subject_type', 20)->nullable(); // spp | user | sheet | auth
            $table->string('subject_key', 191)->nullable(); // NO SPP / username / tahun
            $table->text('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['tahun', 'created_at']);
            $table->index(['subject_type', 'subject_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
