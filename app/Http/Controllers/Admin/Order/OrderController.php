<?php

namespace App\Http\Controllers\Admin\Order;

use App\Contracts\Repositories\AdminWalletRepositoryInterface;
use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\OrderDetailsRewardsRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Events\AddFundToWalletEvent;
use App\Events\OrderEditReturnPaymentEvent;
use App\Events\RefundEvent;
use App\Http\Requests\Admin\RefundStatusRequest;
use App\Models\OrderEditHistory;
use App\Models\Order;
use App\Services\CustomerWalletService;
use App\Services\OrderEditReturnAmountService;
use App\Services\OrderEditService;
use App\Services\ProductService;
use App\Services\RefundStatusService;
use App\Services\RefundTransactionService;
use App\Traits\OrderEditManager;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use Carbon\Carbon;
use App\Enums\WebConfigKey;
use App\Utils\OrderManager;
use App\Exports\OrderExport;
use App\Traits\PdfGenerator;
use Exception;
use Illuminate\Http\Request;
use App\Enums\GlobalConstant;
use App\Traits\CustomerTrait;
use App\Services\OrderService;
use App\Events\OrderStatusEvent;
use App\Models\ReferralCustomer;
use App\Traits\FileManagerTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\RedirectResponse;
use App\Http\Controllers\BaseController;
use App\Services\DeliveryManWalletService;
use App\Repositories\DeliveryManRepository;
use App\Services\OrderStatusHistoryService;
use App\Services\OrderShippingDecisionService;
use App\Services\OrderLogisticsService;
use App\Services\OrderWorkflowService;
use App\Services\OrderInsuranceService;
use App\Services\SellerOrderInsuranceService;
use App\Models\ShippingMethod;
use App\Models\OrderInsurance;
use App\Utils\Convert;
use App\Services\DeliveryCountryCodeService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Collection;
use App\Services\DeliveryManTransactionService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View as PdfView;
use App\Repositories\OrderTransactionRepository;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Requests\UploadDigitalFileAfterSellRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\ShippingAddressRepositoryInterface;
use App\Contracts\Repositories\DeliveryManWalletRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\DeliveryManTransactionRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderExpectedDeliveryHistoryRepositoryInterface;

class OrderController extends BaseController
{
    use CustomerTrait;
    use PdfGenerator;
    use OrderEditManager;
    use FileManagerTrait {
        delete as deleteFile;
        update as updateFile;
    }

    public function __construct(
        private readonly AuthorRepositoryInterface                       $authorRepo,
        private readonly OrderRepositoryInterface                        $orderRepo,
        private readonly CustomerRepositoryInterface                     $customerRepo,
        private readonly VendorRepositoryInterface                       $vendorRepo,
        private readonly BusinessSettingRepositoryInterface              $businessSettingRepo,
        private readonly DeliveryCountryCodeRepositoryInterface          $deliveryCountryCodeRepo,
        private readonly DeliveryZipCodeRepositoryInterface              $deliveryZipCodeRepo,
        private readonly DeliveryManRepository                           $deliveryManRepo,
        private readonly ShippingAddressRepositoryInterface              $shippingAddressRepo,
        private readonly OrderExpectedDeliveryHistoryRepositoryInterface $orderExpectedDeliveryHistoryRepo,
        private readonly OrderDetailRepositoryInterface                  $orderDetailRepo,
        private readonly DeliveryManWalletRepositoryInterface            $deliveryManWalletRepo,
        private readonly ProductRepositoryInterface                      $productRepo,
        private readonly ProductService                                  $productService,
        private readonly OrderEditService                                $orderEditService,
        private readonly PublishingHouseRepositoryInterface              $publishingHouseRepo,
        private readonly DeliveryManTransactionRepositoryInterface       $deliveryManTransactionRepo,
        private readonly OrderStatusHistoryRepositoryInterface           $orderStatusHistoryRepo,
        private readonly OrderTransactionRepository                      $orderTransactionRepo,
        private readonly LoyaltyPointTransactionRepositoryInterface      $loyaltyPointTransactionRepo,
        private readonly OrderDetailsRewardsRepositoryInterface          $orderDetailsRewardsRepo,
        private readonly AdminWalletRepositoryInterface                  $adminWalletRepo,
        private readonly VendorWalletRepositoryInterface                 $vendorWalletRepo,
        private readonly WalletTransactionRepositoryInterface            $walletTransactionRepo,
        private readonly OrderEditHistoryRepositoryInterface             $orderEditHistoryRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|JsonResponse|null Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, $type = 'all'): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse|JsonResponse
    {
        if ($request && !$request->ajax()) {
            $filters = $request->only(['from', 'to']);
            $filters['queue'] = ['pending'=>'awaiting_admin', 'confirmed'=>'sent_to_vendor', 'delivered'=>'completed', 'failed'=>'failed', 'processing'=>'processing', 'out_for_delivery'=>'out_for_delivery', 'returned'=>'returned', 'canceled'=>'canceled'][$type] ?? 'all';
            if ($request->filled('searchValue')) $filters['q'] = $request->input('searchValue');
            if (ctype_digit((string) $request->input('seller_id')) && (int)$request->input('seller_id') > 0) $filters['seller_id'] = $request->input('seller_id');
            return redirect()->route('admin.orders.center', $filters);
        }
        $status = $type;
        $searchValue = $request['searchValue'];

        $filter = $request['filter'];
        $from = $request['from'];
        $to = $request['to'];

        $this->orderRepo->updateWhere(params: ['checked' => 0], data: ['checked' => 1]);

        $vendorId = $request['seller_id'] == '0' ? 1 : $request['seller_id'];
        if ($request['seller_id'] == null) {
            $vendorIs = 'all';
        } elseif ($request['seller_id'] == 'all') {
            $vendorIs = $request['seller_id'];
        } elseif ($request['seller_id'] == '0') {
            $vendorIs = 'admin';
        } else {
            $vendorIs = 'seller';
        }

        $dateType = $request['date_type'];
        $paymentPaidStatus = $request['payment_status'] ?? [];
        $orderStatus = $request['order_current_status'] ?? [];

        $filters = [
            'order_status' => $status === 'all' ? $orderStatus : $status,
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            // Legacy delivery-man filters are deliberately ignored; historical rows remain unchanged.
            'delivery_man_id' => null,
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => $vendorIs,
        ];
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }

