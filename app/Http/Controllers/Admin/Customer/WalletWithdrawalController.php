<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Http\Controllers\Controller;
use App\Models\OrderAdminPurchaseRefund;
use App\Services\AdminCheckoutCancellationService;
use App\Services\CustomerPayoutMethodService;
use App\Services\CustomerWalletWithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One place for customer money going out: refunds of canceled orders waiting for
 * their date, payout methods to approve, withdrawal requests, manual deposits
 * (customer or vendor) and the fees and periods behind all of them.
 */
class WalletWithdrawalController extends Controller
{
    public const TABS = ['requests', 'refunds', 'methods', 'deposit', 'settings'];

    public function index(Request $request, CustomerWalletWithdrawalService $service, CustomerPayoutMethodService $methods, AdminCheckoutCancellationService $cancellations)
    {
        $filters = $request->validate(['status' => 'nullable|in:pending,approved,completed,rejected', 'tab' => 'nullable|in:'.implode(',', self::TABS),
            'deposit_type' => 'nullable|in:customer,vendor', 'deposit_q' => 'nullable|string|max:191']);
        $status = $filters['status'] ?? null;
        $tab = $filters['tab'] ?? 'requests';
        $counts = DB::table('customer_wallet_withdrawals')->selectRaw('status, count(*) as total, sum(net_amount) as net')->groupBy('status')->get()->keyBy('status');
        $refundReasons = [AdminCheckoutCancellationService::REASON, 'customer_canceled_waiting_for_package'];
        $depositType = $filters['deposit_type'] ?? 'customer';
        $depositTerm = trim((string) ($filters['deposit_q'] ?? ''));

        return view('admin-views.customer.withdrawals', [
            'tab' => $tab, 'status' => $status, 'counts' => $counts,
            'withdrawals' => DB::table('customer_wallet_withdrawals')
                ->leftJoin('users', 'users.id', '=', 'customer_wallet_withdrawals.customer_id')
                ->select('customer_wallet_withdrawals.*', 'users.f_name', 'users.l_name', 'users.phone')
                ->when($status, fn ($q) => $q->where('customer_wallet_withdrawals.status', $status))
                ->orderByDesc('customer_wallet_withdrawals.id')->paginate(30, ['*'], 'page')->withQueryString(),
            'dueCount' => DB::table('customer_wallet_withdrawals')->where('status', 'approved')->where('due_at', '<=', now())->count(),
            'refunds' => OrderAdminPurchaseRefund::query()->with('order.customer:id,f_name,l_name,phone')
                ->where(fn ($q) => $q->whereIn('reason', $refundReasons)->orWhere('status', 'scheduled'))
                ->orderByRaw("CASE WHEN status IN ('scheduled','wallet_approved','customer_requested') THEN 0 ELSE 1 END")
                ->orderBy('due_at')->paginate(25, ['*'], 'refunds_page')->withQueryString(),
            'pendingRefunds' => OrderAdminPurchaseRefund::query()->whereIn('status', ['scheduled', 'wallet_approved', 'customer_requested'])->count(),
            'payoutMethods' => $methods->available() ? \App\Models\CustomerPayoutMethod::query()->with('customer:id,f_name,l_name,phone')
                ->whereIn('status', ['pending', 'approved', 'rejected'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(25, ['*'], 'methods_page')->withQueryString() : null,
            'pendingMethods' => $methods->available() ? \App\Models\CustomerPayoutMethod::query()->where('status', 'pending')->count() : 0,
            'depositType' => $depositType, 'depositTerm' => $depositTerm,
            'depositResults' => $tab === 'deposit' && $depositTerm !== '' ? app(\App\Services\AdminAccountPasswordService::class)->search($depositType, $depositTerm) : collect(),
            'feePercent' => $service->feePercent(), 'withdrawalDays' => $service->days(), 'refundDays' => $cancellations->defaultDays(),
            'sellerOperatingDays' => app(\App\Services\SellerWithdrawalService::class)->payoutDays('operating'),
            'sellerSalesDays' => app(\App\Services\SellerWithdrawalService::class)->payoutDays('available'),
        ]);
    }

    public function settings(Request $request)
    {
        abort_unless(\App\Utils\Helpers::module_permission_check('business_settings'), 403);
        $data = $request->validate([
            'fee_percent' => 'required|numeric|between:0,100|decimal:0,2',
            'days' => 'required|integer|between:1,30',
            'refund_days' => 'sometimes|required|integer|between:0,60',
            'seller_operating_days' => 'sometimes|required|integer|between:15,30',
            'seller_sales_days' => 'sometimes|required|integer|between:1,30',
        ]);
        DB::transaction(function () use ($data) {
            \App\Models\BusinessSetting::updateOrCreate(['type' => 'customer_withdrawal_fee_percent'], ['value' => (string) $data['fee_percent']]);
            \App\Models\BusinessSetting::updateOrCreate(['type' => 'customer_withdrawal_days'], ['value' => (string) $data['days']]);
            foreach (['refund_days' => 'customer_purchase_refund_delay_days', 'seller_operating_days' => 'seller_operating_refund_days', 'seller_sales_days' => 'seller_sales_withdrawal_days'] as $input => $key) {
                if (isset($data[$input])) \App\Models\BusinessSetting::updateOrCreate(['type' => $key], ['value' => (string) $data[$input]]);
            }
        });
        return redirect()->route('admin.customer-withdrawals.index', ['tab' => 'settings'])->with('success', 'اتحفظت الرسوم والمدد.');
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

    public function reviewMethod(Request $request, int $method, CustomerPayoutMethodService $methods)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:1000|required_if:decision,reject']);
        $methods->review($method, (int) auth('admin')->id(), $data['decision'] === 'approve', $data['note'] ?? null);
        return back()->with('success', $data['decision'] === 'approve' ? 'اتعتمدت طريقة الاستلام.' : 'اترفضت طريقة الاستلام واتبعت السبب للعميل.');
    }

    public function releaseRefund(int $refund, AdminCheckoutCancellationService $cancellations)
    {
        \App\Services\CustomerAccountAccess::authorize('refunds_manage');
        try {
            $cancellations->releaseNow($refund);
        } catch (\DomainException $e) {
            return back()->withErrors(['refund' => $e->getMessage()]);
        }
        return back()->with('success', 'اتضاف المبلغ لمحفظة العميل، ووصله إشعار.');
    }

    public function manualRefund(Request $request, int $refund, AdminCheckoutCancellationService $cancellations)
    {
        \App\Services\CustomerAccountAccess::authorize('refunds_manage');
        $data = $request->validate(['amount' => 'required|numeric|gt:0|max:999999999', 'note' => 'nullable|string|max:1000', 'verified' => 'accepted']);
        try {
            $cancellations->depositManually($refund, (float) $data['amount'], (string) ($data['note'] ?? ''), (int) auth('admin')->id());
        } catch (\DomainException $e) {
            return back()->withErrors(['refund' => $e->getMessage()]);
        }
        return back()->with('success', 'اتعمل الإيداع اليدوي، والإضافة التلقائية للطلب ده اتلغت عشان المبلغ ميتضافش مرتين.');
    }
}
