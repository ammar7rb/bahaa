<?php

namespace App\Services;

use App\Models\Product;
use App\Traits\FileManagerTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerProductMediaService
{
    use FileManagerTrait;

    public function requireLinked(Request $request, mixed $name, array $allowed, string $field): void
    {
        if (is_string($name) && $name !== '' && $name !== '.' && !str_contains($name, '..')
            && !preg_match('~[/\\\\:\x00-\x1f\x7f]~', $name) && array_key_exists($name, $allowed)) {
            return;
        }

        $message = 'الملف غير مرتبط بهذا المنتج. ارفع الملف من جديد ضمن طلب حفظ المنتج.';
        $error = ValidationException::withMessages([$field => $message]);
        if (!$request->expectsJson() && $request->is('api/*')) {
            throw new HttpResponseException(response()->json(['message' => $message, 'errors' => $error->errors()], 422));
        }
        if (!$request->expectsJson()) {
            throw new HttpResponseException(response($message, 422));
        }
        throw $error;
    }

    /** Include only this product's live and seller draft media, retaining each stored disk. */
    public function linked(?Product $product, string $field): array
    {
        if (!$product) {
            return [];
        }
        $live = (array) DB::table('products')->where('id', $product->id)
            ->where('added_by', 'seller')->where('user_id', $product->user_id)->first();
        $draft = app(VendorProductWorkspaceService::class)->state($product)?->seller_content ?? [];
        $linked = [];

        foreach ([$live, $draft] as $content) {
            if ($field === 'images') {
                foreach (['images', 'color_image'] as $key) {
                    foreach ($this->list($content[$key] ?? null) as $image) {
                        $name = is_array($image) ? ($image['image_name'] ?? null) : $image;
                        if (is_string($name) && $name !== '') {
                            $linked[$name] = is_array($image) ? ($image['storage'] ?? 'public') : 'public';
                        }
                    }
                }
                continue;
            }
            $name = $content[$field] ?? null;
            if (is_string($name) && $name !== '') {
                $linked[$name] = $content[$field.'_storage_type'] ?? 'public';
            }
        }

        if ($field === 'meta_image' && isset($live['id'])) {
            $seo = $product->seoInfo;
            if ($seo?->image) {
                $linked[$seo->image] ??= $seo->storage_type ?? 'public';
            }
        }

        return $linked;
    }

    public function list(mixed $value): array
    {
        $list = is_string($value) ? json_decode($value, true) : $value;
        return is_array($list) && array_is_list($list) ? $list : [];
    }

    /** Convert validated multipart uploads to the existing API's media fields. */
    public function prepareApiMedia(Request $request, ?Product $product = null): void
    {
        $imageRule = getRulesStringForImageValidation(rules: ['nullable', 'image', 'extensions:jpg,jpeg,png,webp'], skipMimes: ['svg', 'gif']);
        $request->validate([
            'product_images' => 'sometimes|array|max:5',
            'product_images.*' => $imageRule,
            'product_color_images' => 'sometimes|array|max:5',
            'product_color_images.*' => $imageRule,
            'thumbnail_file' => $imageRule,
            'meta_image_file' => $imageRule,
            'preview_upload' => 'nullable|file|mimes:jpg,jpeg,png,gif,zip,pdf|max:'.getFileUploadMaxSize(type: 'file', unit: 'kb'),
            'digital_file_upload' => 'nullable|file|mimes:jpg,jpeg,png,gif,zip,pdf|max:'.getFileUploadMaxSize(type: 'file', unit: 'kb'),
        ]);
        $storage = config('filesystems.disks.default') ?? 'public';
        $allowed = $this->linked($product, 'images');
        $media = [];

        foreach (['images', 'color_image'] as $field) {
            $media[$field] = [];
            $submitted = $request->input($field, $product?->{$field});
            $decoded = is_string($submitted) ? json_decode($submitted, true) : $submitted;
            if ($request->filled($field) && (!is_array($decoded) || !array_is_list($decoded))) {
                $this->requireLinked($request, null, [], $field);
            }
            foreach ($this->list($decoded) as $item) {
                $name = is_array($item) ? ($item['image_name'] ?? null) : $item;
                $this->requireLinked($request, $name, $allowed, $field);
                $image = ['image_name' => $name, 'storage' => $allowed[$name]];
                if ($field === 'color_image') {
                    $image['color'] = $this->color($item['color'] ?? null);
                }
                $media[$field][] = $image;
            }
        }

        $files = [
            'thumbnail' => ['thumbnail_file', 'product/thumbnail/', true],
            'meta_image' => ['meta_image_file', 'product/meta/', true],
            'preview_file' => ['preview_upload', 'product/preview/', false],
            'digital_file_ready' => ['digital_file_upload', 'product/digital-product/', false],
        ];
        $scalar = [];
        foreach ($files as $field => [$uploadField]) {
            $scalar[$field.'_storage_type'] = null;
            if ($request->filled($field) && !$request->hasFile($field)) {
                $name = $request->input($field);
                $related = $this->linked($product, $field);
                $this->requireLinked($request, $name, $related, $field);
                $scalar[$field.'_storage_type'] = $related[$name];
            }
        }
        foreach (array_keys($request->file('product_color_images', [])) as $color) {
            $color = $this->color($color);
            if ($color === null) {
                throw ValidationException::withMessages(['product_color_images' => 'اختر لونًا صالحًا للصورة.']);
            }
        }
        if ($request->hasFile('preview_file')) {
            $request->validate(['preview_file' => 'file|mimes:jpg,jpeg,png,gif,zip,pdf|max:'.getFileUploadMaxSize(type: 'file', unit: 'kb')]);
        }
        if ($request->hasFile('digital_file_ready')) {
            $request->validate(['digital_file_ready' => 'file|mimes:jpg,jpeg,png,gif,zip,pdf|max:'.getFileUploadMaxSize(type: 'file', unit: 'kb')]);
        }
        foreach (['thumbnail', 'meta_image'] as $field) {
            if ($request->hasFile($field)) {
                $request->validate([$field => $imageRule]);
            }
        }

        foreach ($request->file('product_images', []) as $file) {
            $media['images'][] = ['image_name' => $this->upload('product/', 'webp', $file), 'storage' => $storage];
        }
        foreach ($request->file('product_color_images', []) as $key => $file) {
            $color = $this->color($key);
            $matches = fn ($image) => strcasecmp($image['color'] ?? '', $color) === 0;
            $replaced = array_column(array_filter($media['color_image'], $matches), 'image_name');
            $media['color_image'] = array_values(array_filter($media['color_image'], fn ($image) => !$matches($image)));
            $media['images'] = array_values(array_filter($media['images'], fn ($image) => !in_array($image['image_name'], $replaced, true)));
            $image = ['image_name' => $this->upload('product/', 'webp', $file), 'storage' => $storage];
            $media['images'][] = $image;
            $media['color_image'][] = $image + ['color' => $color];
        }
        foreach ($files as $field => [$uploadField, $directory, $image]) {
            $file = $request->file($uploadField) ?? $request->file($field);
            if ($file) {
                $scalar[$field] = $image
                    ? $this->upload($directory, 'webp', $file)
                    : $this->fileUpload($directory, strtolower($file->extension()), $file);
                $scalar[$field.'_storage_type'] = $storage;
            }
        }
        $request->merge($scalar + array_map(fn ($images) => json_encode($images), $media));
    }

    private function color(mixed $value): ?string
    {
        return is_scalar($value) && preg_match('/^#?([a-f0-9]{6})$/i', (string) $value, $match) ? $match[1] : null;
    }
}
