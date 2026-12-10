<?php

namespace App\Support;

use App\Models\HomepageSetting;
use Illuminate\Support\Facades\Schema;

/**
 * The website name and home link used in customer emails: the retail site
 * the customer is using (Leather Wallets, Wallets and Belts) or IGI Canada.
 */
final readonly class StorefrontBrand
{
    public function __construct(
        public string $name,
        public string $url,
    ) {}

    /** The retail site of the current request, or Leather Wallets outside a retail request. */
    public static function retail(): self
    {
        $context = app(StorefrontContext::class);
        $channel = $context->isRetail() ? $context->settingsChannel() : 'retail';

        return new self(self::name($channel), route('retail.home'));
    }

    public static function wholesale(): self
    {
        return new self(self::name('wholesale'), route('home'));
    }

    private static function name(string $channel): string
    {
        $configured = Schema::hasTable('homepage_settings')
            ? HomepageSetting::query()->forChannel($channel)->value('brand_name')
            : null;

        return filled($configured)
            ? (string) $configured
            : (string) config("storefronts.brands.{$channel}.name", config('app.name'));
    }
}
