<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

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
        $site = $user->account_type === 'retail' ? StorefrontBrand::retail() : StorefrontBrand::wholesale();
        $brand = $site->name;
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
                'brandUrl' => $site->url,
            ]);
    }
}
