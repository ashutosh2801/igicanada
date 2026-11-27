<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StripePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.stripe', [
            'key' => 'pk_test_123',
            'secret' => 'sk_test_123',
            'webhook_secret' => 'whsec_test',
        ]);
    }

    public function test_checkout_with_card_creates_quoted_order_and_opens_card_form(): void
    {
        Notification::fake();
        config()->set('canada-post.enabled', false);
        [$user] = $this->cartFixture();

        $response = $this->actingAs($user)->post('/checkout', [
            'address' => '10 King Street',
            'city' => 'Toronto',
            'province' => 'Ontario',
            'country' => 'Canada',
            'country_code' => 'CA',
            'postal_code' => 'M5H 1A1',
            'phone' => '416-555-0100',
            'shipping_service_code' => 'STANDARD',
            'payment_option' => 'stripe',
        ]);

        $order = $user->orders()->firstOrFail();
        $response->assertRedirect(route('orders.show', ['order' => $order, 'pay' => 'card']));
        $this->assertSame('quoted', $order->status);
        $this->assertSame('stripe', $order->payment_method);
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_card_option_is_rejected_when_stripe_is_not_configured(): void
    {
        config()->set('services.stripe.secret', null);
        [$user] = $this->cartFixture();

        $this->actingAs($user)->post('/checkout', [
            'address' => '10 King Street', 'city' => 'Toronto', 'province' => 'Ontario',
            'country' => 'Canada', 'country_code' => 'CA', 'postal_code' => 'M5H 1A1',
            'phone' => '416-555-0100', 'shipping_service_code' => 'STANDARD', 'payment_option' => 'stripe',
        ])->assertSessionHasErrors('payment_option');

        $this->assertSame(0, $user->orders()->count());
    }

    public function test_intent_is_created_server_side_with_order_total_and_reused(): void
    {
        [$user, $order] = $this->quotedOrder();
        Http::fake([
            'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_1', 'client_secret' => 'pi_1_secret', 'status' => 'requires_payment_method', 'amount' => 12550]),
            'api.stripe.com/v1/payment_intents/pi_1' => Http::response(['id' => 'pi_1', 'client_secret' => 'pi_1_secret', 'status' => 'requires_payment_method', 'amount' => 12550]),
        ]);

        $this->actingAs($user)->postJson("/orders/{$order->id}/stripe/intent")
            ->assertOk()
            ->assertJson(['clientSecret' => 'pi_1_secret', 'publishableKey' => 'pk_test_123']);

        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'provider' => 'stripe', 'provider_order_id' => 'pi_1', 'status' => 'created']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://api.stripe.com/v1/payment_intents'
            && $request['amount'] === 12550
            && $request['currency'] === 'cad'
            && $request['metadata']['order_id'] === (string) $order->id);

        // Second call reuses the open intent instead of creating another.
        $this->actingAs($user)->postJson("/orders/{$order->id}/stripe/intent")->assertOk();
        $this->assertSame(1, Payment::where('provider', 'stripe')->count());
        Http::assertSentCount(2);
    }

    public function test_other_customers_cannot_create_an_intent(): void
    {
        [, $order] = $this->quotedOrder();
        $other = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        Http::fake();

        $this->actingAs($other)->postJson("/orders/{$order->id}/stripe/intent")->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_return_marks_order_paid_only_after_server_verification(): void
    {
        Notification::fake();
        [$user, $order] = $this->quotedOrder();
        $this->stripePayment($order);
        Http::fake([
            'api.stripe.com/v1/payment_intents/pi_1' => Http::response($this->intent('succeeded')),
        ]);

        $this->actingAs($user)->get('/payments/stripe/return?payment_intent=pi_1')
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('status');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('processing', $order->status);
        $this->assertSame('stripe', $order->payment_method);
        $this->assertSame('pi_1', $order->payment_reference);
        $this->assertDatabaseHas('payments', ['provider_order_id' => 'pi_1', 'status' => 'completed', 'provider_capture_id' => 'ch_1']);
        Notification::assertSentToTimes($user, OrderStatusChanged::class, 1);

        // Visiting the return page again does not notify twice.
        $this->actingAs($user)->get('/payments/stripe/return?payment_intent=pi_1');
        Notification::assertSentToTimes($user, OrderStatusChanged::class, 1);
    }

    public function test_return_with_unpaid_or_mismatched_intent_does_not_mark_paid(): void
    {
        [$user, $order] = $this->quotedOrder();
        $this->stripePayment($order);

        Http::fake(['api.stripe.com/v1/payment_intents/pi_1' => Http::response($this->intent('requires_payment_method'))]);
        $this->actingAs($user)->get('/payments/stripe/return?payment_intent=pi_1')->assertSessionHasErrors('payment');
        $this->assertSame('unpaid', $order->refresh()->payment_status);

        Http::fake(['api.stripe.com/v1/payment_intents/pi_1' => Http::response($this->intent('succeeded', amount: 100))]);
        $this->actingAs($user)->get('/payments/stripe/return?payment_intent=pi_1')->assertSessionHasErrors('payment');
        $this->assertSame('unpaid', $order->refresh()->payment_status);
    }

    public function test_signed_webhook_marks_paid_and_unsigned_is_rejected(): void
    {
        Notification::fake();
        [, $order] = $this->quotedOrder();
        $this->stripePayment($order);
        $payload = json_encode([
            'id' => 'evt_1',
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => $this->intent('succeeded')],
        ]);

        $this->call('POST', '/payments/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=bad'], $payload)
            ->assertStatus(400);
        $this->assertSame('unpaid', $order->refresh()->payment_status);

        $signature = 't='.time().',v1='.hash_hmac('sha256', time().'.'.$payload, 'whsec_test');
        foreach ([1, 2] as $attempt) {
            $this->call('POST', '/payments/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $payload)
                ->assertOk();
        }

        $this->assertSame('paid', $order->refresh()->payment_status);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    private function intent(string $status, int $amount = 12550): array
    {
        return [
            'id' => 'pi_1',
            'object' => 'payment_intent',
            'status' => $status,
            'amount' => $amount,
            'amount_received' => $status === 'succeeded' ? $amount : 0,
            'currency' => 'cad',
            'latest_charge' => 'ch_1',
            'client_secret' => 'pi_1_secret',
        ];
    }

    private function stripePayment(Order $order): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_order_id' => 'pi_1',
            'amount' => $order->total,
            'currency' => 'CAD',
            'status' => 'created',
        ]);
    }

    private function quotedOrder(): array
    {
        $user = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        $order = Order::create([
            'order_number' => 'IGI-STRIPE-'.fake()->unique()->numberBetween(1000, 9999),
            'sales_channel' => 'wholesale',
            'user_id' => $user->id,
            'shipping_address' => ['name' => $user->name],
            'currency' => 'CAD',
            'status' => 'quoted',
            'payment_status' => 'unpaid',
            'payment_method' => 'stripe',
            'subtotal' => '100.00',
            'shipping_total' => '12.00',
            'tax_total' => '13.50',
            'total' => '125.50',
            'placed_at' => now(),
        ]);

        return [$user, $order];
    }

    private function cartFixture(): array
    {
        $user = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        $product = Product::create(['sku' => 'W100', 'name' => 'Wallet', 'slug' => 'wallet', 'visibility' => 'wholesale', 'is_active' => true, 'weight_kg' => 1]);
        $variant = $product->variants()->create(['wholesale_price' => 10, 'retail_price' => 20, 'stock_quantity' => 10, 'wholesale_minimum_quantity' => 2, 'is_active' => true]);
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => 3]);

        return [$user, $cart];
    }
}
