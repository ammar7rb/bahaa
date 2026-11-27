<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Same product offered by several vendors.
 * - The administration links products into a group (the system only suggests).
 * - One product per group is shown publicly (the leader):
 *     1) the administration's explicit choice, otherwise
 *     2) the vendor with the highest active package (search_priority), then
 *     3) the vendor who joined first; a tie on both needs an administration decision.
 * - Orders arrive on the leader's product; the administration can route any order
 *   line to another vendor of the group through the existing reassignment flow.
 */
class ProductGroupService
{
    public function available(): bool
    {
        return Schema::hasTable('product_groups') && Schema::hasTable('product_group_items');
    }

    public static function normalize(?string $name): string
    {
        $name = mb_strtolower(trim(strip_tags((string) $name)));
        $name = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $name); // tashkeel + tatweel
        $name = strtr($name, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));
    }

    /**
     * Suggested groups: vendor products (from at least two different vendors) with the
     * same normalized name or the same product code, not yet in any group.
     */
    public function suggestions(int $limit = 50): Collection
    {
        if (!$this->available()) return collect();
        $products = DB::table('products')->where('added_by', 'seller')->where('request_status', 1)
            ->whereNotIn('id', DB::table('product_group_items')->select('product_id'))
            ->orderBy('id')->limit(5000)->get(['id', 'name', 'code', 'user_id', 'unit_price', 'thumbnail']);
        $clusters = [];
        foreach ($products as $product) {
            $keys = array_filter(['name:'.self::normalize($product->name), $product->code ? 'code:'.mb_strtolower(trim($product->code)) : null],
                fn ($key) => $key !== null && !in_array($key, ['name:', 'code:'], true));
            foreach ($keys as $key) $clusters[$key][$product->id] = $product;
        }
        $seen = [];
        $result = collect();
        foreach ($clusters as $key => $items) {
            $items = collect($items);
            if ($items->pluck('user_id')->unique()->count() < 2) continue;
            $signature = $items->keys()->sort()->implode(',');
            if (isset($seen[$signature])) continue;
            $seen[$signature] = true;
            $result->push(['match' => str_starts_with($key, 'code:') ? 'نفس رمز المنتج' : 'نفس الاسم',
                'name' => $items->first()->name, 'products' => $items->values()]);
            if ($result->count() >= $limit) break;
        }
        return $result;
    }

    public function create(string $name, array $productIds, int $adminId): int
    {
        if (!$this->available()) throw new DomainException('يلزم تحديث قاعدة البيانات لتفعيل مجموعات المنتجات.');
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if (count($productIds) < 2) throw new DomainException('اختر منتجين على الأقل من تجار مختلفين.');
        return DB::transaction(function () use ($name, $productIds, $adminId) {
            $products = DB::table('products')->whereIn('id', $productIds)->where('added_by', 'seller')->lockForUpdate()->get(['id', 'user_id']);
            if ($products->count() !== count($productIds)) throw new DomainException('بعض المنتجات غير موجودة أو ليست منتجات تجار.');
            $repeated = $products->groupBy('user_id')->filter(fn ($items) => $items->count() > 1);
            if ($repeated->isNotEmpty()) {
                $sellerId = (int) $repeated->keys()->first();
                $ids = $repeated->first()->pluck('id')->sort()->map(fn ($id) => '#'.$id)->implode('، ');
                throw new DomainException('التاجر '.AdministrativeReferenceService::format('seller', $sellerId).' له أكتر من منتج في اختيارك ('.$ids.'). المجموعة بتاخد منتج واحد بس من كل تاجر؛ سيب واحد منهم.');
            }
            if (DB::table('product_group_items')->whereIn('product_id', $productIds)->exists()) throw new DomainException('أحد المنتجات مرتبط بمجموعة أخرى بالفعل.');
            $groupId = DB::table('product_groups')->insertGetId(['name' => mb_substr(trim($name), 0, 255), 'created_by_admin_id' => $adminId,
                'created_at' => now(), 'updated_at' => now()]);
            foreach ($products as $product) $this->insertItem($groupId, (int) $product->id, (int) $product->user_id, $adminId);
            $this->refresh($groupId);
            return $groupId;
        });
    }

    public function addProduct(int $groupId, int $productId, int $adminId): void
    {
        DB::transaction(function () use ($groupId, $productId, $adminId) {
            DB::table('product_groups')->where('id', $groupId)->lockForUpdate()->firstOrFail();
            $product = DB::table('products')->where('id', $productId)->where('added_by', 'seller')->first(['id', 'user_id']);
            if (!$product) throw new DomainException('المنتج غير موجود أو ليس منتج تاجر.');
            if (DB::table('product_group_items')->where('product_id', $productId)->exists()) throw new DomainException('المنتج مرتبط بمجموعة بالفعل.');
            if (DB::table('product_group_items')->where('product_group_id', $groupId)->where('seller_id', $product->user_id)->exists()) {
                throw new DomainException('هذا التاجر لديه منتج في المجموعة بالفعل.');
            }
            $this->insertItem($groupId, (int) $product->id, (int) $product->user_id, $adminId);
            $this->refresh($groupId);
        });
    }

    public function removeProduct(int $groupId, int $productId): void
    {
        DB::transaction(function () use ($groupId, $productId) {
            DB::table('product_groups')->where('id', $groupId)->lockForUpdate()->firstOrFail();
            DB::table('product_group_items')->where('product_group_id', $groupId)->where('product_id', $productId)->delete();
            DB::table('product_groups')->where('id', $groupId)->where('admin_leader_product_id', $productId)->update(['admin_leader_product_id' => null]);
            if (DB::table('product_group_items')->where('product_group_id', $groupId)->count() < 2) {
                // A group of one is meaningless: dissolve it so the product is shown normally.
                DB::table('product_group_items')->where('product_group_id', $groupId)->delete();
                DB::table('product_groups')->where('id', $groupId)->delete();
            } else {
                $this->refresh($groupId);
            }
            DB::afterCommit(fn () => cacheRemoveByType(type: 'products'));
        });
    }

    public function dissolve(int $groupId): void
    {
        DB::transaction(function () use ($groupId) {
            DB::table('product_group_items')->where('product_group_id', $groupId)->delete();
            DB::table('product_groups')->where('id', $groupId)->delete();
            DB::afterCommit(fn () => cacheRemoveByType(type: 'products'));
        });
    }

    public function setLeader(int $groupId, ?int $productId): void
    {
        DB::transaction(function () use ($groupId, $productId) {
            DB::table('product_groups')->where('id', $groupId)->lockForUpdate()->firstOrFail();
            if ($productId && !DB::table('product_group_items')->where('product_group_id', $groupId)->where('product_id', $productId)->exists()) {
                throw new DomainException('المنتج المختار ليس ضمن المجموعة.');
            }
            DB::table('product_groups')->where('id', $groupId)->update(['admin_leader_product_id' => $productId, 'updated_at' => now()]);
            $this->refresh($groupId);
        });
    }

    /**
     * Ranked members with the data the administration needs (vendor, package, join date,
     * price, stock, how many products the vendor offers).
     */
    public function members(int $groupId): Collection
    {
        $items = DB::table('product_group_items as i')->join('products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('sellers as s', 's.id', '=', 'p.user_id')->leftJoin('shops as sh', 'sh.seller_id', '=', 'p.user_id')
            ->where('i.product_group_id', $groupId)
            ->get(['p.id as product_id', 'p.name', 'p.unit_price', 'p.current_stock', 'p.status', 'p.request_status', 'p.user_id as seller_id',
                's.f_name', 's.l_name', 's.status as seller_status', 's.created_at as joined_at', 'sh.name as shop_name']);
        $sellerIds = $items->pluck('seller_id')->filter()->unique()->values()->all();
        $packages = $this->activePackages($sellerIds);
        $productCounts = DB::table('products')->where('added_by', 'seller')->whereIn('user_id', $sellerIds)->where('request_status', 1)
            ->groupBy('user_id')->select('user_id', DB::raw('COUNT(*) as total'))->pluck('total', 'user_id');
        return $items->map(function ($item) use ($packages, $productCounts) {
            $package = $packages[$item->seller_id] ?? null;
            $item->package_name = $package->package_name ?? null;
            $item->package_priority = (int) ($package->priority ?? 0);
            $item->has_package = (bool) $package;
            $item->vendor_products = (int) ($productCounts[$item->seller_id] ?? 0);
            $item->publishable = (int) $item->request_status === 1 && (int) $item->status === 1 && $item->seller_status === 'approved';
            return $item;
        })->sort(function ($a, $b) {
            if ($a->publishable !== $b->publishable) return $a->publishable ? -1 : 1;
            if ($a->package_priority !== $b->package_priority) return $b->package_priority <=> $a->package_priority;
            $joined = strcmp(substr((string) $a->joined_at, 0, 10), substr((string) $b->joined_at, 0, 10));
            return $joined !== 0 ? $joined : $a->product_id <=> $b->product_id;
        })->values();
    }

    /**
     * What the product review screen needs to link a vendor product to a group:
     * its current group, groups that already hold the same product (same normalized name),
     * every other group it could join, and the same product at other vendors that is not grouped yet.
     */
    public function reviewContext(int $productId, int $sellerId, ?string $name): array
    {
        $empty = ['ready' => false, 'group' => null, 'suggested' => collect(), 'groups' => collect(), 'similar' => collect()];
        if (!$this->available()) return $empty;
        $membership = DB::table('product_group_items as i')->join('product_groups as g', 'g.id', '=', 'i.product_group_id')
            ->where('i.product_id', $productId)->first(['g.id', 'g.name']);
        if ($membership) {
            $membership->members = (int) DB::table('product_group_items')->where('product_group_id', $membership->id)->count();
            return ['ready' => true, 'group' => $membership] + array_slice($empty, 2, null, true);
        }
        $key = self::normalize($name);
        // A vendor can have only one product in a group.
        $groups = DB::table('product_groups as g')
            ->whereNotExists(fn ($q) => $q->from('product_group_items')->whereColumn('product_group_id', 'g.id')->where('seller_id', $sellerId))
            ->select('g.id', 'g.name', DB::raw('(SELECT COUNT(*) FROM product_group_items i WHERE i.product_group_id = g.id) as members'))
            ->orderBy('g.name')->limit(300)->get();
        $memberNames = $groups->isEmpty() ? collect() : DB::table('product_group_items as i')->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereIn('i.product_group_id', $groups->pluck('id'))->get(['i.product_group_id', 'p.name'])->groupBy('product_group_id');
        $suggested = $key === '' ? collect() : $groups->filter(fn ($group) => self::normalize($group->name) === $key
            || $memberNames->get($group->id, collect())->contains(fn ($member) => self::normalize($member->name) === $key))->values();
        $firstWord = $key === '' ? null : explode(' ', $key)[0];
        $similar = $firstWord === null ? collect() : DB::table('products as p')->leftJoin('shops as sh', 'sh.seller_id', '=', 'p.user_id')
            ->where('p.added_by', 'seller')->where('p.user_id', '<>', $sellerId)->where('p.id', '<>', $productId)
            ->whereNotIn('p.id', DB::table('product_group_items')->select('product_id'))
            ->where('p.name', 'like', '%'.mb_substr($firstWord, 0, 40).'%')
            ->orderBy('p.id')->limit(500)->get(['p.id', 'p.name', 'p.user_id', 'p.unit_price', 'p.current_stock', 'p.public_code', 'sh.name as shop_name'])
            ->filter(fn ($product) => ($other = self::normalize($product->name)) !== '' && ($other === $key || str_contains($other, $key) || str_contains($key, $other)))
            ->unique('user_id')->take(30)->values();

        return ['ready' => true, 'group' => null, 'suggested' => $suggested,
            'groups' => $groups->reject(fn ($group) => $suggested->contains('id', $group->id))->values(), 'similar' => $similar];
    }

    /** Recomputes the public leader of one group (or all groups). */
    public function refresh(?int $groupId = null): int
    {
        if (!$this->available()) return 0;
        $groups = DB::table('product_groups')->when($groupId, fn ($q) => $q->where('id', $groupId))->get();
        foreach ($groups as $group) {
            $members = $this->members((int) $group->id);
            $eligible = $members->where('publishable', true)->values();
            $leader = null; $reason = null; $needsDecision = false;
            if ($group->admin_leader_product_id && $eligible->contains('product_id', (int) $group->admin_leader_product_id)) {
                $leader = (int) $group->admin_leader_product_id; $reason = 'اختيار الإدارة';
            } elseif ($eligible->isNotEmpty()) {
                $first = $eligible[0]; $second = $eligible[1] ?? null;
                $leader = (int) $first->product_id;
                if ($second && $second->package_priority === $first->package_priority
                    && substr((string) $second->joined_at, 0, 10) === substr((string) $first->joined_at, 0, 10)) {
                    $needsDecision = true; $reason = 'تعادل في الباقة وتاريخ الانضمام — مطلوب قرار الإدارة';
                } else {
                    $reason = $second && $second->package_priority !== $first->package_priority ? 'الباقة الأعلى' : 'الأقدم انضمامًا';
                }
            } else {
                $reason = 'لا يوجد منتج منشور في المجموعة';
            }
            DB::table('product_groups')->where('id', $group->id)->update(['leader_product_id' => $leader, 'needs_admin_decision' => $needsDecision,
                'leader_reason' => $reason, 'ranked_at' => now(), 'updated_at' => now()]);
        }
        DB::afterCommit(fn () => cacheRemoveByType(type: 'products'));
        return $groups->count();
    }

    /** Group members available for routing an order line (same group, other vendors, in stock). */
    public function routingCandidates(int $productId, int $excludeSellerId, int $qty): Collection
    {
        if (!$this->available()) return collect();
        $groupId = DB::table('product_group_items')->where('product_id', $productId)->value('product_group_id');
        if (!$groupId) return collect();
        return DB::table('product_group_items')->where('product_group_id', $groupId)->where('product_id', '<>', $productId)
            ->where('seller_id', '<>', $excludeSellerId)->pluck('product_id')
            ->pipe(fn ($ids) => \App\Models\Product::query()->with('seller.shop')->whereIn('id', $ids)->where('status', 1)
                ->where('current_stock', '>=', $qty)->get());
    }

    public function shareGroup(int $sourceProductId, int $targetProductId): bool
    {
        if (!$this->available()) return false;
        $items = DB::table('product_group_items')->whereIn('product_id', [$sourceProductId, $targetProductId])
            ->orderBy('product_id')->lockForUpdate()->pluck('product_group_id');
        return $items->count() === 2 && $items->unique()->count() === 1;
    }

    private function insertItem(int $groupId, int $productId, int $sellerId, int $adminId): void
    {
        DB::table('product_group_items')->insert(['product_group_id' => $groupId, 'product_id' => $productId, 'seller_id' => $sellerId,
            'added_by_admin_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<int, object> seller_id => {package_name, priority} */
    private function activePackages(array $sellerIds): array
    {
        if (!$sellerIds || !Schema::hasTable('seller_package_subscriptions')) return [];
        $query = DB::table('seller_package_subscriptions as sub')->whereIn('sub.seller_id', $sellerIds)
            ->where('sub.payment_status', 'paid')->whereIn('sub.status', ['active', 'scheduled'])
            ->where('sub.starts_at', '<=', now())->where('sub.expires_at', '>', now());
        $hasSnapshot = Schema::hasColumn('seller_package_subscriptions', 'search_priority');
        $hasPackagePriority = Schema::hasTable('seller_packages') && Schema::hasColumn('seller_packages', 'search_priority');
        if ($hasPackagePriority) $query->leftJoin('seller_packages as pkg', 'pkg.id', '=', 'sub.seller_package_id');
        $priority = $hasSnapshot ? ($hasPackagePriority ? 'COALESCE(sub.search_priority, pkg.search_priority, 0)' : 'COALESCE(sub.search_priority, 0)')
            : ($hasPackagePriority ? 'COALESCE(pkg.search_priority, 0)' : '0');
        $rows = $query->selectRaw('sub.seller_id, sub.package_name, '.$priority.' as priority')->get();
        $best = [];
        foreach ($rows as $row) {
            if (!isset($best[$row->seller_id]) || (int) $row->priority > (int) $best[$row->seller_id]->priority) $best[$row->seller_id] = $row;
        }
        return $best;
    }
}
