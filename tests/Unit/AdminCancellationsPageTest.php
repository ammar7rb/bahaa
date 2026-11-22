<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminCancellationsPageTest extends TestCase
{
    public function test_cancellations_page_is_linked_in_the_admin_sidebars(): void
    {
        $v2 = file_get_contents(resource_path('views/layouts/admin/partials/v2/_orders-center.blade.php'));
        $this->assertStringContainsString("route('admin.orders.cancellations')", $v2);
        $this->assertStringContainsString("route('admin.orders.cancellations.seller-debts')", $v2);
        $legacy = file_get_contents(resource_path('views/layouts/admin/partials/_side-bar.blade.php'));
        $this->assertStringContainsString("route('admin.orders.cancellations')", $legacy);
    }

    public function test_cancellations_page_has_tabs_and_summary(): void
    {
        $page = file_get_contents(resource_path('views/admin-views/order/center/cancellations.blade.php'));
        $this->assertStringContainsString('oc-tabs', $page);
        $this->assertStringContainsString("\$stats['seller_debt']", $page);
        $controller = file_get_contents(app_path('Http/Controllers/Admin/Order/OrderCancellationController.php'));
        $this->assertStringContainsString("'stats'", $controller);
    }
}
