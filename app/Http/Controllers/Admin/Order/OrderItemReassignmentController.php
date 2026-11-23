<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\OrderWorkItem;
use App\Services\OrderItemReassignmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderItemReassignmentController extends Controller
{
    public function show(Request $request, int $item, OrderItemReassignmentService $service): View
    {
        $request->validate(['q' => ['nullable','string','max:100'], 'seller_id' => ['nullable','integer','min:1'],
            'product_q' => ['nullable','string','max:100']]);
        $workItem = OrderWorkItem::query()->with(['order.customer','line','seller.shop'])->findOrFail($item);
        abort_unless(in_array($workItem->status, ['awaiting_admin','sent_to_vendor','accepted','overdue','rejected','canceled'], true), 404);
        $candidates = $service->candidates($workItem, trim((string) $request->query('q')));
        // Browse any other vendor's catalogue to see whether they sell something similar.
        $vendors = \App\Models\Seller::query()->where('status', 'approved')->where('id', '<>', $workItem->seller_id)
            ->whereHas('shop')->with('shop:id,seller_id,name')->get(['id', 'f_name', 'l_name'])
            ->sortBy(fn ($seller) => mb_strtolower((string) $seller->shop?->name))->values();
        $browseSeller = $request->filled('seller_id') ? $vendors->firstWhere('id', (int) $request->query('seller_id')) : null;
        $browseProducts = $browseSeller ? \App\Models\Product::query()->withoutGlobalScopes()->with('category:id,name')
            ->where('added_by', 'seller')->where('user_id', $browseSeller->id)
            ->when(trim((string) $request->query('product_q')), fn ($query, $term) => $query->where(fn ($search) => $search
                ->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')->orWhere('public_code', 'like', '%'.$term.'%')))
            ->orderByDesc('status')->orderBy('name')->paginate(30, ['*'], 'products_page')->withQueryString() : null;
        $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
        return view('admin-views.order.center.reassign', compact('workItem', 'candidates', 'vendors', 'browseSeller', 'browseProducts', 'candidateIds'));
    }

    public function store(Request $request, int $item, OrderItemReassignmentService $service): RedirectResponse
    {
        $data = $request->validate([
            'target_product_id' => ['required','integer','exists:products,id'],
            'reason' => ['required','string','min:5','max:2000'],
            'identity_confirmed' => ['accepted'],
        ]);
        try {
            if (OrderWorkItem::query()->findOrFail($item)->status === 'awaiting_admin') {
                $order = $service->saveChoice($item, (int) $data['target_product_id'], (int) auth('admin')->id(), trim($data['reason']), true);
                return redirect()->route('admin.orders.admin-gate.show', $order->id)->with('success', 'تم حفظ اختيار التاجر للمراجعة.');
            }
            $replacement = $service->transfer($item, (int) $data['target_product_id'],
                (int) auth('admin')->id(), trim($data['reason']), true);
            return redirect()->route('admin.orders.admin-gate.show', $replacement->id)
                ->with('success', 'تم نقل المنتج إلى طلب التاجر البديل. راجع السعر والشحن ثم أرسله.');
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['reassignment' => $exception->getMessage()]);
        }
    }
}
