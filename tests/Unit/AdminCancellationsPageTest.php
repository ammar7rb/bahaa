<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminCancellationsPageTest extends TestCase
{
    public function test_cancellations_page_is_linked_in_the_admin_sidebars(): void
    {
        $v2 = file_get_contents(resource_path('views/layouts/admin/partials/v2/_orders-center.blade.php'));
        $this->assertStringContainsString("route('admin.orders.cancellations')", $v2);
        $this->assertStringNotContainsString('cancellations.seller-debts', $v2);
        $legacy = file_get_contents(resource_path('views/layouts/admin/partials/_side-bar.blade.php'));
        $this->assertStringContainsString("route('admin.orders.cancellations')", $legacy);
    }

    public function test_vendor_fee_is_fixed_by_the_system_not_typed_by_admin(): void
    {
        $page = file_get_contents(resource_path('views/admin-views/order/center/cancellations.blade.php'));
        $this->assertStringContainsString('ألغاه التاجر بعد قبول الطلب', $page);
        $this->assertStringContainsString('ألغاه التاجر قبل قبول الطلب', $page);
        $this->assertStringNotContainsString('name="fee_amount" type="number" min="0" step="0.001" value="{{ $vendor', $page);
        $controller = file_get_contents(app_path('Http/Controllers/Admin/Order/OrderCancellationController.php'));
        $this->assertStringContainsString("public function chargeSeller(OrderWorkItem \$item, OrderCancellationSettlementService \$service)", $controller);
        $this->assertStringContainsString("'fee' => \$row->status === 'canceled' && \$row->accepted_at !== null", file_get_contents(app_path('Services/OrderCancellationCaseService.php')));
        $this->assertStringContainsString("redirect()->route('admin.vendors.accounts.index'", $controller);
    }
}
