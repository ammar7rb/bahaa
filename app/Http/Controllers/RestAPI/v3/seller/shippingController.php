<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryShippingCost;
use App\Models\ShippingType;
use App\Services\CustomerThreeStepShippingService;
use App\Utils\Convert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class shippingController extends Controller
{
    public function get_shipping_type(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $shippingMethod = getWebConfig(name: 'shipping_method');

        $seller_shipping = ShippingType::where('seller_id', $seller['id'])->first();

        $shippingType = isset($seller_shipping) == true ? $seller_shipping->shipping_type : 'order_wise';

        return response()->json([
            'type' => $shippingType
        ]);

    }

    public function selected_shipping_type(Request $request):JsonResponse
    {
        if (app(CustomerThreeStepShippingService::class)->isEnabled()) {
            // Prevent direct API calls from restoring seller-specific shipping configuration.
            return response()->json(['message' => translate('Shipping is managed by admin')], 403);
        }

        $seller = $request->seller;
        $seller_id = $seller['id'];

        $seller_shipping = ShippingType::where('seller_id', $seller_id)->first();

        if (isset($seller_shipping)) {

            $seller_shipping->shipping_type = $request->shipping_type;
            $seller_shipping->save();
        } else {
            $new_shipping_type = new ShippingType;
            $new_shipping_type->seller_id = $seller_id;
            $new_shipping_type->shipping_type = $request->shipping_type;
            $new_shipping_type->save();

        }

        return response()->json([
            'message' => translate('successfully updated')
        ]);
    }

    public function all_category_cost(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $allCategoryIds = Category::where(['position' => 0])->pluck('id')->toArray();
        $categoryShippingCostIds = CategoryShippingCost::where('seller_id', $seller['id'])->pluck('category_id')->toArray();
        if (isset($allCategoryIds)) {
            foreach ($allCategoryIds as $id) {
                if (!in_array($id, $categoryShippingCostIds)) {
                    $newCategoryShippingCost = new CategoryShippingCost;
                    $newCategoryShippingCost->seller_id = $seller['id'];
                    $newCategoryShippingCost->category_id = $id;
                    $newCategoryShippingCost->cost = 0;
                    $newCategoryShippingCost->save();
                }
            }
        }
        $allCategoryShippingCost = CategoryShippingCost::with('category')
            ->where('seller_id', $seller['id'])
            ->whereHas('category')
            ->get();
        return response()->json([
            'all_category_shipping_cost' => $allCategoryShippingCost
        ]);
    }

    public function set_category_cost(Request $request):JsonResponse
    {
        $seller = $request->seller;
        if (app(CustomerThreeStepShippingService::class)->isEnabled()) {
            // Category prices cannot override the active admin three-step delivery pricing.
            return response()->json(['message' => translate('Shipping is managed by admin')], 403);
        }

        $validated = $request->validate([
            'ids' => 'required|array|list',
            'ids.*' => 'required|integer|distinct',
            'cost' => 'required|array|list|size:' . count((array) $request->input('ids')),
            'cost.*' => 'required|numeric|min:0|max:999999999',
            'multiply_qty' => 'required|array|list|size:' . count((array) $request->input('ids')),
            'multiply_qty.*' => 'required|boolean',
        ]);

        DB::transaction(function () use ($validated, $seller) {
            foreach ($validated['ids'] as $key => $id) {
                $categoryShippingCost = CategoryShippingCost::where('seller_id', $seller['id'])->lockForUpdate()->findOrFail($id);
                $categoryShippingCost->cost = Convert::usd($validated['cost'][$key]);
                $categoryShippingCost->multiply_qty = $validated['multiply_qty'][$key];
                $categoryShippingCost->save();
            }
        });

        return response()->json([
            'success' => translate('successfully_updated')
        ]);

    }
}
