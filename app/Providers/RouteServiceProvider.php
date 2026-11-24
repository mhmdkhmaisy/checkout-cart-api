<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // The game server makes every claim call (::claim, ::claimdonation, Account Storage sync) from one IP,
            // so it gets its own, larger budget when it sends the right ARAGON-AUTH key; everyone else 60/min per IP.
            $serverKey = config('app.rsps_server_key') ?: env('RSPS_SERVER_KEY');
            $provided = $request->header('ARAGON-AUTH');
            if ($serverKey && is_string($provided) && hash_equals((string) $serverKey, $provided)) {
                return Limit::perMinute(600)->by('game-server');
            }

            return Limit::perMinute(60)->by($request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            Route::middleware('web')
                ->group(base_path('routes/vote.php'));
        });
    }
}