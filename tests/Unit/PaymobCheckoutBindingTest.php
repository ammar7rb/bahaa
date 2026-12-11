<?php

namespace Tests\Unit;

use App\Http\Controllers\Payment_Methods\PaymobController;
use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymobCheckoutBindingTest extends TestCase
{
    public function test_confirmed_payment_is_routed_by_provider_order_with_or_without_browser_session(): void
    {
        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('payment_method');
            $table->decimal('payment_amount', 18, 2);
            $table->string('currency_code');
            $table->json('additional_data');
            $table->boolean('is_paid')->default(false);
            $table->string('transaction_id')->nullable();
            $table->string('success_hook')->default('test_hook_not_installed');
            $table->timestamps();
        });
        foreach (['original' => '1001', 'replacement' => '1002'] as $id => $providerOrder) {
            DB::table('payment_requests')->insert([
                'id' => $id,
                'payment_method' => 'paymob_accept',
                'payment_amount' => 120,
                'currency_code' => 'EGP',
                'additional_data' => json_encode(['paymob_order_ids' => [$providerOrder]]),
            ]);
        }
        $controller = new class(new PaymentRequest(), new User()) extends PaymobController {
            public function payment_config($key, $settings_type): ?object
            {
                return (object) ['mode' => 'test', 'test_values' => json_encode(['hmac' => 'fixture-only'])];
            }

            public function payment_response($payment_info, $payment_flag): Application|JsonResponse|Redirector|RedirectResponse|ApplicationContract
            {
                return response()->json(['payment' => $payment_info->id, 'status' => $payment_flag]);
            }
        };

        $this->withSession(['payment_id' => 'replacement']);
        $first = $controller->callback($this->confirmedResponse('1001', '501'));
        $this->assertSame(['payment' => 'original', 'status' => 'success'], $first->getData(true));
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', 'replacement')->value('is_paid'));

        session()->forget('payment_id');
        $second = $controller->callback($this->confirmedResponse('1002', '502'));
        $this->assertSame(['payment' => 'replacement', 'status' => 'success'], $second->getData(true));
        $this->assertSame(['501', '502'], DB::table('payment_requests')->orderBy('id')->pluck('transaction_id')->all());
    }

    private function confirmedResponse(string $order, string $transaction): Request
    {
        $fields = [
            'amount_cents' => '12000', 'currency' => 'EGP', 'id' => $transaction,
            'order' => $order, 'pending' => 'false', 'success' => 'true',
        ];
        $fields['hmac'] = hash_hmac('sha512', implode('', $fields), 'fixture-only');

        return Request::create('/', 'GET', $fields);
    }
}
