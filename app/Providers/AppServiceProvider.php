<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Default API rate limiter (per IP). Angka besar karena traffic frontend
        // internal datang dari satu IP (127.0.0.1 via pg-internal); proteksi
        // utama tetap auth per-user + rate limit per API key (60/menit).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });
    }
}
