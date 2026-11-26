<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\VendorProductWorkspace;
use App\Services\VendorProductWorkspaceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Direct approval of a vendor product, and the main picture on the product page. */
class AdminDirectApprovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('DOMAIN_POINTED_DIRECTORY')) define('DOMAIN_POINTED_DIRECTORY', 'public');
        config(['vendor_product_workspace.enabled' => true]);
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->integer('current_stock')->default(0);
            $table->text('variation')->nullable();
        });
        Schema::create('vendor_product_workspaces', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id');
            $table->text('seller_content')->nullable();
            $table->text('editorial_content')->nullable();
            $table->integer('revision')->default(1);
            $table->integer('editorial_revision')->nullable();
            $table->string('review_state')->nullable();
            $table->timestamps();
        });
        DB::table('sellers')->insert(['id' => 5]);
        // Two units were sold after the vendor sent the product with ten.
        DB::table('products')->insert(['id' => 1, 'user_id' => 5, 'current_stock' => 8, 'variation' => '[]']);
        Storage::fake('public');
        session()->put('local', 'sa');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vendor_product_workspaces');
        Schema::dropIfExists('products');
        Schema::dropIfExists('sellers');
        parent::tearDown();
    }

    public function test_the_reviewed_vendor_revision_is_ready_to_publish_without_editing(): void
    {
        $this->workspace(['name' => 'منتج', 'details' => '', 'current_stock' => 10, 'images' => '[]', 'thumbnail' => 'main.webp']);
        Storage::disk('public')->put('product/thumbnail/main.webp', 'picture');

        app(VendorProductWorkspaceService::class)->confirmReviewedRevision($this->product(), 1);

        $state = VendorProductWorkspace::where('product_id', 1)->firstOrFail();
        $this->assertSame($state->revision, $state->editorial_revision);
        $this->assertSame('منتج', $state->editorial_content['name']);
        $this->assertSame(8, (int) $state->editorial_content['current_stock']);
        $this->assertSame('main.webp', json_decode($state->editorial_content['images'], true)[0]['image_name']);
    }

    public function test_a_revision_the_admin_did_not_see_is_not_published(): void
    {
        $this->workspace(['name' => 'منتج'], 2);

        $this->expectException(ValidationException::class);
        app(VendorProductWorkspaceService::class)->confirmReviewedRevision($this->product(), 1);
    }

    public function test_the_main_picture_leads_the_page_gallery_only_when_missing_from_it(): void
    {
        $disk = Storage::disk('public');
        $disk->put('product/thumbnail/main.webp', 'main picture');
        $disk->put('product/other.webp', 'another one');
        $disk->put('product/same.webp', 'main picture');
        $product = fn (array $images, string $thumbnail = 'main.webp') => (new Product())->setRawAttributes([
            'thumbnail' => $thumbnail, 'thumbnail_storage_type' => 'public',
            'images' => json_encode(array_map(fn ($name) => ['image_name' => $name, 'storage' => 'public'], $images)),
        ]);

        $this->assertSame('main.webp', $product(['other.webp'])->mainImageMissingFromGallery()['key']);
        $this->assertNull($product(['main.webp', 'other.webp'])->mainImageMissingFromGallery());
        // The same upload saved under another gallery name must not appear twice.
        $this->assertNull($product(['same.webp'])->mainImageMissingFromGallery());
        $this->assertNull($product(['other.webp'], 'def.png')->mainImageMissingFromGallery());
        $this->assertNull($product(['other.webp'], 'gone.webp')->mainImageMissingFromGallery());
    }

    private function workspace(array $content, int $revision = 1): void
    {
        VendorProductWorkspace::unguarded(fn () => VendorProductWorkspace::create(['product_id' => 1, 'seller_id' => 5,
            'seller_content' => $content, 'revision' => $revision, 'review_state' => 'submitted']));
    }

    private function product(): Product
    {
        return (new Product())->setRawAttributes(['id' => 1, 'user_id' => 5, 'added_by' => 'seller'], true);
    }
}
