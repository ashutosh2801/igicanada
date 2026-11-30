<?php

namespace App\Providers;

use App\Support\StorefrontContext;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(StorefrontContext::class, function ($app): StorefrontContext {
            return StorefrontContext::fromRequest($app->make('request'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Retail routes take their host as a parameter. Outside a retail request
        // (admin, queued mail, console) links point at the canonical retail site;
        // DetectStorefront overrides this with the host of the current request.
        URL::defaults(['storefront_host' => config('storefronts.retail.domain')]);
    }
}
