<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Contracts\Repositories\VendorWithdrawMethodInfoRepositoryInterface;
use App\Contracts\Repositories\WithdrawalMethodRepositoryInterface;
use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\WithdrawRequest;
use App\Repositories\BrandRepository;
use App\Repositories\OrderTransactionRepository;
use App\Services\DashboardService;
use App\Services\SellerDashboardSetupService;
use App\Services\SellerDashboardOverviewService;
use App\Services\VendorWalletService;
use App\Services\WithdrawRequestService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DashboardController extends BaseController
{
    public function __construct(
        private readonly OrderTransactionRepository                  $orderTransactionRepo,
        private readonly ProductRepositoryInterface                  $productRepo,
        private readonly DeliveryManRepositoryInterface              $deliveryManRepo,
        private readonly OrderRepositoryInterface                    $orderRepo,
        private readonly CustomerRepositoryInterface                 $customerRepo,
        private readonly BrandRepository                             $brandRepo,
        private readonly VendorWalletRepositoryInterface             $vendorWalletRepo,
        private readonly VendorWalletService                         $vendorWalletService,
        private readonly WithdrawalMethodRepositoryInterface         $withdrawalMethodRepo,
        private readonly WithdrawRequestRepositoryInterface          $withdrawRequestRepo,
        private readonly WithdrawRequestService                      $withdrawRequestService,
        private readonly DashboardService                            $dashboardService,
        private readonly RestockProductRepositoryInterface           $restockProductRepo,
        private readonly VendorWithdrawMethodInfoRepositoryInterface $vendorWithdrawMethodInfoRepo,
        private readonly SellerDashboardSetupService                 $sellerDashboardSetupService,
        private readonly SellerDashboardOverviewService              $sellerDashboardOverviewService,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $topSell = $this->productRepo->getTopSellList(
            filters: [
                'added_by' => 'seller',
                'seller_id' => $vendorId,
                'request_status' => 1
            ],
            relations: ['orderDetails', 'refundRequest']
        )->take(DASHBOARD_TOP_SELL_DATA_LIMIT);
        $topRatedProducts = $this->productRepo->getTopRatedList(
            filters: [
                'user_id' => $vendorId,
                'added_by' => 'seller',
                'request_status' => 1
            ],
            relations: ['reviews'],
        )->take(DASHBOARD_DATA_LIMIT);
        $topRatedDeliveryMan = $this->deliveryManRepo->getTopRatedList(
            orderBy: ['delivered_orders_count' => 'desc'],
            filters: [
                'seller_id' => $vendorId
            ],
            whereHasFilters: [
                'seller_is' => 'seller',
                'seller_id' => $vendorId
            ],
            relations: ['deliveredOrders', 'rating', 'review'],
        )->take(DASHBOARD_DATA_LIMIT);

        $from = now()->startOfYear()->format('Y-m-d');
        $to = now()->endOfYear()->format('Y-m-d');
        $range = range(1, 12);
        $vendorEarning = $this->getVendorEarning(from: $from, to: $to, range: $range, type: 'month');
        $commissionEarn = $this->getAdminCommission(from: $from, to: $to, range: $range, type: 'month');
        $vendorWallet = $this->vendorWalletRepo->getFirstWhere(params: ['seller_id' => $vendorId]);
        $label = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        $dateType = 'yearEarn';
        $dashboardData = [
            'orderStatus' => $this->getOrderStatusArray(type: 'overall'),
            'customers' => $this->customerRepo->getList(dataLimit: 'all')->count(),
            'products' => $this->productRepo->getListWhere(filters: ['seller_id' => $vendorId, 'added_by' => 'seller'])->count(),
            'orders' => app(\App\Services\SellerOrderVisibilityService::class)->accessible(
                $this->orderRepo->getListWhere(filters: ['seller_id' => $vendorId, 'seller_is' => 'seller'], dataLimit: 'all')
            )->count(),
            'brands' => $this->brandRepo->getListWhere(dataLimit: 'all')->count(),
            'topSell' => $topSell,
            'topRatedProducts' => $topRatedProducts,
            'topRatedDeliveryMan' => $topRatedDeliveryMan,
            'totalEarning' => $vendorWallet->total_earning ?? 0,
            'withdrawn' => $vendorWallet->withdrawn ?? 0,
            'pendingWithdraw' => $vendorWallet->pending_withdraw ?? 0,
            'adminCommission' => $vendorWallet->commission_given ?? 0,
            'deliveryManChargeEarned' => $vendorWallet->delivery_charge_earned ?? 0,
            'collectedCash' => $vendorWallet->collected_cash ?? 0,
            'collectedTotalTax' => $vendorWallet->total_tax_collected ?? 0,
        ];
        $withdrawalMethods = $this->withdrawalMethodRepo->getListWhere(filters: ['is_active' => 1], dataLimit: 'all');

        $vendorId = auth('seller')->id();
        $vendorWallet = $this->vendorWalletRepo->getFirstWhere(params: ['seller_id' => $vendorId]);
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            filters: ['vendorId' => $vendorId],
            relations: ['seller'],
            dataLimit: getWebConfig('pagination_limit')
        );

        $withdrawalMethods = $this->withdrawalMethodRepo->getListWhere(filters: ['is_active' => 1], dataLimit: 'all');
        $vendorWithdrawMethods = $this->vendorWithdrawMethodInfoRepo->getListWhere(
            orderBy: ['method_name' => 'asc'],
            filters: ['user_id' => $vendorId, 'is_active' => 1],
            relations: ['withdraw_method'],
            dataLimit: 'all'
        );
        // The dashboard shows the same total the vendor sees on the product list:
        // every product of this vendor, not only the currently active ones.
        $allVendorProductIds = \App\Models\Product::withoutGlobalScopes()
            ->where('added_by', 'seller')->where('user_id', $vendorId)->pluck('id');
        $viewTotals = app(\App\Services\ProductViewCountService::class)
            ->totalsForProducts($allVendorProductIds->all());
        $activeVisits = array_sum(array_column($viewTotals, 'actual'));
        $activeViewAdditions = array_sum(array_column($viewTotals, 'added'));

        $sellerOverview = $this->sellerDashboardOverviewService->build(auth('seller')->user());
        $packageId = $sellerOverview['account_overview']['subscription']['package_id'];
        $renewalPrice = $packageId ? \App\Models\SellerPackage::whereKey($packageId)->value('package_price') : null;

        return view('vendor-views.dashboard.index', [
            // An advertisement is active only while its product occupies a current slot of a paid,
            // unexpired package (an expired package shows 0, not the products' own status).
            'activeAdvertisementCount' => \Illuminate\Support\Facades\Schema::hasTable('vendor_advertising_slots')
                ? \Illuminate\Support\Facades\DB::table('vendor_advertising_slots as s')
                    ->join('seller_package_subscriptions as p', 'p.id', '=', 's.seller_package_subscription_id')
                    ->join('products as pr', 'pr.id', '=', 's.product_id')
                    ->where('s.seller_id', $vendorId)->where('p.seller_id', $vendorId)->whereNotNull('s.product_id')
                    ->where('p.payment_status', 'paid')->whereIn('p.status', ['active', 'scheduled'])
                    ->where('p.starts_at', '<=', now())->where('p.expires_at', '>', now())
                    ->where('s.starts_at', '<=', now())->where('s.expires_at', '>', now())
                    ->where('pr.added_by', 'seller')->where('pr.user_id', $vendorId)
                    ->where('pr.status', 1)->distinct()->count('s.product_id')
                : 0,
            'activeProductVisits' => $activeVisits,
            'activeProductViewAdditions' => $activeViewAdditions,
            'vendorWallet' => $vendorWallet,
            'withdrawRequests' => $withdrawRequests,
            'vendorWithdrawMethods' => $vendorWithdrawMethods,

            'dashboardData' => $dashboardData,
            'vendorEarning' => $vendorEarning,
            'commissionEarn' => $commissionEarn,
            'withdrawalMethods' => $withdrawalMethods,
            'dateType' => $dateType,
            'label' => $label,
            'sellerSetup' => $this->sellerDashboardSetupService->getSummary(auth('seller')->user()),
            'sellerOverview' => $sellerOverview,
            'renewalPrice' => $renewalPrice,
        ]);
    }

    /**
     * @param string $type
     * @return JsonResponse
     * @throws \Throwable
     */
    public function getOrderStatus(string $type): JsonResponse
    {
        session()->put('vendor_statistics_type', $type);
        $orderStatus = $this->getOrderStatusArray($type);
        return response()->json([
            'view' => view('vendor-views.partials._dashboard-order-status', compact('orderStatus'))->render()
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws \Throwable
     */
    public function getEarningStatistics(Request $request): JsonResponse
    {
        $dateType = $request['type'];
        $dateTypeArray = $this->dashboardService->getDateTypeData(dateType: $dateType);
        $from = $dateTypeArray['from'];
        $to = $dateTypeArray['to'];
        $type = $dateTypeArray['type'];
        $range = $dateTypeArray['range'];
        $vendorEarning = $this->getVendorEarning(from: $from, to: $to, range: $range, type: $type);
        $commissionEarn = $this->getAdminCommission(from: $from, to: $to, range: $range, type: $type);
        $vendorEarning = array_values($vendorEarning);
        $commissionEarn = array_values($commissionEarn);
        $label = $dateTypeArray['keyRange'] ?? [];
        return response()->json([
            'view' => view('vendor-views.dashboard.partials.earning-statistics', compact('vendorEarning', 'commissionEarn', 'label', 'dateType'))->render(),
        ]);
    }

    /**
     * @param WithdrawRequest $request
     * @return RedirectResponse
     * @throws Exception
     */
    public function getWithdrawRequest(WithdrawRequest $request): RedirectResponse
    {
        try {
            app(\App\Services\SellerWithdrawalService::class)->submit(auth('seller')->id(), (int) ($request->saved_method_id ?? $request->withdraw_method), (float) currencyConverter($request->amount), $request->request_key);
            ToastMagic::success(translate('withdraw_request_has_been_sent'));
        } catch (\DomainException | \InvalidArgumentException $exception) { return back()->withErrors(['amount' => translate($exception->getMessage())]); }
        return back();
    }


    /**
     * @param WithdrawRequest $request
     * @return RedirectResponse
     * @throws Exception
     */
    public function updateWithdrawRequest(WithdrawRequest $request): RedirectResponse
    {
        return back()->withErrors(['amount' => translate('withdrawal_cancel_and_resubmit')]);
    }


    /**
     * @param string $type
     * @return array
     */
    protected function getOrderStatusArray(string $type): array
    {
        $vendorId = auth('seller')->id();
        $status = getOrderStatusList();

        $statusWiseOrders = [];
        foreach ($status as $key) {
            $orders = $this->orderRepo->getListWhereDate(
                filters: [
                    'seller_is' => 'seller',
                    'seller_id' => $vendorId,
                    'order_status' => $key
                ],
                dateType: $type,
            );
            $statusWiseOrders[$key] = app(\App\Services\SellerOrderVisibilityService::class)
                ->accessible($orders)
                ->count();
        }
        return $statusWiseOrders;
    }

    /**
     * @param string|Carbon $from
     * @param string|Carbon $to
     * @param array $range
     * @param string $type
     * @return array
     */
    protected function getVendorEarning(string|Carbon $from, string|Carbon $to, array $range, string $type): array
    {
        $vendorId = auth('seller')->id();
        $vendorEarnings = $this->orderTransactionRepo->getListWhereBetween(
            filters: [
                'seller_is' => 'seller',
                'seller_id' => $vendorId,
                'status' => 'disburse',
            ],
            selectColumn: 'seller_amount',
            whereBetween: 'created_at',
            groupBy: $type,
            whereBetweenFilters: [$from, $to],
        );
        return $this->dashboardService->getDateWiseAmount(range: $range, type: $type, amountArray: $vendorEarnings);
    }

    /**
     * @param string|Carbon $from
     * @param string|Carbon $to
     * @param array $range
     * @param string $type
     * @return array
     */
    protected function getAdminCommission(string|Carbon $from, string|Carbon $to, array $range, string $type): array
    {
        $vendorId = auth('seller')->id();
        $commissionGiven = $this->orderTransactionRepo->getListWhereBetween(
            filters: [
                'seller_is' => 'seller',
                'seller_id' => $vendorId,
                'status' => 'disburse',
            ],
            selectColumn: 'admin_commission',
            whereBetween: 'created_at',
            groupBy: $type,
            whereBetweenFilters: [$from, $to],
        );
        return $this->dashboardService->getDateWiseAmount(range: $range, type: $type, amountArray: $commissionGiven);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function getMethodList(Request $request): JsonResponse
    {
        $method = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $request['method_id'], 'is_active' => 1]);
        return response()->json(['content' => $method]);
    }

    public function getRealTimeActivities(): JsonResponse
    {
        $newOrder = $this->orderRepo->getListWhere(
            // Closed orders (canceled, delivered, failed, returned) never raise the "new order" alert.
            filters: ['seller_is' => 'seller', 'seller_id' => auth('seller')->id(), 'checked' => 0, 'seller_visible_only' => true, 'whereIn_order_status' => ['pending', 'confirmed']],
            dataLimit: 'all'
        )->count();
        $restockProductList = $this->restockProductRepo->getListWhere(filters: ['added_by' => 'seller', 'seller_id' => auth('seller')->id()], dataLimit: 'all')->groupBy('product_id');
        $restockProduct = [];
        if (count($restockProductList) == 1) {
            $products = $this->restockProductRepo->getListWhere(
                orderBy: ['updated_at' => 'desc'],
                filters: ['added_by' => 'seller', 'seller_id' => auth('seller')->id()],
                relations: ['product'],
                dataLimit: 'all');
            $firstProduct = $products->first();

            $count = $products?->sum('restock_product_customers_count') ?? 0;
            $restockProduct = [
                'title' => $firstProduct?->product?->name ?? '',
                'body' => $count < 100 ? translate('This_product_has') . ' ' . $count . ' ' . translate('restock_request') : translate('This_product_has') . ' 99+ ' . translate('restock_request'),
                'image' => getStorageImages(path: $firstProduct?->product?->thumbnail_full_url ?? '', type: 'product'),
                'route' => route('vendor.products.request-restock-list')
            ];
        } elseif (count($restockProductList) > 1) {
            $restockProduct = [
                'title' => translate('Restock_Request'),
                'body' => (count($restockProductList) < 100 ? count($restockProductList) : '99 +') . ' ' . translate('more_products_have_restock_request'),
                'image' => dynamicAsset(path: 'public/assets/back-end/img/icons/restock-request-icon.svg'),
                'route' => route('vendor.products.request-restock-list')
            ];
        }

        return response()->json([
            'success' => 1,
            'new_order_count' => $newOrder,
            'restockProductCount' => $restockProductList->count(),
            'restockProduct' => $restockProduct
        ]);
    }
}
