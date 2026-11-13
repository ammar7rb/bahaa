<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CreditRequestController extends Controller
{
    public function store(): JsonResponse
    {
        abort_unless(auth('customer')->check(), 401);
        $result = $this->submitFor((int) auth('customer')->id());

        return response()->json($result, $result['created'] ? 201 : 200);
    }

    /** Shared by the web form and the customer API; one open request per customer. */
    public function submitFor(int $customerId): array
    {
        return DB::transaction(function () use ($customerId) {
            // Serialize requests for this customer so repeated clicks create one open request.
            DB::table('users')->where('id', $customerId)->lockForUpdate()->firstOrFail();
            $pending = DB::table('support_tickets')->where('customer_id', $customerId)
                ->where('purpose', 'credit_limit_request')->where('status', 'open')->first();
            if ($pending) {
                return ['request_id' => $pending->id, 'created' => false];
            }
            $name = 'عميل';
            $contact = 'غير متوفر';
            try {
                $customer = DB::table('users')->where('id', $customerId)->first();
                if ($customer) {
                    $name = trim(($customer->f_name ?? '').' '.($customer->l_name ?? '')) ?: 'عميل';
                    $contact = ($customer->phone ?? null) ?: (($customer->email ?? null) ?: 'غير متوفر');
                }
            } catch (\Throwable $e) {
                report($e);
            }
            $id = DB::table('support_tickets')->insertGetId([
                'customer_id' => $customerId,
                'subject' => mb_substr('طلب التحقق من الحد الائتماني: '.$name, 0, 120),
                'description' => 'العميل '.$name.' (التواصل: '.$contact.') طلب تفعيل ميزة التقسيط المباشر واشتر الآن وادفع لاحقًا. يُرجى مراجعة الحد الائتماني والتواصل معه.',
                'type' => 'Partner request', 'priority' => 'Medium', 'status' => 'open',
                'purpose' => 'credit_limit_request', 'attachment' => '[]',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['request_id' => $id, 'created' => true];
        });
    }
}
