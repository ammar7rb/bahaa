<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customers must never learn who the vendor is. Every customer API (v1) JSON
 * answer is cleaned of vendor/shop objects, names and the product code.
 */
class StripVendorFromCustomerApiMiddleware
{
    private const VENDOR_KEYS = ['seller', 'shop', 'seller_info', 'shop_info', 'seller_name', 'shop_name', 'vendor', 'vendor_name',
        'vendor_info', 'seller_shop', 'shop_slug'];

    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        if (!$response instanceof JsonResponse) {
            return $response;
        }
        $data = $response->getData(true);
        if (!is_array($data)) {
            return $response;
        }
        $response->setData($this->clean($data));
        return $response;
    }

    private function clean(array $node): array
    {
        $isProduct = array_key_exists('unit_price', $node) && (array_key_exists('slug', $node) || array_key_exists('thumbnail', $node));
        foreach ($node as $key => $value) {
            if (is_string($key) && in_array($key, self::VENDOR_KEYS, true)) {
                unset($node[$key]);
                continue;
            }
            if ($isProduct && in_array($key, ['code', 'public_code'], true)) {
                unset($node[$key]);
                continue;
            }
            if (is_array($value)) {
                $node[$key] = $this->clean($value);
            }
        }
        return $node;
    }
}
