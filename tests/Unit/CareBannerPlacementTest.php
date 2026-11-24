<?php

namespace Tests\Unit;

use App\Models\Banner;
use App\Services\BannerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CareBannerPlacementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            foreach (['photo', 'banner_type', 'theme', 'url', 'resource_type', 'title', 'sub_title', 'button_text', 'background_color'] as $c) $t->string($c)->nullable();
            $t->unsignedBigInteger('resource_id')->nullable();
            $t->boolean('published')->default(0);
            $t->timestamps();
        });
        Schema::create('storages', function (Blueprint $t) { $t->id(); $t->string('data_type'); $t->unsignedBigInteger('data_id'); $t->string('key'); $t->string('value'); $t->timestamps(); });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('storages');
        parent::tearDown();
    }

    public function test_adding_a_care_banner_keeps_the_slides_borrowed_from_the_older_theme(): void
    {
        DB::table('banners')->insert([
            ['id' => 1, 'banner_type' => 'Main Banner', 'theme' => 'theme_aster', 'published' => 1, 'photo' => 'a.webp'],
            ['id' => 2, 'banner_type' => 'Main Banner', 'theme' => 'theme_aster', 'published' => 1, 'photo' => 'b.webp'],
            ['id' => 3, 'banner_type' => 'Main Banner', 'theme' => 'default', 'published' => 1, 'photo' => 'c.webp'],
            ['id' => 4, 'banner_type' => 'Footer Banner', 'theme' => 'theme_aster', 'published' => 1, 'photo' => 'd.webp'],
        ]);
        $this->assertSame([2, 1], BannerService::publishedForTheme('theme_sigma_care')->where('banner_type', 'Main Banner')->pluck('id')->all());

        BannerService::adoptLegacyPlacement('Main Banner');
        Banner::query()->create(['banner_type' => 'Main Banner', 'theme' => 'theme_sigma_care', 'published' => 1, 'photo' => 'new.webp']);

        // The new slide joins the two that were already live; the unused default-theme one stays out.
        $this->assertSame([5, 2, 1], BannerService::publishedForTheme('theme_sigma_care')->where('banner_type', 'Main Banner')->pluck('id')->all());
        $this->assertSame('theme_aster', Banner::find(4)->theme, 'other placements are left alone');
        $this->assertSame('default', Banner::find(3)->theme);
    }
}
