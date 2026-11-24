<?php

namespace App\Services;

use App\Traits\FileManagerTrait;

class BannerService
{
    use FileManagerTrait;

    /** Care reuses existing campaigns without moving or duplicating their records. */
    public static function sourceThemes(string $theme): array
    {
        return $theme === 'theme_sigma_care' ? [$theme, 'theme_aster', 'default'] : [$theme];
    }

    public static function publishedForTheme(string $theme): \Illuminate\Support\Collection
    {
        $themes = self::sourceThemes($theme);
        $banners = \App\Models\Banner::with('storage')->where('published', 1)
            ->whereIn('theme', $themes)->orderByDesc('id')->get();
        if ($theme !== 'theme_sigma_care') {
            return $banners;
        }
        // Choose one source per placement: Care first, then Aster, then Default.
        return $banners->groupBy('banner_type')->flatMap(function ($placement) use ($themes) {
            foreach ($themes as $source) {
                $matching = $placement->where('theme', $source);
                if ($matching->isNotEmpty()) {
                    return $matching;
                }
            }
            return collect();
        })->values();
    }

    /**
     * Where each banner type appears on the Sigma Care homepage, and how many
     * images that spot actually shows (null = all of them, as a slider).
     */
    public static function carePlacements(): array
    {
        return [
            'Main Banner' => ['title' => 'البانر الرئيسي (سلايدر أول الصفحة)', 'hint' => 'الصور بتلف ورا بعض جنب «كل ما تحتاجه لرعاية أفضل». حط من 2 لـ 3 صور.', 'shows' => null, 'size' => '720 × 390'],
            'Main Section Banner' => ['title' => 'عرض نص الصفحة — الكارت الأول', 'hint' => 'كارت واحد في صف العروض اللي في نص الصفحة.', 'shows' => 1, 'size' => '480 × 360'],
            'Sidebar Banner' => ['title' => 'عرض نص الصفحة — الكارت التاني', 'hint' => 'كارت واحد جنب الكارت الأول.', 'shows' => 1, 'size' => '480 × 360'],
            'Top Side Banner' => ['title' => 'عرض نص الصفحة — الكارت التالت', 'hint' => 'كارت واحد جنب الكارتين اللي قبله.', 'shows' => 1, 'size' => '480 × 360'],
            'Footer Banner' => ['title' => 'بانرات آخر الصفحة', 'hint' => 'لحد صورتين عريضتين قبل آخر الصفحة.', 'shows' => 2, 'size' => '1200 × 300'],
            'Popup Banner' => ['title' => 'إعلان أول ما العميل يدخل', 'hint' => 'نافذة بتظهر مرة واحدة لما العميل يفتح الرئيسية.', 'shows' => 1, 'size' => '600 × 600'],
        ];
    }

    /**
     * Before the admin changes a placement on Sigma Care, move the images the
     * storefront currently borrows from an older theme into Sigma Care, so a
     * new or edited banner never makes the existing ones disappear.
     */
    public static function adoptLegacyPlacement(string $type): void
    {
        $theme = 'theme_sigma_care';
        if (\App\Models\Banner::query()->where('theme', $theme)->where('banner_type', $type)->where('published', 1)->exists()) {
            return;
        }
        $live = self::publishedForTheme($theme)->where('banner_type', $type)->pluck('id');
        if ($live->isNotEmpty()) {
            \App\Models\Banner::query()->whereIn('id', $live)->update(['theme' => $theme]);
        }
    }

    public function getProcessedData(object $request, ?string $bannerUrl = null, ?string $image = null, ?string $theme = null): array
    {
        if ($image) {
            $imageName = $request->file('image') ? $this->update(dir:'banner/', oldImage:$image, format: 'webp', image: $request->file('image')) : $image;
        }else {
            $imageName = $this->upload(dir:'banner/', format: 'webp', image: $request->file('image'));
        }

        return [
            'banner_type' => $request['banner_type'],
            'resource_type' => $request['resource_type'],
            'resource_id' => $request[$request->resource_type . '_id'],
            'theme' => $theme ?? theme_root_path(),
            'title' => $request['title'],
            'sub_title' => $request['sub_title'],
            'button_text' => $request['button_text'],
            'background_color' => $request['background_color'],
            'url' => $bannerUrl,
            'photo' => $imageName,
        ];
    }

    public function getBannerTypes(): array
    {
        $bannerTypes = [];
        if (theme_base_path() == 'default') {
            $bannerTypes = [
                "Main Banner" => translate('main_Banner'),
                "Popup Banner" => translate('popup_Banner'),
                "Footer Banner" => translate('footer_Banner'),
                "Main Section Banner" => translate('main_Section_Banner')
            ];

        }elseif (theme_base_path() == 'theme_aster') {
            $bannerTypes = [
                "Main Banner" => translate('main_Banner'),
                "Popup Banner" => translate('popup_Banner'),
                "Footer Banner" => translate('footer_Banner'),
                "Main Section Banner" => translate('main_Section_Banner'),
                "Header Banner" => translate('header_Banner'),
                "Sidebar Banner" => translate('sidebar_Banner'),
                "Top Side Banner" => translate('top_Side_Banner'),
            ];
        }elseif (theme_base_path() == 'theme_fashion') {
            $bannerTypes = [
                "Main Banner" => translate('main_Banner'),
                "Popup Banner" => translate('popup_Banner'),
                "Promo Banner Left" => translate('promo_banner_left'),
                "Promo Banner Middle Top" => translate('promo_banner_middle_top'),
                "Promo Banner Middle Bottom" => translate('promo_banner_middle_bottom'),
                "Promo Banner Right" => translate('promo_banner_right'),
                "Promo Banner Bottom" => translate('promo_banner_bottom'),
            ];
        }

        return $bannerTypes;
    }

}
