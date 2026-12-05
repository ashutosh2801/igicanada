<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retail Canada slabs: fix the "Upto $50" label and close the gap between
 * $50.00 and $51.00 that left orders of $50.01–$50.99 with no shipping rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        $retail = fn () => DB::table('standard_shipping_rates')
            ->whereIn('sales_channel', ['retail', 'walletsandbelts'])
            ->where('country', 'CA');

        $retail()->where('name', 'Upto $50')->update(['name' => 'Up to $50', 'updated_at' => now()]);

        $retail()->where('min_order_amount', 51)->where('max_order_amount', 99.99)
            ->update(['min_order_amount' => 50.01, 'name' => '$50.01 to $99.99', 'updated_at' => now()]);
    }

    public function down(): void
    {
        $retail = fn () => DB::table('standard_shipping_rates')
            ->whereIn('sales_channel', ['retail', 'walletsandbelts'])
            ->where('country', 'CA');

        $retail()->where('name', 'Up to $50')->update(['name' => 'Upto $50']);
        $retail()->where('min_order_amount', 50.01)->where('max_order_amount', 99.99)
            ->update(['min_order_amount' => 51, 'name' => 'Up to $100']);
    }
};
