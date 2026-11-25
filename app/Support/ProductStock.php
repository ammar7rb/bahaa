<?php

namespace App\Support;

/**
 * Stock is optional when a product is published (the owner's decision). A product
 * saved without a quantity is treated as available without a counted limit.
 */
final class ProductStock
{
    public const UNCOUNTED = 999999;

    public static function fill(\Illuminate\Http\Request $request): void
    {
        $value = $request->input('current_stock');
        if ($value === null || (is_string($value) && trim($value) === '')) {
            $request->merge(['current_stock' => self::UNCOUNTED]);
        }
    }

    public static function isUncounted(mixed $stock): bool
    {
        return (int) $stock >= self::UNCOUNTED;
    }

    /** What people read: the number, or «غير محدد» when no quantity was entered. */
    public static function label(mixed $stock): string
    {
        return self::isUncounted($stock) ? 'غير محدد' : number_format((int) $stock);
    }

    /** The value an edit form shows: empty when no quantity was entered. */
    public static function formValue(mixed $stock): string
    {
        return self::isUncounted($stock) ? '' : (string) (int) $stock;
    }
}
