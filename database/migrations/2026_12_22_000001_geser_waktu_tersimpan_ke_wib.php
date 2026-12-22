<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zona waktu aplikasi diganti dari UTC ke WIB (Asia/Jakarta).
 * Waktu yang sudah tersimpan sebelumnya masih berupa jam UTC, jadi digeser +7 jam
 * agar tetap tampil benar. Database baru (kosong) tidak terpengaruh.
 */
return new class extends Migration
{
    private array $kolom = [
        'users' => ['created_at', 'updated_at', 'email_verified_at'],
        'activity_logs' => ['created_at', 'updated_at'],
        'suppliers' => ['created_at', 'updated_at'],
        'jenis_alat' => ['created_at', 'updated_at'],
        'spp_records' => ['created_at', 'updated_at', 'synced_at'],
        'spp_catatan' => ['created_at', 'updated_at'],
        'password_reset_tokens' => ['created_at'],
        'failed_jobs' => ['failed_at'],
    ];

    public function up(): void
    {
        $this->geser('+');
    }

    public function down(): void
    {
        $this->geser('-');
    }

    private function geser(string $arah): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->kolom as $tabel => $daftarKolom) {
            if (! Schema::hasTable($tabel)) {
                continue;
            }
            $set = [];
            foreach ($daftarKolom as $k) {
                if (Schema::hasColumn($tabel, $k)) {
                    $set[] = "`{$k}` = `{$k}` {$arah} INTERVAL 7 HOUR";
                }
            }
            if ($set) {
                DB::statement("UPDATE `{$tabel}` SET ".implode(', ', $set));
            }
        }
    }
};
