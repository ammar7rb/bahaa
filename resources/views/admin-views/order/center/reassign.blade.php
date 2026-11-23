@extends('layouts.admin.app')

@section('title', 'إعادة تعيين منتج لتاجر')

@section('content')
@php($line = $workItem->line)
@php($order = $workItem->order)
<div class="content container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center mb-3">
        <div><h1 class="page-header-title mb-1">إعادة تعيين المنتج #{{ $line->id }}</h1><p class="text-muted mb-0">الطلب #{{ $order->id }} · {{ $order->order_group_id }} · التاجر الحالي: {{ $workItem->seller?->shop?->name ?? '#'.$workItem->seller_id }}</p></div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.orders.center') }}">مركز الطلبات</a>
    </div>
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="alert alert-info">{{ $workItem->status === 'awaiting_admin' ? 'سيُحفظ اختيار التاجر للمراجعة المالية قبل الإرسال.' : 'سيُحفظ مبلغ العميل داخل مجموعة الطلب نفسها. يتحول المنتج إلى طلب جديد ينتظر مراجعة الإدارة، ويُسجل النقل في سجل مستقل.' }}</div>
    <div class="alert alert-secondary">المنتج الأصلي: <a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $workItem->product_id]) }}" target="_blank" rel="noopener">فتح المنتج #{{ $workItem->product_id }} ومراجعة مواصفاته</a></div>
    <form method="get" class="card card-body mb-3"><label class="form-label">ابحث باسم المتجر أو رمز المنتج</label><div class="d-flex gap-2"><input class="form-control" name="q" value="{{ request('q') }}" maxlength="100"><button class="btn btn-outline-primary">بحث</button></div></form>
    <form method="post" action="{{ route('admin.orders.reassignment.store', $workItem->id) }}" class="card mb-3" id="reassign-form">@csrf
        <div class="card-header"><h4 class="mb-0">منتجات مقترحة للمراجعة</h4><p>تشابه الاسم والتصنيف لا يثبت التطابق. راجع مواصفات المنتج الأصلي والبديل قبل التأكيد.</p></div>
        <div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>اختيار</th><th>التاجر</th><th>المنتج</th><th>سعر التاجر الحالي</th><th>المتاح</th></tr></thead><tbody>
            @forelse($candidates as $candidate)
            <tr><td><input type="radio" name="target_product_id" value="{{ $candidate->id }}" @checked(old('target_product_id') == $candidate->id) required></td><td>{{ $candidate->seller?->shop?->name ?? '#'.$candidate->user_id }}@if($candidate->same_group)<br><span class="badge bg-success">نفس مجموعة المنتج</span>@endif</td><td><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $candidate->id]) }}" target="_blank" rel="noopener">{{ $candidate->name }}</a><div class="small text-muted">#{{ $candidate->id }} · {{ $candidate->code }}</div></td><td>{{ webCurrencyConverter($candidate->unit_price) }}</td><td>{{ $candidate->current_stock }}</td></tr>
            @empty<tr><td colspan="5" class="text-center p-4">لا يوجد تاجر آخر يملك المنتج بهذه المواصفات.</td></tr>@endforelse
        </tbody></table></div>
        <div class="card-body"><label class="form-label">سبب إعادة التعيين</label><textarea name="reason" class="form-control" rows="3" maxlength="2000" required>{{ old('reason') }}</textarea><label class="mt-3"><input type="checkbox" name="identity_confirmed" value="1" required> أؤكد أنني راجعت المنتج المختار وأنه مطابق للمنتج الأصلي.</label></div>
        <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" @disabled($candidates->isEmpty())>{{ $workItem->status === 'awaiting_admin' ? 'حفظ اختيار التاجر' : 'نقل المنتج للتاجر المختار' }}</button></div>
    </form>

    {{-- Any other vendor's catalogue, to check whether they sell something similar. --}}
    <section class="card" id="vendor-products" aria-labelledby="vendor-products-title">
        <div class="card-header d-block">
            <h4 class="mb-1" id="vendor-products-title">منتجات تاجر معيّن</h4>
            <p class="text-muted small mb-0">اختار تاجر وشوف كل منتجاته، عشان تعرف عنده منتج مشابه ولا لا.</p>
        </div>
        <form method="get" action="{{ route('admin.orders.reassignment.show', $workItem->id) }}#vendor-products" class="card-body border-bottom">
            @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
            <div class="row g-2 align-items-end">
                <div class="col-md-5"><label class="form-label" for="browse-seller">التاجر</label>
                    <select id="browse-seller" name="seller_id" class="form-control" onchange="this.form.submit()">
                        <option value="">اختار تاجر ({{ $vendors->count() }})</option>
                        @foreach($vendors as $vendor)<option value="{{ $vendor->id }}" @selected($browseSeller?->id === $vendor->id)>{{ $vendor->shop?->name }} · {{ \App\Services\AdministrativeReferenceService::format('seller', (int) $vendor->id) }}</option>@endforeach
                    </select></div>
                <div class="col-md-5"><label class="form-label" for="browse-product">بحث في منتجاته</label><input id="browse-product" class="form-control" name="product_q" value="{{ request('product_q') }}" maxlength="100" placeholder="اسم المنتج أو رمزه"></div>
                <div class="col-md-2"><button class="btn btn-outline-primary w-100">عرض المنتجات</button></div>
            </div>
        </form>
        @if($browseSeller)
            <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>اختيار</th><th>المنتج</th><th>التصنيف</th><th>سعر التاجر الحالي</th><th>المتاح</th><th>الحالة</th></tr></thead><tbody>
                @forelse($browseProducts as $product)
                    @php($eligible = in_array((int) $product->id, $candidateIds, true))
                    <tr>
                        <td>@if($eligible)<input type="radio" name="target_product_id" value="{{ $product->id }}" form="reassign-form" aria-label="اختيار {{ $product->name }}" @checked(old('target_product_id') == $product->id)>@else<span class="text-muted small" title="مش مطابق للمنتج الأصلي. اربطه بنفس مجموعة المنتج عشان تقدر تختاره.">—</span>@endif</td>
                        <td><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $product->id]) }}" target="_blank" rel="noopener">{{ $product->name }}</a><div class="small text-muted"><bdi dir="ltr">{{ $product->public_code ?: '#'.$product->id }}</bdi>@if($eligible) · <span class="text-success">مطابق ويمكن اختياره</span>@endif</div></td>
                        <td>{{ $product->category?->name ?? '—' }}</td>
                        <td>{{ webCurrencyConverter($product->unit_price) }}</td>
                        <td>{{ $product->current_stock }}</td>
                        <td>{{ (int) $product->status === 1 && (int) $product->request_status === 1 ? 'منشور' : 'غير منشور' }}</td>
                    </tr>
                @empty<tr><td colspan="6" class="text-center p-4 text-muted">مفيش منتجات عند التاجر ده مطابقة للبحث.</td></tr>@endforelse
            </tbody></table></div>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted">لقيت منتج مشابه ومش متاح للاختيار؟ اربطه بنفس مجموعة المنتج الأصلي من <a href="{{ route('admin.products.groups.index') }}" target="_blank" rel="noopener">مجموعات المنتجات</a>، ثم ارجع للصفحة دي. بعد الاختيار اكتب السبب واضغط زر الحفظ فوق.</small>
                {{ $browseProducts->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
