<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\User;
use App\Services\AdminNotificationInbox;
use App\Services\CustomerCommunicationService;
use App\Services\CustomerTransferInformationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Review file "مراجعه1", points 13–26 (and the decision on point 4). */
class AccountReviewRound2Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('DOMAIN_POINTED_DIRECTORY')) define('DOMAIN_POINTED_DIRECTORY', 'public');
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->string('customer_event_key')->nullable()->unique();
            $t->string('sent_to'); $t->string('sent_by'); $t->string('title'); $t->text('description');
            $t->string('image')->default(''); $t->integer('status')->default(1); $t->integer('notification_count')->default(1); $t->timestamps();
        });
        Schema::create('notification_seens', function (Blueprint $t) { $t->id(); $t->integer('user_id')->nullable(); $t->integer('notification_id'); $t->timestamps(); });
        Schema::create('admin_notification_reads', function (Blueprint $t) { $t->id(); $t->integer('admin_id'); $t->string('event_key'); $t->timestamp('read_at')->nullable(); $t->unique(['admin_id', 'event_key']); });
    }

    private function notice(int $id, int $customer, string $title = 'تحديث'): void
    {
        DB::table('notifications')->insert(['id' => $id, 'customer_id' => $customer, 'sent_to' => 'customer', 'sent_by' => 'admin',
            'title' => $title, 'description' => 'تفاصيل الإشعار كاملة', 'created_at' => now(), 'updated_at' => now()]);
    }

    // 4. Vendors sign up without a shop name or address, on the website too.

    public function test_vendor_web_sign_up_has_optional_shop_fields(): void
    {
        $rules = (new \App\Http\Requests\Vendor\VendorAddRequest)->rules();
        $this->assertStringStartsWith('nullable', $rules['shop_name']);
        $this->assertStringStartsWith('nullable', $rules['shop_address']);
        $form = file_get_contents(resource_path('themes/theme_aster/theme-views/seller-views/auth/partial/vendor-information-form.blade.php'));
        $this->assertStringNotContainsString('required></textarea>', $form);
        $this->assertDoesNotMatchRegularExpression('/name="shop_name"[^>]*required/', $form);
    }

    // 16. Opening the page a notification points to reads it.

    public function test_opening_a_notification_page_lowers_the_admin_counter(): void
    {
        $admin = new Admin(); $admin->id = 7; auth('admin')->setUser($admin);
        $items = collect([
            ['key' => 'order:1', 'url' => 'https://sigma.test/admin/orders/1', 'unread' => true],
            ['key' => 'order:2', 'url' => 'https://sigma.test/admin/orders/2', 'unread' => true],
        ]);
        $after = app(AdminNotificationInbox::class)->markOpenedPage($items, 'https://sigma.test/admin/orders/1#top');
        $this->assertFalse($after->firstWhere('key', 'order:1')['unread']);
        $this->assertTrue($after->firstWhere('key', 'order:2')['unread']);
        $this->assertSame(1, DB::table('admin_notification_reads')->where('admin_id', 7)->where('event_key', 'order:1')->count());
    }

    // 14. Opening a conversation in the admin panel reads it.

    public function test_opening_a_contact_conversation_marks_it_seen(): void
    {
        Schema::create('contacts', function (Blueprint $t) {
            $t->id(); foreach (['name', 'email', 'mobile_number', 'subject', 'message', 'sender_type'] as $c) $t->string($c)->nullable();
            $t->string('mobile_support_token_hash')->nullable(); $t->boolean('seen')->default(false); $t->text('reply')->nullable(); $t->string('feedback')->nullable(); $t->timestamps();
        });
        DB::table('contacts')->insert(['id' => 4, 'name' => 'محمود', 'subject' => 'استعادة كلمة المرور — تاجر', 'message' => 'x', 'seen' => 0]);
        $view = app(\App\Http\Controllers\Admin\HelpAndSupport\ContactController::class)->getView(4);
        $this->assertSame('admin-views.contacts.view', $view->name());
        $this->assertSame(1, (int) DB::table('contacts')->where('id', 4)->value('seen'));
    }

    // 17–18. Customer notifications: opened = read, and each one has a full page.

    public function test_customer_notifications_are_read_when_opened_and_have_a_full_page(): void
    {
        $this->notice(1, 1); $this->notice(2, 1); $this->notice(3, 2);
        $service = app(CustomerCommunicationService::class);
        $this->assertSame(2, $service->unreadNotifications(1)->count());

        $user = new User(); $user->id = 1; auth('customer')->setUser($user);
        $view = app(\App\Http\Controllers\Customer\NotificationCenterController::class)->show(1, $service);
        $this->assertSame('customer-account.notification-show', $view->name());
        $this->assertSame('تفاصيل الإشعار كاملة', $view->getData()['item']['description']);
        $this->assertSame(1, $service->unreadNotifications(1)->count());

        // Another customer's notification cannot be opened.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(\App\Http\Controllers\Customer\NotificationCenterController::class)->show(3, $service);
    }

    public function test_the_notifications_list_marks_what_it_shows_as_read(): void
    {
        $this->notice(1, 1); $this->notice(2, 1);
        $service = app(CustomerCommunicationService::class);
        $user = new User(); $user->id = 1; auth('customer')->setUser($user);
        $view = app(\App\Http\Controllers\Customer\NotificationCenterController::class)->index($service);
        $this->assertSame(0, $service->unreadNotifications(1)->count());
        $items = collect($view->getData()['notifications']->items());
        $this->assertTrue($items->every(fn ($item) => $item['is_new'] === true));
        $this->assertStringContainsString('/account-notifications/', $items->first()['open_url']);
    }

    // 15. The send button is an arrow, not the calendar fallback.

    public function test_send_and_attachment_icons_exist(): void
    {
        $send = view('customer-subscription.icon', ['name' => 'send'])->render();
        $calendar = view('customer-subscription.icon', ['name' => 'calendar'])->render();
        $this->assertNotSame($calendar, $send);
        $this->assertNotSame($calendar, view('customer-subscription.icon', ['name' => 'attachment'])->render());
    }

    // 19–20. Welcome texts.

    public function test_welcome_texts_follow_the_owner_wording(): void
    {
        $customer = file_get_contents(resource_path('themes/theme_sigma_care/theme-views/layouts/partials/_customer-welcome.blade.php'));
        $this->assertStringContainsString("' في سيجما',", $customer);
        $this->assertStringNotContainsString('سيجما كير', $customer);
        $messages = require resource_path('lang/ar/vendor-messages.php');
        $this->assertSame('مبروك حسابك الجديد، ابدأ بجني الأرباح', $messages['vendor_subscription_required_to_publish']);
        $this->assertStringNotContainsString('مجان', $messages['vendor_welcome_title'].$messages['vendor_welcome_badge']);
        $app = json_decode(file_get_contents(base_path('../vendor-app/assets/language/ar.json')), true);
        if ($app) $this->assertSame('مبروك حسابك الجديد، ابدأ بجني الأرباح', $app['vendor_subscription_required_to_publish']);
    }

    // 21–23. Checkout address.

    public function test_checkout_address_details_are_optional_and_lists_show_an_arrow(): void
    {
        $page = file_get_contents(resource_path('themes/theme_aster/theme-views/checkout/shipping.blade.php'));
        $this->assertMatchesRegularExpression('/<textarea name="address" id="address"(?![^>]*required)[^>]*>/', $page);
        $this->assertStringContainsString('<select name="state" id="state" class="form-select"', $page);
        $this->assertStringContainsString('background-image:url("data:image/svg+xml', file_get_contents(public_path('assets/front-end/css/care-checkout-address.css')));
        $options = file_get_contents(resource_path('views/customer-checkout/shipping-options.blade.php'));
        $this->assertStringNotContainsString('التوصيل بالطريقة العادية المتاحة', $options);
    }

    // 24–25. Wallet / InstaPay: number only; the sender's name never blocks payment.

    public function test_the_sender_name_is_optional_and_any_text_is_accepted(): void
    {
        $service = app(CustomerTransferInformationService::class);
        $this->assertSame(['sender_phone' => '01012345678'], $service->sender(['sender_phone' => '01012345678']));
        $this->assertSame('01012345678', $service->sender(['sender_phone' => '01012345678', 'sender_name' => '01012345678'])['sender_name']);
        $this->expectException(ValidationException::class);
        $service->sender(['sender_name' => 'محمد']);
    }

    public function test_the_recipient_box_shows_only_the_number(): void
    {
        $method = (object) ['method_fields' => [
            ['input_name' => 'اسم صاحب الحساب', 'input_data' => 'شركة سيجما'],
            ['input_name' => 'رقم المحفظة', 'input_data' => '01099999999'],
        ]];
        $html = view('customer-subscription.transfer-recipient', ['method' => $method, 'instapay' => false])->render();
        $this->assertStringContainsString('01099999999', $html);
        $this->assertStringNotContainsString('اسم صاحب الحساب', $html);
        $this->assertStringNotContainsString('شركة سيجما', $html);
    }

    // 26. The customer can change the photo by clicking it.

    public function test_the_sidebar_photo_uploads_on_click(): void
    {
        $aside = file_get_contents(resource_path('themes/theme_sigma_care/theme-views/partials/_profile-aside.blade.php'));
        $this->assertStringContainsString("data-avatar-upload=\"{{ route('customer.profile-image') }}\"", $aside);
        $this->assertStringContainsString('type="file"', $aside);
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('customer.profile-image'));
    }
}
