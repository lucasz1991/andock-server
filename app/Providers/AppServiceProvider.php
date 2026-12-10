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
        // The phone app shows the server's answer as it is, so this limit answers in German like the rest of the pairing.
        RateLimiter::for('pair-login', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip())
            ->response(fn (Request $request, array $headers) => response()->json(['message' => 'Zu viele Versuche. Warte eine Minute und versuche es erneut.'], 429, $headers)));
        // Keyed by computer, not IP: an unnamed limit would share the per-IP counter of login, register and pair,
        // so a few watched phones behind one NAT would lock everybody there out of signing in.
        RateLimiter::for('agent-previews', function (Request $request) {
            $agent = $request->attributes->get('andock_agent');
            $key = $agent ? $agent->getKey() : $request->route('agent');
            return Limit::perMinute(120)->by('agent-previews:'.(is_object($key) ? $key->getKey() : $key));
        });
    }
}
