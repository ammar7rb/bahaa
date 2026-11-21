<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\HomepageLayoutSection;
use App\Models\HomepageLayoutVersion;
use App\Models\Product;
use App\Utils\ProductManager;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HomepageSectionBuilderService
{
    public const THEMES = ['default', 'theme_aster', 'theme_sigma_care'];
    public const SOURCE_MODES = ['automatic', 'manual', 'mixed'];
    public const PRODUCT_SOURCES = ['existing', 'latest', 'best_selling', 'top_rated', 'popular', 'featured', 'paid_ads', 'discounted', 'active'];

    public function catalog(string $theme): array
    {
        $this->assertTheme($theme);

        $common = [
            'main_banner' => ['label' => 'Main_Banner', 'type' => 'banner', 'source' => 'existing'],
            'flash_deals' => ['label' => 'Flash_Deals', 'type' => 'content', 'source' => 'existing'],
            'paid_ads' => ['label' => 'Paid_Advertisements', 'type' => 'product', 'source' => 'paid_ads'],
            'featured_products' => ['label' => 'Featured_Products', 'type' => 'product', 'source' => 'featured'],
            'categories' => ['label' => 'Categories', 'type' => 'content', 'source' => 'existing'],
            'clearance_sale' => ['label' => 'Clearance_Sale', 'type' => 'content', 'source' => 'existing'],
            'featured_deals' => ['label' => 'Featured_Deals', 'type' => 'content', 'source' => 'existing'],
            'main_section_banner' => ['label' => 'Main_Section_Banner', 'type' => 'banner', 'source' => 'existing'],
            'latest_products' => ['label' => 'Latest_Products', 'type' => 'product', 'source' => 'latest'],
            'best_selling' => ['label' => 'Best_Selling', 'type' => 'product', 'source' => 'best_selling'],
            'top_rated' => ['label' => 'Top_Rated', 'type' => 'product', 'source' => 'top_rated'],
            'category_products' => ['label' => 'Category_Products', 'type' => 'content', 'source' => 'existing'],
            'deal_of_day' => ['label' => 'Deal_Of_The_Day', 'type' => 'content', 'source' => 'existing'],
            'footer_banners' => ['label' => 'Footer_Banners', 'type' => 'banner', 'source' => 'existing'],
            'brands' => ['label' => 'Brands', 'type' => 'content', 'source' => 'existing'],
            'reliability' => ['label' => 'Company_Reliability', 'type' => 'content', 'source' => 'existing'],
        ];
        $order = theme_base_path($theme) === 'theme_aster'
            ? ['main_banner', 'flash_deals', 'paid_ads', 'categories', 'clearance_sale', 'featured_deals', 'featured_products', 'latest_products', 'best_selling', 'top_rated', 'deal_of_day', 'category_products', 'main_section_banner']
            : ['main_banner', 'flash_deals', 'paid_ads', 'featured_products', 'categories', 'featured_deals', 'clearance_sale', 'main_section_banner', 'deal_of_day', 'latest_products', 'best_selling', 'top_rated', 'footer_banners', 'brands', 'category_products', 'reliability'];
        if ($theme === 'theme_sigma_care') {
            $common['savings_offers'] = ['label' => 'Savings_Offers', 'type' => 'product', 'source' => 'active'];
            $common['featured_deals'] = ['label' => 'Shop_And_Save', 'type' => 'product', 'source' => 'discounted'];
            $order = ['main_banner', 'categories', 'latest_products', 'featured_products', 'featured_deals', 'savings_offers', 'main_section_banner', 'footer_banners', 'paid_ads', 'flash_deals', 'best_selling', 'top_rated', 'clearance_sale', 'deal_of_day', 'category_products', 'brands'];
        }
        $sections = collect($order)->map(fn (string $key): array => ['key' => $key] + $common[$key])->all();
        if ($this->tablesExist()) {
            $custom = HomepageLayoutSection::query()->where('section_key', 'like', 'custom_%')
                ->whereHas('version', fn ($q) => $q->where('theme', $theme))->latest('id')->get()->unique('section_key');
            foreach ($custom as $section) {
                $sections[] = ['key' => $section->section_key, 'label' => data_get($section->settings, 'title', $section->section_key), 'type' => 'product', 'source' => 'existing'];
            }
        }


        return collect($sections)->values()->map(function (array $section, int $index) use ($theme): array {
            return $section + [
                'default_order' => ($index + 1) * 10,
                'default_visible' => $theme !== 'theme_sigma_care' || in_array($section['key'], ['main_banner', 'categories', 'latest_products', 'featured_products', 'featured_deals', 'savings_offers', 'main_section_banner', 'footer_banners'], true),
            ];
        })->all();
    }

    /** Product shelves supported by the current homepage, excluding retired defaults. */
    public function operationsProductCatalog(string $theme): Collection
    {
        $published = $this->layout($theme);

        return collect($this->catalog($theme))
            ->filter(fn (array $section): bool => $section['type'] === 'product'
                && $section['key'] !== 'paid_ads'
                && ($theme !== 'theme_sigma_care'
                    || $section['default_visible']
                    || str_starts_with($section['key'], 'custom_')
                    || (! ($published['legacy'] ?? false)
                        && (bool) data_get($published, 'sections.'.$section['key'].'.is_visible', false))))
            ->keyBy('key');
    }

    public function ensureDraft(string $theme, ?int $adminId = null): HomepageLayoutVersion
    {
        $this->assertTables();
        $this->assertTheme($theme);
        $draft = HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_DRAFT)->latest('version')->first();
        if ($draft) {
            return $draft->load('sections');
        }

        return DB::transaction(function () use ($theme, $adminId): HomepageLayoutVersion {
            $source = HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_PUBLISHED)->with('sections')->latest('version')->first();
            $version = HomepageLayoutVersion::create([
                'theme' => $theme,
                'version' => $this->nextVersion($theme),
                'status' => HomepageLayoutVersion::STATUS_DRAFT,
                'created_by_admin_id' => $adminId,
            ]);
            $this->copyOrCreateDefaultSections($version, $source);

            return $version->load('sections');
        });
    }

    public function saveDraft(string $theme, array $sections, ?int $adminId, ?string $notes = null): HomepageLayoutVersion
    {
        return DB::transaction(function () use ($theme, $sections, $adminId, $notes): HomepageLayoutVersion {
            $draft = $this->ensureDraft($theme, $adminId);
            $catalog = collect($this->catalog($theme))->keyBy('key');
            foreach ($sections as $key => $input) {
                if (! $catalog->has($key)) {
                    throw new DomainException('unknown_homepage_section');
                }
                $mode = (string) ($input['source_mode'] ?? 'automatic');
                $source = (string) ($input['automatic_source'] ?? $catalog[$key]['source']);
                if (! in_array($mode, self::SOURCE_MODES, true)) {
                    throw new DomainException('invalid_homepage_source_mode');
                }
                if ($catalog[$key]['type'] === 'product' && ! in_array($source, self::PRODUCT_SOURCES, true)) {
                    throw new DomainException('invalid_homepage_product_source');
                }
                $draft->sections()->updateOrCreate(['section_key' => $key], [
                    'is_visible' => (bool) ($input['is_visible'] ?? false),
                    'sort_order' => max(1, (int) ($input['sort_order'] ?? $catalog[$key]['default_order'])),
                    'source_mode' => $mode,
                    'automatic_source' => $source,
                    'product_ids' => $this->normalizeIds($input['product_ids'] ?? []),
                    'banner_ids' => $this->normalizeIds($input['banner_ids'] ?? []),
                    'locale' => in_array(($input['locale'] ?? 'all'), ['all', 'ar', 'en'], true) ? $input['locale'] : 'all',
                    'starts_at' => $input['starts_at'] ?? null,
                    'expires_at' => $input['expires_at'] ?? null,
                    'settings' => array_merge($draft->sections->firstWhere('section_key', $key)?->settings ?? [], ['limit' => max(1, min(50, (int) ($input['limit'] ?? 12)))]),
                ]);
            }
            $draft->update(['created_by_admin_id' => $adminId, 'notes' => $notes]);
            $this->clearCaches($theme);

            return $draft->fresh('sections');
        });
    }

    public function publish(string $theme, int $adminId): HomepageLayoutVersion
    {
        return DB::transaction(function () use ($theme, $adminId): HomepageLayoutVersion {
            $draft = $this->ensureDraft($theme, $adminId);
            $errors = $this->validateVersion($draft);
            if ($errors !== []) {
                throw new DomainException(implode(' | ', $errors));
            }
            HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_PUBLISHED)->update([
                'status' => HomepageLayoutVersion::STATUS_ARCHIVED,
            ]);
            $draft->update([
                'status' => HomepageLayoutVersion::STATUS_PUBLISHED,
                'published_by_admin_id' => $adminId,
                'published_at' => now(),
            ]);
            $this->clearCaches($theme);

            return $draft->fresh('sections');
        });
    }

    public function rollback(string $theme, HomepageLayoutVersion $source, int $adminId): HomepageLayoutVersion
    {
        $this->assertTheme($theme);
        if ($source->theme !== $theme || $source->status === HomepageLayoutVersion::STATUS_DRAFT) {
            throw new DomainException('invalid_homepage_layout_rollback_version');
        }

        return DB::transaction(function () use ($theme, $source, $adminId): HomepageLayoutVersion {
            HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_PUBLISHED)->update([
                'status' => HomepageLayoutVersion::STATUS_ARCHIVED,
            ]);
            $restored = HomepageLayoutVersion::create([
                'theme' => $theme,
                'version' => $this->nextVersion($theme),
                'status' => HomepageLayoutVersion::STATUS_PUBLISHED,
                'created_by_admin_id' => $adminId,
                'published_by_admin_id' => $adminId,
                'published_at' => now(),
                'notes' => 'Rollback from version '.$source->version,
            ]);
            $this->copyOrCreateDefaultSections($restored, $source->loadMissing('sections'));
            $this->clearCaches($theme);

            return $restored->load('sections');
        });
    }

    public function layout(string $theme, bool $draft = false): array
    {
        $this->assertTheme($theme);
        if (! $this->tablesExist()) {
            return $this->legacyLayout($theme);
        }
        if ($draft) {
            return $this->serialize($this->ensureDraft($theme));
        }

        return Cache::remember('homepage-layout-published-'.$theme, now()->addHours(3), function () use ($theme): array {
            $version = HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_PUBLISHED)->with('sections')->latest('version')->first();
            return $version ? $this->serialize($version) : $this->legacyLayout($theme);
        });
    }

    public function readiness(string $theme): array
    {
        $this->assertTheme($theme);
        if (! $this->tablesExist()) {
            return ['ready' => false, 'errors' => ['homepage_builder_migrations_are_not_applied']];
        }
        $version = HomepageLayoutVersion::query()->where('theme', $theme)->where('status', HomepageLayoutVersion::STATUS_PUBLISHED)->with('sections')->latest('version')->first();
        if (! $version) {
            return ['ready' => false, 'errors' => ['publish_homepage_layout_before_activating_theme']];
        }
        $errors = $this->validateVersion($version);
        return ['ready' => $errors === [], 'errors' => $errors, 'version' => $version->version];
    }

    /**
     * Product sections that are currently visible on the published homepage.
     * The returned assigned IDs make it possible for the product list to show
     * an administrator exactly where a product is already placed.
     */
    public function productPlacementSections(string $theme): array
    {
        $layout = $this->layout($theme);
        $catalog = collect($this->catalog($theme))->keyBy('key');

        return collect($layout['sections'] ?? [])
            // Paid advertisements keep their own subscription/entitlement flow;
            // editorial placement is available only for the normal product sections.
            ->filter(fn (array $section, string $key): bool => $key !== 'paid_ads'
                && ($catalog[$key]['type'] ?? null) === 'product'
                && (bool) ($section['is_visible'] ?? false))
            ->sortBy('sort_order')
            ->map(fn (array $section, string $key): array => [
                'key' => $key,
                'label' => $catalog[$key]['label'],
                'source_mode' => $section['source_mode'],
                'automatic_source' => $section['automatic_source'],
                'product_ids' => array_map('intval', $section['product_ids'] ?? []),
            ])
            ->values()
            ->all();
    }

    /**
     * Product ids each visible product section shows right now, manual and automatic,
     * computed like the storefront does (without recording impressions).
     *
     * @return array<string, int[]>
     */
    public function shownProductIds(string $theme): array
    {
        $layout = $this->layout($theme);
        $shown = [];
        foreach ($this->productPlacementSections($theme) as $section) {
            try {
                $shown[$section['key']] = $this->resolveProducts($theme, $section['key'], collect(), $layout, false)
                    ->pluck('id')->map(fn ($id) => (int) $id)->all();
            } catch (\Throwable $exception) {
                report($exception);
                $shown[$section['key']] = [];
            }
        }
        return $shown;
    }

    /**
     * Saves a product's explicit placement in visible homepage product
     * sections and publishes the resulting layout immediately.  Automatic
     * sections become mixed so their normal product rule continues to work.
     */
    public function placeProductInSections(string $theme, int $productId, array $sectionKeys, int $adminId): HomepageLayoutVersion
    {
        $this->assertTables();
        $allowed = collect($this->productPlacementSections($theme))->pluck('key')->all();
        $sectionKeys = array_values(array_unique(array_intersect($sectionKeys, $allowed)));

        return DB::transaction(function () use ($theme, $productId, $sectionKeys, $adminId, $allowed): HomepageLayoutVersion {
            Product::withoutGlobalScopes()->whereKey($productId)->update(['is_homepage_visible' => count($sectionKeys) > 0]);
            $draft = $this->ensureDraft($theme, $adminId);
            $sections = $draft->sections->keyBy('section_key');

            foreach ($allowed as $key) {
                /** @var HomepageLayoutSection|null $section */
                $section = $sections->get($key);
                if (! $section) {
                    continue;
                }

                $ids = array_map('intval', (array) $section->product_ids);
                if (in_array($key, $sectionKeys, true)) {
                    if (! in_array($productId, $ids, true)) {
                        $ids[] = $productId;
                    }
                    $section->source_mode = $section->source_mode === 'automatic' ? 'mixed' : $section->source_mode;
                } else {
                    $ids = array_values(array_filter($ids, fn ($id) => $id !== $productId));
                }

                $section->product_ids = array_values(array_unique(array_map('intval', $ids)));

                // A manual product section without any products cannot be
                // published. Removing its final selected product should return
                // that section to its configured automatic source.
                if ($section->source_mode === 'manual' && $section->product_ids === []) {
                    $section->source_mode = 'automatic';
                }
                $section->save();
            }

            $this->clearCaches($theme);
            return $this->publish($theme, $adminId);
        });
    }

    /** Reorders explicit product IDs within one published homepage section. */
    public function reorderSectionProducts(string $theme, string $sectionKey, array $orderedIds, int $adminId): HomepageLayoutVersion
    {
        $allowed = collect($this->productPlacementSections($theme))->pluck('key')->all();
        if (! in_array($sectionKey, $allowed, true)) {
            throw new DomainException('unknown_homepage_section');
        }

        return DB::transaction(function () use ($theme, $sectionKey, $orderedIds, $adminId): HomepageLayoutVersion {
            $draft = $this->ensureDraft($theme, $adminId);
            $section = $draft->sections->firstWhere('section_key', $sectionKey);
            if (! $section) {
                throw new DomainException('unknown_homepage_section');
            }
            $current = $section->source_mode === 'manual' ? array_map('intval', $section->product_ids ?? [])
                : $this->orderingProducts($theme, $sectionKey)->pluck('id')->map(fn ($id) => (int)$id)->all();
            $orderedIds = array_map('intval', $orderedIds);
            if (count($orderedIds) !== count(array_unique($orderedIds))
                || array_diff($current, $orderedIds) || array_diff($orderedIds, $current)) {
                throw new DomainException('homepage_order_products_must_match_section');
            }
            $settings = $section->settings ?? [];
            $settings['product_order'] = $orderedIds;
            $section->settings = $settings;
            if ($section->source_mode === 'manual') $section->product_ids = $orderedIds;
            $section->save();
            $this->clearCaches($theme);

            return $this->publish($theme, $adminId);
        });
    }

    public function resolveProducts(string $theme, string $sectionKey, Collection $fallback, array $layout, bool $recordImpressions = true): Collection
    {
        $section = data_get($layout, 'sections.'.$sectionKey);
        if (! $section || ! $section['is_visible']) {
            return collect();
        }
        $limit = (int) data_get($section, 'settings.limit', 12);
        $mode = $section['source_mode'];
        $editorial = (bool) data_get($section, 'settings.editorial') || str_starts_with($sectionKey, 'custom_');
        $manual = $mode === 'automatic' ? collect() : $this->manualProducts($section['product_ids'], $limit, $section['automatic_source'] === 'paid_ads', $section['automatic_source'] === 'active', $editorial);
        $orderedIds = data_get($section, 'settings.product_order', $section['product_ids'] ?? []);
        $automatic = $mode === 'manual' ? collect() : $this->automaticProducts($section['automatic_source'], $fallback, $sectionKey, $limit, $editorial, $orderedIds);
        $placedElsewhere = collect(data_get($layout, 'sections', []))
            ->reject(fn ($other, $key) => $key === $sectionKey || empty($other['is_visible']))
            ->flatMap(fn ($other) => array_map('intval', (array) ($other['product_ids'] ?? [])))
            ->unique()
            ->all();
        if ($placedElsewhere !== []) {
            $automatic = $automatic->reject(fn ($product) => in_array((int) $product->id, $placedElsewhere, true))->values();
        }
        $products = match ($mode) {
            'manual' => $manual,
            'mixed' => $manual->concat($automatic)->unique('id')->values(),
            default => $automatic,
        };
        if ($section['automatic_source'] !== 'paid_ads' && $orderedIds) {
            $ranks = array_flip($orderedIds);
            $products = $products->sortBy(fn($product) => $ranks[$product->id] ?? PHP_INT_MAX)->values();
        }

        // Approval makes a product searchable. Homepage eligibility is a separate
        // editorial decision made by the administrator during product review.
        $products = $products
            ->filter(fn (Product $product): bool => $section['automatic_source'] === 'active' || (int) $product->is_homepage_visible === 1)
            ->values();
        if ($editorial) {
            $eligibleIds = app(HomepageEditorialService::class)->eligibleProducts()->whereIn('id', $products->pluck('id'))->pluck('id');
            $products = $products->whereIn('id', $eligibleIds)->values();
        }
        $products = $products->take($limit)->values();
        if ($recordImpressions) {
            app(SellerPackagePerformanceService::class)->recordHomepageImpressions($products);
        }

        return $products;
    }

    public function resolveBanners(string $theme, string $sectionKey, Collection $fallback, array $layout): Collection
    {
        $section = data_get($layout, 'sections.'.$sectionKey);
        if (! $section || ! $section['is_visible']) {
            return collect();
        }
        $ids = $section['banner_ids'] ?? [];
        if ($section['source_mode'] === 'automatic' || $ids === []) {
            return $fallback;
        }
        $manual = Banner::query()->where('published', 1)->whereIn('theme', \App\Services\BannerService::sourceThemes($theme))->whereIn('id', $ids)->get()->sortBy(fn (Banner $banner) => array_search($banner->id, $ids, true))->values();
        return $section['source_mode'] === 'mixed' ? $manual->concat($fallback)->unique('id')->values() : $manual;
    }

    public function versionHistory(string $theme): Collection
    {
        return $this->tablesExist()
            ? HomepageLayoutVersion::query()->where('theme', $theme)->where('status', '!=', HomepageLayoutVersion::STATUS_DRAFT)->latest('version')->limit(20)->get()
            : collect();
    }

    private function validateVersion(HomepageLayoutVersion $version): array
    {
        $errors = [];
        $sections = $version->sections->where('is_visible', true);
        if ($sections->isEmpty()) {
            $errors[] = 'homepage_layout_requires_one_visible_section';
        }
        foreach ($sections as $section) {
            if ($section->starts_at && $section->expires_at && $section->expires_at->lte($section->starts_at)) {
                $errors[] = 'homepage_section_end_must_be_after_start:'.$section->section_key;
            }
            if ($section->source_mode === 'manual' && in_array($section->section_key, $this->productSectionKeys($version->theme), true)) {
                $count = data_get($section->settings, 'editorial')
                    ? app(HomepageEditorialService::class)->eligibleProducts()->whereIn('id', $section->product_ids ?? [])->count()
                    : Product::active()->when($section->automatic_source !== 'active', fn ($q) => $q->homepageVisible())->whereIn('id', $section->product_ids ?? [])->count();
                if ($count === 0) {
                    $errors[] = 'manual_homepage_section_requires_active_products:'.$section->section_key;
                }
            }
            if ($section->source_mode === 'manual' && in_array($section->section_key, $this->bannerSectionKeys(), true)) {
                $count = Banner::query()->where('published', 1)->whereIn('theme', \App\Services\BannerService::sourceThemes($version->theme))->whereIn('id', $section->banner_ids ?? [])->count();
                if ($count === 0) {
                    $errors[] = 'manual_homepage_banner_section_requires_active_banners:'.$section->section_key;
                }
            }
        }
        $main = $sections->firstWhere('section_key', 'main_banner');
        // Care ships a branded main hero; uploaded banners can replace it later.
        if ($main && $main->source_mode === 'automatic' && $version->theme !== 'theme_sigma_care'
            && ! Banner::query()->where('theme', $version->theme)->where('published', 1)->where('banner_type', 'Main Banner')->exists()) {
            $errors[] = 'active_main_banner_is_required_for_the_selected_theme';
        }

        return array_values(array_unique($errors));
    }

    private function serialize(HomepageLayoutVersion $version): array
    {
        $language = app()->getLocale();
        $now = now();
        $sections = $version->sections->mapWithKeys(function (HomepageLayoutSection $section) use ($language, $now): array {
            $localeMatches = $section->locale === 'all'
                || ($section->locale === 'ar' && in_array($language, ['ar', 'sa'], true))
                || $section->locale === $language;
            $insidePeriod = (! $section->starts_at || $section->starts_at->lte($now))
                && (! $section->expires_at || $section->expires_at->gt($now));
            return [$section->section_key => [
                'key' => $section->section_key,
                'is_visible' => (bool) $section->is_visible && $localeMatches && $insidePeriod,
                'sort_order' => $section->sort_order,
                'source_mode' => $section->source_mode,
                'automatic_source' => $section->automatic_source,
                'product_ids' => $section->product_ids ?? [],
                'banner_ids' => $section->banner_ids ?? [],
                'locale' => $section->locale,
                'starts_at' => $section->starts_at,
                'expires_at' => $section->expires_at,
                'settings' => $section->settings ?? ['limit' => 12],
            ]];
        })->all();

        return ['theme' => $version->theme, 'version' => $version->version, 'status' => $version->status, 'legacy' => false, 'sections' => $sections];
    }

    private function legacyLayout(string $theme): array
    {
        $sections = collect($this->catalog($theme))->mapWithKeys(fn (array $section) => [$section['key'] => [
            'key' => $section['key'], 'is_visible' => true, 'sort_order' => $section['default_order'],
            'source_mode' => 'automatic', 'automatic_source' => $section['source'], 'product_ids' => [],
            'banner_ids' => [], 'locale' => 'all', 'starts_at' => null, 'expires_at' => null,
            'settings' => ['limit' => 12],
        ]])->all();
        return ['theme' => $theme, 'version' => null, 'status' => 'legacy', 'legacy' => true, 'sections' => $sections];
    }

    private function copyOrCreateDefaultSections(HomepageLayoutVersion $target, ?HomepageLayoutVersion $source): void
    {
        if ($source) {
            foreach ($source->sections as $section) {
                $data = $section->only(['section_key', 'is_visible', 'sort_order', 'source_mode', 'automatic_source', 'product_ids', 'banner_ids', 'locale', 'starts_at', 'expires_at', 'settings']);
                $target->sections()->create($data);
            }
            return;
        }
        foreach ($this->catalog($target->theme) as $section) {
            $target->sections()->create([
                'section_key' => $section['key'], 'is_visible' => $section['default_visible'],
                'sort_order' => $section['default_order'], 'source_mode' => 'automatic',
                'automatic_source' => $section['source'], 'product_ids' => [], 'banner_ids' => [],
                'locale' => 'all', 'settings' => ['limit' => 12],
            ]);
        }
    }

    public function orderingProducts(string $theme, string $key): Collection
    {
        $section = data_get($this->layout($theme), 'sections.'.$key);
        if (!$section || $section['automatic_source'] === 'paid_ads') return collect();
        $ids = $section['product_ids'] ?? [];
        $order = data_get($section, 'settings.product_order', $ids);
        if ($section['source_mode'] === 'manual') {
            return Product::withoutGlobalScopes()->whereIn('id',$ids)->get()->sortBy(fn ($p)=>array_search($p->id,$ids,true))->values();
        }
        $fallback = Product::active()->homepageVisible()->get();
        return $this->automaticProducts($section['automatic_source'], $fallback, $key, PHP_INT_MAX,
            (bool)data_get($section,'settings.editorial') || str_starts_with($key,'custom_'), $order);
    }

    private function automaticProducts(string $source, Collection $fallback, string $sectionKey, int $limit, bool $editorial = false, array $orderedIds = []): Collection
    {
        if ($source === 'existing') {
            $ranks = array_flip($orderedIds);
            return $fallback->sortBy(fn ($p) => $ranks[$p->id] ?? PHP_INT_MAX)->values();
        }
        if ($source === 'paid_ads') {
            $scope = match ($sectionKey) {
                'best_selling' => 'homepage_bestseller',
                'latest_products' => 'homepage_latest',
                'top_rated' => 'homepage_popular',
                default => 'homepage_featured',
            };
            $promotedQuery = ProductManager::getHomepagePromotedProductsQuery($scope);
            $query = $editorial ? app(HomepageEditorialService::class)->eligibleProducts()->whereIn('products.id', $promotedQuery->select('products.id')) : $promotedQuery;
            return ProductManager::markHomepagePromotedProducts($query->limit($limit)->get());
        }
        $query = ($editorial ? app(HomepageEditorialService::class)->eligibleProducts() : Product::active())->when($source !== 'active', fn ($q) => $q->homepageVisible())->with(['seller.shop', 'rating', 'reviews' => fn ($q) => $q->active(), 'clearanceSale' => fn ($q) => $q->active()]);
        $query = match ($source) {
            'latest' => $query->latest('id'),
            'active' => $query->latest('id'),
            'featured' => $query->where('featured', 1)->latest('id'),
            'discounted' => $query->whereHas('clearanceSale', fn ($sale) => $sale->active())->latest('id'),
            'top_rated' => $query->withAvg('reviews', 'rating')->orderByDesc('reviews_avg_rating'),
            'best_selling' => $query->withSum('orderDetails', 'qty')->orderByDesc('order_details_sum_qty'),
            'popular' => $query->withCount('orderDetails')->orderByDesc('order_details_count'),
            default => null,
        };
        if ($query) app(ProductDisplayOrderService::class)->query($query, $orderedIds);
        return $query ? $query->limit($limit)->get() : $fallback;
    }

    private function manualProducts(array $ids, int $limit, bool $adsOnly, bool $includeUnplaced = false, bool $editorial = false): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $query = ($editorial ? app(HomepageEditorialService::class)->eligibleProducts() : Product::active())->when(!$includeUnplaced, fn ($q) => $q->homepageVisible())->with(['activeHomepagePromotion', 'seller.shop', 'rating', 'reviews' => fn ($q) => $q->active()])->whereIn('id', $ids);
        if ($adsOnly) {
            $query->whereHas('activeHomepagePromotion');
        }
        return $query->get()->sortBy(fn (Product $product) => array_search($product->id, $ids, true))->values()->take($limit)->each(function (Product $product): void {
            if ($product->activeHomepagePromotion) {
                $product->setAttribute('is_homepage_promoted', true);
                $product->setAttribute('advertising_badge_label', data_get($product->activeHomepagePromotion->metadata, 'badge_label') ?: 'Featured_Ad');
            }
        });
    }

    private function normalizeIds(array|string|null $value): array
    {
        $values = is_array($value) ? $value : preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        return collect($values)->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->values()->all();
    }

    private function productSectionKeys(string $theme): array
    {
        return collect($this->catalog($theme))->where('type', 'product')->pluck('key')->all();
    }

    private function bannerSectionKeys(): array
    {
        return ['main_banner', 'main_section_banner', 'footer_banners'];
    }

    private function nextVersion(string $theme): int
    {
        return ((int) HomepageLayoutVersion::query()->where('theme', $theme)->max('version')) + 1;
    }

    private function clearCaches(string $theme): void
    {
        Cache::forget('homepage-layout-published-'.$theme);
        cacheRemoveByType(type: 'products');
        cacheRemoveByType(type: 'banners');
    }

    private function assertTheme(string $theme): void
    {
        if (! in_array($theme, self::THEMES, true)) {
            throw new DomainException('unsupported_homepage_builder_theme');
        }
    }

    private function assertTables(): void
    {
        if (! $this->tablesExist()) {
            throw new DomainException('homepage_builder_migrations_are_not_applied');
        }
    }

    private function tablesExist(): bool
    {
        return Schema::hasTable('homepage_layout_versions') && Schema::hasTable('homepage_layout_sections');
    }
}