        $filterWhereIn = [];
        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status === 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = $request['order_types'] ?? [];
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
        }

        $statusCounts = $this->orderRepo->getStatusCounts(
            filters: $filters,
            whereIn: $filterWhereIn,
        );

        $allOrdersInfo = [
            'pending_order' => $statusCounts['pending'] ?? 0,
            'confirmed_order' => $statusCounts['confirmed'] ?? 0,
            'processing_order' => $statusCounts['processing'] ?? 0,
            'out_for_delivery_order' => $statusCounts['out_for_delivery'] ?? 0,
            'delivered_order' => $statusCounts['delivered'] ?? 0,
            'canceled_order' => $statusCounts['canceled'] ?? 0,
            'returned_order' => $statusCounts['returned'] ?? 0,
            'failed_order' => $statusCounts['failed'] ?? 0,
        ];

        $orders = $this->orderRepo->getListWhereIn(
            orderBy: ['id' => 'desc'],
            searchValue: $searchValue,
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: ['details', 'customer', 'seller.shop', 'orderEditHistory', 'latestEditHistory'],
            dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT)
        );

        $sellers = $this->vendorRepo->getByStatusExcept(
            status: 'pending',
            relations: ['shop'],
            paginateBy: 999999
        );

        $customer = 'all';
        $customerId = $request['customer_id'];

        if (isset($customerId) && $customerId !== 'all' && !is_null($customerId)) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $customerId]);
        }
        $customers = $this->customerRepo->getCustomerNameList(request: $request, dataLimit: 'all')->toArray();
        array_unshift($customers, ['id' => 'all', 'text' => translate('All_Customer')]);
        $vendorId = $request['seller_id'];

        if (request()->ajax() && !request()->hasHeader('X-PJAX')) {
            return response()->json(['orders' => $orders]);
        }

        return view('admin-views.order.list', compact(
            'orders',
            'searchValue',
            'from',
            'to',
            'status',
            'filter',
            'sellers',
            'customer',
            'vendorId',
            'customerId',
            'dateType',
            'allOrdersInfo',
            'paymentPaidStatus',
            'orderStatus',
            'customers',
            'orderTypes',
        ));
    }

    public function orderReturnAmountToCustomer(Request $request, CustomerWalletService $customerWalletService, OrderEditReturnAmountService $orderEditReturnAmountService): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'amount' => 'required|numeric|min:1',
            'order_return_payment_method' => 'required|string|in:wallet,manually',
            'order_return_payment_note' => 'required|string|max:255',
        ]);
        try {
            $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id']], relations: ['latestEditHistory']);
            if ($validated['amount'] !== $order['edit_return_amount']) {
                ToastMagic::error(translate('Return amount must be equal to return amount'));
                return redirect()->back();
            }
            DB::beginTransaction();
            if ($validated['order_return_payment_method'] == "wallet" && $order['is_guest'] != 1) {
                if (getWebConfig(name: 'wallet_status') != 1) {
                    ToastMagic::error(translate('Amount_returned_currently_not_possible_to_wallet'));
                    return redirect()->back();
                }
                CustomerManager::create_wallet_transaction($order['customer_id'], $order['edit_return_amount'], 'return_order_amount_by_admin', 'add_wallet_amount', ['payment_method' => 'wallet']);
            }

            $adminWallet = $this->adminWalletRepo->getFirstWhere(params: ['admin_id' => 1]);
            $this->adminWalletRepo->updateWhere(
                params: ['admin_id' => $order['seller_id']],
                data: ['pending_amount' => $adminWallet['pending_amount'] - $order['edit_return_amount']]
            );

            $data = $orderEditReturnAmountService->getReturnAmountData($validated, $order['edit_return_amount']);
            $data += [
                'edit_by' => 'admin',
                'edited_user_id' => auth('admin')->id(),
                'edited_user_name' => auth('admin')->user()?->name,
            ];

            $this->orderEditHistoryRepo->updateWhere(params: ['id' => $order?->latestEditHistory['id']], data: $data);
            $this->orderRepo->updateWhere(params: ['id' => $validated['order_id']], data: [
                'order_amount' => ($order['order_amount'] - $order['edit_return_amount']),
                'edit_return_amount' => 0
            ]);
            DB::commit();

            if (!$order['is_guest']) {
                $orderEditNotificationEvent[] = [
                    'notification' => true,
                    'notificationData' => (object)[
                        'key' => 'order_edit_return_amount_message',
                        'type' => 'customer',
                        'order' => $order,
                    ],
                ];

                foreach ($orderEditNotificationEvent as $orderEditDuePaymentEvent) {
                    if (!empty($orderEditDuePaymentEvent)) {
                        event(new OrderEditReturnPaymentEvent(notification: $orderEditDuePaymentEvent['notificationData']));
                    }
                }
            }

            ToastMagic::success(translate('Amount_returned_successfully'));
            return redirect()->back();

        } catch (\Throwable $exception) {
            DB::rollBack();
            ToastMagic::error(translate('Failed_to_return_amount_') . $exception->getMessage());
            return redirect()->back();
        }

    }

    public function orderDueAmountSwitchToCOD(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'order_due_amount' => 'required',
        ]);
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id']]);
        if ($validated['order_due_amount'] != $order['edit_due_amount']) {
            ToastMagic::error(translate('Due_amount_must_be_equal_to_due_amount'));
            return redirect()->back();
        }
        $history = OrderEditHistory::where('order_id', $validated['order_id'])->latest('id')->first();
        if (!$history) {
            ToastMagic::error(translate('No_edit_history_found'));
            return back();
        }
        $history->update([
            'edit_by' => 'admin',
            'edited_user_id' => auth('admin')->id(),
            'edited_user_name' => auth('admin')->user()->name,
            'order_due_payment_method' => 'cash_on_delivery',
            'order_due_payment_note' => 'Switched to COD by admin',
        ]);
        ToastMagic::success(translate('Switched_to_COD_successfully'));
        return redirect()->back();
    }

    public function orderDueAmountMarkAsPaid(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);
        $order = $this->orderRepo->getFirstWhere(['id' => $validated['order_id']], relations: ['latestEditHistory']);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }
        if ($order->payment_status === 'paid' && ($order?->latestEditHistory && $order?->latestEditHistory?->order_due_payment_status == 'paid')) {
            ToastMagic::error(translate('Order_already_paid'));
            return back();
        }
        try {
            DB::transaction(function () use ($order, $validated) {
                $order->update([
                    'order_amount' => $order['order_amount'] + $order['edit_due_amount'],
                    'payment_status' => 'paid',
                    'edit_due_amount' => 0,
                ]);

                if ($order?->latestEditHistory) {
                    $this->orderEditHistoryRepo->updateWhere(params: ['id' => $order?->latestEditHistory?->id], data: [
                        'order_due_payment_status' => 'paid',
                        'order_due_payment_method' => $order?->latestEditHistory?->order_due_payment_method,
                        'order_due_transaction_ref' => '',
                        'order_due_payment_note' => 'Marked as paid by admin',
                    ]);
                }
            });

            if (app(\App\Services\CustomerPostPurchaseInsuranceService::class)->enabled()
                && $order->commerce_flow_version === config('order_commerce.new_flow_version')) {
                app(\App\Services\CustomerPostPurchaseInsuranceService::class)
                    ->activateAfterPurchasePayment($order->fresh());
                ToastMagic::success(translate('purchase_payment_approved_customer_insurance_created'));
                return redirect()->back();
            }
            ToastMagic::success(translate('Mark_as_paid_successfully'));
        } catch (\Throwable $e) {
            ToastMagic::error($e->getMessage());
        }
        return redirect()->back();
    }

    public function exportList(Request $request, $status): BinaryFileResponse|RedirectResponse
    {
        $vendorId = $request['seller_id'] == '0' ? 1 : $request['seller_id'];
        if ($request['seller_id'] == null) {
            $vendorIs = 'all';
        } elseif ($request['seller_id'] == 'all') {
            $vendorIs = $request['seller_id'];
        } elseif ($request['seller_id'] == '0') {
            $vendorIs = 'admin';
        } else {
            $vendorIs = 'seller';
        }

        $filters = [
            'order_status' => $status,
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            // Legacy delivery-man filters are deliberately ignored; historical rows remain unchanged.
            'delivery_man_id' => null,
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => $vendorIs,
        ];

        $dateType = $request['date_type'];
        $paymentPaidStatus = $request['payment_status'] ?? [];
        $orderStatus = $request['order_current_status'] ?? [];

        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status == 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = $request['order_types'] ?? [];
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
            $filters['order_type'] = $orderTypes;
        }
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }
        $orders = $this->orderRepo->getListWhereIn(orderBy: ['id' => 'desc'], searchValue: $request['searchValue'], filters: $filters, whereIn: $filterWhereIn, relations: ['customer', 'seller.shop'], dataLimit: 'all');

        /** order status count  */
        $status_array = [
            'pending' => 0,
            'confirmed' => 0,
            'processing' => 0,
            'out_for_delivery' => 0,
            'delivered' => 0,
            'returned' => 0,
            'failed' => 0,
            'canceled' => 0,
        ];
        $orders?->map(function ($order) use (&$status_array) { // Pass by reference using &
            if (isset($status_array[$order->order_status])) {
                $status_array[$order->order_status]++;
            }
            $order?->orderDetails?->map(function ($details) use ($order) {
                $order['total_qty'] += $details->qty;
                $order['total_price'] += $details->qty * $details->price + ($details->tax_model == 'include' ? $details->qty * $details->tax : 0);
                $order['total_discount'] += $details->discount;
                $order['total_tax'] += $details->tax_model == 'exclude' ? $details->tax : 0;
            });

        });
        /** order status count  */

        /** date */
        $date_type = $request->date_type ?? '';
        $from = match ($date_type) {
            'this_year' => date('Y-01-01'),
            'this_month' => date('Y-m-01'),
            'this_week' => Carbon::now()->subDays(7)->startOfWeek()->format('Y-m-d'),
            default => $request['from'] ?? '',
        };
        $to = match ($date_type) {
            'this_year' => date('Y-12-31'),
            'this_month' => date('Y-m-t'),
            'this_week' => Carbon::now()->startOfWeek()->format('Y-m-d'),
            default => $request['to'] ?? '',
        };
        /** end  */
        $seller = [];
        if ($request['seller_id'] != 'all' && $request->has('seller_id') && $request->seller_id != 0) {
            $seller = $this->vendorRepo->getFirstWhere(['id' => $request['seller_id']]);
        }
        $customer = [];
        if ($request['customer_id'] != 'all' && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(['id' => $request['customer_id']]);
        }

        $data = [
            'data-from' => 'admin',
            'orders' => $orders,
            'order_status' => $status,
            'seller' => $seller,
            'customer' => $customer,
            'status_array' => $status_array,
            'searchValue' => $request['searchValue'],
            'order_type' => $request['filter'] ?? 'all',
            'from' => $from,
            'to' => $to,
            'date_type' => $date_type,
            'defaultCurrencyCode' => getCurrencyCode(),
        ];
        return Excel::download(new OrderExport($data), 'Orders.xlsx');
    }

    public function getView(string|int $id, DeliveryCountryCodeService $service, OrderService $orderService): View|RedirectResponse
    {
        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');
        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $deliveryCountry = $this->deliveryCountryCodeRepo->getList(dataLimit: 'all');
        $countries = $countryRestrictStatus ? $service->getDeliveryCountryArray(deliveryCountryCodes: $deliveryCountry) : GlobalConstant::COUNTRIES;
        $zipCodes = $zipRestrictStatus ? $this->deliveryZipCodeRepo->getList(dataLimit: 'all') : 0;
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');
        $adminShippingMethods = ShippingMethod::query()
            ->where('creator_type', 'admin')
            ->where('status', 1)
            ->orderBy('title')
            ->get(['id', 'title', 'cost', 'duration']);

        $order = $this->orderRepo->getFirstWhere(
            params: ['id' => $id],
            relations: [
                'details' => function ($query) {
                    $query->with(['product', 'productAllStatus', 'storage']);
                },
                'latestEditHistory',
                'verificationImages',
                'shipping',
                'seller.shop',
                'offlinePayments',
                'orderEditHistory' => fn($q) => $q->orderBy('id', 'desc'),
                'orderStatusHistory' => function ($query) {
                    $query->orderBy('created_at', 'desc');
                },
                'shippingDecisionHistory.admin',
                'logisticsEvents',
            ]
        );

        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return redirect()->route('admin.orders.list', ['status' => 'all']);
        }

        if ($order['init_order_amount'] <= 0) {
            $this->orderRepo->updateWhere(
                params: ['id' => $id],
                data: ['init_order_amount' => $order['order_amount']]
            );
        }

        // Default: the simple page (whole checkout, products, customer, address, shipping, vendors).
        // ?full=1 keeps the detailed legacy page for rare manual actions.
        if ($order['order_type'] === 'default_type' && !request()->boolean('full')) {
            return view('admin-views.order.order-simple', [
                'order' => $order,
                'previousOrder' => $this->orderRepo->getPreviousFirstOrderWhere(id: $id),
                'nextOrder' => $this->orderRepo->getNextFirstOrderWhere(id: $id),
            ]);
        }

        $physicalProduct = false;
        foreach ($order->details ?? [] as $orderDetail) {
            $orderDetailProduct = json_decode($orderDetail?->product_details, true);
            if (
                (isset($orderDetail?->product?->product_type) && $orderDetail->product->product_type === 'physical') ||
                (isset($orderDetailProduct['product_type']) && $orderDetailProduct['product_type'] === 'physical')
            ) {
                $physicalProduct = true;
                break;
            }
        }
        $whereNotIn = ['order_group_id' => ['def-order-group'], 'id' => [$order['id']]];
        $linkedOrders = $this->orderRepo->getListWhereNotIn(
            filters: ['order_group_id' => $order['order_group_id']],
            whereNotIn: $whereNotIn,
            dataLimit: 'all'
        );

        $totalDelivered = $this->orderRepo->getListWhereCount(filters: [
            'seller_id' => $order['seller_id'],
            'order_status' => 'delivered',
            'order_type' => 'default_type',
        ]);
        $sellerId = ($order['seller_is'] === 'seller' && $order['shipping_responsibility'] === 'sellerwise_shipping') ? $order['seller_id'] : 0;

        $isOrderOnlyDigital = $orderService->getCheckIsOrderOnlyDigital(order: $order);
        $previousOrder = $this->orderRepo->getPreviousFirstOrderWhere(id: $id);
        $nextOrder = $this->orderRepo->getNextFirstOrderWhere(id: $id);
        $relations = [
            'brand',
            'category',
            'seller.shop',
        ];
        $allProductsList = $this->productRepo->getListWhere(
            filters: ['added_by' => 'in_house'],
            relations: $relations,
            dataLimit: 10
        );
        $isOrderEditable = $this->orderEditService->checkIsOrderEditable(order: $order, type: 'admin');
        Session::forget($this->orderEditService->getOrderEditSessionKey(orderId: $order['id']));

        $orderProductsSession = $this->orderEditService->getOrderEditSession(order: $order);
        $editOrderSummary = $this->generateEditOrderSummary(order: $order, editedOrder: ($orderProductsSession['product_list'] ?? []), data: [
            'edit_by' => 'admin',
            'edited_user_id' => auth()->guard('admin')->id(),
            'edited_user_name' => auth()->guard('admin')->user()->name,
        ]);

        $orderEditPaymentHistory = $this->orderEditHistoryRepo->getListWhere(
            filters: ['order_id' => $order['id']],
            dataLimit: 'all'
        );
        $orderCount = $order['order_type'] === 'default_type'
            ? $this->orderRepo->getListWhereCount(filters: ['customer_id' => $order['customer_id']])
            : $this->orderRepo->getListWhereCount(filters: ['customer_id' => $order['customer_id'], 'order_type' => 'POS']);

        $view = $order['order_type'] === 'default_type' ? 'admin-views.order.order-details' : 'admin-views.pos.order.order-details';

        return view($view, compact(
            'order', 'linkedOrders', 'totalDelivered',
            'companyName', 'companyWebLogo', 'physicalProduct',
            'countryRestrictStatus', 'zipRestrictStatus', 'countries', 'zipCodes',
            'orderCount', 'isOrderOnlyDigital', 'previousOrder', 'nextOrder',
            'allProductsList', 'isOrderEditable', 'orderProductsSession',
            'editOrderSummary', 'orderEditPaymentHistory',
            'adminShippingMethods'
        ));
    }

    public function generateInvoice(string|int $id)
    {
        $companyPhone = getWebConfig(name: 'company_phone');
        $companyEmail = getWebConfig(name: 'company_email');
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id], relations: ['seller', 'shipping', 'details']);
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $order['details']->first()->seller_id]);
        $invoiceSettings = getWebConfig(name: 'invoice_settings');
        if (is_null(getWebConfig(name: 'company_web_logo_png'))) {
            $logo = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_web_logo'])?->value ?? '';
            $this->businessSettingRepo->updateOrInsert(type: 'company_web_logo_png', value: is_array($logo) ? json_encode($logo) : $logo);
        }
        $mpdfView = PdfView::make('admin-views.order.invoice',
            compact('order', 'vendor', 'companyPhone', 'companyEmail', 'companyName', 'companyWebLogo', 'invoiceSettings')
        );
        $this->generatePdf(view: $mpdfView, filePrefix: 'order_invoice_', filePostfix: $order['id'], pdfType: 'invoice');
    }

    /** Parts of the customer's checkout (one per vendor) that still carry a pending cancel request. */
    private function pendingCancellationParts(Order $order): \Illuminate\Support\Collection
    {
        return app(\App\Services\CustomerOrderGroupService::class)->siblings($order)
            ->filter(fn (Order $part) => $part->customer_cancel_request_status === 'pending')->values();
    }

    /** The customer asked to cancel the whole order: cancel every vendor part of that checkout together. */
    public function approveCancellation(
        int $id,
        DeliveryManTransactionService $deliveryManTransactionService,
        DeliveryManWalletService $deliveryManWalletService,
        OrderStatusHistoryService $orderStatusHistoryService,
    ): RedirectResponse
    {
        $order = Order::findOrFail($id);
        $lead = app(\App\Services\CustomerOrderGroupService::class)->siblings($order)->first() ?? $order;
        $parts = $this->pendingCancellationParts($order)->reject(fn (Order $part) => $part->order_status === 'canceled');
        if ($parts->isEmpty()) {
            return back()->withErrors(['order' => 'لا يوجد طلب إلغاء معلق لهذا الطلب.']);
        }
        // Decide every transfer proof first so no part is left half-canceled.
        if ($parts->contains(fn (Order $part) => $part->payment_method === 'offline_payment' && $part->payment_status === 'unpaid' && $part->activation_status !== 'offline_payment_rejected')) {
            return back()->withErrors(['order' => 'راجع إثبات التحويل لهذا الطلب أولًا (اعتماد أو رفض) من مراجعة المدفوعات، ثم وافق على الإلغاء.']);
        }
        $reason = 'موافقة الإدارة على طلب العميل إلغاء الطلب #'.$lead->id.' بالكامل';
        try {
            DB::transaction(function () use ($parts, $reason, $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService) {
                foreach ($parts as $part) {
                    $response = $this->updateStatus(Request::create('/', 'POST', ['id' => $part->id, 'order_status' => 'canceled', 'workflow_reason' => $reason]),
                        $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService);
                    $result = $response->getData(true);
                    if ((int) ($result['status'] ?? 0) !== 1) {
                        throw new \DomainException((string) ($result['message'] ?? 'تعذر إلغاء الطلب.'));
                    }
                    Order::whereKey($part->id)->where('customer_cancel_request_status', 'pending')->update(['customer_cancel_request_status' => 'approved']);
                    // The customer asked for it: record it as the customer's cancellation so the
                    // company can refund the paid amount from the order page.
                    if (!$part->is_guest && $part->customer_id) {
                        app(\App\Services\OrderLogisticsService::class)->record(Order::findOrFail($part->id), 'customer_cancel_approved', 'customer', (int) $part->customer_id,
                            $reason, $part->shipping_responsible_party, ['order_status' => 'canceled', 'event_key' => 'customer-cancel-approved-'.$part->id]);
                    }
                }
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['order' => 'تعذر إلغاء الطلب: '.$exception->getMessage()]);
        }
        app(\App\Services\CustomerPaymentNotificationService::class)->notify(
            (int) $lead->customer_id, 'order-status-'.$lead->id.'-cancel-request-approved',
            'تم إلغاء الطلب #'.$lead->id.' بناءً على طلبك.',
        );
        return back()->with('success', 'تم إلغاء الطلب بالكامل.');
    }

    /** Order center "إلغاء": the admin cancels one vendor part of a checkout through the normal admin cancel path. */
    public function cancelPart(
        int $id,
        DeliveryManTransactionService $deliveryManTransactionService,
        DeliveryManWalletService $deliveryManWalletService,
        OrderStatusHistoryService $orderStatusHistoryService,
    ): RedirectResponse
    {
        $part = Order::findOrFail($id);
        if (in_array($part->order_status, ['canceled', 'returned', 'failed', 'delivered'], true)) {
            return back()->withErrors(['order' => 'الجزء ده متقفل بالفعل ومينفعش يتلغي.']);
        }
        $lead = app(\App\Services\CustomerOrderGroupService::class)->siblings($part)->first() ?? $part;
        $reason = 'إلغاء من الإدارة لجزء التاجر #'.$part->seller_id.' في الطلب #'.$lead->id;
        try {
            DB::transaction(function () use ($part, $reason, $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService) {
                $response = $this->updateStatus(Request::create('/', 'POST', ['id' => $part->id, 'order_status' => 'canceled', 'workflow_reason' => $reason]),
                    $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService);
                $result = $response->getData(true);
                if ((int) ($result['status'] ?? 0) !== 1) {
                    throw new \DomainException((string) ($result['message'] ?? 'تعذر إلغاء الطلب.'));
                }
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['order' => 'تعذر الإلغاء: '.$exception->getMessage()]);
        }
        return back()->with('success', 'تم إلغاء المنتج من الطلب #'.$lead->id.'.');
    }

    /**
     * "رد المبلغ بالكامل": the administration cancels every part of the customer's checkout that is not
     * shipped yet and returns everything the customer paid to the purchase wallet, without any fee.
     * All or nothing: if one part cannot be canceled or refunded, nothing changes.
     */
    public function refundCheckout(
        int $id,
        DeliveryManTransactionService $deliveryManTransactionService,
        DeliveryManWalletService $deliveryManWalletService,
        OrderStatusHistoryService $orderStatusHistoryService,
    ): RedirectResponse
    {
        $groups = app(\App\Services\CustomerOrderGroupService::class);
        $all = $groups->siblings(Order::findOrFail($id), ['details']);
        $lead = $all->first();
        if (!$lead || $lead->is_guest || !$lead->customer_id) return back()->withErrors(['cancellation' => 'رد المبلغ متاح لطلبات حسابات العملاء فقط.']);
        $parts = $all->reject(fn (Order $part) => $groups->movedAway($part))->values();
        if ($parts->contains(fn (Order $part) => in_array($part->order_status, ['out_for_delivery', 'delivered', 'returned'], true))) {
            return back()->withErrors(['cancellation' => 'فيه منتج في الطلب اتشحن أو اتسلّم؛ رد المبلغ بالكامل مش متاح.']);
        }
        $reason = 'رد مبلغ الطلب #'.$lead->id.' بالكامل للعميل بقرار الإدارة';
        $settlements = app(\App\Services\OrderCancellationSettlementService::class);
        $total = 0.0;
        try {
            DB::transaction(function () use ($parts, $reason, $settlements, &$total, $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService) {
                foreach ($parts as $part) {
                    if ($part->payment_status !== 'paid'
                        || DB::table('order_cancellation_settlements')->where('operation_key', 'customer:'.$part->id)->exists()) continue;
                    if ($part->order_status !== 'canceled') {
                        $result = $this->updateStatus(Request::create('/', 'POST', ['id' => $part->id, 'order_status' => 'canceled', 'workflow_reason' => $reason]),
                            $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService)->getData(true);
                        if ((int) ($result['status'] ?? 0) !== 1) throw new \DomainException('طلب داخلي #'.$part->id.': '.($result['message'] ?? 'تعذر الإلغاء.'));
                    }
                    $fresh = Order::findOrFail($part->id);
                    $amount = (float) ($fresh->init_order_amount ?: $fresh->order_amount);
                    if ((float) $fresh->paid_amount > 0) $amount = min($amount, (float) $fresh->paid_amount);
                    if (round($amount, 2) <= 0) continue;
                    $settlements->refundCustomer($fresh->id, round($amount, 2), 0, 0, now()->addDay()->endOfDay(), $reason, (int) auth('admin')->id(), false, true);
                    $total += round($amount, 2);
                }
            });
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->withErrors(['cancellation' => collect($exception->errors())->flatten()->first()]);
        } catch (\DomainException $exception) {
            return back()->withErrors(['cancellation' => $exception->getMessage()]);
        }
        if ($total <= 0) return back()->withErrors(['cancellation' => 'مفيش مبلغ مدفوع لسه ما اتردش في الطلب ده.']);
        return back()->with('success', 'تم إلغاء الطلب ورد '.webCurrencyConverter($total).' لرصيد مشتريات العميل.');
    }

    /**
     * "إلغاء الطلب" from the order review: cancels every part still open, keeps the
     * administrative fee the admin entered and schedules the rest to reach the
     * customer's purchase wallet after the chosen number of days.
     */
    public function cancelCheckout(
        Request $request,
        int $id,
        DeliveryManTransactionService $deliveryManTransactionService,
        DeliveryManWalletService $deliveryManWalletService,
        OrderStatusHistoryService $orderStatusHistoryService,
    ): RedirectResponse
    {
        $input = $request->validate(['fee' => 'nullable|numeric|min:0|max:999999999', 'days' => 'required|integer|min:0|max:60', 'note' => 'nullable|string|max:1000']);
        $groups = app(\App\Services\CustomerOrderGroupService::class);
        $all = $groups->siblings(Order::findOrFail($id), ['details']);
        $lead = $all->first();
        if (!$lead || $lead->is_guest || !$lead->customer_id) return back()->withErrors(['cancellation' => 'إلغاء الطلب ورد المبلغ متاح لطلبات حسابات العملاء بس.']);
        $parts = $all->reject(fn (Order $part) => $groups->movedAway($part))->values();
        if ($parts->contains(fn (Order $part) => in_array($part->order_status, ['out_for_delivery', 'delivered', 'returned'], true))) {
            return back()->withErrors(['cancellation' => 'فيه منتج في الطلب اتشحن أو اتسلّم؛ مينفعش تلغي الطلب كله.']);
        }
        $service = app(\App\Services\AdminCheckoutCancellationService::class);
        $reason = 'إلغاء الطلب #'.$lead->id.' بقرار الإدارة'.(trim((string) ($input['note'] ?? '')) !== '' ? ': '.trim($input['note']) : '');
        $fee = round((float) currencyConverter((float) ($input['fee'] ?? 0)), 3);
        try {
            $refunds = DB::transaction(function () use ($parts, $reason, $service, $fee, $input, $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService) {
                $refundable = collect();
                foreach ($parts as $part) {
                    if (DB::table('order_cancellation_settlements')->where('order_id', $part->id)->exists()
                        || \App\Models\OrderAdminPurchaseRefund::query()->where('order_id', $part->id)->exists()) continue;
                    if ($part->order_status !== 'canceled') {
                        $result = $this->updateStatus(Request::create('/', 'POST', ['id' => $part->id, 'order_status' => 'canceled', 'workflow_reason' => $reason]),
                            $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService)->getData(true);
                        if ((int) ($result['status'] ?? 0) !== 1) throw new \DomainException('طلب داخلي #'.$part->id.': '.($result['message'] ?? 'تعذر الإلغاء.'));
                    }
                    $fresh = Order::findOrFail($part->id);
                    if ($fresh->payment_status === 'paid') $refundable->push($fresh);
                }
                if ($refundable->isEmpty()) throw new \DomainException('الطلب اتلغى، ومفيش مبلغ مدفوع لسه ما اتردش.');
                return $service->schedule($refundable, $fee, (int) $input['days'], (string) ($input['note'] ?? ''), (int) auth('admin')->id());
            });
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->withErrors(['cancellation' => collect($exception->errors())->flatten()->first()]);
        } catch (\DomainException $exception) {
            return back()->withErrors(['cancellation' => $exception->getMessage()]);
        }
        $service->notifyScheduled($lead, $refunds, $fee);
        return back()->with('success', $refunds->isNotEmpty()
            ? 'اتلغى الطلب، وهيتضاف '.webCurrencyConverter($refunds->sum('amount')).' لمحفظة العميل يوم '.$refunds->max('due_at')->format('Y-m-d').'.'
            : 'اتلغى الطلب، والمبلغ كله اتخصم كمصاريف إدارية.');
    }

    public function rejectCancellation(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['reason' => 'required|string|max:1000']);
        $order = Order::findOrFail($id);
        $lead = app(\App\Services\CustomerOrderGroupService::class)->siblings($order)->first() ?? $order;
        $ids = $this->pendingCancellationParts($order)->pluck('id');
        abort_if($ids->isEmpty(), 409);
        DB::transaction(function () use ($ids, $input, $lead) {
            $parts = Order::whereIn('id', $ids)->lockForUpdate()->get();
            abort_unless($parts->every(fn (Order $part) => $part->customer_cancel_request_status === 'pending'), 409);
            Order::whereIn('id', $ids)->update(['customer_cancel_request_status' => 'rejected']);
            if (\Illuminate\Support\Facades\Schema::hasTable('order_admin_purchase_refunds')) {
                DB::table('order_admin_purchase_refunds')->whereIn('order_id', $ids)
                    ->where('reason', 'customer_canceled_waiting_for_package')->where('status', 'customer_requested')
                    ->update(['status' => 'rejected', 'admin_id' => auth('admin')->id(), 'admin_note' => $input['reason'], 'updated_at' => now()]);
            }
            app(\App\Services\CustomerPaymentNotificationService::class)->notify(
                (int) $lead->customer_id, 'order-status-'.$lead->id.'-cancel-request-rejected',
                'تم رفض طلب إلغاء الطلب #'.$lead->id.'. '.$input['reason'],
            );
        });

        return back()->with('success', 'تم رفض طلب الإلغاء.');
    }

    public function updateStatus(
        Request                       $request,
        DeliveryManTransactionService $deliveryManTransactionService,
        DeliveryManWalletService      $deliveryManWalletService,
        OrderStatusHistoryService     $orderStatusHistoryService,
    ): JsonResponse
    {
        return DB::transaction(function () use ($request, $deliveryManTransactionService, $deliveryManWalletService, $orderStatusHistoryService): JsonResponse {
            $locked = Order::query()->lockForUpdate()->findOrFail($request['id']);
            if ($locked->order_status === $request['order_status']) return response()->json(['status' => 1, 'already_applied' => true]);
            $request->validate(['workflow_reason' => ['required', 'string', 'max:5000']]);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id']], relations: ['customer', 'seller.shop', 'deliveryMan', 'latestEditHistory']);

        if ($order->customer_checkout_operation_id && in_array($request['order_status'], ['confirmed', 'processing', 'out_for_delivery', 'delivered'], true)) {
            $eligibility = app(\App\Services\CustomerPurchaseEligibilityService::class);
            try {
                $eligibility->assertCanFulfill($order);
            } catch (\Illuminate\Validation\ValidationException $exception) {
                return response()->json(['status' => 0, 'message' => collect($exception->errors())->flatten()->first()]);
            }
        }
        if (!$order['is_guest'] && !isset($order['customer'])) {
            return response()->json([
                'status' => 0,
                'message' => translate('account_has_been_deleted_you_can_not_change_the_status'),
            ]);
        }

        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the offline payment information before changing the order status.'),
            ]);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the due payment has been paid before changing the order status.'),
            ]);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_return_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_return_payment_status == 'pending') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please return the amount first before changing the order status.'),
            ]);
        }
        if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $request['order_status'] == 'delivered') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please mark as paid before delivered this order.'),
            ]);
        }

        if ($request['order_status'] == 'delivered') {
            foreach ($order['details'] as $orderDetail) {
                $productDetails = json_decode($orderDetail?->product_details ?? '', true);
                if (
                    $productDetails['product_type'] == 'digital' &&
                    (isset($productDetails['digital_product_type']) && $productDetails['digital_product_type'] == 'ready_after_sell') &&
                    is_null($orderDetail['digital_file_after_sell'])
                ) {
                    return response()->json([
                        'status' => 0,
                        'message' => translate('Please_upload_the_digital_product_files_first'),
                    ]);
                }
            }
        }
        try {
            app(OrderWorkflowService::class)->assertAdminOrderCanAdvance($order, (string) $request['order_status']);
            app(OrderWorkflowService::class)->assertTransition(
                (string) $order['order_status'],
                (string) $request['order_status'],
                'admin',
                $request->boolean('workflow_override'),
                $request->input('workflow_reason'),
            );
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'admin_order_release_required_before_confirmation') {
                $paymentSummary = app(\App\Services\OrderPaymentSummaryService::class)->forOrder($order);
                if ($paymentSummary['incomplete']) {
                    $unpaidStages = array_filter($paymentSummary['lines'], fn ($line) => $line['status']
                        && ! in_array($line['status'], ['payment_stage_paid', 'payment_stage_not_required'], true));
                    $details = array_map(fn ($line) => translate($line['label']).': '.translate($line['status']), $unpaidStages);
                    return response()->json(['status' => 0, 'message' => translate('order_payments_incomplete').' — '.implode('؛ ', $details), 'payment_summary' => $paymentSummary], 422);
                }
            }
            return response()->json(['status' => 0, 'message' => translate($exception->getMessage())], 422);
        }
        $this->orderRepo->updateStockOnOrderStatusChange($request['id'], $request['order_status']);
        $this->orderRepo->update(id: $request['id'], data: ['order_status' => $request['order_status']]);
        if ($request['order_status'] === 'canceled' && $locked->customer_cancel_request_status === 'pending') {
            $locked->customer_cancel_request_status = 'approved';
            $locked->save();
        }
        if ($request['order_status'] == 'delivered') {
            $this->orderRepo->update(id: $request['id'], data: ['payment_status' => 'paid', 'is_pause' => 0]);
            $this->orderDetailRepo->updateWhere(params: ['order_id' => $order['id']], data: ['delivery_status' => $request['order_status'], 'payment_status' => 'paid']);
            $this->orderDetailRepo->updateWhere(params: ['order_id' => $order['id'], 'refund_started_at' => null], data: ['refund_started_at' => now()]);
        }
        app(OrderLogisticsService::class)->recordOrderStatus(
            Order::query()->findOrFail($request['id']),
            $request['order_status'],
            'admin',
            auth('admin')->id(),
            (string) $order['order_status'],
            $request->boolean('workflow_override'),
            $request->input('workflow_reason'),
        );
        event(new OrderStatusEvent(key: $request['order_status'], type: 'customer', order: $order));
        if ($request['order_status'] == 'canceled') {
            event(new OrderStatusEvent(key: 'canceled', type: 'delivery_man', order: $order));
        }
        if ($order['seller_is'] == 'seller') {
            if ($request['order_status'] == 'canceled') {
                event(new OrderStatusEvent(key: 'canceled', type: 'seller', order: $order));
            } elseif ($request['order_status'] == 'delivered') {
                event(new OrderStatusEvent(key: 'delivered', type: 'seller', order: $order));
            }
        }

        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        $loyaltyPointEachOrder = getWebConfig(name: 'loyalty_point_for_each_order');
        $loyaltyPointEachOrder = !is_null($loyaltyPointEachOrder) ? $loyaltyPointEachOrder : $loyaltyPointStatus;
        $orderDetailsRewards = $this->orderDetailsRewardsRepo->getFirstWhere(params: ['order_id' => $order['id'], 'reward_type' => 'loyalty_point']);

        if ($orderDetailsRewards && $orderDetailsRewards['reward_delivered'] != 1 && $orderDetailsRewards['reward_amount'] > 0 && $loyaltyPointStatus == 1 && $loyaltyPointEachOrder == 1 && !$order['is_guest'] && $request['order_status'] == 'delivered') {
            $this->loyaltyPointTransactionRepo->addLoyaltyPointTransaction(userId: $order['customer_id'], reference: $order['id'], amount: usdToDefaultCurrency(amount: $order['order_amount'] - $order['shipping_cost']), transactionType: 'order_place');
            $this->orderDetailsRewardsRepo->update(id: $orderDetailsRewards['id'], data: ['reward_delivered' => 1]);
        }

        OrderManager::generateReferBonusForFirstOrder(orderId: $order['id']);

        if ($order['delivery_man_id'] && $request->order_status == 'delivered') {
            $deliverymanWallet = $this->deliveryManWalletRepo->getFirstWhere(params: ['delivery_man_id' => $order['delivery_man_id']]);
            $cashInHand = $order['payment_method'] == 'cash_on_delivery' ? $order['order_amount'] : 0;
            if (empty($deliverymanWallet)) {
                $deliverymanWalletData = $deliveryManWalletService->getDeliveryManData(id: $order['delivery_man_id'], deliverymanCharge: $order['deliveryman_charge'], cashInHand: $cashInHand);
                $this->deliveryManWalletRepo->add(data: $deliverymanWalletData);
            } else {
                $deliverymanWalletData = [
                    'current_balance' => $deliverymanWallet['current_balance'] + $order['deliveryman_charge'] ?? 0,
                    'cash_in_hand' => $deliverymanWallet['cash_in_hand'] + $cashInHand ?? 0,
                ];
                $this->deliveryManWalletRepo->updateWhere(params: ['delivery_man_id' => $order['delivery_man_id']], data: $deliverymanWalletData);
            }
            if ($order['deliveryman_charge'] && $request['order_status'] == 'delivered') {
                $deliveryManTransactionData = $deliveryManTransactionService->getDeliveryManTransactionData(amount: $order['deliveryman_charge'], addedBy: 'admin', id: $order['delivery_man_id'], transactionType: 'deliveryman_charge');
                $this->deliveryManTransactionRepo->add($deliveryManTransactionData);
            }
        }

        $orderStatusHistoryData = $orderStatusHistoryService->getOrderHistoryData(orderId: $request['id'], userId: (int) auth('admin')->id(), userType: 'admin', status: $request['order_status']);
        $this->orderStatusHistoryRepo->add($orderStatusHistoryData);
        OrderManager::removeOldStatusHistory(orderId: $request['id'], orderStatus: $request['order_status']);

        $transaction = $this->orderTransactionRepo->getFirstWhere(params: ['order_id' => $order['id']]);
        if (isset($transaction) && $transaction['status'] == 'disburse') {
            return response()->json([
                'status' => 1,
                'message' => translate('status_change_successfully'),
            ]);
        }
        if ($request['order_status'] == 'delivered' && $order['seller_id'] != null) {
            $this->orderRepo->manageWalletOnOrderStatusChange(order: $order, receivedBy: 'admin');
        }
        if ($request['order_status'] == 'delivered') {
            $referredUser = ReferralCustomer::where('user_id', $order?->customer?->id)->first();
            if ($referredUser?->delivered_notify != 1) {
                event(new OrderStatusEvent(key: 'your_referred_customer_order_has_been_delivered', type: 'promoter', order: $order));
                ReferralCustomer::where('user_id', $order?->customer?->id)->update(['delivered_notify' => 1]);
            }
        }
        return response()->json([
            'status' => 1,
            'message' => translate('status_change_successfully'),
        ]);
        });
    }

    public function updateAddress(Request $request): RedirectResponse
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']], relations: ['seller.shop', 'deliveryMan']);
        $shippingAddressData = json_decode(json_encode($order['shipping_address_data']), true);
        $billingAddressData = json_decode(json_encode($order['billing_address_data']), true);
        $commonAddressData = [
            'contact_person_name' => $request['name'],
            'phone' => $request['phone_number'],
            'country' => $request['country'],
            'city' => $request['city'],
            'zip' => $request['zip'],
            'address' => $request['address'],
            'latitude' => $request['latitude'],
            'longitude' => $request['longitude'],
            'updated_at' => now(),
        ];

        if ($request['address_type'] == 'shipping') {
            $shippingAddressData = array_merge($shippingAddressData, $commonAddressData);
        } elseif ($request['address_type'] == 'billing') {
            $billingAddressData = array_merge($billingAddressData, $commonAddressData);
        }

        $updateData = [];
        if ($request['address_type'] == 'shipping') {
            $updateData['shipping_address_data'] = json_encode($shippingAddressData);
        } elseif ($request['address_type'] == 'billing') {
            $updateData['billing_address_data'] = json_encode($billingAddressData);
        }

        if (!empty($updateData)) {
            $this->orderRepo->update(id: $request['order_id'], data: $updateData);
        }

        if ($order->seller_is == 'seller') {
            OrderStatusEvent::dispatch('order_edit_message', 'seller', $order);
        }

        if ($order->delivery_type == 'self_delivery' && $order->delivery_man_id) {
            OrderStatusEvent::dispatch('order_edit_message', 'delivery_man', $order);
        }

        ToastMagic::success(translate('successfully_updated'));
        return back();
    }

    public function updateDeliverInfo(Request $request): RedirectResponse
    {
        $updateData = [
            'delivery_type' => 'third_party_delivery',
            'delivery_service_name' => $request['delivery_service_name'],
            'third_party_delivery_tracking_id' => $request['third_party_delivery_tracking_id'],
            'delivery_man_id' => null,
            'deliveryman_charge' => 0,
            'expected_delivery_date' => null,
        ];
        $this->orderRepo->update(id: $request['order_id'], data: $updateData);

        ToastMagic::success(translate('updated_successfully'));
        return back();
    }

    public function saveShippingDecision(Request $request, string|int $id, OrderShippingDecisionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:admin_shipping,seller_shipping'],
            'customer_cost' => ['nullable', 'numeric', 'min:0'],
            'seller_cost' => ['nullable', 'numeric', 'min:0'],
            'seller_entitlement' => ['nullable', 'numeric', 'min:0'],
            'service_name' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'expected_delivery_date' => ['nullable', 'date'],
            'shipping_method_id' => ['nullable', 'integer'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'note' => ['required', 'string', 'max:5000'],
        ]);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id]);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        $service->assign($order, $validated, auth('admin')->id());
        ToastMagic::success(translate('shipping_decision_saved_successfully'));
        return back();
    }

    public function saveInsuranceDecision(Request $request, string|int $id): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:refund,forfeit,approve_payment'],
            'admin_note' => ['required', 'string', 'max:5000'],
        ]);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id]);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }
        if ($data['decision'] === 'approve_payment') {
            if ($order->payment_method !== 'offline_payment') {
                ToastMagic::error(translate('insurance_decision_not_available'));
                return back();
            }
        } elseif ($order->payment_status !== 'paid') {
            ToastMagic::error(translate('payment_status_must_be_paid'));
            return back();
        }

        try {
            DB::transaction(function () use ($order, $data): void {
                $insurance = OrderInsurance::where('order_id', $order->id)->lockForUpdate()->first();
                if (!$insurance || !in_array($insurance->status, ['held', 'pending_payment'], true)) {
                    throw new \DomainException(translate('insurance_decision_not_available'));
                }

                if ($data['decision'] === 'approve_payment') {
                    if ($insurance->status !== 'pending_payment') {
                        throw new \DomainException(translate('insurance_decision_not_available'));
                    }
                    $this->orderRepo->update(id: $order->id, data: ['payment_status' => 'paid']);
                    app(OrderInsuranceService::class)->markPaid($insurance, auth('admin')->id(), $data['admin_note']);
                    return;
                }

                if ($data['decision'] === 'refund') {
                    if (!$insurance->matures_at || $insurance->matures_at->isFuture()) {
                        throw new \DomainException(translate('order_insurance_not_matured_yet'));
                    }
                    app(\App\Services\CustomerInsuranceBalanceService::class)->releaseDue();
                    return;
                }

                $insurance->update([
                    'payment_status' => 'paid',
                    'status' => 'forfeited',
                    'admin_id' => auth('admin')->id(), 'admin_note' => $data['admin_note'],
                    'refunded_at' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            ToastMagic::error($exception->getMessage());
            return back();
        }

        ToastMagic::success(translate('insurance_decision_saved'));
        return back();
    }

    public function saveSellerOrderInsuranceDecision(
        Request $request,
        string|int $id,
        SellerOrderInsuranceService $service,
    ): RedirectResponse {
        abort(410, translate('seller_insurance_retired'));
    }

    public function addDeliveryMan(string|int $order_id, string|int $delivery_man_id): JsonResponse
    {
        if ($delivery_man_id == 0) {
            return response()->json([], 401);
        }

        $orderData = $this->orderRepo->getFirstWhere(params: ['id' => $order_id]);
        $order = [
            'seller_is' => $orderData->seller_is,
            'delivery_man_id' => $delivery_man_id,
            'delivery_type' => 'self_delivery',
            'delivery_service_name' => null,
            'third_party_delivery_tracking_id' => null,
        ];

        if ($orderData['delivery_man_id'] != $delivery_man_id) {
            $order['deliveryman_assigned_at'] = Carbon::now();
        }

        $this->orderRepo->update(id: $order_id, data: $order);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $order_id], relations: ['seller.shop', 'deliveryMan']);

        event(new OrderStatusEvent(key: 'new_order_assigned_message', type: 'delivery_man', order: $order));

        /** For Seller Product Send Notification */
        if ($order['seller_is'] == 'seller') {
            event(new OrderStatusEvent(key: 'delivery_man_assign_by_admin_message', type: 'seller', order: $order));
        }
        /** end */

        return response()->json(['status' => true], 200);
    }

    public function updateAmountDate(Request $request): JsonResponse
    {
        $userId = 0;
        $status = $this->orderRepo->updateAmountDate(request: $request, userId: $userId, userType: 'admin');
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']], relations: ['customer', 'deliveryMan']);

        $fieldName = $request['field_name'];
        $message = '';
        if ($fieldName == 'expected_delivery_date') {
            OrderStatusEvent::dispatch('expected_delivery_date', 'delivery_man', $order);
            $message = translate("expected_delivery_date_added_successfully");

        } elseif ($fieldName == 'deliveryman_charge') {
            OrderStatusEvent::dispatch('delivery_man_charge', 'delivery_man', $order);
            $message = translate("deliveryman_charge_added_successfully");
        }

        return response()->json(['status' => $status, 'message' => $message], $status ? 200 : 403);
    }

    public function getCustomers(Request $request): JsonResponse
    {
        $allCustomer = ['id' => 'all', 'text' => 'All Customer'];
        $customers = $this->customerRepo->getCustomerNameList(request: $request)->toArray();
        array_unshift($customers, $allCustomer);

        return response()->json($customers);
    }

    public function updatePaymentStatus(Request $request): JsonResponse
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id']]);

        if ($order['is_guest'] == '0' && !isset($order['customer'])) {
            return response()->json([
                'status' => 0,
                'message' => translate('account_has_been_deleted_you_can_not_change_the_status'),
            ]);
        }
        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the offline payment information before editing this order.'),
            ]);
        }
        if ($order->customer_checkout_operation_id && $request['payment_status'] === 'paid') {
            app(\App\Services\CustomerPurchaseEligibilityService::class)->approveOrderPayment((int) $order->id, $order->transaction_ref ?: 'admin-order-'.$order->id);
            return response()->json(['status' => 1, 'message' => 'تم اعتماد الدفع وتحديث أهلية الطلب.']);
        }
        $this->orderRepo->update(id: $request['id'], data: ['payment_status' => $request['payment_status']]);
        if ($request['payment_status'] === 'paid') {
            if (app(\App\Services\CustomerPostPurchaseInsuranceService::class)->enabled()
                && $order->commerce_flow_version === config('order_commerce.new_flow_version')) {
                app(\App\Services\CustomerPostPurchaseInsuranceService::class)
                    ->activateAfterPurchasePayment($order->fresh());
                return response()->json([
                    'status' => 1,
                    'message' => translate('purchase_payment_approved_customer_insurance_created'),
                ]);
            }
            // Historical deposit payments are settled only by their own financial record.
        }
        return response()->json([
            'status' => 1,
            'message' => translate('status_change_successfully')
        ]);
    }

    public function filterInHouseOrder(): RedirectResponse
    {
        if (session()->has('show_inhouse_orders') && session('show_inhouse_orders') == 1) {
            session()->put('show_inhouse_orders', 0);
        } else {
            session()->put('show_inhouse_orders', 1);
        }
        return back();
    }

    public function uploadDigitalFileAfterSell(UploadDigitalFileAfterSellRequest $request): RedirectResponse
    {
        $orderDetails = $this->orderDetailRepo->getFirstWhere(['id' => $request['order_id']]);
        $digitalFileAfterSell = $this->updateFile(dir: 'product/digital-product/', oldImage: $orderDetails['digital_file_after_sell'], format: $request['digital_file_after_sell']->getClientOriginalExtension(), image: $request->file('digital_file_after_sell'), fileType: 'file');

        if ($this->orderDetailRepo->update(id: $orderDetails['id'], data: ['digital_file_after_sell' => $digitalFileAfterSell])) {
            ToastMagic::success(translate('digital_file_upload_successfully'));
        } else {
            ToastMagic::error(translate('digital_file_upload_failed'));
        }
        return back();
    }

    public function getSearchEditOrderProductsView(Request $request): JsonResponse
    {
        $searchValue = $request['searchValue'] ?? null;
        $products = $this->productRepo->getListWithScope(
            orderBy: ['id' => 'desc'],
            searchValue: $searchValue,
            scope: "active",
            filters: ['added_by' => 'in_house'],
            relations: ['brand', 'category', 'seller.shop'],
            dataLimit: 'all');

        return response()->json([
            'count' => $products->count(),
            'result' => view('admin-views.order.partials._search-product', compact('products'))->render(),
        ]);
    }

    public function getEditOrderProductModalView(Request $request): JsonResponse
    {
        $productSubtotal = $cartItems['productSubtotal'] ?? 0;
        $product = $this->productRepo->getFirstWhereWithCount(
            params: ['id' => $request['product_id']],
            withCount: ['reviews'],
            relations: ['brand', 'category', 'rating', 'tags', 'digitalVariation', 'clearanceSale' => function ($query) {
                return $query->active();
            }],
        );
        $productAuthorIds = $this->productService->getProductAuthorsInfo(product: $product)['ids'];
        $digitalProductAuthors = $this->authorRepo->getListWhere(dataLimit: 'all');
        $productPublishingHouseIds = $this->productService->getProductPublishingHouseInfo(product: $product)['ids'];
        $publishingHouseRepo = $this->publishingHouseRepo->getListWhere(dataLimit: 'all');
        return response()->json([
            'htmlView' => view('admin-views.order.partials._quick-view', compact('product', 'digitalProductAuthors', 'productAuthorIds', 'productPublishingHouseIds', 'publishingHouseRepo', 'productSubtotal'))->render(),
        ]);
    }

}
