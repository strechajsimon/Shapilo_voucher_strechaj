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
        // Separate buckets: a busy checkout server must not lock customers out of the balance form on the same IP.
        // ponytail: per IP; behind a load balancer configure trustProxies, else everyone shares one bucket.
        RateLimiter::for('voucher-api', fn (Request $request) => Limit::perMinute(600)->by('api|'.$request->ip()));
        RateLimiter::for('voucher-form', fn (Request $request) => Limit::perMinute(10)->by('form|'.$request->ip()));
    }
}
