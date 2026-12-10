<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class StandardShippingRate extends Model
{
    /**
     * Retail websites whose shipping charges are kept identical: a change to a
     * rate on one is copied to the matching rate (same country and minimum
     * order amount) on the other.
     */
    public const LINKED_CHANNELS = ['retail', 'walletsandbelts'];

    private const MIRRORED_FIELDS = ['country', 'name', 'min_order_amount', 'max_order_amount', 'charge', 'is_active'];

    protected $guarded = [];

    /** The other retail channel linked to $channel, or null when it is not linked. */
    public static function linkedChannel(?string $channel): ?string
    {
        if (! in_array($channel, self::LINKED_CHANNELS, true)) {
            return null;
        }

        return collect(self::LINKED_CHANNELS)->first(fn (string $other): bool => $other !== $channel);
    }

    /** The matching rate on the linked retail website, if any. */
    public static function linkedTwin(string $channel, string $country, mixed $minOrderAmount): ?self
    {
        $linked = self::linkedChannel($channel);

        if (! $linked) {
            return null;
        }

        return static::query()
            ->where('sales_channel', $linked)
            ->where('country', $country)
            ->where('min_order_amount', $minOrderAmount)
            ->first();
    }

    /**
     * Copy a rate's values onto its twin on the linked retail website, or
     * create the twin when there is none.
     *
     * @param  array<string, mixed>  $values
     */
    public static function mirrorToLinked(string $channel, ?self $twin, array $values): void
    {
        $linked = self::linkedChannel($channel);

        if (! $linked) {
            return;
        }

        $values = array_intersect_key($values, array_flip(self::MIRRORED_FIELDS));

        static::withoutEvents(function () use ($linked, $twin, $values): void {
            if ($twin) {
                $twin->forceFill($values)->save();

                return;
            }

            static::query()->create([...$values, 'sales_channel' => $linked]);
        });
    }

    protected static function booted(): void
    {
        static::saved(function (StandardShippingRate $rate): void {
            $twin = static::linkedTwin(
                $rate->sales_channel,
                $rate->wasRecentlyCreated ? $rate->country : $rate->getOriginal('country'),
                $rate->wasRecentlyCreated ? $rate->min_order_amount : $rate->getOriginal('min_order_amount'),
            );

            static::mirrorToLinked($rate->sales_channel, $twin, $rate->only(self::MIRRORED_FIELDS));
        });

        static::deleted(function (StandardShippingRate $rate): void {
            $twin = static::linkedTwin($rate->sales_channel, $rate->country, $rate->min_order_amount);

            if ($twin) {
                static::withoutEvents(fn () => $twin->delete());
            }
        });

        static::saving(function (StandardShippingRate $rate): void {
            $rate->sales_channel ??= 'wholesale';

            if (! $rate->is_active) {
                return;
            }

            if ((float) $rate->max_order_amount < (float) $rate->min_order_amount) {
                throw ValidationException::withMessages([
                    'max_order_amount' => 'Maximum order amount must be greater than or equal to the minimum amount.',
                ]);
            }

            $overlapExists = static::query()
                ->where('sales_channel', $rate->sales_channel)
                ->where('country', $rate->country)
                ->where('is_active', true)
                ->when($rate->exists, fn ($query) => $query->whereKeyNot($rate->getKey()))
                ->where('min_order_amount', '<=', $rate->max_order_amount)
                ->where('max_order_amount', '>=', $rate->min_order_amount)
                ->exists();

            if ($overlapExists) {
                throw ValidationException::withMessages([
                    'min_order_amount' => 'This amount range overlaps another active rate for the selected country.',
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'min_order_amount' => 'decimal:2',
            'max_order_amount' => 'decimal:2',
            'charge' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
