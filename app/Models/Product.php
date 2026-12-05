<?php

namespace App\Models;

use App\Support\StorefrontAsset;
use App\Support\StorefrontContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $guarded = [];

    /** Per-website Active/Inactive flags, keyed by website (sales channel). */
    public const SITE_ACTIVE_COLUMNS = [
        'wholesale' => 'active_wholesale',
        'retail' => 'active_retail',
        'walletsandbelts' => 'active_walletsandbelts',
    ];

    /**
     * The Active/Inactive column for a website; defaults to the website serving
     * the current request (leatherwallets.ca → retail, walletsandbelts.com → walletsandbelts).
     */
    public static function activeColumn(?string $site = null): string
    {
        $site ??= StorefrontContext::fromRequest(request())->settingsChannel();

        return self::SITE_ACTIVE_COLUMNS[$site] ?? self::SITE_ACTIVE_COLUMNS['wholesale'];
    }

    /** Published (master switch) and active on the given website. */
    public function isLiveOn(?string $site = null): bool
    {
        return $this->is_active && (bool) ($this->getAttribute(self::activeColumn($site)) ?? true);
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if ($product->isDirty('primary_media_asset_id')) {
                $product->primary_image_path = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'active_wholesale' => 'boolean',
            'active_retail' => 'boolean',
            'active_walletsandbelts' => 'boolean',
            'published_at' => 'datetime',
            'weight_kg' => 'decimal:3',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withPivot('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function primaryMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'primary_media_asset_id');
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'product_images')
            ->withPivot(['id', 'position', 'alt_text', 'is_primary'])
            ->withTimestamps();
    }

    public function primaryImageUrl(): ?string
    {
        if ($this->primaryMedia?->isAvailable()) {
            return $this->primaryMedia->url();
        }

        if (! $this->primary_image_path) {
            return null;
        }

        return StorefrontAsset::legacy($this->primary_image_path);
    }
}
