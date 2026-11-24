<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\CustomerWalletWithdrawalService;
use App\Models\User;
use App\Utils\Convert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletWithdrawalController extends Controller
{
    public function index(Request $request, CustomerWalletWithdrawalService $service)
    {
        $customerId = (int) ($request->user()?->id ?: auth('customer')->id());
        $customer = User::findOrFail($customerId);

        $payload = [
            'balance' => max(0, (float) $customer->wallet_balance - $service->lockedCancellationCredit($customerId)),
            'feePercent' => $service->feePercent(),
            // Payout period set by the administration, counted from its approval.
            'withdrawalDays' => $service->days(),
            'payoutMethods' => app(\App\Services\CustomerPayoutMethodService::class)->forCustomer($customerId)
                ->map(fn ($m) => ['id' => $m->id, 'type' => $m->type, 'label' => $m->label(), 'summary' => $m->summary(), 'status' => $m->status, 'review_note' => $m->review_note])->values(),
            'payoutTypes' => \App\Models\CustomerPayoutMethod::TYPES,
            'withdrawals' => DB::table('customer_wallet_withdrawals')
                ->where('customer_id', $customerId)->latest('id')->paginate(10),
        ];
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json($payload);
        }

        return view('customer-account.withdrawals', $payload);
    }

    public function store(Request $request, CustomerWalletWithdrawalService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'currency_code' => 'required|string|size:3',
            'expected_fee_percent' => 'required|numeric|between:0,100',
            'request_key' => 'required|uuid',
            'acknowledge' => 'accepted',
            'payout_method_id' => 'nullable|integer|min:1',
        ]);
        $api = $request->is('api/*') || $request->expectsJson();
        if (!$api && $data['currency_code'] !== session('currency_code', getCurrencyCode(type: 'default'))) {
            return back()->withErrors(['amount' => 'تغيرت العملة المعروضة. حدّث الصفحة وراجع المبلغ قبل التأكيد.'])->withInput();
        }
        $amount = $api ? (float) $data['amount'] : (float) Convert::usdPaymentModule($data['amount'], $data['currency_code']);
        $customerId = (int) ($request->user()?->id ?: auth('customer')->id());
        $methodId = $data['payout_method_id'] ?? null;
        if (!$methodId && $api) {
            // Older app versions do not send a method: use the only approved one, if there is exactly one.
            $approved = app(\App\Services\CustomerPayoutMethodService::class)->forCustomer($customerId)->where('status', 'approved');
            if ($approved->count() === 1) $methodId = $approved->first()->id;
        }
        $withdrawal = $service->request($customerId, (float) $amount, (float) $data['expected_fee_percent'], $data['request_key'], $methodId ? (int) $methodId : null);
        if ($api) {
            return response()->json(['message' => 'تم تقديم طلب السحب للمراجعة.', 'withdrawal' => $withdrawal]);
        }

        return redirect()->route('customer.withdrawals.index')
            ->with('withdrawal_message', 'تم تقديم طلب السحب للمراجعة.');
    }

    public function storeMethod(Request $request, \App\Services\CustomerPayoutMethodService $methods)
    {
        $data = $request->validate([
            'type' => 'required|in:mobile_wallet,instapay,bank', 'holder_name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30', 'address' => 'nullable|string|max:80',
            'bank_name' => 'nullable|string|max:120', 'account_number' => 'nullable|string|max:40', 'iban' => 'nullable|string|max:40',
        ]);
        $method = $methods->add((int) ($request->user()?->id ?: auth('customer')->id()), $data);
        $message = 'اتضافت طريقة الاستلام، والإدارة هتراجعها وتعتمدها.';
        if ($request->is('api/*') || $request->expectsJson()) return response()->json(['message' => $message, 'method' => ['id' => $method->id, 'summary' => $method->summary(), 'status' => $method->status]], 201);
        return redirect()->route('customer.withdrawals.index')->with('withdrawal_message', $message);
    }

    public function destroyMethod(Request $request, int $method, \App\Services\CustomerPayoutMethodService $methods)
    {
        $methods->remove((int) ($request->user()?->id ?: auth('customer')->id()), $method);
        if ($request->is('api/*') || $request->expectsJson()) return response()->json(['message' => 'اتمسحت طريقة الاستلام.']);
        return redirect()->route('customer.withdrawals.index')->with('withdrawal_message', 'اتمسحت طريقة الاستلام.');
    }
}
