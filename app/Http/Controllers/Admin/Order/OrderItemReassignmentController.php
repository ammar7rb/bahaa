<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\OrderWorkItem;
use App\Models\Product;
use App\Models\Seller;
use App\Services\AdministrativeReferenceService;
use App\Services\OrderItemReassignmentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderItemReassignmentController extends Controller
{
    private const STATUSES = ['awaiting_admin', 'sent_to_vendor', 'accepted', 'overdue', 'rejected', 'canceled'];

    public function show(Request $request, int $item, OrderItemReassignmentService $service): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $workItem = $this->workItem($item);
        $term = mb_strtolower(trim((string) $request->query('q')));
        // Vendors that can take this product right now; the search box filters them by shop name only.
        $candidates = $service->candidates($workItem)
            ->filter(fn ($product) => $term === '' || str_contains(mb_strtolower((string) $product->seller?->shop?->name), $term))
            ->values();
        // The current vendor is listed too: the admin may send the product back to it after talking to it.
        $vendors = Seller::query()->where('status', 'approved')
            ->whereHas('shop')->with('shop:id,seller_id,name')->withCount(['product as products_count' => fn ($query) => $query->where('added_by', 'seller')])
            ->get(['id'])->sortBy(fn ($seller) => ((int) $seller->id === (int) $workItem->seller_id ? '0' : '1').mb_strtolower((string) $seller->shop?->name))->values();

        return view('admin-views.order.center.reassign', compact('workItem', 'candidates', 'vendors'));
    }

    /** One vendor's catalogue for the "all vendors" window: availability, price and whether it can take this product. */
    public function vendorProducts(int $item, int $seller, OrderItemReassignmentService $service): JsonResponse
    {
        $workItem = $this->workItem($item);
        $vendor = Seller::query()->where('status', 'approved')->whereHas('shop')->with('shop:id,seller_id,name')->findOrFail($seller);
        $eligible = $service->candidates($workItem)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $qty = (int) ($workItem->line?->qty ?? 1);
        $products = Product::query()->withoutGlobalScopes()->with('category:id,name')
            ->where('added_by', 'seller')->where('user_id', $vendor->id)
            ->orderByDesc('status')->orderBy('name')->limit(300)->get()
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'image' => getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
                'code' => $product->public_code ?: '#'.$product->id,
                'category' => $product->category?->name,
                'price' => webCurrencyConverter((float) $product->unit_price),
                'stock' => (int) $product->current_stock,
                'available' => $this->unavailableReason($product, $qty) === null,
                'reason' => $this->unavailableReason($product, $qty),
                'eligible' => in_array((int) $product->id, $eligible, true),
                'url' => route('admin.products.view', ['addedBy' => 'vendor', 'id' => $product->id]),
            ]);

        return response()->json(['vendor' => ['id' => (int) $vendor->id, 'name' => $vendor->shop?->name,
            'reference' => AdministrativeReferenceService::format('seller', (int) $vendor->id),
            'url' => route('admin.vendors.view', ['id' => $vendor->id])], 'products' => $products])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $item, OrderItemReassignmentService $service): RedirectResponse
    {
        $data = $request->validate([
            'target_product_id' => ['required', 'integer', 'exists:products,id'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'identity_confirmed' => ['accepted'],
        ]);
        $target = Product::query()->withoutGlobalScopes()->with('seller.shop')->find((int) $data['target_product_id']);
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            $reason = 'إعادة توجيه من الإدارة إلى '.($target?->seller?->shop?->name ?? 'تاجر #'.$target?->user_id);
        }
        // The admin may pick any vendor product. If it is not one of the matching, available candidates,
        // the move is recorded as a manual override decision.
        $workItem = OrderWorkItem::query()->with('line')->findOrFail($item);
        $forced = !$service->candidates($workItem)->contains('id', (int) $data['target_product_id']);
        if ($forced) $reason .= ' (استبدال يدوي بقرار الإدارة)';
        try {
            // Unpaid orders keep the old "save the choice for the review" path; a paid part moves right away,
            // including one that was already redirected and still waits for its review.
            if ($workItem->status === 'awaiting_admin' && $workItem->order?->payment_status !== 'paid') {
                $order = $service->saveChoice($item, (int) $data['target_product_id'], (int) auth('admin')->id(), $reason, true, $forced);
                return redirect()->route('admin.orders.details', $order->id)->with('success', 'تم حفظ اختيار التاجر. راجع سعر التاجر وسعر بيع العميل ثم أرسل الطلب.');
            }
            $replacement = $service->transfer($item, (int) $data['target_product_id'], (int) auth('admin')->id(), $reason, true, $forced);
            // Back to the order review: the new vendor's part waits for its dues, then "send".
            return redirect()->route('admin.orders.details', $replacement->id)
                ->with('success', 'تم نقل المنتج إلى التاجر الجديد. راجع سعر التاجر وسعر بيع العميل والشحن ثم أرسله.');
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['reassignment' => $exception->getMessage()]);
        }
    }

    /** Why a product cannot be sold right now, or null when it is available. */
    private function unavailableReason(Product $product, int $qty): ?string
    {
        if ((int) $product->request_status !== 1) return 'لم يُعتمد للنشر بعد';
        if ((int) $product->status !== 1) return 'مخفي أو موقوف';
        if ((int) $product->current_stock < $qty) return 'الكمية أقل من المطلوب ('.$qty.')';

        return null;
    }

    private function workItem(int $item): OrderWorkItem
    {
        $workItem = OrderWorkItem::query()->with(['order.customer', 'line', 'seller.shop'])->findOrFail($item);
        abort_unless(in_array($workItem->status, self::STATUSES, true), 404);

        return $workItem;
    }
}
