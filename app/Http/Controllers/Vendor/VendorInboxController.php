<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Services\VendorInboxService;
use Illuminate\Http\Request;

class VendorInboxController extends Controller
{
    public function counts(Request $request, VendorInboxService $service)
    {
        $vendorInbox = $service->cachedSnapshot(auth('seller')->user());
        $result = $vendorInbox['counts'];
        foreach (['messages', 'orders', 'notifications'] as $channel) {
            $result['previews'][$channel] = view('layouts.vendor.partials.v2._inbox-previews', compact('vendorInbox', 'channel'))->render();
        }
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
    public function index(Request $request, VendorInboxService $service)
    {
        $seller = $request->seller ?? auth('seller')->user();
        abort_unless($seller, 401);
        $data = $service->snapshot($seller);
        if ($request->is('api/*')) return response()->json($data)->header('Cache-Control', 'private, no-store');
        $kind = $request->routeIs('vendor.messages') ? 'messages' : 'notifications';
        // Opening the notifications page counts as reading them: the items are highlighted
        // as "new" on this visit only, so old notifications no longer keep a badge forever.
        if ($kind === 'notifications') $service->readAll($seller, $data);
        return response()->view('vendor-views.account.inbox', compact('data', 'kind'))->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, VendorInboxService $service)
    {
        $input = $request->validate(['kind' => 'required|in:message,notification,order_alert,all', 'id' => 'required_unless:kind,all|nullable|string|max:100']);
        $seller = $request->seller ?? auth('seller')->user();
        abort_unless($seller, 401);
        if ($input['kind'] === 'all') $service->readAll($seller);
        else $service->read($seller, $input['kind'], $input['id']);
        return $request->is('api/*') ? response()->json(['counts' => $service->snapshot($seller)['counts']]) : back();
    }

    /** Technical support chat: opens (or creates) the vendor's support conversation. */
    public function support(Request $request, VendorInboxService $service)
    {
        $seller = $request->is('api/*') ? $request->seller : auth('seller')->user();
        abort_unless($seller, 401);
        $thread = $service->supportThread($seller);
        $service->markThreadRead($seller, (int) $thread->id);
        if ($request->is('api/*')) {
            return response()->json($service->thread($seller, $thread->id))->header('Cache-Control', 'private, no-store');
        }
        return redirect()->route('vendor.messages.thread', $thread->id);
    }

    public function thread(Request $request, int $thread, VendorInboxService $service)
    {
        $seller = $request->seller ?? auth('seller')->user();
        abort_unless($seller, 401);
        $data = $service->thread($seller, $thread);
        // Viewing the conversation (page or live poll) reads it; no per-message buttons.
        $service->markThreadRead($seller, $thread);
        return ($request->is('api/*') || $request->expectsJson()) ? response()->json($data)->header('Cache-Control', 'private, no-store')
            : response()->view('vendor-views.account.thread', compact('data'))->header('Cache-Control', 'private, no-store');
    }

    public function reply(Request $request, int $thread, VendorInboxService $service)
    {
        $seller = $request->seller ?? auth('seller')->user();
        abort_unless($seller, 401);
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $threadData = $service->reply($seller, $thread, $data['body']);
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json($threadData);
        }

        return redirect()->route('vendor.messages.thread', $thread);
    }
}
