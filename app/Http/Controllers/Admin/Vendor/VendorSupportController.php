<?php
namespace App\Http\Controllers\Admin\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\VendorSupportThread;
use App\Services\VendorInboxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorSupportController extends Controller
{
    public function index(Request $request)
    {
        $threads = VendorSupportThread::with('seller.shop')->latest('updated_at')->paginate(20);
        $sellers = Seller::select('id', 'f_name', 'l_name')->with('shop:id,seller_id,name')->orderBy('f_name')->get();
        return view('admin-views.vendor.support.index', compact('threads', 'sellers'));
    }
    public function store(Request $request)
    {
        $data = $request->validate(['seller_id' => 'required|integer|exists:sellers,id', 'order_id'=>'nullable|integer|min:1', 'subject' => 'required|string|max:191', 'body' => 'required|string|max:10000']);
        if (!empty($data['order_id']) && !\App\Models\Order::whereKey($data['order_id'])->where('seller_id', $data['seller_id'])->where('seller_is', 'seller')->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['order_id'=>'رقم الطلب لا يخص التاجر المحدد.']);
        }
        $thread = DB::transaction(function () use ($data) {
            $attributes = ['seller_id' => $data['seller_id'], 'created_by_admin_id' => auth('admin')->id(), 'subject' => $data['subject']];
            if (\Illuminate\Support\Facades\Schema::hasColumn('vendor_support_threads', 'order_id')) $attributes['order_id'] = $data['order_id'] ?? null;
            elseif (!empty($data['order_id'])) throw \Illuminate\Validation\ValidationException::withMessages(['order_id'=>'يلزم تحديث قاعدة البيانات لربط المحادثة بالطلب.']);
            $thread = VendorSupportThread::create($attributes);
            $thread->messages()->create(['admin_id' => auth('admin')->id(), 'body' => $data['body']]);
            DB::afterCommit(fn () => VendorInboxService::forget((int) $thread->seller_id));
            return $thread;
        });
        return redirect()->route('admin.vendor-support.show', $thread);
    }
    /** "Contact the vendor" from an order: reuse the open chat about that order, or start one. */
    public function openForOrder(Request $request)
    {
        $data = $request->validate(['order_id' => 'required|integer|min:1']);
        $order = \App\Models\Order::query()->where('seller_is', 'seller')->findOrFail((int) $data['order_id']);
        $hasOrder = \Illuminate\Support\Facades\Schema::hasColumn('vendor_support_threads', 'order_id');
        $thread = DB::transaction(function () use ($order, $hasOrder) {
            Seller::whereKey($order->seller_id)->lockForUpdate()->firstOrFail();
            $open = VendorSupportThread::query()->where('seller_id', $order->seller_id)->where('status', 'open')
                ->when($hasOrder, fn ($query) => $query->where('order_id', $order->id), fn ($query) => $query->where('subject', 'بخصوص الطلب #'.$order->id))
                ->latest('id')->first();
            if ($open) return $open;
            $attributes = ['seller_id' => $order->seller_id, 'created_by_admin_id' => auth('admin')->id(), 'subject' => 'بخصوص الطلب #'.$order->id];
            if ($hasOrder) $attributes['order_id'] = $order->id;
            $thread = VendorSupportThread::create($attributes);
            DB::afterCommit(fn () => VendorInboxService::forget((int) $thread->seller_id));
            return $thread;
        });
        return redirect()->route('admin.vendor-support.show', $thread);
    }

    /** One payload for the page and the live chat poll. */
    private function payload(VendorSupportThread $thread): array
    {
        $thread->load('messages');
        return ['id' => $thread->id, 'status' => $thread->status, 'messages' => $thread->messages->sortBy('id')->map(fn ($m) => [
            'id' => $m->id, 'author' => (int) ($m->sender_seller_id ?? 0) > 0 ? 'seller' : 'admin',
            'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String(),
        ])->values()->all()];
    }

    public function show(Request $request, VendorSupportThread $thread)
    {
        if ($request->expectsJson()) return response()->json($this->payload($thread))->header('Cache-Control', 'private, no-store');
        $thread->load(['seller.shop', 'messages']);
        $chat = $this->payload($thread);
        return view('admin-views.vendor.support.show', compact('thread', 'chat'));
    }
    public function reply(Request $request, VendorSupportThread $thread)
    {
        $data = $request->validate(['body' => 'required|string|max:10000']);
        DB::transaction(function () use ($thread, $data) {
            $locked = VendorSupportThread::lockForUpdate()->findOrFail($thread->id);
            abort_unless($locked->status === 'open', 422);
            $locked->messages()->create(['admin_id' => auth('admin')->id(), 'body' => $data['body']]);
            $locked->touch();
            DB::afterCommit(fn () => VendorInboxService::forget((int) $locked->seller_id));
        });
        if ($request->expectsJson()) return response()->json($this->payload($thread->fresh()));
        return back();
    }
    public function status(Request $request, VendorSupportThread $thread)
    {
        $data = $request->validate(['status' => 'required|in:open,closed']);
        DB::transaction(function () use ($thread, $data) {
            if ($data['status'] === 'open' && (int) $thread->created_by_admin_id === 0 && $thread->subject === VendorInboxService::SUPPORT_SUBJECT) {
                Seller::whereKey($thread->seller_id)->lockForUpdate()->firstOrFail();
                $open = VendorSupportThread::where('seller_id', $thread->seller_id)
                    ->where('created_by_admin_id', 0)->where('subject', VendorInboxService::SUPPORT_SUBJECT)
                    ->where('status', 'open')->whereKeyNot($thread->id)->exists();
                if ($open) throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'توجد بالفعل محادثة دعم فني مفتوحة لهذا التاجر.']);
            }
            VendorSupportThread::lockForUpdate()->findOrFail($thread->id)->update($data);
            DB::afterCommit(fn () => VendorInboxService::forget((int) $thread->seller_id));
        });
        return back();
    }
}
