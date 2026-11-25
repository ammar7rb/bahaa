<?php

namespace App\Http\Controllers\Vendor\Product;

use App\Contracts\Repositories\AttributeRepositoryInterface;
use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\CartRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\ColorRepositoryInterface;
use App\Contracts\Repositories\DealOfTheDayRepositoryInterface;
use App\Contracts\Repositories\DigitalProductAuthorRepositoryInterface;
use App\Contracts\Repositories\DigitalProductVariationRepositoryInterface;
use App\Contracts\Repositories\FlashDealProductRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ProductSeoRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Contracts\Repositories\RestockProductCustomerRepositoryInterface;
use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\WishlistRepositoryInterface;
use App\Enums\WebConfigKey;
use App\Exports\ProductListExport;
use App\Exports\RestockProductListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\ProductAddRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Models\Brand;
use App\Repositories\DigitalProductPublishingHouseRepository;
use App\Repositories\TranslationRepository;
use App\Services\ProductService;
use App\Services\SellerProductReviewService;
use App\Services\SellerProductStockService;
use App\Services\SellerProductEntitlementService;
use App\Traits\FileManagerTrait;
use App\Traits\ProductTrait;
use App\Utils\CartManager;
use App\Utils\ProductManager;
use Carbon\Carbon;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AI\app\Services\AIUsageManagerService;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends BaseController
{
    use FileManagerTrait;
    use ProductTrait;
    use VatTaxManagement;

    public function __construct(
        private readonly AuthorRepositoryInterface $authorRepo,
        private readonly PublishingHouseRepositoryInterface $publishingHouseRepo,
        private readonly DigitalProductAuthorRepositoryInterface $digitalProductAuthorRepo,
        private readonly DigitalProductPublishingHouseRepository $digitalProductPublishingHouseRepo,
        private readonly CategoryRepositoryInterface $categoryRepo,
        private readonly BrandRepositoryInterface $brandRepo,
        private readonly ProductRepositoryInterface $productRepo,
        private readonly DigitalProductVariationRepositoryInterface $digitalProductVariationRepo,
        private readonly StockClearanceProductRepositoryInterface $stockClearanceProductRepo,
        private readonly StockClearanceSetupRepositoryInterface $stockClearanceSetupRepo,
        private readonly ProductSeoRepositoryInterface $productSeoRepo,
        private readonly RestockProductRepositoryInterface $restockProductRepo,
        private readonly RestockProductCustomerRepositoryInterface $restockProductCustomerRepo,
        private readonly TranslationRepository $translationRepo,
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
        private readonly ColorRepositoryInterface $colorRepo,
        private readonly AttributeRepositoryInterface $attributeRepo,
        private readonly ReviewRepositoryInterface $reviewRepo,
        private readonly CartRepositoryInterface $cartRepo,
        private readonly WishlistRepositoryInterface $wishlistRepo,
        private readonly FlashDealProductRepositoryInterface $flashDealProductRepo,
        private readonly DealOfTheDayRepositoryInterface $dealOfTheDayRepo,
        private readonly VendorRepositoryInterface $vendorRepo,
        private readonly ShopRepositoryInterface $shopRepo,
        private readonly ProductService $productService,
        private readonly AIUsageManagerService $AIUsageManagerService,
        private readonly SellerProductEntitlementService $sellerProductEntitlementService,
    ) {}

    /**
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     *                                                                             Index function is the starting point of a controller
     */
    public function index(?Request $request, string|array|null $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $sellerReviewStatus = in_array($request->input('seller_review_status'), [
            'submitted', 'under_review', 'approved_published', 'suspended', 'rejected', 'deleted',
        ], true) ? $request->input('seller_review_status') : 'all';
        $filters = [
            'added_by' => 'seller',
            'seller_id' => $vendorId,
            'filter_sort_by' => $request['filter_sort_by'] ?? 'latest',
            'filter_category_ids' => $request['filter_category_ids'] ?? [],
            'filter_sub_category_ids' => $request['filter_sub_category_ids'] ?? [],
            'filter_sub_sub_category_ids' => $request['filter_sub_sub_category_ids'] ?? [],
            'seller_review_status' => $sellerReviewStatus,
            'request_status' => $type == 'new-request' ? 0 : ($type == 'approved' ? '1' : ($type == 'denied' ? '2' : 'all')),
        ];
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && ! $taxData['is_included'];
        $taxVats = $taxData['taxVats'];

        $searchValue = $request['searchValue'];

        $filterWhereIn = ProductManager::getSortFilterWhereInArrays(request: $request);
        $products = $this->productRepo->getWebListWithScope(
            searchValue: $searchValue,
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: ['translations', 'seoInfo', 'activeSellerProductEntitlement', 'activeSearchPromotion', 'activeHomepagePromotion', 'clearanceSale' => function ($query) {
                return $query->active();
            }, 'taxVats' => function ($query) {
                return $query->with(['tax'])->wherehas('tax', function ($query) {
                    return $query->where('is_active', 1);
                });
            }],
            dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT)
        );
        $brands = $this->brandRepo->getListWhere(orderBy: ['id' => 'desc'], dataLimit: 'all');
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], relations: ['childes.childes'], dataLimit: 'all');

        $viewCounts = app(\App\Services\ProductViewCountService::class)
            ->totalsForProducts($products->pluck('id')->all());

        return view('vendor-views.product.list', compact('products', 'type', 'searchValue', 'brands',
            'categories', 'filters', 'productWiseTax', 'sellerReviewStatus', 'viewCounts'));
    }

    public function getRequestRestockListView(Request $request): View|RedirectResponse
    {
        $filters = [
            'added_by' => 'seller',
            'seller_id' => auth('seller')->id(),
            'brand_id' => $request['brand_id'],
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
        ];

        $startDate = '';
        $endDate = '';
        if (isset($request['restock_date']) && ! empty($request['restock_date'])) {
            $dates = explode(' - ', $request['restock_date']);
            if (count($dates) !== 2 || ! checkDateFormatInMDY($dates[0]) || ! checkDateFormatInMDY($dates[1])) {
                ToastMagic::error(translate('Invalid_date_range_format'));

                return back();
            }
            $startDate = Carbon::createFromFormat('m/d/Y', $dates[0])->startOfDay();
            $endDate = Carbon::createFromFormat('m/d/Y', $dates[1])->endOfDay();
        }
        $restockProducts = $this->restockProductRepo->getListWhereBetween(
            orderBy: ['updated_at' => 'desc'],
            searchValue: $request['searchValue'],
            filters: $filters,
            relations: ['product'],
            whereBetween: 'created_at',
            whereBetweenFilters: $startDate && $endDate ? [$startDate, $endDate] : [],
            dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT),
        );
        $brands = $this->brandRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all');
        $subCategory = $this->categoryRepo->getFirstWhere(params: ['id' => $request['sub_category_id']]);
        $subCategoryList = $this->categoryRepo->getListWhere(filters: ['parent_id' => $request['category_id']], dataLimit: 'all');
        $totalRestockProducts = $this->restockProductRepo->getListWhere(filters: $filters, dataLimit: 'all')->count();

        return view('vendor-views.product.request-restock-list', compact('restockProducts', 'brands',
            'categories', 'subCategory', 'filters', 'totalRestockProducts', 'subCategoryList'));
    }

    public function deleteRestock(string|int $id): RedirectResponse
    {
        \App\Models\RestockProduct::forSeller((int) auth('seller')->id())->findOrFail($id);
        $this->restockProductRepo->delete(params: ['id' => $id]);
        $this->restockProductCustomerRepo->delete(params: ['restock_product_id' => $id]);
        ToastMagic::success(translate('product_restock_removed_successfully'));

        return back();
    }

    public function getAddView(): View|RedirectResponse
    {
        if (config('vendor_advertising.creation_slots_enabled') && (request()->has('slot_id') || request()->boolean('extra_ad'))) {
            if (request()->boolean('extra_ad') && config('vendor_advertising.extra_publish_enabled') && config('vendor_product_workspace.enabled')) {
                $seller = auth('seller')->user();
                $subscription = app(\App\Services\SellerPackagePurchaseService::class)->getSummary($seller)['active_subscription'];
                $settings = app(\App\Services\VendorExtraAdService::class)->settings();
                if (!$subscription || !$settings['enabled'] || (float) $settings['unit_price'] <= 0) return redirect()->route('vendor.packages.slots');
                request()->merge(['extra_ad_publish' => true, 'extra_ad_subscription_id' => $subscription->id,
                    'extra_ad_expected_price' => $settings['unit_price'], 'extra_ad_request_key' => (string) \Illuminate\Support\Str::uuid()]);
            } else {
                $slotId = (int) request('slot_id');
                $token = session('vendor_slot_tokens.'.auth('seller')->id().'.'.$slotId);
                if (!$slotId || !$token) return redirect()->route('vendor.packages.slots');
                $nextToken = (string) \Illuminate\Support\Str::uuid();
                app(\App\Services\VendorSlotReservationService::class)->reserve(auth('seller')->user(), $slotId, $nextToken, $token);
                session(['vendor_slot_tokens.'.auth('seller')->id().'.'.$slotId => $nextToken]);
                request()->merge(['slot_reservation_token' => $nextToken]);
            }
        }
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && ! $taxData['is_included'];
        $taxVats = $taxData['taxVats'];

        $languages = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'pnc_language']);
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all');
        $brands = $this->brandRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');
        $brandSetting = getWebConfig(name: 'product_brand');
        $digitalProductSetting = getWebConfig(name: 'digital_product');
        $colors = $this->colorRepo->getList(orderBy: ['name' => 'desc'], dataLimit: 'all');
        $attributes = $this->attributeRepo->getList(orderBy: ['name' => 'desc'], dataLimit: 'all');
        // Seller catalogue content is maintained in Arabic for every
        // storefront locale. The UI deliberately exposes one Arabic form.
        $languages = ['ar'];
        $defaultLanguage = 'ar';
        $digitalProductFileTypes = ['audio', 'video', 'document', 'software'];
        $digitalProductAuthors = $this->authorRepo->getListWhere(dataLimit: 'all');
        $publishingHouseList = $this->publishingHouseRepo->getListWhere(dataLimit: 'all');
        $aiRemainingCount = $this->AIUsageManagerService->getGenerateRemainingCount();

        return view('vendor-views.product.add-new', compact('languages', 'aiRemainingCount', 'categories', 'brands', 'brandSetting', 'digitalProductSetting', 'colors', 'attributes', 'languages', 'defaultLanguage', 'digitalProductFileTypes', 'digitalProductAuthors', 'publishingHouseList', 'productWiseTax', 'taxVats'));
    }

    public function add(ProductAddRequest $request, ProductService $service): JsonResponse|RedirectResponse
    {
        if ($request->ajax() && !$request->boolean('publish_product')) {
            return response()->json([], 200);
        }

        $this->resolveSellerBrand($request);

        $seller = auth('seller')->user();
        $shopId = $this->shopRepo->getFirstWhere(params: ['seller_id' => $seller->id])['id'];
        $dataArray = $service->getAddProductData(request: $request, addedBy: 'seller', shopId: $shopId);
        $savedProduct = $this->productRepo->add(data: $dataArray);
        app(SellerProductReviewService::class)->submit($savedProduct);
        $this->productRepo->addRelatedTags(request: $request, product: $savedProduct);
        $this->translationRepo->add(request: $request, model: 'App\Models\Product', id: $savedProduct->id);
        $this->updateProductAuthorAndPublishingHouse(request: $request, product: $savedProduct);

        // Digital Product Variation
        $digitalFileArray = $service->getAddProductDigitalVariationData(request: $request, product: $savedProduct);
        foreach ($digitalFileArray as $digitalFile) {
            $this->digitalProductVariationRepo->add(data: $digitalFile);
        }

        $this->productSeoRepo->add(data: $service->getProductSEOData(request: $request, product: $savedProduct, action: 'add', preserveFiles: true));

        $this->getAddTaxData(
            taxableType: \App\Models\Product::class,
            taxableId: $savedProduct->id,
            taxIds: $request['tax_ids'] ?? []
        );
        session()->flash('vendor_product_published', true);

        ToastMagic::success('تم نشر المنتج بنجاح');

        if ($request->ajax()) return response()->json(['saved' => true, 'redirect_url' => route('vendor.products.list', ['type' => 'all'])]);

        return redirect()->route('vendor.products.list', ['type' => 'all']);
    }

    public function getUpdateView(string|int $id): RedirectResponse|View
    {
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && ! $taxData['is_included'];
        $taxVats = $taxData['taxVats'];

        $product = $this->productRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $id, 'user_id' => auth('seller')->id(), 'added_by' => 'seller'], relations: ['translations', 'seoInfo', 'digitalProductAuthors', 'digitalProductPublishingHouse']);
        if (! $product) {
            ToastMagic::error(translate('invalid_product'));

            return redirect()->route('vendor.products.list', ['type' => 'all']);
        }
        $productAuthorIds = $this->productService->getProductAuthorsInfo(product: $product)['ids'];
        $productPublishingHouseIds = $this->productService->getProductPublishingHouseInfo(product: $product)['ids'];

        $product['colors'] = json_decode($product['colors']);
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all');
        $brands = $this->brandRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');
        $brandSetting = getWebConfig(name: 'product_brand');
        $digitalProductSetting = getWebConfig(name: 'digital_product');
        $colors = $this->colorRepo->getList(orderBy: ['name' => 'desc'], dataLimit: 'all');
        $attributes = $this->attributeRepo->getList(orderBy: ['name' => 'desc'], dataLimit: 'all');
        // Existing seller products are edited through the same Arabic-only
        // content form, independently from the dashboard display language.
        $languages = ['ar'];
        $defaultLanguage = 'ar';
        $digitalProductFileTypes = ['audio', 'video', 'document', 'software'];
        $digitalProductAuthors = $this->authorRepo->getListWhere(dataLimit: 'all');
        $publishingHouseList = $this->publishingHouseRepo->getListWhere(dataLimit: 'all');
        $taxVatIds = $product?->taxVats?->pluck('tax_id')->toArray() ?? [];
        $aiRemainingCount = $this->AIUsageManagerService->getGenerateRemainingCount();

        return view('vendor-views.product.edit', compact('product', 'categories', 'aiRemainingCount', 'brands', 'brandSetting', 'digitalProductSetting', 'colors', 'attributes', 'languages', 'defaultLanguage', 'digitalProductFileTypes', 'digitalProductAuthors', 'publishingHouseList', 'productAuthorIds', 'productPublishingHouseIds', 'productWiseTax', 'taxVats', 'taxVatIds'));
    }

    public function update(ProductUpdateRequest $request, ProductService $service, string|int $id): JsonResponse|RedirectResponse
    {
        if ($request->ajax()) {
            return response()->json([], 200);
        }

        $this->resolveSellerBrand($request);

        $seller = auth('seller')->user();
        $product = $this->productRepo->getFirstWhereWithoutGlobalScope(
            params: ['id' => $id, 'user_id' => $seller->id, 'added_by' => 'seller'],
            relations: ['translations', 'seoInfo']
        );
        if (! $product) {
            ToastMagic::error(translate('invalid_product'));

            return redirect()->route('vendor.products.list', ['type' => 'all']);
        }
        $wasRejected = (int) $product->request_status === 2;
        $dataArray = $service->getUpdateProductData(request: $request, product: $product, updateBy: 'seller');
        $workspaceService = app(\App\Services\VendorProductWorkspaceService::class);
        if ($workspaceService->enabled() && $workspaceService->state($product)) {
            // Vendor-owned products keep the vendor's copy (name, price, images,
            // thumbnail...) in the private workspace; the public row stays the
            // admin's version. Content edits are saved there, never on the live row.
            $workspaceService->saveSellerDraft($product, $dataArray);
            if (array_key_exists('current_stock', $dataArray)) {
                \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update(['current_stock' => (int) $dataArray['current_stock']]);
            }
            $this->updateProductAuthorAndPublishingHouse(request: $request, product: $product);
            cacheRemoveByType(type: 'products');
            ToastMagic::success(translate('product_updated_successfully'));

            return redirect()->route('vendor.products.view', ['id' => $product['id']]);
        }
        $reviewService = app(SellerProductReviewService::class);
        $changedFields = $reviewService->changedFields($product, $dataArray);
        $this->updateProductAuthorAndPublishingHouse(request: $request, product: $product);

        $this->productRepo->update(id: $id, data: $dataArray);
        $this->productRepo->addRelatedTags(request: $request, product: $product);
        $this->translationRepo->update(request: $request, model: 'App\Models\Product', id: $id);

        self::getDigitalProductUpdateProcess($request, $product);

        $this->productSeoRepo->updateOrInsert(
            params: ['product_id' => $product['id']],
            data: $service->getProductSEOData(request: $request, product: $product, action: 'update', preserveFiles: true)
        );

        $updatedProduct = $this->productRepo->getFirstWhere(params: ['id' => $product['id']]);
        if ($wasRejected || $changedFields !== []) {
            $updatedProduct = $reviewService->submit($updatedProduct, $changedFields);
        }
        if ($request['current_stock'] > 0) {
            $this->updateRestockRequestListAndNotify(product: $product, updatedProduct: $updatedProduct);
            $this->updateStockClearanceProduct(product: $updatedProduct);
        }

        $cartList = $this->cartRepo->getListWhere(filters: ['product_id' => $product['id']], dataLimit: 'all');
        CartManager::updateProductShippingCost(cartList: $cartList);

        $taxVatIds = $product?->taxVats?->pluck('tax_id')->toArray() ?? [];
        $this->getUpdateTaxData(
            taxableType: \App\Models\Product::class,
            taxableId: $product['id'],
            taxIds: $request['tax_ids'] ?? [],
            oldTaxIds: $taxVatIds
        );

        ToastMagic::success(translate('product_updated_successfully'));

        return redirect()->route('vendor.products.view', ['id' => $product['id']]);
    }

    /**
     * Allow sellers to enter a brand when the admin catalogue does not have
     * one, while reusing an existing brand whenever possible.
     */
    private function resolveSellerBrand(ProductAddRequest|ProductUpdateRequest $request): void
    {
        if ($request->input('brand_id') === 'other') $request->merge(['brand_id' => null]);
        $name = trim((string) $request->input('brand_name'));
        if ($name === '' || $request->filled('brand_id')) {
            return;
        }

        $brand = Brand::query()->where('name', $name)->first();
        if (! $brand) {
            $brand = Brand::query()->create([
                'name' => $name,
                'slug' => Str::slug($name) ?: Str::random(10),
                'status' => 1,
            ]);
        }
        $request->merge(['brand_id' => $brand->id]);
    }

    public function updateProductImages(Request $request, ProductService $productService, int|string $id): RedirectResponse
    {
        $product = $this->productRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $id, 'added_by' => 'seller', 'user_id' => auth('seller')->id()], relations: ['translations', 'seoInfo']);
        if (! $product) {
            ToastMagic::error(translate('seller_product_not_found'));
            return back();
        }
        $request->validate([
            'image' => getRulesStringForImageValidation(rules: ['nullable', 'image'], skipMimes: ['svg', 'gif']),
            'images' => 'nullable|array|max:5',
            'images.*' => getRulesStringForImageValidation(rules: ['nullable', 'image'], skipMimes: ['svg', 'gif']),
        ]);
        $storage = config('filesystems.disks.default') ?? 'public';
        $processedImages = $productService->getProcessedUpdateAdditionalImages(request: $request, product: $product);
        $updateData = [
            'color_image' => json_encode($processedImages['colored_image_names']),
            'images' => json_encode($processedImages['image_names']),
        ];
        if ($request->file('image')) {
            $updateData['thumbnail'] = $this->upload(dir: 'product/thumbnail/', format: 'webp', image: $request->file('image'));
            $updateData['thumbnail_storage_type'] = $storage;
        }
        $workspace = app(\App\Services\VendorProductWorkspaceService::class);
        if ($workspace->enabled() && $workspace->state($product)) {
            // Image changes are content: they go to the vendor's copy like every other edit.
            $workspace->saveSellerDraft($product, $updateData);
        } else {
            $this->productRepo->update(id: $product['id'], data: $updateData);
        }
        ToastMagic::success(translate('product_image_updated_successfully'));

        return back();
    }

    public function updateStockClearanceProduct($product): void
    {
        $config = $this->stockClearanceSetupRepo->getFirstWhere(params: [
            'setup_by' => $product['added_by'] == 'admin' ? $product['added_by'] : 'vendor',
            'shop_id' => $product['added_by'] == 'admin' ? 0 : $product?->seller?->shop?->id,
        ]);
        $stockClearanceProduct = $this->stockClearanceProductRepo->getFirstWhere(params: ['product_id' => $product['id']]);

        if ($config && $config['discount_type'] == 'product_wise' && $stockClearanceProduct && $stockClearanceProduct['discount_type'] == 'flat') {
            $minimumPrice = $product['unit_price'];
            foreach ((json_decode($product['variation'], true) ?? []) as $variation) {
                if ($variation['price'] < $minimumPrice) {
                    $minimumPrice = $variation['price'];
                }
            }

            if ($minimumPrice < $stockClearanceProduct['discount_amount']) {
                $this->stockClearanceProductRepo->updateByParams(params: ['product_id' => $product['id']], data: ['is_active' => 0]);
            }
        }
    }

    public function updateProductAuthorAndPublishingHouse(object|array $request, object|array $product): void
    {
        if ($request['product_type'] == 'digital') {
            if ($request->has('authors')) {
                $authorIds = [];
                foreach ($request['authors'] as $author) {
                    $authorId = $this->authorRepo->updateOrCreate(params: ['name' => $author], value: ['name' => $author]);
                    $authorIds[] = $authorId?->id;
                }

                foreach ($authorIds as $author) {
                    $productAuthorData = ['author_id' => $author, 'product_id' => $product->id];
                    $this->digitalProductAuthorRepo->updateOrCreate(params: $productAuthorData, value: $productAuthorData);
                }

                $this->digitalProductAuthorRepo->deleteWhereNotIn(filters: ['product_id' => $product->id], whereNotIn: ['author_id' => $authorIds]);
            } else {
                $this->digitalProductAuthorRepo->delete(params: ['product_id' => $product->id]);
            }

            if ($request->has('publishing_house')) {
                $publishingHouseIds = [];
                foreach ($request['publishing_house'] as $publishingHouse) {
                    $publishingHouseId = $this->publishingHouseRepo->updateOrCreate(params: ['name' => $publishingHouse], value: ['name' => $publishingHouse]);
                    $publishingHouseIds[] = $publishingHouseId?->id;
                }

                foreach ($publishingHouseIds as $publishingHouse) {
                    $publishingHouseData = ['publishing_house_id' => $publishingHouse, 'product_id' => $product->id];
                    $this->digitalProductPublishingHouseRepo->updateOrCreate(params: $publishingHouseData, value: $publishingHouseData);
                }
                $this->digitalProductPublishingHouseRepo->deleteWhereNotIn(filters: ['product_id' => $product->id], whereNotIn: ['publishing_house_id' => $publishingHouseIds]);
            } else {
                $this->digitalProductPublishingHouseRepo->delete(params: ['product_id' => $product->id]);
            }
        } else {
            $this->digitalProductAuthorRepo->delete(params: ['product_id' => $product->id]);
            $this->digitalProductPublishingHouseRepo->delete(params: ['product_id' => $product->id]);
        }
    }

    public function getDigitalProductUpdateProcess($request, $product): void
    {
        if ($request->has('digital_product_variant_key') && ! $request->hasFile('digital_file_ready')) {
            $getAllVariation = $this->digitalProductVariationRepo->getListWhere(filters: ['product_id' => $product['id']]);
            $getAllVariationKey = $getAllVariation->pluck('variant_key')->toArray();
            $getRequestVariationKey = $request['digital_product_variant_key'];
            $differenceFromDB = array_diff($getAllVariationKey, $getRequestVariationKey);
            $differenceFromRequest = array_diff($getRequestVariationKey, $getAllVariationKey);
            $newCombinations = array_merge($differenceFromDB, $differenceFromRequest);

            foreach ($newCombinations as $newCombination) {
                if (in_array($newCombination, $request['digital_product_variant_key'])) {
                    $uniqueKey = strtolower(str_replace('-', '_', $newCombination));

                    $fileItem = null;
                    if ($request['digital_product_type'] == 'ready_product') {
                        $fileItem = $request->file('digital_files.'.$uniqueKey);
                    }
                    $uploadedFile = '';
                    if ($fileItem) {
                        $uploadedFile = $this->fileUpload(dir: 'product/digital-product/', format: $fileItem->getClientOriginalExtension(), file: $fileItem);
                    }
                    $this->digitalProductVariationRepo->add(data: [
                        'product_id' => $product['id'],
                        'variant_key' => $request->input('digital_product_variant_key.'.$uniqueKey),
                        'sku' => $request->input('digital_product_sku.'.$uniqueKey),
                        'price' => currencyConverter(amount: $request->input('digital_product_price.'.$uniqueKey)),
                        'file' => $uploadedFile,
                    ]);
                }
            }

            foreach ($differenceFromDB as $variation) {
                $variation = $this->digitalProductVariationRepo->getFirstWhere(params: ['product_id' => $product['id'], 'variant_key' => $variation]);
                if ($variation) {
                    // $this->deleteFile(filePath: '/product/digital-product/' . $variation['file']);
                    $this->digitalProductVariationRepo->delete(params: ['id' => $variation['id']]);
                }
            }

            foreach ($getAllVariation as $variation) {
                if (in_array($variation['variant_key'], $request['digital_product_variant_key'])) {
                    $uniqueKey = strtolower(str_replace('-', '_', $variation['variant_key']));

                    $fileItem = null;
                    if ($request['digital_product_type'] == 'ready_product') {
                        $fileItem = $request->file('digital_files.'.$uniqueKey);
                    }
                    $uploadedFile = $variation['file'] ?? '';
                    $variation = $this->digitalProductVariationRepo->getFirstWhere(params: ['product_id' => $product['id'], 'variant_key' => $variation['variant_key']]);
                    if ($fileItem) {
                        $uploadedFile = $this->fileUpload(dir: 'product/digital-product/', format: $fileItem->getClientOriginalExtension(), file: $fileItem);
                    }
                    $this->digitalProductVariationRepo->updateByParams(params: ['product_id' => $product['id'], 'variant_key' => $variation['variant_key']], data: [
                        'variant_key' => $request->input('digital_product_variant_key.'.$uniqueKey),
                        'sku' => $request->input('digital_product_sku.'.$uniqueKey),
                        'price' => currencyConverter(amount: $request->input('digital_product_price.'.$uniqueKey)),
                        'file' => $uploadedFile,
                    ]);
                }

                if ($request['product_type'] == 'physical' || $request['digital_product_type'] == 'ready_after_sell') {
                    $variation = $this->digitalProductVariationRepo->getFirstWhere(params: ['product_id' => $product['id'], 'variant_key' => $variation['variant_key']]);
                    if ($variation && $variation['file']) {
                        // $this->deleteFile(filePath: '/product/digital-product/' . $variation['file']);
                        $this->digitalProductVariationRepo->updateByParams(params: ['id' => $variation['id']], data: ['file' => '']);
                    }
                    if ($request['product_type'] == 'physical') {
                        $variation->delete();
                    }
                }
            }
        } else {
            $this->digitalProductVariationRepo->delete(params: ['product_id' => $product['id']]);
        }
    }

    public function getView(string|int $id): View|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $productActive = $this->productRepo->getFirstWhereActive(params: ['id' => $id, 'user_id' => $vendorId, 'added_by' => 'seller']);

        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && ! $taxData['is_included'];
        $productWiseTaxRelation = $productWiseTax ? ['taxVats' => function ($query) {
            return $query->with(['tax'])->wherehas('tax', function ($query) {
                return $query->where('is_active', 1);
            });
        }] : [];

        $relations = ['category', 'brand', 'reviews', 'rating', 'orderDetails', 'orderDelivered', 'translations', 'seoInfo', 'clearanceSale' => function ($query) {
            return $query->active();
        }];
        $relations = array_merge($productWiseTaxRelation, $relations);

        $product = $this->productRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $id, 'user_id' => $vendorId, 'added_by' => 'seller'], relations: $relations);
        if (! $product) {
            return redirect()->route('vendor.products.list', ['type' => 'all']);
        }
        $isActive = $this->productRepo->getWebFirstWhereActive(params: ['id' => $id]);
        $product['priceSum'] = $product?->orderDelivered->sum('price');
        $product['total_qty_sold'] = $product?->orderDelivered->sum('qty');
        $product['discountSum'] = $product?->orderDelivered->sum('discount');
        $totalSellerProducts = $this->productRepo->getListWhere(filters: ['added_by' => 'seller', 'seller_id' => $product['user_id']], dataLimit: 'all');
        $productColors = [];
        $colors = json_decode($product['colors'], true);
        foreach ($colors as $color) {
            $getColor = $this->colorRepo->getFirstWhere(params: ['code' => $color]);
            if ($getColor) {
                $productColors[$getColor['name']] = $colors;
            }
        }

        $reviews = $this->reviewRepo->getListWhere(orderBy: ['created_at' => 'desc'], filters: ['product_id' => ['product_id' => $id], 'whereNull' => ['column' => 'delivery_man_id']], dataLimit: getWebConfig(name: 'pagination_limit'));

        return view('vendor-views.product.view', compact('product', 'reviews', 'productActive', 'productColors', 'isActive', 'totalSellerProducts', 'productWiseTax'));
    }

    public function exportList(Request $request, string $type): BinaryFileResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $filters = [
            'added_by' => 'seller',
            'seller_id' => $vendorId,
            'filter_sort_by' => $request['filter_sort_by'] ?? 'latest',
            'filter_category_ids' => $request['filter_category_ids'] ?? [],
            'filter_sub_category_ids' => $request['filter_sub_category_ids'] ?? [],
            'filter_sub_sub_category_ids' => $request['filter_sub_sub_category_ids'] ?? [],
            'request_status' => $type == 'new-request' ? 0 : ($type == 'approved' ? 1 : ($type == 'denied' ? 2 : 'all')),
        ];
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && ! $taxData['is_included'];
        $productWiseTaxRelation = $productWiseTax ? ['taxVats' => function ($query) {
            return $query->with(['tax'])->wherehas('tax', function ($query) {
                return $query->where('is_active', 1);
            });
        }] : [];

        $relations = ['category', 'brand', 'reviews', 'rating', 'orderDetails', 'orderDelivered', 'digitalVariation', 'seoInfo', 'translations', 'clearanceSale' => function ($query) {
            return $query->active();
        }];
        $relations = array_merge($productWiseTaxRelation, $relations);

        $searchValue = $request['searchValue'];
        $filterWhereIn = ProductManager::getSortFilterWhereInArrays(request: $request);
        $products = $this->productRepo->getWebListWithScope(
            searchValue: $searchValue,
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: $relations,
            dataLimit: 'all'
        );

        $category = (! empty($request['category_id']) && $request->has('category_id')) ? $this->categoryRepo->getFirstWhere(params: ['id' => $request['category_id']]) : 'all';
        $subCategory = (! empty($request->sub_category_id) && $request->has('sub_category_id')) ? $this->categoryRepo->getFirstWhere(params: ['id' => $request['sub_category_id']]) : 'all';
        $subSubCategory = (! empty($request->sub_sub_category_id) && $request->has('sub_sub_category_id')) ? $this->categoryRepo->getFirstWhere(params: ['id' => $request['sub_sub_category_id']]) : 'all';
        $brand = (! empty($request->brand_id) && $request->has('brand_id')) ? $this->brandRepo->getFirstWhere(params: ['id' => $request->brand_id]) : 'all';
        $seller = (! empty($request->seller_id) && $request->has('seller_id')) ? $this->vendorRepo->getFirstWhere(params: ['id' => $request->seller_id]) : '';
        $data = [
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'products' => $products,
            'category' => $category,
            'sub_category' => $subCategory,
            'sub_sub_category' => $subSubCategory,
            'brand' => $brand,
            'searchValue' => $request['searchValue'],
            'type' => $request->type ?? '',
            'seller' => $seller,
            'status' => $request->status ?? '',
            'productWiseTax' => $productWiseTax,
        ];

        return Excel::download(new ProductListExport($data), ucwords($request['type']).'-'.'product-list.xlsx');
    }

    public function exportRestockList(Request $request): BinaryFileResponse
    {

        $vendorId = auth('seller')->id();
        $filters = [
            'added_by' => 'seller',
            'seller_id' => $vendorId,
            'brand_id' => $request['brand_id'],
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
        ];

        $startDate = '';
        $endDate = '';
        if (isset($request['restock_date']) && ! empty($request['restock_date'])) {
            $dates = explode(' - ', $request['restock_date']);
            $startDate = Carbon::createFromFormat('m/d/Y', $dates[0])->startOfDay();
            $endDate = Carbon::createFromFormat('m/d/Y', $dates[1])->endOfDay();
        }
        $restockProducts = $this->restockProductRepo->getListWhereBetween(
            orderBy: ['updated_at' => 'desc'],
            searchValue: $request['searchValue'],
            filters: $filters,
            relations: ['product'],
            whereBetween: 'created_at',
            whereBetweenFilters: $startDate && $endDate ? [$startDate, $endDate] : [],
            dataLimit: 'all',
        );
        $brand = (! empty($request->brand_id) && $request->has('brand_id')) ? $this->brandRepo->getFirstWhere(params: ['id' => $request->brand_id]) : 'all';
        $category = (! empty($request['category_id']) && $request->has('category_id')) ? $this->categoryRepo->getFirstWhere(params: ['id' => $request['category_id']]) : 'all';
        $subCategory = (! empty($request->sub_category_id) && $request->has('sub_category_id')) ? $this->categoryRepo->getFirstWhere(params: ['id' => $request['sub_category_id']]) : 'all';

        $data = [
            'products' => $restockProducts,
            'category' => $category,
            'subCategory' => $subCategory,
            'brand' => $brand,
            'searchValue' => $request['searchValue'],
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];

        return Excel::download(new RestockProductListExport($data), 'restock-product-list.xlsx');
    }

    public function getSkuCombinationView(Request $request, ProductService $service): JsonResponse
    {
        $product = $request->filled('product_id')
            ? $this->productRepo->getFirstWhere(params: ['id' => $request['product_id'], 'added_by' => 'seller', 'user_id' => auth('seller')->id()], relations: ['digitalVariation', 'seoInfo']) : null;
        abort_if($request->filled('product_id') && !$product, 404);
        $combinationView = $service->getSkuCombinationView(request: $request, product: $product);

        return response()->json(['view' => $combinationView]);
    }

    public function getDigitalVariationCombinationView(Request $request, ProductService $service): JsonResponse
    {
        $product = $request->filled('product_id')
            ? $this->productRepo->getFirstWhere(params: ['id' => $request['product_id'], 'added_by' => 'seller', 'user_id' => auth('seller')->id()], relations: ['digitalVariation']) : null;
        abort_if($request->filled('product_id') && !$product, 404);
        $combinationView = $service->getDigitalVariationCombinationView(request: $request, product: $product);

        return response()->json([
            'view' => $combinationView['view'],
            'combination_count' => $combinationView['combination_count'],
        ]);
    }

    public function deleteDigitalVariationFile(Request $request, ProductService $service): JsonResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1', 'variant_key' => 'required|string']);
        $product = $this->productRepo->getFirstWhere(params: ['id' => $data['product_id'], 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);
        abort_unless($product, 404);
        $variation = $this->digitalProductVariationRepo->getFirstWhere(params: ['product_id' => $product->id, 'variant_key' => $data['variant_key']]);
        if ($variation) {
            $this->digitalProductVariationRepo->updateByParams(params: ['id' => $variation['id']], data: ['file' => null]);

            return response()->json([
                'status' => 1,
                'message' => translate('delete_successful'),
            ]);
        }

        return response()->json([
            'status' => 0,
            'message' => translate('delete_unsuccessful'),
        ]);
    }

    public function getCategories(Request $request, ProductService $service): JsonResponse
    {
        $parentId = $request['parent_id'];
        $filter = ['parent_id' => $parentId];
        $categories = $this->categoryRepo->getListWhere(filters: $filter, dataLimit: 'all');
        $dropdown = $service->getCategoryDropdown(request: $request, categories: $categories);

        $childCategories = '';
        if (count($categories) == 1) {
            $subCategories = $this->categoryRepo->getListWhere(filters: ['parent_id' => $categories[0]['id']], dataLimit: 'all');
            $childCategories = $service->getCategoryDropdown(request: $request, categories: $subCategories);
        }

        return response()->json([
            'select_tag' => $dropdown,
            'sub_categories' => count($categories) == 1 ? $childCategories : '',
        ]);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        // An unchecked switch is not submitted at all, which means "turn it off".
        $request->merge(['status' => $request->input('status', 0)]);
        $input = $request->validate(['id' => 'required|integer|min:1', 'status' => 'required|in:0,1']);
        $status = (int) $input['status'];
        $productId = $input['id'];
        // added_by is required: an in-house product may share the vendor's numeric user_id.
        $product = $this->productRepo->getFirstWhere(params: ['id' => $productId, 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);
        $success = 0;

        if (! $product) {
            return response()->json([
                'success' => 0,
                'code' => 'seller_product_not_found',
                'message' => translate('seller_product_not_found'),
            ], 404);
        }
        if ($status === 1 && $product->getRawOriginal('seller_review_status') === SellerProductReviewService::SUSPENDED) {
            return response()->json([
                'success' => 0,
                'code' => 'product_suspended_by_admin',
                'message' => 'أوقفت الإدارة هذا المنتج، ولا يمكن إعادة نشره إلا بعد موافقتها. تواصل مع الدعم الفني.',
            ], 403);
        }

        if ((int) $product['request_status'] === 0) {
            // Still under administration review: customers do not see it yet. The switch is
            // remembered, so approval publishes it only if the vendor left it on.
            if ($status === 0) app(SellerProductReviewService::class)->setSellerVisibility($product, false);
            app(\App\Services\VendorProductWorkspaceService::class)->rememberVendorVisibility($product, $status === 1);
            return response()->json(['success' => 1, 'message' => $status === 1 ? 'تم نشر المنتج بنجاح' : 'تم إيقاف ظهور المنتج']);
        }
        if ($status === 0 || ($product->no_production_expiry_dates || $product->expiry_date?->isFuture())) {
            $success = (int) app(SellerProductReviewService::class)->setSellerVisibility($product, $status === 1);
            if ($success) app(\App\Services\VendorProductWorkspaceService::class)->rememberVendorVisibility($product, $status === 1);
        }

        return response()->json([
            'success' => $success,
            'message' => $success ? translate('status_updated_successfully') : translate('product_must_be_approved_and_not_expired'),
        ], 200);
    }

    public function getBarcodeView(Request $request, string|int $id): View|RedirectResponse
    {
        if ($request['limit'] > 270) {
            ToastMagic::warning(translate('you_can_not_generate_more_than_270_barcode'));

            return back();
        }
        $product = $this->productRepo->getFirstWhere(params: ['id' => $id, 'user_id' => auth('seller')->id(), 'added_by' => 'seller']);
        $rangeData = range(1, $request->limit ?? 4);
        $barcodes = array_chunk($rangeData, 21);

        return view('vendor-views.product.barcode', compact('product', 'barcodes'));
    }

    public function delete(string|int $id): RedirectResponse
    {
        $product = $this->productRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);

        if ($product) {
            $this->sellerProductEntitlementService->cancelForDeletion($product);
            $this->translationRepo->delete(model: 'App\Models\Product', id: $id);
            $this->cartRepo->delete(params: ['product_id' => $id]);
            $this->wishlistRepo->delete(params: ['product_id' => $id]);
            $this->flashDealProductRepo->delete(params: ['product_id' => $id]);
            $this->dealOfTheDayRepo->delete(params: ['product_id' => $id]);
            $this->productRepo->delete(params: ['id' => $id]);
            ToastMagic::success(translate('product_removed_successfully'));
        } else {
            ToastMagic::error(translate('invalid_product'));
        }

        return back();
    }

    public function getStockLimitListView(Request $request): View
    {
        $sortOrderQty = $request['sortOrderQty'];
        $searchValue = $request['searchValue'];
        $withCount = ['orderDetails'];
        $status = $request['status'];
        $vendor = auth('seller')->user();
        $stockLimit = $vendor['stock_limit'] <= 0 ? getWebConfig(name: 'stock_limit') : $vendor['stock_limit'];
        $filters = [
            'added_by' => 'seller',
            'request_status' => 1,
            'product_type' => 'physical',
            'seller_id' => $vendor['id'],
            'current_stock' => $stockLimit,
            'sortOrderQty' => $sortOrderQty,
        ];

        $orderBy = [];
        if ($sortOrderQty == 'quantity_asc') {
            $orderBy = ['current_stock' => 'asc'];
        } elseif ($sortOrderQty == 'quantity_desc') {
            $orderBy = ['current_stock' => 'desc'];
        } elseif ($sortOrderQty == 'order_asc') {
            $orderBy = ['order_details_count' => 'asc'];
        } elseif ($sortOrderQty == 'order_desc') {
            $orderBy = ['order_details_count' => 'desc'];
        } elseif ($sortOrderQty == 'default') {
            $orderBy = ['id' => 'asc'];
        }

        $products = $this->productRepo->getStockLimitListWhere(orderBy: $orderBy, searchValue: $searchValue, filters: $filters, withCount: $withCount, relations: ['translations'], dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT));

        return view('vendor-views.product.stock-limit-list', compact('products', 'searchValue', 'status', 'sortOrderQty', 'stockLimit'));
    }

    public function getStockViolationsView(Request $request): View
    {
        $searchValue = trim((string) $request->input('searchValue', ''));
        $violations = \App\Models\SellerStockViolation::query()
            ->with('product')
            ->where('seller_id', auth('seller')->id())
            ->when($searchValue !== '', function ($query) use ($searchValue): void {
                $query->whereHas('product', function ($productQuery) use ($searchValue): void {
                    $productQuery->where('name', 'like', "%{$searchValue}%")
                        ->orWhere('code', 'like', "%{$searchValue}%");
                });
            })
            ->latest('id')
            ->paginate((int) getWebConfig(name: WebConfigKey::PAGINATION_LIMIT))
            ->withQueryString();

        return view('vendor-views.product.stock-violations', compact('violations', 'searchValue'));
    }

    public function updateQuantity(Request $request, SellerProductStockService $stock): RedirectResponse
    {
        $input = $request->validate([
            'product_id' => 'required|integer|min:1',
            'current_stock' => 'required|integer|between:0,2147483647',
            'type' => 'nullable|array',
            'type.*' => 'required|string',
        ]);
        $owner = ['id' => $input['product_id'], 'added_by' => 'seller', 'user_id' => auth('seller')->id()];
        $product = $this->productRepo->getFirstWhere(params: $owner);
        abort_unless($product, 404);
        $quantities = [];
        foreach ($input['type'] ?? [] as $type) {
            $field = 'qty_'.str_replace(['.', ' '], '_', $type);
            $quantities[] = ['type' => $type, 'qty' => $request->input($field)];
        }

        $updatedProduct = $stock->update($owner['user_id'], $input['product_id'], $input['current_stock'], $quantities);
        $this->updateRestockRequestListAndNotify(product: $product, updatedProduct: $updatedProduct);
        ToastMagic::success(translate('product_quantity_updated_successfully'));

        return back();
    }

    public function deleteImage(Request $request, ProductService $service): RedirectResponse
    {
        // The product must belong to the signed-in vendor. The image file itself is never
        // deleted here: the approved public version may still use it, and a client-supplied
        // file name must never reach the storage disk.
        $request->validate(['id' => 'required|integer|min:1', 'name' => 'required|string|max:255']);
        $product = $this->productRepo->getFirstWhere(params: ['id' => $request->integer('id'), 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);
        if (! $product) {
            ToastMagic::error(translate('seller_product_not_found'));

            return back();
        }
        $current = json_decode((string) $product['images'], true) ?: [];
        $requested = $request->input('name');
        if (!$service->hasProductImage($product, $requested)) {
            ToastMagic::error(translate('image_not_found'));

            return back();
        }
        $imageProcessing = $service->deleteImage(request: $request, product: $product);
        // Additional images are optional: the thumbnail is the product's required image,
        // so the last additional image may be removed as long as a thumbnail exists.
        if ($current !== [] && $imageProcessing['images'] === [] && blank($product['thumbnail'])) {
            ToastMagic::warning(translate('you_can_not_delete_all_images'));
            return back();
        }
        $updateData = [
            'images' => json_encode($imageProcessing['images']),
            'color_image' => json_encode($imageProcessing['color_images']),
        ];
        $workspace = app(\App\Services\VendorProductWorkspaceService::class);
        if ($workspace->enabled() && $workspace->state($product)) {
            $workspace->saveSellerDraft($product, $updateData);
        } else {
            $this->productRepo->update(id: $product['id'], data: $updateData);
        }

        ToastMagic::success(translate('product_image_removed_successfully'));

        return back();
    }

    public function getVariations(Request $request): JsonResponse
    {
        $product = $this->productRepo->getFirstWhere(params: ['id' => $request['id'], 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);
        abort_unless($product, 404);
        $restockId = $request['restock_id'];
        $restockVariants = $this->restockProductRepo->getListWhereBetween(filters: ['product_id' => $request['id']])?->pluck('variant')->toArray() ?? [];

        return response()->json([
            'view' => view('vendor-views.product.partials._update-stock', compact('product', 'restockId', 'restockVariants'))->render(),
        ]);
    }

    public function getBulkImportView(): View
    {
        return view('vendor-views.product.bulk-import');
    }

    public function importBulkProduct(Request $request, ProductService $service): RedirectResponse
    {
        $request->validate([
            'products_file' => 'required',
        ]);
        $shopId = $this->shopRepo->getFirstWhere(params: ['seller_id' => auth('seller')->user()->id])['id'] ?? null;
        $dataArray = $service->getImportBulkProductData(request: $request, addedBy: 'seller', shopId: $shopId);
        if (! $dataArray['status']) {
            ToastMagic::error($dataArray['message']);

            return back();
        }

        $this->productRepo->addArray(data: $dataArray['products']);
        ToastMagic::success($dataArray['message']);

        return back();
    }

    public function getSearchedProductsView(Request $request): JsonResponse
    {
        $searchValue = $request['searchValue'] ?? null;
        $products = $this->productRepo->getListWhere(
            searchValue: $searchValue,
            filters: [
                'added_by' => 'seller',
                'seller_id' => auth('seller')->id(),
                'category_id' => $request['category_id'],
                'code' => $request['name'] ?? null,
            ],
            dataLimit: 'all'
        );

        return response()->json([
            'count' => $products->count(),
            'result' => view('vendor-views.partials._search-product', compact('products'))->render(),
        ]);
    }

    public function getProductGalleryView(Request $request): View
    {
        $vendorId = auth('seller')->id();
        $searchValue = $request['searchValue'];
        $filters = [
            'added_by' => 'seller',
            'searchValue' => $searchValue,
            'request_status' => 1,
            'seller_id' => $vendorId,
            'filter_sort_by' => $request['filter_sort_by'] ?? 'latest',
            'filter_category_ids' => $request['filter_category_ids'] ?? [],
            'filter_sub_category_ids' => $request['filter_sub_category_ids'] ?? [],
            'filter_sub_sub_category_ids' => $request['filter_sub_sub_category_ids'] ?? [],
        ];

        $filterWhereIn = ProductManager::getSortFilterWhereInArrays(request: $request);
        $products = $this->productRepo->getWebListWithScope(
            searchValue: $request['searchValue'],
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: ['clearanceSale' => function ($query) {
                return $query->active();
            }, 'taxVats' => function ($query) {
                return $query->with(['tax'])->wherehas('tax', function ($query) {
                    return $query->where('is_active', 1);
                });
            }], dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT));

        $products->map(function ($product) {
            if ($product->product_type == 'physical' && count(json_decode($product->choice_options)) > 0 || count(json_decode($product->colors)) > 0) {
                $colorName = [];
                $colorsCollection = collect(json_decode($product->colors));
                $colorsCollection->map(function ($color) use (&$colorName) {
                    $colorName[] = $this->colorRepo->getFirstWhere(['code' => $color])->name;
                });
                $product['colorsName'] = $colorName;
            }
        });

        $brands = $this->brandRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            dataLimit: 'all'
        );
        $categories = $this->categoryRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            filters: ['position' => 0],
            relations: ['childes.childes'],
            dataLimit: 'all'
        );

        return view('vendor-views.product.product-gallery', compact('products', 'brands', 'categories', 'searchValue'));

    }

    public function getStockLimitStatus(Request $request): JsonResponse
    {
        $vendor = auth('seller')->user();
        $stockLimit = $vendor['stock_limit'] <= 0 ? getWebConfig(name: 'stock_limit') : $vendor['stock_limit'];
        $filters = [
            'added_by' => 'seller',
            'product_type' => 'physical',
            'request_status' => $request['status'],
            'seller_id' => $vendor['id'],
            'current_stock' => $stockLimit,
        ];
        $products = $this->productRepo->getStockLimitListWhere(filters: $filters, dataLimit: 'all');
        if ($products->count() == 1) {
            $product = $products->first();
            $thumbnail = getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product');

            return response()->json(['status' => 'one_product', 'product_count' => 1, 'product' => $product, 'thumbnail' => $thumbnail]);
        } else {
            return response()->json(['status' => 'multiple_product', 'product_count' => $products->count()]);
        }
    }

    public function deletePreviewFile(Request $request): JsonResponse
    {
        $request->validate(['product_id' => 'required|integer|min:1']);
        $product = $this->productRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $request->integer('product_id'), 'added_by' => 'seller', 'user_id' => auth('seller')->id()]);
        abort_unless($product, 404);
        $data = ['preview_file' => null, 'preview_file_storage_type' => null];
        $workspace = app(\App\Services\VendorProductWorkspaceService::class);
        if ($workspace->state($product)) {
            $workspace->saveSellerDraft($product, $data);
        } else {
            $this->productRepo->update(id: $product->id, data: $data);
        }

        return response()->json([
            'status' => 1,
            'message' => translate('Preview_file_deleted'),
        ]);
    }

    public function loadMoreBrands(Request $request): JsonResponse
    {
        $oldBrands = $request['filter_brand_old_ids'] ? json_decode($request['filter_brand_old_ids']) : [];
        $page = $request->input('page', 1);
        $filterBrands = $this->brandRepo->getListWhere(
            orderBy: ['name' => 'asc'],
            filters: ['position' => 0],
            dataLimit: 8,
            offset: $page);

        $visibleLimit = $filterBrands->perPage();
        $totalBrands = $filterBrands->total();
        $hiddenCount = $totalBrands - ($page * $visibleLimit);

        return response()->json([
            'html' => view('vendor-views.partials.product-filters._filter-brands', [
                'filterBrands' => $filterBrands,
                'oldBrands' => $oldBrands,
            ])->render(),
            'visibleLimit' => $visibleLimit,
            'hiddenCount' => max(0, $hiddenCount),
            'totalBrands' => $totalBrands,
        ]);
    }
}
