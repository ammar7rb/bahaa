<?php

namespace Tests\Unit;

use App\Utils\CartManager;
use Tests\TestCase;

class CustomerProductTaxTest extends TestCase
{
    public function test_legacy_tax_configuration_cannot_tax_shipping(): void
    {
        $config = [
            'is_included' => false,
            'SystemTaxVat' => ['tax_ids' => [1], 'additionalData' => [['tax_ids' => [1]]]],
            'taxVats' => [['id' => 1, 'tax_rate' => 14]],
        ];

        $this->assertSame(14, CartManager::getAppliedTaxAmount(taxConfig: $config, totalDiscountedPrice: 100));
        $this->assertSame([], CartManager::getAppliedShippingTaxIds($config));
        $this->assertSame(0, CartManager::getAppliedShippingTaxAmount($config, 50, 100, 100));
    }
}
