<?php

namespace App\Support;

use App\Models\HomepageSetting;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Schema;

/**
 * Password reset email branded for the customer's website: retail customers
 * see the retail site they are using (Leather Wallets Canada or Wallets and
 * Belts Canada) in the sender name, header, sign-off and footer; wholesale
 * buyers see IGI Canada.
 */
class PasswordResetMail
{
    public static function url(User $user, string $token): string
    {
        $parameters = ['token' => $token, 'email' => $user->getEmailForPasswordReset()];

        return $user->account_type === 'retail'
            ? route('retail.account.password.reset', $parameters)
            : route('password.reset', $parameters);
    }

    public static function build(User $user, string $token): MailMessage
    {
        $channel = self::channel($user);
        $brand = self::brandName($channel);
        $expires = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->from(config('mail.from.address'), $brand)
            ->subject("Reset your {$brand} password")
            ->line("You are receiving this email because we received a password reset request for your {$brand} account.")
            ->action('Reset Password', self::url($user, $token))
            ->line("This password reset link will expire in {$expires} minutes.")
            ->line('If you did not request a password reset, no further action is required.')
            ->salutation("Regards,  \n{$brand}")
            ->markdown('mail.branded', [
                'brandName' => $brand,
                'brandUrl' => $user->account_type === 'retail' ? route('retail.home') : route('home'),
            ]);
    }

    /** Settings channel: wholesale, retail or a branded retail site such as walletsandbelts. */
    private static function channel(User $user): string
    {
        if ($user->account_type !== 'retail') {
            return 'wholesale';
        }

        $context = app(StorefrontContext::class);

        return $context->isRetail() ? $context->settingsChannel() : 'retail';
    }

    private static function brandName(string $channel): string
    {
        $configured = Schema::hasTable('homepage_settings')
            ? HomepageSetting::query()->forChannel($channel)->value('brand_name')
            : null;

        return filled($configured)
            ? (string) $configured
            : (string) config("storefronts.brands.{$channel}.name", config('app.name'));
    }
}
