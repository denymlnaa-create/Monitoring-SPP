<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Versi awal yang diterima petugas saat membuka berkas dari daftar. */
    protected function versiSpp(string $key): array
    {
        $rows = $this->getJson('/api/spp?year=2026')->assertOk()->json('data');
        $row = collect($rows)->firstWhere('_key', '===', $key);
        $this->assertNotEmpty($row['_versi'] ?? null, "Versi berkas {$key} tidak tersedia.");

        return ['versi' => $row['_versi']];
    }
}
