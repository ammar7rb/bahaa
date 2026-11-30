<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CustomerPasswordChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountSettingsController extends Controller
{
    public function password(Request $request, CustomerPasswordChangeService $service): RedirectResponse|JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string|max:255',
            'password' => 'required|string|min:8|max:255|confirmed',
        ]);

        $api = $request->is('api/*');
        $customerId = $api ? $request->user('api')->id : auth('customer')->id();
        DB::transaction(function () use ($request, $service, $customerId) {
            $customer = User::lockForUpdate()->findOrFail($customerId);
            $customer->password = $service->password($customer, $request);
            $customer->save();
        });

        if ($api) {
            return response()->json(['status' => 'updated']);
        }

        $request->session()->regenerate();

        return back()->with('settings_status', translate('updated_successfully'));
    }
}
