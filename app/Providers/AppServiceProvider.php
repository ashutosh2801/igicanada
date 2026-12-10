<?php

namespace App\Providers;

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
        // storefront: retail customers to /account/reset-password on the retail
        // site they are using, wholesale buyers to /reset-password.
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $parameters = ['token' => $token, 'email' => $user->getEmailForPasswordReset()];

            return $user->account_type === 'retail'
                ? route('retail.account.password.reset', $parameters)
                : route('password.reset', $parameters);
        });

        // Show admin toast notifications at the bottom centre of the screen.
        Notifications::alignment(Alignment::Center);
        Notifications::verticalAlignment(VerticalAlignment::End);
    }
}
