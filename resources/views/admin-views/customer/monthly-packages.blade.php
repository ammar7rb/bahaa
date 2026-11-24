@extends('layouts.admin.app')
@section('title','الباقات الشهرية')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $money = fn ($value) => $value === null || $value === '' ? '—' : number_format((float) $value, (float) $value == (int) $value ? 0 : 2);
    $canManage = \App\Utils\Helpers::module_permission_check('package_pricing_manage');
@endphp
<div class="content container-fluid sp-page" id="packages-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1>الباقات الشهرية</h1>
            <p>{{ $tab === 'vendors' ? 'باقات التجار: عدد المنتجات اللي التاجر يقدر ينشرها ومزايا الظهور، وسعر المساحة الإعلانية الإضافية.' : 'باقات العملاء: كل باقة مدتها 30 يوم وبتدي العميل حد ائتماني يشتري بيه، ويقدر يجدده جوه نفس المدة.' }}</p>
        </div>
        @if($tab === 'customers')
            <a class="btn btn-outline-primary" href="{{ route('admin.customer.monthly-subscriptions.index') }}"><i class="fi fi-rr-receipt" aria-hidden="true"></i> مدفوعات اشتراكات العملاء</a>
        @else
            <a class="btn btn-outline-primary" href="{{ route('admin.vendors.package-payments.index') }}"><i class="fi fi-rr-receipt" aria-hidden="true"></i> تحويلات باقات التجار</a>
        @endif
    </div>

    <nav class="sp-tabs" aria-label="نوع الحساب">
        <a class="{{ $tab === 'customers' ? 'is-active' : '' }}" @if($tab === 'customers') aria-current="page" @endif href="{{ route('admin.monthly-packages.index',['tab'=>'customers']) }}"><i class="fi fi-rr-user" aria-hidden="true"></i> العملاء</a>
        <a class="{{ $tab === 'vendors' ? 'is-active' : '' }}" @if($tab === 'vendors') aria-current="page" @endif href="{{ route('admin.monthly-packages.index',['tab'=>'vendors']) }}"><i class="fi fi-rr-shop" aria-hidden="true"></i> التجار</a>
    </nav>

    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if(session('subscription_message'))<div class="alert alert-success" role="status">{{ session('subscription_message') }}</div>@endif

    @if($tab === 'customers')
        <div class="sp-grid">
            @foreach($packages as $package)
                <form id="package-{{ $package->id }}" method="post" action="{{ route('admin.monthly-packages.save', $package->id) }}" class="sp-tile" style="scroll-margin-top:100px">
                    @csrf
                    <div class="sp-tile-head">
                        <h3>{{ $package->name }}</h3>
                        <span class="sp-badge {{ $package->status ? 'is-ok' : '' }}">{{ $package->status ? 'متاحة للعملاء' : 'متوقفة' }}</span>
                    </div>
                    <div class="sp-price">{{ $money($package->package_price) }} <small>ج.م / 30 يوم</small></div>
                    <dl class="sp-specs">
                        <div><dt>الحد الائتماني</dt><dd>{{ $money($package->purchase_limit) }} ج.م</dd></div>
                        <div><dt>تجديد الحد</dt><dd>{{ $package->renewal_price ? $money($package->renewal_price).' ج.م' : 'مقفول' }}</dd></div>
                    </dl>
                    <div class="sp-fields" style="grid-template-columns:1fr 1fr">
                        <label class="sp-field">الاسم<input class="form-control" name="name" required maxlength="150" value="{{ $package->name }}"></label>
                        <label class="sp-field">سعر الباقة
                            <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="package_price" required value="{{ (float) $package->package_price }}"><span aria-hidden="true">ج.م</span></span>
                        </label>
                        <label class="sp-field">الحد الائتماني
                            <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="purchase_limit" required value="{{ (float) $package->purchase_limit }}"><span aria-hidden="true">ج.م</span></span>
                        </label>
                        <label class="sp-field">رسوم تجديد الحد
                            <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="renewal_price" value="{{ $package->renewal_price !== null ? (float) $package->renewal_price : '' }}" placeholder="مقفول"><span aria-hidden="true">ج.م</span></span>
                        </label>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <input type="hidden" name="status" value="0">
                        <label class="sp-chip"><input type="checkbox" name="status" value="1" @checked($package->status)>الباقة متاحة للعملاء</label>
                        <button class="btn btn-primary" type="submit">حفظ {{ $package->name }}</button>
                    </div>
                </form>
            @endforeach
        </div>
        <p class="sp-hint mt-3"><strong>تجديد الحد:</strong> لو العميل خلّص حده قبل الـ 30 يوم، يدفع رسوم التجديد ويرجع حده كامل لحد نهاية نفس الاشتراك. سيب الخانة فاضية عشان تقفل التجديد.</p>
        <p class="sp-hint mt-1">أي تعديل بيسري على الاشتراكات الجديدة بس؛ العميل اللي اشترك محتفظ بالسعر والحد اللي اشترى بيهم.</p>
    @else
        <section class="sp-surface" aria-labelledby="vendor-packages-title">
            <header>
                <div><h2 id="vendor-packages-title">باقات التجار</h2><p>كل باقة بتحدد عدد المنتجات اللي التاجر ينشرها ومرات الظهور المميز. الاشتراكات الحالية محتفظة بشروطها لحد التجديد.</p></div>
            </header>
            <div class="sp-body">
                <div class="sp-grid">
                    @forelse($vendorPackages as $vp)
                        <article class="sp-tile">
                            <div class="sp-tile-head">
                                <h3>{{ $vp->name }}</h3>
                                <span class="sp-badge {{ $vp->status ? 'is-ok' : '' }}">{{ $vp->status ? 'متاحة' : 'متوقفة' }}</span>
                            </div>
                            <div class="sp-price">{{ $money(usdToDefaultCurrency(amount: $vp->package_price)) }} <small>ج.م / {{ $vp->package_validity_days ? $vp->package_validity_days.' يوم' : 'بدون انتهاء' }}</small></div>
                            <dl class="sp-specs">
                                <div><dt>المنتجات</dt><dd>{{ $vp->product_limit }} <small class="fw-normal">لمدة {{ $vp->product_duration_days }} يوم</small></dd></div>
                                <div><dt>ظهور في البحث</dt><dd>{{ $vp->search_promotion_limit ?: 'لا' }}@if($vp->search_promotion_limit) <small class="fw-normal">× {{ $vp->search_promotion_duration_days }} يوم</small>@endif</dd></div>
                                <div><dt>الصفحة الرئيسية</dt><dd>{{ $vp->homepage_promotion_limit ?: 'لا' }}@if($vp->homepage_promotion_limit) <small class="fw-normal">× {{ $vp->homepage_promotion_duration_days }} يوم</small>@endif</dd></div>
                                <div><dt>كوبونات</dt><dd>{{ $vp->coupon_limit ?: 'لا' }}</dd></div>
                            </dl>
                            <div class="sp-cell-sub">{{ $vp->active_subscriptions_count }} تاجر مشترك دلوقتي</div>
                            @if($canManage)
                                <details class="sp-disclose" style="margin:0 -18px -18px;border-top:1px solid var(--sp-line)">
                                    <summary style="padding:12px 18px;font-size:14px">تعديل الباقة</summary>
                                    <form method="post" action="{{ route('admin.vendors.packages.update', ['id' => $vp->id]) }}" class="sp-body">
                                        @csrf
                                        @include('admin-views.customer.partials._vendor-package-fields', ['vp' => $vp])
                                        <div class="sp-actions"><button class="btn btn-primary" type="submit">حفظ {{ $vp->name }}</button></div>
                                    </form>
                                </details>
                            @endif
                        </article>
                    @empty
                        <div class="sp-empty"><i class="fi fi-rr-box" aria-hidden="true"></i>مفيش باقات تجار لسه. ضيف أول باقة من تحت.</div>
                    @endforelse
                </div>
            </div>
            @if($canManage)
                <details class="sp-disclose" style="border-top:1px solid var(--sp-line)" @if($vendorPackages->isEmpty()) open @endif>
                    <summary><span>إضافة باقة تجار جديدة<small>هتظهر للتجار فورًا لو خليتها متاحة.</small></span></summary>
                    <form method="post" action="{{ route('admin.vendors.packages.store') }}" class="sp-body">
                        @csrf
                        @include('admin-views.customer.partials._vendor-package-fields', ['vp' => null])
                        <div class="sp-actions"><button class="btn btn-primary" type="submit">إضافة الباقة</button></div>
                    </form>
                </details>
            @endif
        </section>

        <section class="sp-surface" id="extra-ads" aria-labelledby="extra-ads-title" style="scroll-margin-top:100px">
            <header>
                <div><h2 id="extra-ads-title">المساحات الإعلانية الإضافية</h2><p>لو التاجر خلّص منتجات باقته، يقدر يشتري مساحات زيادة بالسعر ده. المساحة بتفضل لحد ما اشتراكه الحالي يخلص.</p></div>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.vendors.extra-ads.index') }}">مراجعة المشتريات @if($extraAdsPending)<span class="sp-badge is-warn ms-1">{{ $extraAdsPending }} مستنية</span>@endif</a>
            </header>
            @if($canManage)
                <form method="post" action="{{ route('admin.vendors.extra-ads.settings') }}" class="sp-body">
                    @csrf
                    <div class="sp-fields">
                        <label class="sp-field">سعر المساحة الواحدة
                            <span class="sp-unit"><input type="number" step="0.01" min="0.01" max="999999999.99" name="unit_price" class="form-control" value="{{ $extraAds['unit_price'] }}" required><span aria-hidden="true">ج.م</span></span>
                            <small>السعر نهائي، ومنفصل عن سعر الباقة وعن إعلانات الموقع.</small>
                        </label>
                        <label class="sp-field">أقصى عدد يشتريه التاجر في الاشتراك
                            <span class="sp-unit"><input type="number" min="1" max="10000" name="max_slots" class="form-control" value="{{ $extraAds['max_slots'] }}" required><span aria-hidden="true">مساحة</span></span>
                        </label>
                    </div>
                    <div class="sp-actions">
                        <label class="sp-chip"><input type="checkbox" name="enabled" value="1" @checked($extraAds['enabled'])>الشراء متاح للتجار</label>
                        <button class="btn btn-primary" type="submit">حفظ المساحات الإضافية</button>
                    </div>
                    <p class="sp-hint mt-2">التعديل بيسري على المشتريات الجديدة بس.</p>
                </form>
            @else
                <div class="sp-body"><p class="sp-hint">السعر الحالي {{ $money($extraAds['unit_price']) }} ج.م للمساحة، وأقصى {{ $extraAds['max_slots'] }} مساحة.</p></div>
            @endif
        </section>
    @endif
</div>
@endsection
