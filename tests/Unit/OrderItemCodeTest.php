<?php

namespace Tests\Unit;

use App\Support\OrderItemCode;
use PHPUnit\Framework\TestCase;

class OrderItemCodeTest extends TestCase
{
    private function part(int $id, int $sellerId, array $detailIds): object
    {
        return (object) ['id' => $id, 'seller_is' => 'seller', 'seller_id' => $sellerId,
            'details' => collect($detailIds)->map(fn ($detailId) => (object) ['id' => $detailId])];
    }

    public function test_six_products_from_six_vendors_read_mv61_to_mv66(): void
    {
        $parts = collect(range(1, 6))->map(fn ($n) => $this->part(100 + $n, $n, [10 + $n]))->shuffle();
        $this->assertSame(['Mv61', 'Mv62', 'Mv63', 'Mv64', 'Mv65', 'Mv66'], OrderItemCode::forParts($parts)->sortKeys()->values()->all());
    }

    public function test_two_products_multi_vendor_and_single_vendor(): void
    {
        $this->assertSame([5 => 'Mv21', 9 => 'Mv22'], OrderItemCode::forParts(collect([$this->part(1, 1, [5]), $this->part(2, 2, [9])]))->all());
        $this->assertSame([5 => 'v31', 6 => 'v32', 7 => 'v33'], OrderItemCode::forParts(collect([$this->part(1, 4, [7, 5, 6])]))->all());
    }

    public function test_ten_or_more_products_use_a_dash(): void
    {
        $this->assertSame('Mv12-01', OrderItemCode::make(12, 1, true));
        $this->assertSame('Mv12-12', OrderItemCode::make(12, 12, true));
        $this->assertSame('v9' . '9', OrderItemCode::make(9, 9, false));
    }

    public function test_search_ignores_the_item_code(): void
    {
        $this->assertSame('100027 ·', OrderItemCode::stripFromSearch('100027 · Mv61'));
        $this->assertSame('', OrderItemCode::stripFromSearch('Mv12-03'));
        $this->assertSame('أحمد', OrderItemCode::stripFromSearch('أحمد'));
    }
}
