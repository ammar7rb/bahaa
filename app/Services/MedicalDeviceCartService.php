<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CompanyMedicalDevice;
use App\Models\MedicalDeviceReportPurchase;
use App\Models\Product;
use App\Models\User;
use App\Utils\CartManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Owner's rule (2026-11-27): once the technical report reaches the customer, they can add the device
 * to the normal purchases cart and pay at checkout. The device is sold through a hidden company
 * product (products.medical_device_id): never listed in the store, and only a customer whose report
 * was sent can put it in the cart.
 */
class MedicalDeviceCartService
{
    private ?bool $enabled = null;
    private array $viewerIds = [];

    public function enabled(): bool
    {
        return $this->enabled ??= Schema::hasColumn('products', 'medical_device_id');
    }

    /** Devices whose report the signed-in customer received (web or app), once per request. */
    public function viewerDeviceIds(): array
    {
        // Vendor API tokens are handled by the seller middleware, not Passport.
        if (request()->is('api/v3/seller/*', 'api/v2/seller/*')) {
            return [];
        }

        $customerId = auth('customer')->id() ?? rescue(fn () => auth('api')->id(), null, false);
        if (!$customerId) return [];
        return $this->viewerIds[$customerId] ??= MedicalDeviceReportPurchase::query()->where('customer_id', $customerId)
            ->whereNotNull('confirmed_at')->whereNotNull('report_sent_at')->whereNull('report_hidden_at')
            ->pluck('device_id')->map(fn ($id) => (int) $id)->all();
    }

    /** The customer's paid inspection whose report was sent and is still visible to them. */
    public function reportedPurchase(int $deviceId, ?int $customerId): ?MedicalDeviceReportPurchase
    {
        if (!$customerId) return null;
        return MedicalDeviceReportPurchase::query()->where('device_id', $deviceId)->where('customer_id', $customerId)
            ->whereNotNull('confirmed_at')->whereNotNull('report_sent_at')->whereNull('report_hidden_at')->first();
    }

    /** Guard for every add-to-cart path: a device product is only for the customer who got its report. */
    public function customerMayBuy(Product $product, ?int $customerId): bool
    {
        return !$product->medical_device_id || $this->reportedPurchase((int) $product->medical_device_id, $customerId) !== null;
    }

    /** What the customer can do now: unavailable, available, in_cart or ordered (with the linked product). */
    public function state(CompanyMedicalDevice $device, int $customerId): array
    {
        if (!$this->enabled() || !$this->reportedPurchase((int) $device->id, $customerId)) return ['state' => 'unavailable', 'product' => null];
        if ($device->price === null || (float) $device->price <= 0) return ['state' => 'no_price', 'product' => null];
        $product = Product::query()->where('medical_device_id', $device->id)->first();
        if ($product && Cart::query()->where('customer_id', $customerId)->where('is_guest', 0)->where('product_id', $product->id)->exists()) {
            return ['state' => 'in_cart', 'product' => $product];
        }
        if ($product && DB::table('order_details')->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('order_details.product_id', $product->id)->where('orders.customer_id', $customerId)->where('orders.is_guest', 0)
            ->whereNotIn('orders.order_status', ['canceled', 'failed', 'returned'])->exists()) {
            return ['state' => 'ordered', 'product' => $product];
        }
        if ($product && (int) $product->current_stock < 1) return ['state' => 'sold_out', 'product' => $product];
        return ['state' => 'available', 'product' => $product];
    }

    /** Adds the device to the customer's cart through the normal cart, creating its hidden product once. */
    public function addToCart(int $deviceId, int $customerId): array
    {
        $device = CompanyMedicalDevice::query()->findOrFail($deviceId);
        if (!$this->enabled()) $this->deny('إضافة الجهاز للسلة مش متاحة دلوقتي.');
        $purchase = $this->reportedPurchase($deviceId, $customerId);
        if (!$purchase) $this->deny('تقدر تضيف الجهاز للسلة بعد ما يوصلك التقرير الفني.');
        if ($device->price === null || (float) $device->price <= 0) $this->deny('سعر الجهاز لسه مش محدد. تواصل مع فريق الدعم.');

        $product = $this->product($device);
        $cartRequest = new Request(['id' => $product->id, 'quantity' => 1, 'buy_now' => 0]);
        // The app has no web session: the cart finds the customer through the request's user.
        $cartRequest->setUserResolver(fn () => User::query()->find($customerId));
        $result = CartManager::add_to_cart($cartRequest);
        if ((int) ($result['status'] ?? 0) === 0) $this->deny($result['message'] ?? 'تعذر إضافة الجهاز للسلة.');

        if (!$purchase->purchase_requested_at) {
            // The administration sees the purchase on its device purchases page, as before.
            $purchase->forceFill(['purchase_requested_at' => now()])->save();
        }
        return $result;
    }

    /**
     * After the admin edits a device: its hidden product and the carts that hold it take the new name and
     * price, so the product page, the cart and checkout always show the device's own price.
     */
    public function syncProduct(CompanyMedicalDevice $device): void
    {
        if (!$this->enabled() || !Product::query()->where('medical_device_id', $device->id)->exists()) return;
        $product = $this->product($device);
        $line = array_filter(['price' => (float) $device->price, 'name' => $device->name],
            fn (string $column) => Schema::hasColumn('carts', $column), ARRAY_FILTER_USE_KEY);
        if ($line) Cart::query()->where('product_id', $product->id)->update($line);
    }

    /** The device's hidden company product, kept in step with the device's name, price and description. */
    public function product(CompanyMedicalDevice $device): Product
    {
        return DB::transaction(function () use ($device) {
            $product = Product::query()->where('medical_device_id', $device->id)->lockForUpdate()->first();
            $content = ['name' => $device->name, 'unit_price' => (float) $device->price, 'details' => (string) $device->description];
            if ($product) {
                $product->forceFill($content)->save();
                return $product;
            }
            $product = new Product();
            $product->forceFill($content + [
                'medical_device_id' => $device->id,
                'added_by' => 'admin', 'user_id' => 1,
                'slug' => 'medical-device-'.$device->id.'-'.Str::lower(Str::random(6)),
                'code' => 'MD-'.$device->id,
                'product_type' => 'physical', 'unit' => 'pc',
                'category_ids' => json_encode([]), 'images' => json_encode([]), 'color_image' => json_encode([]),
                'colors' => json_encode([]), 'attributes' => json_encode([]), 'choice_options' => json_encode([]), 'variation' => json_encode([]),
                'purchase_price' => 0, 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude',
                'discount' => 0, 'discount_type' => 'flat', 'shipping_cost' => 0, 'multiply_qty' => 0,
                'current_stock' => 1, 'minimum_order_qty' => 1,
                'status' => 1, 'request_status' => 1,
                'thumbnail' => $this->thumbnail($device),
            ]);
            $product->save();
            return $product;
        });
    }

    private function thumbnail(CompanyMedicalDevice $device): ?string
    {
        $source = collect($device->images ?? [])->first();
        if (!$source) return null;
        try {
            $disk = Storage::disk('public');
            if (!$disk->exists($source)) return null;
            $name = 'medical-device-'.$device->id.'-'.basename($source);
            if (!$disk->exists('product/thumbnail/'.$name)) $disk->copy($source, 'product/thumbnail/'.$name);
            return $name;
        } catch (\Throwable) {
            return null;
        }
    }

    private function deny(string $message): never
    {
        throw ValidationException::withMessages(['medical_device_cart' => $message]);
    }
}
