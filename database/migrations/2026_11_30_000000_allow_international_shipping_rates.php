<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Allow an "INTL" (international, any country outside Canada/USA) destination
 * on standard shipping rates. Used by the retail websites only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setCountries(['CA', 'US', 'INTL']);
    }

    public function down(): void
    {
        DB::table('standard_shipping_rates')->where('country', 'INTL')->delete();
        $this->setCountries(['CA', 'US']);
    }

    /** @param  array<int, string>  $countries */
    private function setCountries(array $countries): void
    {
        $list = collect($countries)->map(fn (string $value): string => "'".$value."'")->implode(', ');

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE standard_shipping_rates MODIFY COLUMN country ENUM({$list}) NOT NULL");

            return;
        }

        // SQLite stores enums as varchar + CHECK constraint, so rebuild the table.
        DB::statement('DROP INDEX IF EXISTS shipping_channel_country_min_unique');
        DB::statement('DROP INDEX IF EXISTS standard_shipping_rates_sales_channel_index');
        DB::statement('DROP INDEX IF EXISTS standard_shipping_rates_country_is_active_min_order_amount_index');
        DB::statement('ALTER TABLE standard_shipping_rates RENAME TO standard_shipping_rates_legacy');
        DB::statement("CREATE TABLE standard_shipping_rates (
            id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
            sales_channel VARCHAR NOT NULL DEFAULT 'wholesale' CHECK (\"sales_channel\" IN ('wholesale', 'retail', 'walletsandbelts')),
            country VARCHAR NOT NULL CHECK (\"country\" IN ({$list})),
            name VARCHAR(100) NOT NULL,
            min_order_amount NUMERIC NOT NULL,
            max_order_amount NUMERIC NOT NULL,
            charge NUMERIC NOT NULL,
            is_active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME,
            updated_at DATETIME
        )");
        DB::statement('INSERT INTO standard_shipping_rates (id, sales_channel, country, name, min_order_amount, max_order_amount, charge, is_active, created_at, updated_at)
            SELECT id, sales_channel, country, name, min_order_amount, max_order_amount, charge, is_active, created_at, updated_at
            FROM standard_shipping_rates_legacy');
        DB::statement('DROP TABLE standard_shipping_rates_legacy');
        DB::statement('CREATE INDEX standard_shipping_rates_sales_channel_index ON standard_shipping_rates (sales_channel)');
        DB::statement('CREATE INDEX standard_shipping_rates_country_is_active_min_order_amount_index ON standard_shipping_rates (country, is_active, min_order_amount)');
        DB::statement('CREATE UNIQUE INDEX shipping_channel_country_min_unique ON standard_shipping_rates (sales_channel, country, min_order_amount)');
    }
};
