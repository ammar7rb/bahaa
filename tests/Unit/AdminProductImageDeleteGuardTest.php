<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminProductImageDeleteGuardTest extends TestCase
{
    public function test_admin_image_delete_is_post_only(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.products.delete-image');
        $this->assertSame(['POST'], $route->methods());
        $this->assertNotContains('GET', $route->methods());
    }

    public function test_controller_checks_the_image_belongs_to_the_product_before_deleting(): void
    {
        $source = file_get_contents(base_path('app/Http/Controllers/Admin/Product/ProductController.php'));
        $start = strpos($source, 'public function deleteImage(');
        $body = substr($source, $start, 2600);
        $this->assertStringContainsString('hasProductImage(', $body);
        $this->assertLessThan(strpos($body, 'deleteFile('), strpos($body, 'hasProductImage('), 'ownership is checked before any file is deleted');
    }

    public function test_the_delete_script_posts_with_the_csrf_token(): void
    {
        $js = file_get_contents(base_path('public/assets/back-end/js/admin-product-image-delete.js'));
        $this->assertStringContainsString("method: 'POST'", $js);
        $this->assertStringContainsString('X-CSRF-TOKEN', $js);
    }
}
