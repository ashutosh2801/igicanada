<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\StandardShippingRate;
use App\Services\StandardShippingRateManager;
use App\Services\StandardShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class InternationalShippingTest extends TestCase
{
    use RefreshDatabase;

    private function intlRate(string $channel, float $charge, float $min = 0, float $max = 99999): StandardShippingRate
    {
        return StandardShippingRate::create([
            'sales_channel' => $channel,
            'country' => 'INTL',
            'name' => 'International',
            'min_order_amount' => $min,
            'max_order_amount' => $max,
            'charge' => $charge,
            'is_active' => true,
        ]);
    }

    public function test_retail_sites_charge_their_international_rate_for_countries_outside_canada_and_usa(): void
    {
        // Shipping charges are linked between the two retail websites: the
        // rate added for Leather Wallets also applies to Wallets and Belts.
        $this->intlRate('retail', 45);
        $shipping = app(StandardShippingService::class);

        $this->assertSame('45.00', $shipping->quote(80, 'France', 'FR', 'retail')['price']);
        $this->assertSame('45.00', $shipping->quote(80, 'France', 'FR', 'walletsandbelts')['price']);
        // Canada/USA keep their own slabs.
        $this->assertNotSame('45.00', $shipping->quote(80, 'Canada', 'CA', 'retail')['price']);
    }

    public function test_wholesale_still_ships_to_canada_and_usa_only(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only within Canada and the United States');

        app(StandardShippingService::class)->quote(80, 'France', 'FR', 'wholesale');
    }

    public function test_retail_international_without_a_rate_asks_customer_to_contact_us(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('International shipping is not available');

        app(StandardShippingService::class)->quote(80, 'France', 'FR', 'retail');
    }

    public function test_customer_in_france_can_check_out_on_leatherwallets_without_province_and_pays_no_canadian_tax(): void
    {
        Notification::fake();
        config()->set('services.paypal.client_id', null);
        config()->set('services.paypal.client_secret', null);
        config()->set('retail-tax.gst_hst_registered', true);
        $this->intlRate('retail', 45);

        $product = Product::create(['name' => 'Wallet', 'slug' => 'wallet', 'visibility' => 'both', 'is_active' => true]);
        $variant = $product->variants()->create(['wholesale_price' => 10, 'retail_price' => 60, 'stock_quantity' => 5, 'is_active' => true, 'is_available_retail' => true]);

        $this->post('https://leatherwallets.ca/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

        $this->postJson('https://leatherwallets.ca/checkout/quote', ['country' => 'France', 'country_code' => 'FR', 'province' => ''])
            ->assertOk()
            ->assertJson(['shippingTotal' => '45.00']);

        $this->post('https://leatherwallets.ca/checkout', [
            'payment_method' => 'manual',
            'name' => 'Claire Martin',
            'email' => 'claire@example.fr',
            'phone' => '+33 1 23 45 67 89',
            'address' => '10 Rue de Rivoli',
            'city' => 'Paris',
            'country' => 'France',
            'country_code' => 'FR',
            'postal_code' => '75001',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('45.00', $order->shipping_total);
        $this->assertSame('0.00', $order->tax_total);
        $this->assertSame('105.00', $order->total);
        $this->assertSame('France', $order->shipping_address['country']);
    }

    public function test_province_is_still_required_for_canada(): void
    {
        $product = Product::create(['name' => 'Wallet', 'slug' => 'wallet', 'visibility' => 'both', 'is_active' => true]);
        $variant = $product->variants()->create(['wholesale_price' => 10, 'retail_price' => 60, 'stock_quantity' => 5, 'is_active' => true, 'is_available_retail' => true]);
        $this->post('https://leatherwallets.ca/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

        $this->post('https://leatherwallets.ca/checkout', [
            'payment_method' => 'manual', 'name' => 'A', 'email' => 'a@example.com', 'phone' => '1',
            'address' => '1 King St', 'city' => 'Toronto', 'country' => 'Canada', 'country_code' => 'CA', 'postal_code' => 'M5H 1A1',
        ])->assertSessionHasErrors('province');
    }

    public function test_bulk_edit_rejects_international_rate_for_wholesale(): void
    {
        $rate = $this->intlRate('retail', 45);

        $this->expectException(ValidationException::class);

        app(StandardShippingRateManager::class)->update([[
            'id' => $rate->id, 'sales_channel' => 'wholesale', 'country' => 'INTL', 'name' => 'Intl',
            'min_order_amount' => 0, 'max_order_amount' => 99999, 'charge' => 45, 'is_active' => true,
        ]]);
    }
}
