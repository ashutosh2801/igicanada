<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Active/Inactive per website. `is_active` stays as the Publish/Unpublish
 * master switch for every website; these flags hide a product on one site only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('active_wholesale')->default(true)->after('is_active');
            $table->boolean('active_retail')->default(true)->after('active_wholesale');
            $table->boolean('active_walletsandbelts')->default(true)->after('active_retail');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['active_wholesale', 'active_retail', 'active_walletsandbelts']);
        });
    }
};
