<?php

namespace App\Http\Controllers\RestAPI\v2\seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryShippingCost;
use App\Models\ShippingType;
use App\Services\CustomerThreeStepShippingService;
use App\Utils\Convert;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class shippingController extends Controller
{
    public function get_shipping_type(Request $request): JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $sellerShipping = ShippingType::where('seller_id', $seller['id'])->first();
        $shippingType = isset($sellerShipping) == true ? $sellerShipping->shipping_type : 'order_wise';

        return response()->json([
            'type' => $shippingType
        ]);
    }

    public function selected_shipping_type(Request $request): JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }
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

        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }
        $seller_id = $seller['id'];

        $all_category_ids = Category::where(['position' => 0])->pluck('id')->toArray();
        $category_shipping_cost_ids = CategoryShippingCost::where('seller_id', $seller_id)->pluck('category_id')->toArray();
        if (isset($all_category_ids)) {
            foreach ($all_category_ids as $id) {
                if (!in_array($id, $category_shipping_cost_ids)) {
                    $new_category_shipping_cost = new CategoryShippingCost;
                    $new_category_shipping_cost->seller_id = $seller_id;
                    $new_category_shipping_cost->category_id = $id;
                    $new_category_shipping_cost->cost = 0;
                    $new_category_shipping_cost->save();
                }
            }
        }
        $all_category_shipping_cost = CategoryShippingCost::with('category')->where('seller_id', $seller_id)->get();

        return response()->json([
            'all_category_shipping_cost' => $all_category_shipping_cost
        ]);
    }

    public function set_category_cost(Request $request): JsonResponse
    {
        if (app(CustomerThreeStepShippingService::class)->isEnabled()) {
            return response()->json(['message' => translate('Shipping is managed by admin')], 403);
        }

        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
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
