<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;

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
        // Disable wrapping for API resources
        JsonResource::withoutWrapping();

        // Prevent lazy loading in development
        Model::preventLazyLoading(!app()->isProduction());

        // Rate limiter for login endpoint
        RateLimiter::for('login', function (Request $request) {
            return [
                // Limit 1: 20 attempts per minute per IP
                Limit::perMinute(20)->by($request->ip()),
                
                // Limit 2: 5 attempts per minute per email+IP combination
                Limit::perMinute(5)->by($request->input('email').'|'.$request->ip()),
            ];
        });
    }
}
