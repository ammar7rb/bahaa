<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Http\Controllers\Controller;
use App\Services\CustomerWalletWithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletWithdrawalController extends Controller
{
    public function index(CustomerWalletWithdrawalService $service)
    {
        $status = request()->validate(['status' => 'nullable|in:pending,approved,completed,rejected'])['status'] ?? null;
        $counts = DB::table('customer_wallet_withdrawals')->selectRaw('status, count(*) as total, sum(net_amount) as net')->groupBy('status')->get()->keyBy('status');
        return view('admin-views.customer.withdrawals', [
            'withdrawals' => DB::table('customer_wallet_withdrawals')
                ->leftJoin('users', 'users.id', '=', 'customer_wallet_withdrawals.customer_id')
                ->select('customer_wallet_withdrawals.*', 'users.f_name', 'users.l_name', 'users.phone')
                ->when($status, fn ($q) => $q->where('customer_wallet_withdrawals.status', $status))
                ->orderByDesc('customer_wallet_withdrawals.id')->paginate(30)->withQueryString(),
            'counts' => $counts, 'status' => $status,
            'dueCount' => DB::table('customer_wallet_withdrawals')->where('status', 'approved')->where('due_at', '<=', now())->count(),
            'feePercent' => $service->feePercent(), 'withdrawalDays' => $service->days(),
            'sellerOperatingDays' => app(\App\Services\SellerWithdrawalService::class)->payoutDays('operating'),
            'sellerSalesDays' => app(\App\Services\SellerWithdrawalService::class)->payoutDays('available'),
        ]);
    }

    public function settings(Request $request)
    {
        abort_unless(\App\Utils\Helpers::module_permission_check('business_settings'), 403);
        $data = $request->validate([
            'fee_percent' => 'required|numeric|between:0,100|decimal:0,2',
            'days' => 'required|integer|between:15,30',
            'seller_operating_days' => 'sometimes|required|integer|between:15,30',
            'seller_sales_days' => 'sometimes|required|integer|between:1,30',
        ]);
        DB::transaction(function () use ($data) {
            \App\Models\BusinessSetting::updateOrCreate(['type' => 'customer_withdrawal_fee_percent'], ['value' => (string) $data['fee_percent']]);
            \App\Models\BusinessSetting::updateOrCreate(['type' => 'customer_withdrawal_days'], ['value' => (string) $data['days']]);
            foreach (['seller_operating_days' => 'seller_operating_refund_days', 'seller_sales_days' => 'seller_sales_withdrawal_days'] as $input => $key) {
                if (isset($data[$input])) \App\Models\BusinessSetting::updateOrCreate(['type' => $key], ['value' => (string) $data[$input]]);
            }
        });
        return back()->with('success', 'تم حفظ نسبة الرسوم ومدة السحب.');
    }

    public function review(Request $request, int $id, CustomerWalletWithdrawalService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject,complete',
            'note' => 'nullable|string|max:1000|required_if:decision,reject',
            'reference' => 'nullable|string|max:191|required_if:decision,complete',
        ]);
        $service->review($id, (int) auth('admin')->id(), $data['decision'], $data['note'] ?? null, $data['reference'] ?? null);
        return back()->with('success', 'تم تحديث طلب السحب.');
    }
}
