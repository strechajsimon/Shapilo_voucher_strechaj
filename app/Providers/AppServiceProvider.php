<?php

namespace App\Providers;

use App\Models\Shop;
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
        // Throttle runs before AuthenticateShop, so the tenant comes from the key itself: shops sharing an egress IP
        // get their own 600/min. The loose per-IP cap stops a flood of random keys from bypassing that.
        // ponytail: behind a load balancer configure trustProxies, else the IP cap is shared by everyone.
        RateLimiter::for('voucher-api', fn (Request $request) => [
            Limit::perMinute(6000)->by('api-ip|'.$request->ip()),
            Limit::perMinute(600)->by('api-key|'.Shop::hashKey((string) $request->bearerToken())),
        ]);
        RateLimiter::for('voucher-form', fn (Request $request) => Limit::perMinute(10)->by('form|'.$request->ip()));
    }
}
