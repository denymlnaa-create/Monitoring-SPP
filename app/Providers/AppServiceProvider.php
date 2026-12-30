<?php

namespace App\Providers;

use App\Services\GoogleSheetsService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Sinkronisasi dan controller memakai hasil pemeriksaan header tab yang sama per request.
        $this->app->scoped(GoogleSheetsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
