<?php

namespace App\Services;

use App\Events\ProductRequestStatusUpdateEvent;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerProductReviewDecision;
use DomainException;
use Illuminate\Support\Facades\DB;

class SellerProductReviewService
{
    public const SUBMITTED = 'submitted';
    public const UNDER_REVIEW = 'under_review';
    public const APPROVED_PUBLISHED = 'approved_published';
    public const SUSPENDED = 'suspended';
    public const REJECTED = 'rejected';
    public const DELETED = 'deleted';

    /** Send a seller product or content update to the administration review inbox. */
    public function submit(Product $product, array $changedFields = []): Product
    {
        return $this->transition($product, self::SUBMITTED, changedFields: $changedFields);
    }

    public function transition(Product $product, string $status, ?string $reason = null, ?int $adminId = null, array $changedFields = []): Product
    {
        if (!config('vendor_product_workspace.enabled')) return $this->transitionLocked($product, $status, $reason, $adminId, $changedFields);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($product, $status, $reason, $adminId, $changedFields) {
            \App\Models\Seller::whereKey($product->user_id)->lockForUpdate()->firstOrFail();
            $product = Product::withoutGlobalScopes()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            return $this->transitionLocked($product, $status, $reason, $adminId, $changedFields);
        });
    }

    private function transitionLocked(
        Product $product,
        string $status,
        ?string $reason = null,
        ?int $adminId = null,
        array $changedFields = [],
    ): Product {
        if ($product->added_by !== 'seller') {
            throw new DomainException('seller_product_review_is_only_available_for_seller_products');
        }
        if (!in_array($status, $this->statuses(), true)) {
            throw new DomainException('invalid_seller_product_review_status');
        }
        if ($status === self::SUBMITTED && $product->getRawOriginal('seller_review_status') === self::SUSPENDED) {
            return $product;
        }
        // Repeating the same decision (double click, back button, resubmitted form) is a no-op:
        // it must not add duplicate history rows or notifications.
        if ($status === $product->getRawOriginal('seller_review_status')) {
            if ($status === self::APPROVED_PUBLISHED) {
                $state = app(\App\Services\VendorProductWorkspaceService::class)->state($product);
                if (!$state || (int) $state->approved_revision === (int) $state->revision) return $product;
            } elseif (in_array($status, [self::REJECTED, self::SUSPENDED, self::DELETED], true)
                && trim((string) $reason) === trim((string) $product->getRawOriginal('seller_review_reason'))) {
                return $product;
            }
        }
        if (in_array($status, [self::SUSPENDED, self::REJECTED, self::DELETED], true) && trim((string) $reason) === '') {
            throw new DomainException('seller_product_review_reason_is_required');
        }
        if ($status === self::APPROVED_PUBLISHED) {
            if (config('vendor_product_workspace.enabled')) {
                app(\App\Services\VendorProductWorkspaceService::class)->approve($product);
            }
            if ((config('vendor_advertising.enabled') || config('vendor_product_workspace.enabled')) && !app(VendorAdvertisingAccessService::class)->visible($product, productGroups: false)) {
                throw new DomainException('يلزم ربط المنتج بمساحة إعلانية سارية قبل اعتماد النشر.');
            }
            if ($product->category_review_required) throw new DomainException('category_assignment_required_before_publish');
            $publicationCandidate = clone $product;
            $publicationCandidate->syncOriginal();
            app(ProductDateComplianceService::class)->assertPublishable($publicationCandidate);
        }

        $now = now();
        $changedFields = array_values(array_unique(array_filter($changedFields, fn ($field) => is_string($field) && $field !== '')));
        $data = match ($status) {
            self::SUBMITTED => [
                'request_status' => 0, 'status' => 0, 'is_homepage_visible' => 0,
                'seller_review_reason' => null, 'seller_review_changes' => $changedFields, 'denied_note' => null,
            ],
            self::UNDER_REVIEW => [
                'request_status' => 0, 'status' => 0, 'is_homepage_visible' => 0,
                'seller_review_reason' => $reason, 'denied_note' => null,
            ],
            self::APPROVED_PUBLISHED => [
                'request_status' => 1, 'status' => 1, 'seller_review_reason' => $reason,
                'seller_review_changes' => null, 'denied_note' => null,
            ],
            self::SUSPENDED => [
                'request_status' => 1, 'status' => 0, 'featured' => 0, 'is_homepage_visible' => 0,
                'seller_review_reason' => $reason, 'seller_review_changes' => null,
            ],
            self::REJECTED => [
                'request_status' => 2, 'status' => 0, 'featured' => 0, 'is_homepage_visible' => 0,
                'seller_review_reason' => $reason, 'seller_review_changes' => null, 'denied_note' => $reason,
            ],
            self::DELETED => [
                'status' => 0, 'featured' => 0, 'is_homepage_visible' => 0,
                'seller_review_reason' => $reason,
            ],
        };

        if (config('vendor_product_workspace.enabled')) {
            $workspace = app(VendorProductWorkspaceService::class)->state($product);
            if ($workspace) {
                $workspaceUpdate = ['review_state' => $status];
                if (in_array($status, [self::SUSPENDED, self::DELETED], true)) $workspaceUpdate['publication_suspended'] = true;
                if ($status === self::APPROVED_PUBLISHED) $workspaceUpdate['publication_suspended'] = false;
                $workspace->update($workspaceUpdate);
                if (in_array($status, [self::SUBMITTED, self::UNDER_REVIEW, self::REJECTED], true)) {
                    $workspace->update(['publication_suspended' => true]);
                }
            }
        }
        if ($status === self::APPROVED_PUBLISHED && config('vendor_product_workspace.enabled')) {
            $workspaceService = app(VendorProductWorkspaceService::class);
            if ($workspaceService->hiddenByVendor($workspaceService->state($product))) $data['status'] = 0;
        }
        $data['seller_review_status'] = $status;
        if ($status === self::SUBMITTED) {
            $data['seller_submitted_at'] = $now;
            $data['seller_reviewed_at'] = null;
            $data['seller_reviewed_by'] = null;
        } elseif ($status !== self::DELETED) {
            $data['seller_reviewed_at'] = $now;
            $data['seller_reviewed_by'] = $adminId;
        }

        $product->forceFill($data)->save();
        if (config('vendor_advertising.creation_slots_enabled') && in_array($status, [self::REJECTED, self::DELETED], true)) {
            app(VendorAdvertisingSlotService::class)->releaseRejected($product);
        }
        if (config('vendor_product_workspace.enabled') && $status === self::APPROVED_PUBLISHED) {
            app(VendorProductWorkspaceService::class)->syncPublishedTranslations($product);
        }
        if (config('vendor_advertising.enabled')) {
            app(VendorAdvertisingSlotService::class)->refreshScheduled((int) $product->user_id);
        }
        SellerProductReviewDecision::create([
            'product_id' => $product->id,
            'seller_id' => $product->user_id,
            'status' => $status,
            'reason' => $reason,
            'changed_fields' => $status === self::SUBMITTED ? $changedFields : null,
            'admin_id' => $adminId,
            'decided_at' => $now,
        ]);

        if ($status === self::SUBMITTED && config('vendor_product_workspace.enabled')) {
            $workspace = app(VendorProductWorkspaceService::class)->state($product);
            if ($workspace) app(VendorProductWorkspaceService::class)->notifyAdminSubmission($workspace);
        }
        if (in_array($status, [self::APPROVED_PUBLISHED, self::SUSPENDED, self::REJECTED], true)) {
            $this->notifySeller($product->fresh(['seller']), $status);
        }
        // A review decision can change which group member is publishable: recompute its public leader now.
        $groupService = app(ProductGroupService::class);
        if ($groupService->available()) {
            $groupId = \Illuminate\Support\Facades\DB::table('product_group_items')->where('product_id', $product->id)->value('product_group_id');
            if ($groupId) $groupService->refresh((int) $groupId);
        }

        return $product->fresh();
    }

    public function statusFor(Product $product): string
    {
        if (config('vendor_product_workspace.enabled')) {
            $workspace = app(VendorProductWorkspaceService::class)->state($product);
            if ($workspace) return $workspace->review_state;
        }
        if ($product->seller_review_status) return $product->seller_review_status;
        if ((int) $product->request_status === 2) return self::REJECTED;
        if ((int) $product->request_status === 1 && (int) $product->status === 1) return self::APPROVED_PUBLISHED;
        if ((int) $product->request_status === 1 && (int) $product->status === 0) return self::SUSPENDED;
        return self::SUBMITTED;
    }

    public function hasExtraSlot(Product $product): bool
    {
        return config('vendor_advertising.enabled') && \Illuminate\Support\Facades\Schema::hasColumn('vendor_advertising_slots', 'extra_ad_purchase_id')
            && \App\Models\VendorAdvertisingSlot::where('seller_id', $product->user_id)->where('product_id', $product->id)
                ->whereNotNull('extra_ad_purchase_id')->where('expires_at', '>', now())->exists();
    }

    public function statuses(): array
    {
        return [self::SUBMITTED, self::UNDER_REVIEW, self::APPROVED_PUBLISHED, self::SUSPENDED, self::REJECTED, self::DELETED];
    }

    public function setSellerVisibility(Product $product, bool $visible): bool
    {
        return DB::transaction(function () use ($product, $visible) {
            Seller::whereKey($product->user_id)->lockForUpdate()->firstOrFail();
            $product = Product::withoutGlobalScopes()->whereKey($product->getRawOriginal('id') ?: $product->id)
                ->where('added_by', 'seller')->where('user_id', $product->user_id)->lockForUpdate()->first();
            if (!$product) {
                return false;
            }
            if ($visible) {
                $workspace = app(VendorProductWorkspaceService::class)->state($product);
                $blockedStates = [self::SUSPENDED, self::REJECTED, self::DELETED];
                if ((int) $product->request_status !== 1
                    || in_array($product->getRawOriginal('seller_review_status'), $blockedStates, true)
                    || $workspace?->publication_suspended
                    || in_array($workspace?->review_state, $blockedStates, true)) {
                    return false;
                }
            }

            $saved = $product->forceFill(['status' => (int) $visible])->save();
            if ($saved) {
                DB::afterCommit(fn () => cacheRemoveByType(type: 'products'));
            }
            return $saved;
        });
    }

    /** Return human-readable content fields that actually changed in a seller update. */
    public function changedFields(Product $product, array $updates): array
    {
        $labels = [
            'name' => 'اسم المنتج', 'details' => 'الوصف', 'product_type' => 'نوع المنتج',
            'category_id' => 'القسم', 'sub_category_id' => 'القسم الفرعي', 'sub_sub_category_id' => 'القسم الفرعي الثاني',
            'brand_id' => 'العلامة التجارية', 'unit' => 'الوحدة', 'unit_price' => 'سعر الوحدة',
            'current_stock' => 'الكمية', 'minimum_order_qty' => 'الحد الأدنى للطلب', 'tax' => 'الضريبة',
            'tax_type' => 'نوع الضريبة', 'tax_model' => 'نموذج الضريبة', 'discount' => 'الخصم',
            'discount_type' => 'نوع الخصم', 'attributes' => 'الخصائص', 'choice_options' => 'خيارات المنتج',
            'variation' => 'المتغيرات', 'colors' => 'الألوان', 'thumbnail' => 'الصورة الرئيسية',
            'images' => 'صور المنتج', 'color_image' => 'صور الألوان', 'video_url' => 'رابط الفيديو',
            'digital_file_ready' => 'الملف الرقمي', 'production_date' => 'تاريخ الإنتاج', 'expiry_date' => 'تاريخ الصلاحية',
            'meta_title' => 'عنوان محرك البحث', 'meta_description' => 'وصف محرك البحث', 'meta_image' => 'صورة محرك البحث',
            'length' => 'الطول', 'width' => 'العرض', 'height' => 'الارتفاع', 'weight' => 'الوزن',
        ];
        $changed = [];
        foreach ($labels as $field => $label) {
            if (array_key_exists($field, $updates) && $this->comparisonValue($product->getRawOriginal($field)) !== $this->comparisonValue($updates[$field])) {
                $changed[] = $label;
            }
        }
        return $changed;
    }

    private function comparisonValue(mixed $value): string
    {
        if ($value === null) return 'null';
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_numeric($value)) return (string) (float) $value;
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        if (is_object($value) && method_exists($value, 'format')) return $value->format('Y-m-d H:i:s');
        $value = trim((string) $value);
        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE
            ? (json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '')
            : $value;
    }

    private function notifySeller(Product $product, string $status): void
    {
        if (config('vendor_product_workspace.enabled')) return;
        $seller = $product->seller;
        if (!$seller?->cm_firebase_token) return;
        $key = match ($status) {
            self::APPROVED_PUBLISHED => 'product_request_approved_message',
            self::REJECTED => 'product_request_rejected_message',
            self::SUSPENDED => 'product_request_suspended_message',
        };
        ProductRequestStatusUpdateEvent::dispatch($key, 'seller', $seller->app_language ?? getDefaultLanguage(), $seller->cm_firebase_token);
    }
}
