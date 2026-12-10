<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetLinkTest extends TestCase
{
    use RefreshDatabase;

    private function resetLinkFor(User $user): string
    {
        $url = null;

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$url): bool {
            $url = $notification->toMail($user)->actionUrl;

            return true;
        });

        return $url;
    }

    /** @return array{0: string, 1: string} token and email from a reset link */
    private function tokenAndEmail(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [basename((string) parse_url($url, PHP_URL_PATH)), $query['email']];
    }

    public function test_wholesale_reset_link_opens_the_wholesale_reset_page_and_resets_the_password(): void
    {
        Notification::fake();
        $host = config('storefronts.wholesale.domain');
        $user = User::factory()->create(['email' => 'buyer@example.com', 'account_type' => 'wholesale', 'approval_status' => 'approved']);

        $this->post("http://{$host}/forgot-password", ['email' => 'buyer@example.com'])->assertSessionHasNoErrors();
        $url = $this->resetLinkFor($user);

        $this->assertStringStartsWith("http://{$host}/reset-password/", $url);
        $this->get($url)->assertOk();

        [$token, $email] = $this->tokenAndEmail($url);
        $this->post("http://{$host}/reset-password", [
            'token' => $token,
            'email' => $email,
            'password' => 'NewPass12345!',
            'password_confirmation' => 'NewPass12345!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewPass12345!', $user->fresh()->password));
    }

    public function test_retail_reset_link_opens_the_retail_reset_page_and_resets_the_password(): void
    {
        Notification::fake();
        $host = config('storefronts.retail.domain');
        $user = User::factory()->create(['email' => 'shopper@example.com', 'account_type' => 'retail']);

        $this->post("http://{$host}/account/forgot-password", ['email' => 'shopper@example.com'])->assertSessionHasNoErrors();
        $url = $this->resetLinkFor($user);

        $this->assertStringStartsWith("http://{$host}/account/reset-password/", $url);
        $this->get($url)->assertOk();

        [$token, $email] = $this->tokenAndEmail($url);
        $this->post("http://{$host}/account/reset-password", [
            'token' => $token,
            'email' => $email,
            'password' => 'NewPass12345!',
            'password_confirmation' => 'NewPass12345!',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPass12345!', $user->fresh()->password));
    }

    public function test_retail_reset_link_stays_on_the_website_the_customer_used(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'shopper@example.com', 'account_type' => 'retail']);

        $this->post('http://walletsandbelts.com/account/forgot-password', ['email' => 'shopper@example.com'])->assertSessionHasNoErrors();
        $url = $this->resetLinkFor($user);

        $this->assertStringStartsWith('http://walletsandbelts.com/account/reset-password/', $url);
        $this->get($url)->assertOk();
    }

    public function test_old_retail_reset_links_redirect_to_the_retail_reset_page(): void
    {
        $host = config('storefronts.retail.domain');

        $this->get("http://{$host}/reset-password/abc123?email=shopper%40example.com")
            ->assertRedirect("http://{$host}/account/reset-password/abc123?email=shopper%40example.com");

        $this->get('http://walletsandbelts.com/reset-password/abc123?email=shopper%40example.com')
            ->assertRedirect('http://walletsandbelts.com/account/reset-password/abc123?email=shopper%40example.com');
    }

    /** @return array{0: \Illuminate\Notifications\Messages\MailMessage, 1: string} */
    private function resetMailFor(User $user): array
    {
        $mail = null;

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$mail): bool {
            $mail = $notification->toMail($user);

            return true;
        });

        return [$mail, (string) $mail->render()];
    }

    public function test_reset_email_shows_the_name_of_the_website_the_customer_used(): void
    {
        Notification::fake();
        $shopper = User::factory()->create(['email' => 'shopper@example.com', 'account_type' => 'retail']);
        $retailHost = config('storefronts.retail.domain');

        $this->post("http://{$retailHost}/account/forgot-password", ['email' => 'shopper@example.com']);
        [$mail, $html] = $this->resetMailFor($shopper);

        // The name comes from the site's branding settings (e.g. "Leather Wallets").
        $this->assertStringStartsWith('Leather Wallets', $mail->from[1]);
        $this->assertSame("Reset your {$mail->from[1]} password", $mail->subject);
        $this->assertStringContainsString($mail->from[1], $html);
        $this->assertStringNotContainsString('IGI Canada', $html);

        Notification::fake();
        $this->travel(2)->minutes(); // past the reset-link throttle
        $this->post('http://walletsandbelts.com/account/forgot-password', ['email' => 'shopper@example.com']);
        [$mail, $html] = $this->resetMailFor($shopper);

        $this->assertStringStartsWith('Wallets and Belts', $mail->from[1]);
        $this->assertStringContainsString($mail->from[1], $html);
        $this->assertStringNotContainsString('IGI Canada', $html);
    }

    public function test_wholesale_reset_email_shows_igi_canada(): void
    {
        Notification::fake();
        $buyer = User::factory()->create(['email' => 'buyer@example.com', 'account_type' => 'wholesale', 'approval_status' => 'approved']);

        $this->post('http://'.config('storefronts.wholesale.domain').'/forgot-password', ['email' => 'buyer@example.com']);
        [$mail, $html] = $this->resetMailFor($buyer);

        $this->assertSame('IGI Canada', $mail->from[1]);
        $this->assertStringContainsString('IGI Canada', $html);
    }
}
