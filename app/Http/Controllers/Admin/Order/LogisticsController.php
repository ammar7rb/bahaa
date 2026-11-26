<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\BaseController;
use App\Models\Order;
use App\Services\CustomerStatusOverrideService;
use App\Services\OrderLogisticsService;
use App\Services\ShipmentTrackingBoardService;
use App\Services\OrderShippingDecisionService;
use App\Services\OrderWorkflowService;
use App\Models\BusinessSetting;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class LogisticsController extends BaseController
{
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|RedirectResponse|JsonResponse|callable|null
    {
        $request ??= request();
        $board = app(ShipmentTrackingBoardService::class)->paginate(
            search: trim((string) $request->input('q')),
            tab: (string) $request->input('status'),
            forcedOnly: $request->boolean('forced'),
            perPage: (int) (getWebConfig('pagination_limit') ?: 25),
        );

        return view('admin-views.order.logistics.index', $board + ['statuses' => CustomerStatusOverrideService::STATUSES]);
    }

    /** Forces (or releases) the status the customer sees, and notifies the customer. */
    public function changeCustomerStatus(Request $request, string|int $id, CustomerStatusOverrideService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:auto,'.implode(',', array_keys(CustomerStatusOverrideService::STATUSES))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $shown = $service->change(Order::query()->findOrFail($id), $data['status'] === 'auto' ? null : $data['status'],
                (int) auth('admin')->id(), $data['note'] ?? null);
        } catch (\DomainException $exception) {
            ToastMagic::error($exception->getMessage());
            return back();
        }
        $label = CustomerStatusOverrideService::STATUSES[$shown] ?? orderUiLabel('states', $shown);
        ToastMagic::success('العميل بقى شايف: '.$label);
        return back();
    }

    public function quickAssign(Request $request, string|int $id, OrderShippingDecisionService $service): RedirectResponse
    {
        $data = $request->validate([
            'assignment' => ['required', 'string', 'max:100'],
        ]);
        $order = Order::query()->find($id);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        $service->quickAssign(
            $order,
            $data['assignment'],
            auth('admin')->id(),
            translate('quick_assignment_from_logistics_center')
        );
        ToastMagic::success(translate('shipping_decision_saved_successfully'));
        return back();
    }

    public function registerReturn(Request $request, string|int $id, OrderLogisticsService $service): RedirectResponse
    {
        $data = $request->validate([
            'return_responsible_party' => ['required', 'in:company,seller,carrier,customer'],
            'return_shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'return_tracking_number' => ['nullable', 'string', 'max:255'],
            'return_reason' => ['required', 'string', 'max:5000'],
        ]);

        $order = Order::query()->find($id);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        $service->registerReturn($order, $data, auth('admin')->id());
        ToastMagic::success(translate('return_logistics_registered_successfully'));
        return back();
    }

    public function overrideQueue(Request $request, string|int $id, OrderWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', 'integer', 'min:1', 'max:9999'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $workflow->overrideQueue(Order::query()->findOrFail($id), (int) $data['priority'], (int) auth('admin')->id(), $data['reason']);
        ToastMagic::success(translate('seller_order_queue_updated'));
        return back();
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pending_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'confirmed_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'processing_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'out_for_delivery_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'sound_enabled' => ['nullable', 'boolean'],
        ]);
        BusinessSetting::query()->updateOrCreate(['type' => 'seller_order_delay_minutes'], ['value' => json_encode([
            'pending' => (int) $data['pending_minutes'],
            'confirmed' => (int) $data['confirmed_minutes'],
            'processing' => (int) $data['processing_minutes'],
            'out_for_delivery' => (int) $data['out_for_delivery_minutes'],
        ])]);
        BusinessSetting::query()->updateOrCreate(['type' => 'seller_order_sound_alert_enabled'], ['value' => (int) ($data['sound_enabled'] ?? false)]);
        ToastMagic::success(translate('order_operations_settings_updated'));
        return back();
    }


}
