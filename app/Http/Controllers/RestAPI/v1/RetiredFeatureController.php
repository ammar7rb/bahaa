<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Owner's decision (2026-11-29): loyalty points, refer & earn, coupons, product compare, blog and the
 * public shops are removed from the website and the app. Their old app endpoints answer 410 Gone.
 */
class RetiredFeatureController extends Controller
{
    public const MESSAGE = 'الميزة دي اتشالت من المنصة.';

    public function __invoke(): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE, 'errors' => [['code' => 'retired', 'message' => self::MESSAGE]]], 410);
    }
}
