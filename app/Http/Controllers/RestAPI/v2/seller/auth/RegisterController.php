<?php

namespace App\Http\Controllers\RestAPI\v2\seller\auth;
use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\EgyptPhoneService;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{

    public function store(Request $request)
    {
        $request->merge([
            'phone' => app(EgyptPhoneService::class)->normalizeLocal($request->input('phone')),
        ]);

        $validator = Validator::make($request->all(), [
            'email'         => ['required', \App\Rules\UniqueAccountEmail::vendor()],
            'shop_address'  => 'required',
            'f_name'        => 'required',
            'l_name'        => 'required',
            'shop_name'     => 'required',
            'phone'         => ['required', 'regex:/^01[0125][0-9]{8}$/', new \App\Rules\UniqueSellerPhone],
            'password'      => 'required|min:8',
            'image'         => 'nullable|file|mimes:jpg,jpeg,png,gif|extensions:jpg,jpeg,png,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'logo'          => 'nullable|file|mimes:jpg,jpeg,png,gif|extensions:jpg,jpeg,png,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'banner'        => 'nullable|file|mimes:jpg,jpeg,png,gif|extensions:jpg,jpeg,png,gif|max:5120|dimensions:max_width=4096,max_height=4096',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        DB::beginTransaction();
        try {
            $seller = new Seller();
            $seller->f_name = $request->f_name;
            $seller->l_name = $request->l_name;
            $seller->phone = $request->phone;
            $seller->email = $request->email;
            $seller->image = $request->hasFile('image')
                ? ImageManager::upload('seller/', 'webp', $request->file('image'))
                : 'def.png';
            $seller->password = bcrypt($request->password);
            $seller->status =  'pending';
            $seller->save();

            $shop = new Shop();
            $shop->seller_id = $seller->id;
            $shop->name = $request->shop_name;
            $shop->address = $request->shop_address;
            $shop->contact = $request->phone;
            $shop->image = $request->hasFile('logo')
                ? ImageManager::uploadPublicRegistrationImage('shop/', $request->file('logo'))
                : 'def.png';
            $shop->banner = $request->hasFile('banner')
                ? ImageManager::uploadPublicRegistrationImage('shop/banner/', $request->file('banner'))
                : 'def.png';
            $shop->save();

            DB::table('seller_wallets')->insert([
                'seller_id' => $seller['id'],
                'withdrawn' => 0,
                'commission_given' => 0,
                'total_earning' => 0,
                'pending_withdraw' => 0,
                'delivery_charge_earned' => 0,
                'collected_cash' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(['message' => translate('Shop apply fail!')], 403);
        }

    }
}
