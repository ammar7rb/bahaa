<?php

namespace Tests\Unit;

use Tests\TestCase;

class BulkImageCapacityTest extends TestCase
{
    public function test_capacity_is_counted_when_images_are_chosen_not_frozen_at_page_load(): void
    {
        $js = file_get_contents(base_path('public/assets/back-end/js/product-bulk-image-select.js'));
        $this->assertStringContainsString('a[href*="delete-image"]', $js);
        $this->assertStringNotContainsString("data('max-count')", $js);

        foreach (['admin-views', 'vendor-views'] as $panel) {
            $view = file_get_contents(base_path("resources/views/$panel/product/update/_additional-images.blade.php"));
            $this->assertStringContainsString('data-max-count="5"', $view, $panel);
            $this->assertStringNotContainsString('images_full_url ?? [])) }}" ', $view, $panel);
        }
    }
}
