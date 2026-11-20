<?php

namespace Tests\Unit;

use App\Http\Controllers\RestAPI\v2\seller\ProductController as LegacyProductController;
use App\Http\Controllers\RestAPI\v3\seller\POSController;
use App\Http\Controllers\RestAPI\v3\seller\ProductController;
use App\Models\Product;
use App\Models\Seller;
use App\Services\SellerProductMediaService;
use App\Services\SellerProductStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class VendorProductSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['vendor_product_workspace.enabled' => false, 'vendor_advertising.enabled' => false]);
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
        });
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['code' => 'en', 'default' => true, 'direction' => 'ltr'],
        ])]);
        Schema::create('sellers', fn (Blueprint $table) => $table->id());
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('added_by');
            $table->text('images');
            $table->text('color_image')->nullable();
            $table->text('variation')->nullable();
            $table->integer('current_stock')->default(5);
            $table->timestamps();
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->integer('delivery_man_id')->nullable();
            $table->integer('status');
        });
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('translationable_type');
            $table->integer('translationable_id');
            $table->string('locale');
        });

        DB::table('sellers')->insert([['id' => 7], ['id' => 8]]);
        foreach ([[1, 7, 'seller'], [2, 7, 'seller'], [3, 8, 'seller'], [4, 7, 'admin']] as [$id, $owner, $source]) {
            DB::table('products')->insert([
                'id' => $id, 'user_id' => $owner, 'added_by' => $source,
                'images' => json_encode(["photo-$id.png", "alternate-$id.png"]),
                'variation' => json_encode([['type' => 'Blue', 'price' => 10, 'sku' => 'ORIGINAL', 'qty' => 5]]),
            ]);
        }
    }

    public function test_only_media_already_linked_to_the_same_product_can_be_reused(): void
    {
        $service = app(SellerProductMediaService::class);
        $product = Product::withoutGlobalScopes()->findOrFail(1);
        $request = $this->sellerRequest('/api/v3/seller/products/update/1', ['images' => [['image_name' => 'photo-1.png', 'storage' => 's3']]]);
        $service->prepareApiMedia($request, $product);
        $this->assertSame([['image_name' => 'photo-1.png', 'storage' => 'public']], json_decode($request->input('images'), true));

        foreach (['photo-2.png', 'photo-3.png', '../photo-1.png', 'directory\\photo-1.png', 'C:photo-1.png'] as $name) {
            try {
                $service->prepareApiMedia($this->sellerRequest('/api/v3/seller/products/update/1', ['images' => [$name]]), $product);
                $this->fail('An unlinked or invalid filename was accepted.');
            } catch (ValidationException $error) {
                $this->assertSame(422, $error->status);
                $this->assertArrayHasKey('images', $error->errors());
            }
        }
    }

    public function test_image_removal_cannot_detach_another_products_file_and_keeps_the_owned_file_on_disk(): void
    {
        $disk = Storage::fake('public');
        $disk->put('product/photo-1.png', 'owned');
        $disk->put('product/photo-3.png', 'unrelated');
        $controller = app(ProductController::class);
        $url = '/api/v3/seller/products/delete-image';

        $this->assertSame(404, $controller->deleteImage($this->sellerRequest($url, ['id' => 3, 'name' => 'photo-3.png']))->getStatusCode());
        $this->assertSame(404, $controller->deleteImage($this->sellerRequest($url, ['id' => 1, 'name' => 'photo-3.png']))->getStatusCode());
        $this->assertSame(200, $controller->deleteImage($this->sellerRequest($url, ['id' => 1, 'name' => 'photo-1.png']))->getStatusCode());
        $this->assertSame(['alternate-1.png'], json_decode(DB::table('products')->find(1)->images, true));
        $disk->assertExists(['product/photo-1.png', 'product/photo-3.png']);
    }

    public function test_new_media_can_be_attached_when_uploaded_with_the_save_request(): void
    {
        config(['filesystems.disks.default' => 'public']);
        $disk = Storage::fake('public');
        $request = $this->sellerRequest('/api/v3/seller/products/add', []);
        $request->files->set('thumbnail_file', UploadedFile::fake()->image('thumbnail.png', 24, 24));
        $request->files->set('product_images', [UploadedFile::fake()->image('photo.png', 24, 24)]);

        app(SellerProductMediaService::class)->prepareApiMedia($request);

        $disk->assertExists('product/thumbnail/'.$request->input('thumbnail'));
        $images = json_decode($request->input('images'), true);
        $this->assertCount(1, $images);
        $disk->assertExists('product/'.$images[0]['image_name']);
    }

    public function test_image_delete_routes_accept_post_and_reject_get(): void
    {
        $routes = app('router')->getRoutes();
        foreach (['/vendor/products/delete-image', '/api/v3/seller/products/delete-image', '/api/v3/seller/products/delete-images'] as $url) {
            $this->assertStringEndsWith('@deleteImage', $routes->match(Request::create($url, 'POST'))->getActionName());
            try {
                $routes->match(Request::create($url, 'GET'));
                $this->fail('The image route accepted GET.');
            } catch (MethodNotAllowedHttpException $error) {
                $this->assertSame(405, $error->getStatusCode());
            }
        }
    }

    public function test_stock_update_changes_quantities_without_accepting_prices_or_skus(): void
    {
        app(SellerProductStockService::class)->update(7, 1, 4, [
            ['type' => 'Blue', 'price' => 1, 'sku' => 'IGNORED', 'qty' => 4],
            ['type' => 'Green', 'price' => 1, 'sku' => 'IGNORED', 'qty' => 9],
        ]);
        $row = DB::table('products')->find(1);
        $this->assertSame(4, (int) $row->current_stock);
        $this->assertSame([['type' => 'Blue', 'price' => 10, 'sku' => 'ORIGINAL', 'qty' => 4]], json_decode($row->variation, true));
    }

    public function test_stock_update_retains_draft_and_live_prices_independently(): void
    {
        Schema::create('vendor_product_workspaces', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->integer('seller_id');
            $table->text('seller_content');
            $table->timestamps();
        });
        config(['vendor_product_workspace.enabled' => true]);
        $draft = ['type' => 'Blue', 'price' => 22, 'sku' => 'DRAFT', 'qty' => 5];
        DB::table('vendor_product_workspaces')->insert([
            'product_id' => 1, 'seller_id' => 7,
            'seller_content' => json_encode(['variation' => json_encode([$draft])]),
        ]);

        app(SellerProductStockService::class)->update(7, 1, 2, [
            ['type' => 'Blue', 'price' => 1, 'sku' => 'IGNORED', 'qty' => 2],
        ]);
        $live = json_decode(DB::table('products')->find(1)->variation, true);
        $workspace = json_decode(DB::table('vendor_product_workspaces')->value('seller_content'), true);
        $draft['qty'] = 2;
        $this->assertSame([$draft], json_decode($workspace['variation'], true));
        $this->assertSame([['type' => 'Blue', 'price' => 10, 'sku' => 'ORIGINAL', 'qty' => 2]], $live);
    }

    public function test_barcode_requires_the_authenticated_sellers_own_product_in_both_api_versions(): void
    {
        foreach ([LegacyProductController::class, ProductController::class] as $class) {
            foreach ([3, 4] as $id) {
                try {
                    app($class)->barcode_generate($this->sellerRequest('/api/v3/seller/products/barcode/generate', ['id' => $id, 'quantity' => 1]));
                    $this->fail('A barcode was accessible to an unrelated seller.');
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) {
                    $this->assertSame(Product::class, $error->getModel());
                }
            }
        }
    }

    public function test_pos_checks_product_ownership_before_financial_processing(): void
    {
        $request = $this->sellerRequest('/api/v3/seller/pos/place-order', [
            'cart' => [],
            'modified_cart' => [['id' => 3, 'quantity' => 1]],
        ]);

        $this->expectException(NotFoundHttpException::class);
        app(POSController::class)->place_order($request);
    }

    private function sellerRequest(string $uri, array $data): Request
    {
        $request = Request::create($uri, 'POST', $data, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $request->merge(['seller' => (new Seller)->forceFill(['id' => 7])]);
        return $request;
    }
}
