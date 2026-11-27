<?php

namespace App\Support;

use Closure;
use Filament\Schemas\Components\Utilities\Get;

/**
 * A compare-at (struck-through) price must always be higher than the selling
 * price it sits next to, otherwise the storefront would show a fake "discount".
 */
class ComparePrice
{
    /**
     * Rule for a compare-at price form field, checked against the sibling price field.
     */
    public static function mustExceed(string $priceField, string $priceLabel): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $priceField, $priceLabel): void {
            self::check($value, $get($priceField), $priceLabel, $fail);
        };
    }

    /**
     * Rule for a selling price that is edited inline while its compare-at price
     * is already stored on the record.
     */
    public static function mustStayBelow(mixed $comparePrice, string $compareLabel): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($comparePrice, $compareLabel): void {
            if (blank($value) || blank($comparePrice) || ! is_numeric($value) || ! is_numeric($comparePrice)) {
                return;
            }

            if ((float) $value >= (float) $comparePrice) {
                $fail('Price must be lower than the '.$compareLabel.' ($'.number_format((float) $comparePrice, 2).').');
            }
        };
    }

    private static function check(mixed $compare, mixed $price, string $priceLabel, Closure $fail): void
    {
        if (blank($compare) || blank($price) || ! is_numeric($compare) || ! is_numeric($price)) {
            return;
        }

        if ((float) $compare <= (float) $price) {
            $fail('Compare price must be more than the '.$priceLabel.' ($'.number_format((float) $price, 2).').');
        }
    }
}
