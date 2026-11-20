<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerProductStockService
{
    public function update(int $sellerId, int $productId, int $quantity, array $submitted): Product
    {
        return DB::transaction(function () use ($sellerId, $productId, $quantity, $submitted) {
            Seller::whereKey($sellerId)->lockForUpdate()->firstOrFail();
            $products = Product::withoutGlobalScopes()->whereKey($productId)
                ->where('added_by', 'seller')->where('user_id', $sellerId);
            $product = (clone $products)->lockForUpdate()->firstOrFail();
            $draft = app(VendorProductWorkspaceService::class)->state($product);
            $draftContent = $draft?->seller_content;
            $draftVariants = $draftContent['variation'] ?? null;
            $liveVariants = DB::table('products')->where('id', $productId)->value('variation');
            $quantities = $this->quantities($submitted);

            $data = ['current_stock' => $quantity];
            if ($quantities !== []) {
                $data['variation'] = $this->mergeQuantities($liveVariants, $quantities);
                if ($draftVariants !== null) {
                    $draftContent['variation'] = $this->mergeQuantities($draftVariants, $quantities);
                    $draft->update(['seller_content' => $draftContent]);
                }
            }
            $products->update($data);
            DB::afterCommit(fn () => cacheRemoveByType(type: 'products'));

            return $product->fresh();
        });
    }

    public function quantities(array $submitted): array
    {
        $quantities = [];
        foreach ($submitted as $row) {
            if (!is_array($row) || !is_string($row['type'] ?? null) || $row['type'] === ''
                || filter_var($row['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false) {
                throw ValidationException::withMessages(['variation' => 'أدخل كمية صحيحة لكل متغير.']);
            }
            $quantities[$row['type']] = (int) $row['qty'];
        }
        return $quantities;
    }

    public function mergeQuantities(array|string|null $stored, array $quantities): string
    {
        $variants = is_array($stored) ? $stored : (json_decode((string) $stored, true) ?: []);
        foreach ($variants as &$variant) {
            if (is_array($variant) && is_string($variant['type'] ?? null) && isset($quantities[$variant['type']])) {
                $variant['qty'] = $quantities[$variant['type']];
            }
        }
        unset($variant);
        return json_encode($variants, JSON_THROW_ON_ERROR);
    }
}
