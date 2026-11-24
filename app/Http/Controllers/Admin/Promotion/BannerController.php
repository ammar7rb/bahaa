<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\BannerRepositoryInterface;
use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\BannerAddRequest;
use App\Http\Requests\Admin\BannerUpdateRequest;
use App\Services\BannerService;
use App\Traits\FileManagerTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BannerController extends BaseController
{
    use FileManagerTrait {
        delete as deleteFile;
        update as updateFile;
    }

    public function __construct(
        private readonly BannerRepositoryInterface   $bannerRepo,
        private readonly CategoryRepositoryInterface $categoryRepo,
        private readonly ShopRepositoryInterface     $shopRepo,
        private readonly BrandRepositoryInterface    $brandRepo,
        private readonly ProductRepositoryInterface  $productRepo,
        private readonly BannerService               $bannerService,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        if (theme_root_path() === 'theme_sigma_care') {
            return $this->carePlacementsView();
        }
        $bannerTypes = $this->bannerService->getBannerTypes();
        $banners = $this->bannerRepo->getListWhereIn(
            orderBy: ['id' => 'desc'],
            searchValue: $request['searchValue'],
            filters: ['theme' => theme_root_path()],
            whereInFilters: ['banner_type' => array_keys($bannerTypes)],
            dataLimit: getWebConfig(name: 'pagination_limit'),
        );
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all');
        $shops = $this->shopRepo->getListWithScope(scope: 'active', filters: ['author_type' => 'vendor'],  dataLimit: 'all');
        $inhouseShop = getInHouseShopConfig();
        $shops = $shops->prepend($inhouseShop);
        $brands = $this->brandRepo->getListWhere(dataLimit: 'all');
        $products = $this->productRepo->getListWithScope(scope: 'active', dataLimit: 'all');
        return view('admin-views.banner.view', compact('banners', 'categories', 'shops', 'brands', 'products', 'bannerTypes'));
    }

    public function add(BannerAddRequest $request): RedirectResponse
    {
        $banner = $this->getBannerUrl(request: $request);
        if (!empty($banner['error'])) {
            ToastMagic::error($banner['error']);
            return redirect()->route('admin.banner.list');
        }

        $data = $this->bannerService->getProcessedData(request: $request, bannerUrl: $banner['banner_url']);
        $this->bannerRepo->add(data: $data);
        ToastMagic::success(translate('banner_added_successfully'));
        return redirect()->route('admin.banner.list');
    }

    public function getBannerUrl($request): array
    {
        $data = [];
        if ($request['resource_type'] == 'product') {
            $product = $this->productRepo->getFirstWhere(params: ['id' => $request['product_id']]);
            $bannerUrl = $product ? route('product', ['slug' => $product['slug']]) : null;
            $data = [
                'banner_url' => $bannerUrl,
                'error' => $product ? null : (empty($request['product_id']) ? translate('Please select a product.') : translate('The product does not exist.')),
            ];
        } else if ($request['resource_type'] == 'category') {
            $category = $this->categoryRepo->getFirstWhere(params: ['id' => $request['category_id']]);
            $bannerUrl = $category ? route('products', ['category_id' => $category['id'], 'data_from' => 'category', 'page' => 1]) : null;
            $data = [
                'banner_url' => $bannerUrl,
                'error' => $category ? null : (empty($request['category_id']) ? translate('Please select a category.') : translate('The category does not exist.')),
            ];
        } else if ($request['resource_type'] == 'shop') {
            $shop = $this->shopRepo->getFirstWhere(params: ['id' => $request['shop_id']]);
            $bannerUrl = route('vendor-shop', ['slug' => $shop['slug']]);
            $data = [
                'banner_url' => $bannerUrl,
                'error' => $shop ? null : (empty($request['shop_id']) ? translate('Please select a shop.') : translate('The shop does not exist.')),
            ];
        } else if ($request['resource_type'] == 'brand') {
            $brand = $this->brandRepo->getFirstWhere(params: ['id' => $request['brand_id']]);
            $bannerUrl = route('products', ['brand_id' => $brand['id'], 'data_from' => 'brand', 'page' => 1]);
            $data = [
                'banner_url' => $bannerUrl,
                'error' => $brand ? null : (empty($request['brand_id']) ? translate('Please select a brand.') : translate('The brand does not exist.')),
            ];
        } else {
            $data = [
                'banner_url' => $request['url'],
                'error' => null,
            ];
        }

        return $data;
    }

    public function getUpdateView($id): View
    {
        $bannerTypes = $this->bannerService->getBannerTypes();
        $banner = $this->bannerRepo->getFirstWhere(params: ['id' => $id]);
        $categories = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all');
        $shops = $this->shopRepo->getListWithScope(scope: 'active', filters: ['author_type' => 'vendor'] , dataLimit: 'all');
        $inhouseShop = getInHouseShopConfig();
        $shops = $shops->prepend($inhouseShop);
        $brands = $this->brandRepo->getListWhere(dataLimit: 'all');
        $products = $this->productRepo->getListWithScope(scope: 'active', dataLimit: 'all');
        return view('admin-views.banner.edit', compact('banner', 'categories', 'shops', 'brands', 'products', 'bannerTypes'));
    }

    public function update(BannerUpdateRequest $request, $id): RedirectResponse
    {
        $banner = $this->getBannerUrl(request: $request);
        if (!empty($banner['error'])) {
            ToastMagic::error($banner['error']);
            return redirect()->route('admin.banner.list');
        }

        $banner = $this->bannerRepo->getFirstWhere(params: ['id' => $id]);
        $data = $this->bannerService->getProcessedData(request: $request, bannerUrl: $banner['banner_url'], image: $banner['photo']);
        $this->bannerRepo->update(id: $banner['id'], data: $data);
        ToastMagic::success(translate('banner_updated_successfully'));
        return redirect()->route('admin.banner.list');
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $bannerType = $this->bannerRepo->getListWhere(searchValue: "Popup Banner", dataLimit: 'all');
        foreach ($bannerType as $item) {
            $this->bannerRepo->update(id: $item['id'], data: ['published' => 0]);
        }
        $status = $request->get('status', 0);
        $this->bannerRepo->update(id: $request['id'], data: ['published' => $status]);
        return response()->json([
            'message' => $status == 1 ? translate("banner_published_successfully") : translate("banner_unpublished_successfully"),
        ]);
    }

    /** Sigma Care: banners grouped by where they appear, showing exactly what is live. */
    private function carePlacementsView(): View
    {
        $placements = BannerService::carePlacements();
        $live = BannerService::publishedForTheme('theme_sigma_care')->groupBy('banner_type');
        $hidden = \App\Models\Banner::query()->where('theme', 'theme_sigma_care')->where('published', 0)
            ->whereIn('banner_type', array_keys($placements))->orderByDesc('id')->get()->groupBy('banner_type');
        return view('admin-views.banner.care', compact('placements', 'live', 'hidden'));
    }

    public function careStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'banner_type' => 'required|in:' . implode(',', array_keys(BannerService::carePlacements())),
            'image' => $this->careImageRules(true),
            'url' => 'nullable|url|max:500',
            'title' => 'nullable|string|max:191',
        ]);
        BannerService::adoptLegacyPlacement($data['banner_type']);
        if ($data['banner_type'] === 'Popup Banner') {
            \App\Models\Banner::query()->where('banner_type', 'Popup Banner')->update(['published' => 0]);
        }
        \App\Models\Banner::query()->create([
            'banner_type' => $data['banner_type'], 'theme' => 'theme_sigma_care', 'published' => 1,
            'resource_type' => 'custom', 'url' => $data['url'] ?? null, 'title' => $data['title'] ?? null,
            'photo' => $this->upload(dir: 'banner/', format: 'webp', image: $request->file('image')),
        ]);
        cacheRemoveByType(type: 'banners');
        ToastMagic::success('اتضافت الصورة وبقت ظاهرة في الموقع.');
        return redirect()->route('admin.banner.list');
    }

    public function careUpdate(Request $request, int $id): RedirectResponse
    {
        $banner = \App\Models\Banner::query()->findOrFail($id);
        abort_unless(array_key_exists($banner->banner_type, BannerService::carePlacements()), 404);
        $data = $request->validate([
            'image' => $this->careImageRules(false),
            'url' => 'nullable|url|max:500',
            'title' => 'nullable|string|max:191',
            'published' => 'required|boolean',
        ]);
        BannerService::adoptLegacyPlacement($banner->banner_type);
        if ($data['published'] && $banner->banner_type === 'Popup Banner') {
            \App\Models\Banner::query()->where('banner_type', 'Popup Banner')->whereKeyNot($banner->id)->update(['published' => 0]);
        }
        $changes = ['url' => $data['url'] ?? null, 'title' => $data['title'] ?? null, 'published' => (int) $data['published'], 'theme' => 'theme_sigma_care', 'resource_type' => 'custom', 'resource_id' => null];
        if ($request->hasFile('image')) {
            $changes['photo'] = $this->updateFile(dir: 'banner/', oldImage: $banner->photo, format: 'webp', image: $request->file('image'));
        }
        $banner->update($changes);
        cacheRemoveByType(type: 'banners');
        ToastMagic::success($data['published'] ? 'اتحفظت الصورة وهي ظاهرة في الموقع.' : 'اتحفظت الصورة ومخفية من الموقع.');
        return redirect()->route('admin.banner.list');
    }

    public function careDestroy(int $id): RedirectResponse
    {
        $banner = \App\Models\Banner::query()->findOrFail($id);
        abort_unless(array_key_exists($banner->banner_type, BannerService::carePlacements()), 404);
        BannerService::adoptLegacyPlacement($banner->banner_type);
        $this->deleteFile(filePath: '/banner/' . $banner->photo);
        $banner->delete();
        cacheRemoveByType(type: 'banners');
        ToastMagic::success('اتمسحت الصورة.');
        return redirect()->route('admin.banner.list');
    }

    private function careImageRules(bool $required): string|array
    {
        return getRulesStringForImageValidation(rules: [$required ? 'required' : 'nullable', 'image'], skipMimes: ['.svg'],
            maxSize: getFileUploadMaxSize(unit: 'kb'), isDisallowed: true);
    }

    public function delete(Request $request): JsonResponse
    {
        $banner = $this->bannerRepo->getFirstWhere(params: ['id' => $request['id']]);
        $this->deleteFile(filePath: '/banner/' . $banner['photo']);
        $this->bannerRepo->delete(params: ['id' => $request['id']]);
        return response()->json(['message' => translate('banner_deleted_successfully')]);
    }
}
