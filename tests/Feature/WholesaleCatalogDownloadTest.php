<?php

namespace Tests\Feature;

use App\Filament\Pages\WholesaleCatalog;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WholesaleCatalogDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_redirects_to_pdf_download_and_pdf_is_returned(): void
    {
        $this->actingAs(User::factory()->create([
            'account_type' => 'admin',
            'approval_status' => 'approved',
            'admin_sales_channel' => 'all',
        ]), 'admin');
        Filament::setCurrentPanel('admin');

        $product = Product::create(['name' => 'Wallet', 'slug' => 'wallet', 'visibility' => 'both', 'is_active' => true]);
        $product->variants()->create(['wholesale_price' => 20, 'stock_quantity' => 5, 'is_active' => true, 'is_available_wholesale' => true]);

        $component = Livewire::test(WholesaleCatalog::class)
            ->fillForm([
                'catalog_date' => now()->toDateString(),
                'product_ids' => [(string) $product->id],
            ])
            ->call('generate')
            ->assertHasNoErrors();

        $url = $component->effects['redirect'] ?? null;
        $this->assertIsString($url);
        $this->assertStringContainsString('/admin/wholesale-catalog/download/', $url);

        $this->get($url)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
