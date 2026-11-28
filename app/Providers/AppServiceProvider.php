<?php

namespace App\Providers;

use App\Http\Middleware\ReforgedPreview;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One lookup of the published wiki import per request (docs/wiki-plan.md).
        $this->app->singleton(\App\Services\Wiki\WikiData::class);

        // One lookup of the live store sales per request (docs/discounts-plan.md).
        $this->app->singleton(\App\Services\Store\StorePricing::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // @reforged ... @else ... @endreforged: content for the Aragon Reforged preview only.
        Blade::if('reforged', fn () => ReforgedPreview::isActive());
    }
}