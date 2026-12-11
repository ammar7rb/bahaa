<?php

namespace Tests\Unit;

use App\Http\Controllers\Vendor\VendorAccountController;
use App\Models\Seller;
use App\Models\VendorAccountProfile;
use App\Services\VendorInboxService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VendorAccountAndInboxTest extends TestCase
{
    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('DOMAIN_POINTED_DIRECTORY')) define('DOMAIN_POINTED_DIRECTORY', 'public');
        Schema::create('sellers', function (Blueprint $t) {
            $t->id(); $t->string('f_name'); $t->string('l_name'); $t->string('phone'); $t->string('email');
            $t->string('password'); $t->string('image')->nullable(); $t->timestamp('phone_verified_at')->nullable(); $t->timestamps();
        });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id'); $t->string('name'); $t->text('address'); $t->string('contact'); $t->string('tax_identification_number')->nullable(); $t->timestamps(); });
        Schema::create('storages', function (Blueprint $t) { $t->id(); $t->string('data_type'); $t->unsignedBigInteger('data_id'); $t->string('key'); $t->string('value'); $t->timestamps(); });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seller_id'); $t->string('seller_is')->default('seller'); $t->string('order_status')->default('pending');
            $t->boolean('checked')->default(false);
            $t->decimal('order_amount', 24, 3)->default(1000); $t->string('commerce_flow_version')->nullable(); $t->string('commerce_flow_status')->nullable();
            $t->string('admin_order_review_status')->nullable(); $t->string('post_purchase_status')->nullable(); $t->uuid('seller_restricted_access_token')->nullable(); $t->timestamps();
        });
        Schema::create('seller_order_insurances', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id'); $t->unsignedBigInteger('order_id'); $t->string('status'); $t->string('payment_status'); $t->decimal('amount', 24, 3)->default(100); $t->timestamps(); });
        Schema::create('notifications', function (Blueprint $t) { $t->id(); $t->string('sent_to'); $t->string('sent_by')->default('admin'); $t->unsignedBigInteger('seller_id')->nullable(); $t->string('title'); $t->text('description'); $t->boolean('status')->default(true); $t->string('image')->nullable(); $t->timestamps(); });
        Schema::create('notification_seens', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id'); $t->unsignedBigInteger('notification_id'); $t->timestamps(); });
        Schema::create('seller_activation_tickets', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id'); $t->timestamps(); });
        Schema::create('seller_activation_ticket_messages', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_activation_ticket_id'); $t->string('sender_type'); $t->text('body'); $t->json('attachments')->nullable(); $t->timestamps(); });
        Schema::create('payment_requests', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('attribute'); $t->unsignedBigInteger('attribute_id'); $t->unsignedBigInteger('payer_id'); $t->boolean('is_paid'); $t->decimal('payment_amount', 24, 3); $t->string('currency_code'); $t->string('payment_method'); $t->string('transaction_id')->nullable(); $t->timestamps(); });
        (require database_path('migrations/2026_10_06_120000_create_vendor_account_profiles_and_inbox_reads.php'))->up();
        (require database_path('migrations/2026_10_07_120000_create_vendor_support_threads.php'))->up();
        (require database_path('migrations/2026_11_11_130000_add_vendor_support_message_sender.php'))->up();
        DB::table('sellers')->insert(['id' => 8, 'f_name' => 'Ahmed', 'l_name' => 'Ali', 'phone' => '+201000000008', 'email' => 'vendor@example.test', 'password' => Hash::make('OldPassword!1'), 'phone_verified_at' => now(), 'created_at' => now()->subDay(), 'updated_at' => now()]);
        DB::table('shops')->insert(['seller_id' => 8, 'name' => 'Store', 'address' => 'Cairo', 'contact' => '+201000000008']);
        $this->seller = Seller::findOrFail(8);
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([['code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr']])]);
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'single_currency']);
        session(['local' => 'en', 'direction' => 'ltr']);
        Storage::fake('local'); Storage::fake('public');
    }

    private function request(array $input = [], array $files = []): Request
    {
        $request = Request::create('/api/v3/seller/account', 'POST', $input, [], $files);
        $request->setLaravelSession(app('session.store'));
        $request->attributes->set('seller', $this->seller);
        $request->merge(['seller' => $this->seller]);
        return $request;
    }

    private function input(): array
    {
        return ['f_name' => 'Updated', 'l_name' => 'Vendor', 'email' => 'vendor@example.test', 'store_name' => 'Updated store',
            'phone_numbers' => ['+201111111111', '+201222222222'], 'store_addresses' => ['Cairo address', 'Alex address'],
            'commercial_registration' => 'CR 123', 'tax_card' => 'Tax 456'];
    }

    public function test_closure_requires_confirmation_password_and_full_reason_and_notifies_through_vendor_inbox(): void
    {
        $controller = new VendorAccountController();
        $valid = ['current_password' => 'OldPassword!1', 'reason' => str_repeat('a', 150), 'confirmation' => 'DELETE'];
        foreach (['current_password' => 'wrong', 'reason' => str_repeat('a', 149), 'confirmation' => 'yes'] as $field => $invalid) {
            try {
                $controller->requestClosure($this->request(array_replace($valid, [$field => $invalid])));
                $this->fail('Incomplete closure request accepted');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $this->assertSame(0, DB::table('vendor_support_messages')->count());
        $this->assertSame(202, $controller->requestClosure($this->request($valid))->getStatusCode());
        $this->assertSame(202, $controller->requestClosure($this->request($valid))->getStatusCode());
        $this->assertSame(1, DB::table('vendor_support_threads')->where('seller_id', 8)->where('status', 'open')->count());
        $this->assertSame(1, DB::table('vendor_support_messages')->where('sender_seller_id', 8)->where('admin_id', 0)->where('body', $valid['reason'])->count());
        $this->assertNotNull($this->seller->fresh());
    }

    public function test_profile_persists_multiple_contacts_documents_and_keeps_login_identity(): void
    {
        $controller = new VendorAccountController();
        Model::withoutEvents(fn () => $controller->update($this->request($this->input(), ['image' => UploadedFile::fake()->image('avatar.png'), 'commercial_document' => UploadedFile::fake()->image('registration.png'), 'tax_document' => UploadedFile::fake()->image('tax.png')])));
        $profile = VendorAccountProfile::where('seller_id', 8)->firstOrFail();
        $this->assertSame(['01111111111', '01222222222'], $profile->phone_numbers);
        $this->assertSame($this->input()['store_addresses'], $profile->store_addresses);
        $this->assertSame('+201000000008', $this->seller->fresh()->phone);
        $this->assertNotNull($this->seller->fresh()->phone_verified_at);
        $this->assertSame('Updated store', DB::table('shops')->value('name'));
        Storage::disk('local')->assertExists($profile->commercial_document);
        Storage::disk('public')->assertMissing($profile->commercial_document);
        $this->assertNotNull($this->seller->fresh()->image);
        Storage::disk('public')->assertMissing('seller/'.$this->seller->fresh()->image);
        Storage::disk('local')->assertExists('private-account-photos/seller/'.$this->seller->fresh()->image);
        $payload = $controller->show($this->request())->getData(true);
        $this->assertSame('M000008', $payload['account_id']);
        $this->assertArrayNotHasKey('commercial_document', $payload);
        $this->assertTrue($payload['tax_document_uploaded']);
        $this->assertSame(200, $controller->document($this->request(), 'tax')->getStatusCode());
    }

    public function test_document_access_is_owned_by_authenticated_seller(): void
    {
        DB::table('vendor_account_profiles')->insert(['seller_id' => 99, 'commercial_document' => 'vendor-documents/99/private.png']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new VendorAccountController())->document($this->request(), 'commercial');
    }

    public function test_profile_rejects_invalid_uploads_and_empty_contacts_before_saving(): void
    {
        $input = $this->input(); $input['phone_numbers'] = [];
        try { (new VendorAccountController())->update($this->request($input, ['tax_document' => UploadedFile::fake()->create('bad.svg', 20, 'image/svg+xml')])); $this->fail('Invalid data was accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('phone_numbers', $e->errors()); $this->assertArrayHasKey('tax_document', $e->errors()); }
        $this->assertSame(0, VendorAccountProfile::count());
    }

    public function test_changing_login_email_requires_current_password_and_leaves_regular_profile_updates_available(): void
    {
        $controller = new VendorAccountController();
        $input = array_replace($this->input(), ['email' => 'updated@example.test']);
        foreach (['', 'wrong'] as $password) {
            try {
                $controller->update($this->request($input + ['current_password' => $password]));
                $this->fail('Changing the email should require the current password.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('current_password', $exception->errors());
                $this->assertSame('vendor@example.test', $this->seller->fresh()->email);
                $this->assertSame(0, VendorAccountProfile::count());
            }
        }
        Model::withoutEvents(fn () => $controller->update($this->request($input + ['current_password' => 'OldPassword!1'])));
        $this->assertSame('updated@example.test', $this->seller->fresh()->email);
        $this->assertSame('+201000000008', $this->seller->fresh()->phone);
    }

    public function test_legacy_v3_profile_accepts_only_non_identity_changes(): void
    {
        $payload = ['f_name' => 'Updated', 'l_name' => 'Vendor', 'phone' => '01000000008'];
        foreach ([['phone' => '01000000009'], ['password' => 'Different!123']] as $change) {
            $request = $this->legacyProfileRequest(array_replace($payload, $change));
            try {
                $request->validateResolved();
                $this->fail('Legacy profile updates must preserve sign-in credentials.');
            } catch (\Illuminate\Http\Exceptions\HttpResponseException $exception) {
                $this->assertSame(403, $exception->getResponse()->getStatusCode());
            }
        }
        $request = $this->legacyProfileRequest($payload);
        $request->validateResolved();
        $controller = app(\App\Http\Controllers\RestAPI\v3\seller\SellerController::class);
        $this->assertSame(200, $controller->seller_info_update($request)->getStatusCode());
        $saved = $this->seller->fresh();
        $this->assertSame('Updated', $saved->f_name);
        $this->assertSame('+201000000008', $saved->phone);
        $this->assertTrue(Hash::check('OldPassword!1', $saved->password));
    }

    private function legacyProfileRequest(array $payload): \App\Http\Requests\API\v3\SellerUpdateRequest
    {
        $request = \App\Http\Requests\API\v3\SellerUpdateRequest::create('/api/v3/seller/seller-update', 'PUT', $payload);
        $request->merge(['seller' => $this->seller]);
        return $request->setContainer($this->app)->setRedirector($this->app['redirect']);
    }

    public function test_password_requires_current_password_and_persists_a_hash(): void
    {
        $controller = new VendorAccountController();
        $input = ['current_password' => 'wrong', 'password' => 'NewPassword!2', 'password_confirmation' => 'NewPassword!2'];
        try { $controller->password($this->request($input)); $this->fail('Wrong password accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('current_password', $e->errors()); }
        $input['current_password'] = 'OldPassword!1';
        Model::withoutEvents(fn () => $controller->password($this->request($input)));
        $this->assertTrue(Hash::check('NewPassword!2', $this->seller->fresh()->password));
    }

    public function test_badges_are_scoped_and_reading_never_accepts_or_unlocks_an_order(): void
    {
        DB::table('orders')->insert(['id' => 123321, 'seller_id' => 8, 'commerce_flow_version' => config('order_commerce.new_flow_version'), 'commerce_flow_status' => 'seller_insurance_pending', 'admin_order_review_status' => 'approved', 'seller_restricted_access_token' => 'secret-order-token', 'created_at' => now()]);
        DB::table('seller_order_insurances')->insert(['seller_id' => 8, 'order_id' => 123321, 'status' => 'pending_payment', 'payment_status' => 'unpaid']);
        DB::table('seller_activation_tickets')->insert([['id' => 1, 'seller_id' => 8], ['id' => 2, 'seller_id' => 99]]);
        DB::table('seller_activation_ticket_messages')->insert([
            ['seller_activation_ticket_id' => 1, 'sender_type' => 'admin', 'body' => 'Admin message'],
            ['seller_activation_ticket_id' => 1, 'sender_type' => 'seller', 'body' => 'Seller reply'],
            ['seller_activation_ticket_id' => 2, 'sender_type' => 'admin', 'body' => 'Other vendor secret'],
        ]);
        DB::table('vendor_support_threads')->insert(['id' => 1, 'seller_id' => 8, 'created_by_admin_id' => 1, 'subject' => 'Shipping issue', 'status' => 'open']);
        DB::table('vendor_support_messages')->insert(['id' => 1, 'vendor_support_thread_id' => 1, 'admin_id' => 1, 'body' => 'Support message', 'created_at' => now()]);
        DB::table('vendor_inbox_reads')->insert(['seller_id' => 8, 'kind' => 'message', 'record_id' => 1]);
        $service = app(VendorInboxService::class);
        $snapshot = $service->snapshot($this->seller);
        $this->assertSame(['orders' => 1, 'notifications' => 1, 'order_notifications' => 1, 'general_notifications' => 0, 'messages' => 1], $snapshot['counts']);
        $this->assertSame('***321', $snapshot['notifications'][0]['order_reference']);
        $this->assertStringNotContainsString('Admin message', json_encode($snapshot));
        $this->assertCount(1, $snapshot['threads']);
        $this->assertSame('Shipping issue', $snapshot['threads'][0]['title']);
        $this->assertStringNotContainsString('123321', json_encode($snapshot));
        $service->read($this->seller, 'order_alert', 'secret-order-token');
        $service->read($this->seller, 'message', '1');
        // Owner's rule: opening the order clears its alert.
        $this->assertSame(['orders' => 1, 'notifications' => 0, 'order_notifications' => 0, 'general_notifications' => 0, 'messages' => 0], $service->snapshot($this->seller)['counts']);
        $service->readAll($this->seller);
        $this->assertSame(0, $service->snapshot($this->seller)['counts']['order_notifications']);
        $this->assertSame('pending', DB::table('orders')->value('order_status'));
        $this->assertSame('unpaid', DB::table('seller_order_insurances')->value('payment_status'));
    }

    public function test_closed_and_preparing_orders_remain_in_history_without_new_badges(): void
    {
        foreach (['confirmed', 'processing', 'canceled', 'delivered'] as $index => $status) {
            DB::table('orders')->insert(['id' => 200 + $index, 'seller_id' => 8, 'order_status' => $status, 'created_at' => now()]);
        }
        $inbox = app(VendorInboxService::class);
        $this->assertSame(1, $inbox->countNewOrders($this->seller));
        $this->assertSame(1, $inbox->snapshot($this->seller)['counts']['order_notifications']);
        $this->assertCount(4, $inbox->snapshot($this->seller)['notifications']);
    }

    public function test_vendor_cannot_acknowledge_another_vendors_message(): void
    {
        DB::table('vendor_support_threads')->insert(['id' => 2, 'seller_id' => 99, 'created_by_admin_id' => 1, 'subject' => 'Private']);
        DB::table('vendor_support_messages')->insert(['id' => 2, 'vendor_support_thread_id' => 2, 'admin_id' => 1, 'body' => 'Private']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(VendorInboxService::class)->read($this->seller, 'message', '2');
    }

    public function test_support_threads_group_messages_and_keep_read_acknowledgements_explicit(): void
    {
        $thread = \App\Models\VendorSupportThread::create(['seller_id' => 8, 'created_by_admin_id' => 1, 'subject' => 'Product review']);
        $first = $thread->messages()->create(['admin_id' => 1, 'body' => 'First message']);
        $second = $thread->messages()->create(['admin_id' => 1, 'body' => 'New message']);
        $service = app(VendorInboxService::class);
        $snapshot = $service->snapshot($this->seller);
        $this->assertCount(1, $snapshot['threads']);
        $this->assertSame(2, $snapshot['counts']['messages']);
        $this->assertSame(2, $snapshot['threads'][0]['unread_count']);
        $history = $service->thread($this->seller, $thread->id);
        $this->assertCount(2, $history['messages']);
        $this->assertSame(0, DB::table('vendor_inbox_reads')->count());
        $service->read($this->seller, 'message', (string) $first->id);
        $this->assertSame(1, $service->snapshot($this->seller)['counts']['messages']);
        $thread->update(['status' => 'closed']);
        $this->assertSame('closed', $service->thread($this->seller, $thread->id)['status']);
        $this->assertSame('New message', $service->snapshot($this->seller)['threads'][0]['body']);
    }

    public function test_support_history_is_scoped_to_vendor(): void
    {
        $thread = \App\Models\VendorSupportThread::create(['seller_id' => 99, 'created_by_admin_id' => 1, 'subject' => 'Secret']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(VendorInboxService::class)->thread($this->seller, $thread->id);
    }

    public function test_admin_can_open_and_continue_a_persisted_support_conversation(): void
    {
        $admin = new \App\Models\Admin();
        $admin->id = 1;
        auth('admin')->setUser($admin);
        $controller = new \App\Http\Controllers\Admin\Vendor\VendorSupportController();
        $request = Request::create('/admin/vendor-support', 'POST', ['seller_id' => 8, 'subject' => 'Delivery issue', 'body' => 'We are reviewing your order']);
        $controller->store($request);
        $thread = \App\Models\VendorSupportThread::firstOrFail();
        $this->assertSame('Delivery issue', $thread->subject);
        $controller->reply(Request::create('/admin/vendor-support', 'POST', ['body' => 'Review complete']), $thread);
        $this->assertSame(2, $thread->messages()->count());
        $this->assertSame(2, app(VendorInboxService::class)->snapshot($this->seller)['counts']['messages']);
        $controller->status(Request::create('/admin/vendor-support', 'POST', ['status' => 'closed']), $thread);
        $this->assertSame('closed', $thread->fresh()->status);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->reply(Request::create('/admin/vendor-support', 'POST', ['body' => 'Blocked']), $thread);
    }

    public function test_payment_callback_rejects_unpersisted_pending_and_underpaid_results(): void
    {
        DB::table('seller_order_insurances')->insert(['id' => 1, 'seller_id' => 8, 'order_id' => 10, 'status' => 'pending_payment', 'payment_status' => 'unpaid', 'amount' => 100]);
        $service = \Mockery::mock(\App\Services\SellerOrderInsuranceService::class);
        $service->shouldNotReceive('markPaid');
        app()->instance(\App\Services\SellerOrderInsuranceService::class, $service);
        seller_order_insurance_payment_success(['id' => 'forged', 'is_paid' => 1]);
        DB::table('payment_requests')->insert(['id' => 'pending', 'attribute' => 'seller_order_insurance', 'attribute_id' => 1, 'payer_id' => 8, 'is_paid' => false, 'payment_amount' => 100, 'currency_code' => 'EGP', 'payment_method' => 'gateway']);
        seller_order_insurance_payment_success(['id' => 'pending', 'is_paid' => 1]);
        DB::table('payment_requests')->where('id', 'pending')->update(['is_paid' => true, 'payment_amount' => 25]);
        seller_order_insurance_payment_success(['id' => 'pending', 'is_paid' => 1]);
        $this->assertSame('unpaid', DB::table('seller_order_insurances')->value('payment_status'));
    }

    public function test_payment_callback_uses_verified_amount_and_vendor_from_the_database(): void
    {
        DB::table('seller_order_insurances')->insert(['id' => 1, 'seller_id' => 8, 'order_id' => 10, 'status' => 'pending_payment', 'payment_status' => 'unpaid', 'amount' => 100]);
        DB::table('payment_requests')->insert(['id' => 'verified', 'attribute' => 'seller_order_insurance', 'attribute_id' => 1, 'payer_id' => 8, 'is_paid' => true, 'payment_amount' => 100, 'currency_code' => 'EGP', 'payment_method' => 'gateway', 'transaction_id' => 'verified-transaction']);
        $service = \Mockery::mock(\App\Services\SellerOrderInsuranceService::class);
        $service->shouldReceive('markPaid')->once()->withArgs(fn ($insurance, $method, $reference, $admin, $note) => $insurance->seller_id === 8 && $method === 'gateway' && $reference === 'verified-transaction')->andReturn(\App\Models\SellerOrderInsurance::find(1));
        app()->instance(\App\Services\SellerOrderInsuranceService::class, $service);
        seller_order_insurance_payment_success(['id' => 'verified', 'payer_id' => 99, 'payment_amount' => 1]);
        $this->assertTrue(true);
    }
}
