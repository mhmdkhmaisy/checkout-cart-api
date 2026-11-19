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
        //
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