<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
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
        // Public enquiry form (POST /api/v1/leads): a burst limit plus an hourly cap, keyed by
        // the signed-in user when there is one and by IP otherwise. Real enquirers send a
        // handful at most; the caps only bite on scripts. Behind a load balancer the IP is only
        // meaningful once trusted proxies are configured (see the PR notes).
        RateLimiter::for('leads', function (Request $request) {
            $key = ($user = $request->user('sanctum')) ? 'user:'.$user->id : 'ip:'.$request->ip();

            return [
                Limit::perMinute(config('flatxhub.leads.throttle_per_minute'))->by($key),
                Limit::perHour(config('flatxhub.leads.throttle_per_hour'))->by($key),
            ];
        });

        // Public directory reads, by IP. Page data and pictures are counted separately (config/marketplace.php).
        RateLimiter::for('marketplace-public', fn (Request $request) => Limit::perMinute(config('marketplace.rate_limits.public_per_minute'))->by($request->ip()));
        RateLimiter::for('marketplace-media', fn (Request $request) => Limit::perMinute(config('marketplace.rate_limits.media_per_minute'))->by($request->ip()));

        // This is an API-only app with no web routes — the reset link Laravel's
        // default notification builds via route('password.reset', ...) would 404.
        // Point it at the React app instead.
        ResetPassword::createUrlUsing(function ($user, string $token) {
            $frontendUrl = rtrim(config('app.frontend_url'), '/');

            return "{$frontendUrl}/reset-password?token={$token}&email=".urlencode($user->email);
        });
    }
}
