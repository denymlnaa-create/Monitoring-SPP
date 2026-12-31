<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\UnggahanPdf;

Artisan::command('dokumen:bersihkan', function (UnggahanPdf $unggahan) {
    $this->info($unggahan->bersihkan().' PDF dibersihkan.');
})->purpose('Bersihkan unggahan kedaluwarsa dan selesaikan penghapusan PDF yang tertunda');

Schedule::command('dokumen:bersihkan')->hourly()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
