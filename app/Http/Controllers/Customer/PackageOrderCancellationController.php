<?php
namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CustomerOrderGroupService;
use App\Services\CustomerPackageCancellationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PackageOrderCancellationController extends Controller
{
    public function request(Request $request, int $order, CustomerPackageCancellationService $service)
    {
        $customer = $request->is('api/*') ? $request->user('api') : $request->user('customer');
        abort_unless($customer, 401);
        $lead = Order::where('customer_id', $customer->id)->where('is_guest', 0)->findOrFail($order);
        // Cancel every vendor part of the same checkout, not one product at a time.
        $refunds = collect();
        $firstError = null;
        foreach (app(CustomerOrderGroupService::class)->siblings($lead) as $part) {
            try {
                $refunds->push($service->request((int) $customer->id, (int) $part->id));
            } catch (ValidationException $exception) {
                if ((int) $part->id === (int) $lead->id) $firstError = $exception;
            }
        }
        if ($refunds->isEmpty()) throw $firstError ?? ValidationException::withMessages(['order' => 'لا يمكن إلغاء هذا الطلب حاليًا.']);
        $refund = $refunds->first();
        $payload = ['message' => 'تم إلغاء الطلب وطلب رد المبلغ. ستراجعه الإدارة خلال ١٥ إلى ٣٠ يومًا من تاريخ الطلب.',
            'refund' => ['id' => $refund->id, 'amount' => (float) $refunds->sum('amount'), 'status' => $refund->status,
                'requested_at' => $refund->created_at?->toIso8601String(), 'due_at' => $refund->due_at?->toIso8601String()]];
        return $request->is('api/*') ? response()->json($payload) : back()->with('customer_cancel_message', $payload['message']);
    }
}
