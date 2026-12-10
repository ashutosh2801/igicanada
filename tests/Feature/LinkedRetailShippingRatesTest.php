<?php

namespace Tests\Feature;

use App\Models\StandardShippingRate;
use App\Services\StandardShippingRateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkedRetailShippingRatesTest extends TestCase
{
    use RefreshDatabase;

    private function rate(string $channel, string $country, float $min): ?StandardShippingRate
    {
        return StandardShippingRate::query()
            ->where('sales_channel', $channel)
            ->where('country', $country)
            ->where('min_order_amount', $min)
            ->first();
    }

    public function test_editing_a_retail_rate_updates_the_other_retail_website(): void
    {
        $rate = $this->rate('walletsandbelts', 'CA', 100);
        $rate->update(['charge' => 41.50]);

        $this->assertSame('41.50', $this->rate('retail', 'CA', 100)->charge);
    }

    public function test_adding_and_deleting_a_retail_rate_applies_to_both_retail_websites(): void
    {
        $rate = StandardShippingRate::create([
            'sales_channel' => 'retail',
            'country' => 'INTL',
            'name' => 'International',
            'min_order_amount' => 0,
            'max_order_amount' => 9999,
            'charge' => 45,
            'is_active' => true,
        ]);

        $this->assertSame('45.00', $this->rate('walletsandbelts', 'INTL', 0)->charge);

        $rate->delete();

        $this->assertNull($this->rate('walletsandbelts', 'INTL', 0));
    }

    public function test_bulk_edit_updates_the_other_retail_website(): void
    {
        $rates = StandardShippingRate::query()
            ->where('sales_channel', 'retail')
            ->where('country', 'US')
            ->get()
            ->map(fn (StandardShippingRate $rate): array => [
                ...$rate->only(['id', 'sales_channel', 'country', 'name', 'min_order_amount', 'max_order_amount', 'is_active']),
                'charge' => 12.34,
            ])
            ->all();

        app(StandardShippingRateManager::class)->update($rates);

        $this->assertSame(
            ['12.34'],
            StandardShippingRate::query()->where('sales_channel', 'walletsandbelts')->where('country', 'US')->pluck('charge')->unique()->values()->all(),
        );
    }

    public function test_wholesale_rates_are_not_linked(): void
    {
        $retailCharge = $this->rate('retail', 'CA', 100)->charge;

        $this->rate('wholesale', 'CA', 100)->update(['charge' => 1]);

        $this->assertSame($retailCharge, $this->rate('retail', 'CA', 100)->charge);
    }
}
