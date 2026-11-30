<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Notifications\RetailOrderSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetailOrderAccessTest extends TestCase
{
    use RefreshDatabase;

    private function guestOrder(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'LW-'.fake()->unique()->numberBetween(1000, 9999),
            'sales_channel' => 'retail',
            'customer_email' => 'guest@example.com',
            'shipping_address' => ['name' => 'Guest Buyer', 'country' => 'Canada'],
            'currency' => 'CAD',
            'status' => 'awaiting_quote',
            'payment_status' => 'unpaid',
            'payment_method' => 'manual',
            'subtotal' => 50,
            'total' => 50,
            'placed_at' => now(),
        ], $attributes));
    }

    public function test_guest_order_needs_the_original_session_or_a_signed_link(): void
    {
        $order = $this->guestOrder();

        // Opened in another browser/device without the link: not found.
        $this->get("https://leatherwallets.ca/orders/{$order->id}")->assertNotFound();

        // Signed "View order" link from the email works from any browser.
        $signed = $order->customerUrl();
        $this->assertStringStartsWith("https://leatherwallets.ca/orders/{$order->id}?expires=", $signed);
        $this->get($signed)->assertOk();

        // Afterwards the order is remembered in this browser's session.
        $this->get("https://leatherwallets.ca/orders/{$order->id}")->assertOk();
    }

    public function test_tampered_signed_link_is_rejected(): void
    {
        $order = $this->guestOrder();
        $other = $this->guestOrder();
        $tampered = str_replace("/orders/{$order->id}?", "/orders/{$other->id}?", $order->customerUrl());

        $this->get($tampered)->assertNotFound();
    }

    public function test_signed_in_customer_can_view_guest_order_placed_with_their_email(): void
    {
        $order = $this->guestOrder();
        $customer = User::factory()->create(['account_type' => 'retail', 'approval_status' => 'approved', 'email' => 'GUEST@example.com']);
        $stranger = User::factory()->create(['account_type' => 'retail', 'approval_status' => 'approved', 'email' => 'other@example.com']);

        $this->actingAs($stranger)->get("https://leatherwallets.ca/orders/{$order->id}")->assertNotFound();
        $this->actingAs($customer)->get("https://leatherwallets.ca/orders/{$order->id}")->assertOk();
    }

    public function test_order_received_email_contains_a_working_view_order_link(): void
    {
        $order = $this->guestOrder();
        $mail = (new RetailOrderSubmitted($order))->toMail((object) []);

        $this->assertSame('View order', $mail->actionText);
        $this->get($mail->actionUrl)->assertOk();
    }
}
