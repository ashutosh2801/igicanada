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
}
