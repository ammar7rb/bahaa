<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerPurchasePackage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlyPackageController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['tab' => 'nullable|in:customers,vendors', 'record_id' => 'nullable|integer|min:1']);
        $tab = $request->input('tab', 'customers');
        $vendor = $tab === 'vendors' ? [
            'vendorPackages' => \App\Models\SellerPackage::query()->withCount([
                'subscriptions as active_subscriptions_count' => fn ($query) => $query->where('status', 'active'),
            ])->orderBy('sort_order')->orderByDesc('id')->get(),
            'extraAds' => app(\App\Services\VendorExtraAdService::class)->settings(),
            'extraAdsPending' => \App\Models\VendorExtraAdPurchase::query()->where('status', 'pending_review')->count(),
            'extraAdPurchases' => \App\Models\VendorExtraAdPurchase::with('seller:id,f_name,l_name')
                ->when($request->filled('record_id'), fn ($q) => $q->whereKey($request->integer('record_id')))
                ->latest('id')->paginate(15, ['*'], 'ads_page')->withQueryString(),
        ] : [];
        // Credit-increase offers are retired: customers only renew their limit inside the active package.
        $renewals = $tab === 'customers' ? \App\Models\CustomerSubscriptionPayment::query()->with('customer:id,f_name,l_name,phone')
            ->where('purchase_kind', 'renew_limit')->whereNotIn('status', ['draft'])
            ->latest('id')->paginate(15, ['*'], 'renewals_page')->withQueryString() : null;
        return view('admin-views.customer.monthly-packages', ['packages' => app(\App\Services\CustomerPackageCatalogService::class)->query()->orderBy('sort_order')->orderBy('id')->get(),
            'tab' => $tab, 'renewals' => $renewals] + $vendor);
    }

    public function save(Request $request, ?int $package = null)
    {
        $data = $request->validate(['name' => 'sometimes|required|string|min:2|max:150', 'description' => 'nullable|string|max:2000',
            'package_price' => 'required|numeric|gt:0|max:999999999|decimal:0,3',
            'renewal_price'=>'nullable|numeric|gt:0|max:999999999|decimal:0,3',
            'purchase_limit' => 'required|numeric|gt:0|max:999999999|decimal:0,3', 'status' => 'required|boolean', 'sort_order' => 'nullable|integer|min:0|max:99999']);
        DB::transaction(function () use ($data, $package) {
            if ($package) {
                $record = app(\App\Services\CustomerPackageCatalogService::class)->query()->lockForUpdate()->findOrFail($package);
            } else {
                // A new package next to Silver/Gold/Diamond: same 30-day terms, its own credit limit and renewal fee.
                $record = new CustomerPurchasePackage();
                $record->is_custom = 0;
                $record->customer_tier = 'tier-'.((int) CustomerPurchasePackage::max('id') + 1);
                $record->sort_order = (int) CustomerPurchasePackage::where('is_custom', 0)->max('sort_order') + 1;
            }
            $record->fill($data + ['duration_unit' => 'day', 'duration_value' => 30]);
            $record->updated_by_admin_id = auth('admin')->id();
            if (!$package) $record->created_by_admin_id = auth('admin')->id();
            $record->save();
        });
        return back()->with('subscription_message', 'تم حفظ الباقة. المدفوعات السابقة تحتفظ بالشروط المشتراة.');
    }

    public function delete(int $package)
    {
        $catalog = app(\App\Services\CustomerPackageCatalogService::class);
        $catalogPackage = $catalog->query()->whereKey($package)->first();
        if($catalogPackage && $catalog->isBase($catalogPackage))throw ValidationException::withMessages(['package'=>'الباقات الثلاث الأساسية لا تحذف؛ يمكن تعديل إعداداتها.']);
        DB::transaction(function () use ($package) {
            $record = CustomerPurchasePackage::lockForUpdate()->findOrFail($package);
            if ($record->subscriptions()->exists() || $record->transactions()->exists()
                || DB::table('customer_subscription_payments')->where('package_id', $package)->exists()
                || DB::table('customer_monthly_subscriptions')->where('package_id', $package)->exists()
                || DB::table('customer_activation_invoices')->where('customer_purchase_package_id', $package)->exists()) {
                throw ValidationException::withMessages(['package' => 'الباقة مرتبطة بسجل اشتراك أو دفع. عطّلها بدل حذف التاريخ المالي.']);
            }
            $record->delete();
        });
        return back()->with('subscription_message', 'تم حذف الباقة غير المستخدمة.');
    }

    public function offer(Request $request, ?int $offer = null)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'price' => 'required|numeric|gt:0|max:999999999|decimal:0,3',
            'allowance' => 'required|numeric|gt:0|max:999999999|decimal:0,3', 'active' => 'required|boolean']);
        $data['updated_at'] = now();
        DB::transaction(function () use ($offer, $data) {
            $old = $offer ? DB::table('customer_credit_offers')->where('id', $offer)->first() : null;
            if ($offer) {
                abort_unless(DB::table('customer_credit_offers')->where('id', $offer)->lockForUpdate()->first(), 404);
                DB::table('customer_credit_offers')->where('id', $offer)->update($data);
            } else {
                DB::table('customer_credit_offers')->insert($data + ['created_at' => now()]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('business_setting_audits')) {
                DB::table('business_setting_audits')->insert(['kind' => 'package', 'subject_type' => 'customer_credit_offer',
                    'subject_id' => $offer, 'before' => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                    'after' => json_encode($data, JSON_UNESCAPED_UNICODE), 'admin_id' => auth('admin')->id(), 'created_at' => now()]);
            }
        });
        return back()->with('subscription_message', 'تم حفظ عرض زيادة الحد. الزيادة ليست رصيد محفظة.');
    }

    public function deleteOffer(int $offer)
    {
        DB::transaction(function () use ($offer) {
            abort_unless(DB::table('customer_credit_offers')->where('id', $offer)->lockForUpdate()->first(), 404);
            if (DB::table('customer_subscription_payments')->where('offer_id', $offer)->exists()) {
                throw ValidationException::withMessages(['offer' => 'هذا العرض مرتبط بسجل دفع. غيّر حالته إلى معطّل لإخفائه عن العملاء مع الاحتفاظ بالسجل المالي.']);
            }
            DB::table('customer_credit_offers')->where('id', $offer)->delete();
        });
        return back()->with('subscription_message', 'تم حذف عرض زيادة الحد الائتماني.');
    }
}
