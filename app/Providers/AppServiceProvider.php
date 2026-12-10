<?php

namespace App\Providers;

use App\Support\PasswordResetMail;
use App\Support\StorefrontContext;
use App\Models\User;
use Filament\Notifications\Livewire\Notifications;
use Illuminate\Auth\Notifications\ResetPassword;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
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

        // Password reset emails link to the reset page of the customer's own
        // storefront and carry that website's name (see PasswordResetMail).
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => PasswordResetMail::url($user, $token));
        ResetPassword::toMailUsing(fn (User $user, string $token) => PasswordResetMail::build($user, $token));

        // Show admin toast notifications at the bottom centre of the screen.
        Notifications::alignment(Alignment::Center);
        Notifications::verticalAlignment(VerticalAlignment::End);
    }
}
