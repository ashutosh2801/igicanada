<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ProductActivePerSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_on_leather_wallets_hides_only_on_that_site(): void
    {
        $product = $this->product();
        $product->update(['active_retail' => false]);

        $this->get('https://leatherwallets.ca/products/slim-wallet')->assertNotFound();
        $this->get('https://igicanada.ca/catalogue/slim-wallet')->assertSuccessful();

        $this->assertTrue($product->fresh()->isLiveOn('walletsandbelts'));
        $this->assertTrue($product->fresh()->isLiveOn('wholesale'));
    }

    public function test_inactive_on_wholesale_does_not_hide_on_retail(): void
    {
        $product = $this->product();
        $product->update(['active_wholesale' => false]);

        $this->get('https://igicanada.ca/catalogue/slim-wallet')->assertNotFound();
        $this->get('https://leatherwallets.ca/products/slim-wallet')->assertSuccessful();
    }

    public function test_unpublish_still_hides_on_every_site(): void
    {
        $product = $this->product();
        $product->update(['is_active' => false]);

        $this->get('https://igicanada.ca/catalogue/slim-wallet')->assertNotFound();
        $this->get('https://leatherwallets.ca/products/slim-wallet')->assertNotFound();
        $this->assertFalse($product->fresh()->isLiveOn('walletsandbelts'));
    }

    public function test_active_column_follows_the_requesting_domain(): void
    {
        $this->app->instance('request', Request::create('https://walletsandbelts.com/shop'));
        config()->set('storefronts.retail.siblings', ['walletsandbelts.com']);
        $this->assertSame('active_walletsandbelts', Product::activeColumn());

        $this->app->instance('request', Request::create('https://leatherwallets.ca/shop'));
        $this->assertSame('active_retail', Product::activeColumn());

        $this->assertSame('active_wholesale', Product::activeColumn('wholesale'));
    }

    private function product(): Product
    {
        $product = Product::create([
            'name' => 'Slim Wallet',
            'slug' => 'slim-wallet',
            'visibility' => 'both',
            'is_active' => true,
            'published_at' => now(),
        ]);
        $product->variants()->create([
            'sku' => 'SLIM-1',
            'retail_price' => 49.99,
            'wholesale_price' => 24,
            'stock_quantity' => 10,
            'is_available_retail' => true,
            'is_available_wholesale' => true,
            'is_active' => true,
        ]);

        return $product;
    }
}
