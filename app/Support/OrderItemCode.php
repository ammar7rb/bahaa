<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Display code for each product in one customer checkout (admin only, never stored).
 *
 * "M" = the checkout has more than one vendor, "v" = vendor, then the number of products
 * and the product's position: a 6-product order reads Mv61 … Mv66, and when the last two
 * digits match it is the last product. A single-vendor order drops the "M" (v31 … v33).
 * From 10 products on, the two parts are split by a dash so they stay readable (Mv12-01 … Mv12-12).
 */
final class OrderItemCode
{
    public static function make(int $count, int $position, bool $multiVendor): string
    {
        $prefix = ($multiVendor ? 'M' : '').'v';
        if ($count <= 9) {
            return $prefix.$count.$position;
        }

        return $prefix.$count.'-'.str_pad((string) $position, strlen((string) $count), '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection  $parts  the checkout's internal orders, each with `details` loaded
     * @return Collection<int, string>  order_detail id => code
     */
    public static function forParts(Collection $parts): Collection
    {
        $multi = $parts->map(fn ($part) => $part->seller_is.':'.$part->seller_id)->unique()->count() > 1;
        $lines = $parts->sortBy('id')->flatMap(fn ($part) => $part->details->sortBy('id'))->values();
        $count = $lines->count();

        return $lines->mapWithKeys(fn ($line, int $index) => [(int) $line->id => self::make($count, $index + 1, $multi)]);
    }

    /** Removes item codes from a search term so "100027 · Mv61" still finds order 100027. */
    public static function stripFromSearch(string $term): string
    {
        return trim((string) preg_replace('/\bM?v\d+(?:-\d+)?\b/i', ' ', $term));
    }
}
