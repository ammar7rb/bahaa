@extends('layouts.admin.app')
@section('title', 'المنتج الواحد عند أكثر من تاجر')
@section('content')
<div class="content container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">المنتج الواحد عند أكثر من تاجر</h1>
            <p class="text-muted mb-0">اربط المنتجات المتطابقة في مجموعة. يظهر للعملاء إعلان واحد فقط: صاحب الباقة الأعلى، ثم الأقدم انضمامًا، وعند التعادل تختار الإدارة. وتقدر توجّه أي طلب لأي تاجر في المجموعة.</p>
        </div>
    </div>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if(!$ready)
        <div class="alert alert-warning">يلزم تشغيل تحديث قاعدة البيانات (migration مجموعات المنتجات) لتفعيل هذه الشاشة.</div>
    @else
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link {{ $tab !== 'suggestions' ? 'active' : '' }}" href="{{ route('admin.products.groups.index') }}">المجموعات</a></li>
        <li class="nav-item"><a class="nav-link {{ $tab === 'suggestions' ? 'active' : '' }}" href="{{ route('admin.products.groups.index', ['tab' => 'suggestions']) }}">اقتراحات الربط</a></li>
    </ul>

    @if($tab === 'suggestions')
        <p class="text-muted">منتجات من تجار مختلفين بنفس الاسم أو نفس رمز المنتج ولم تُربط بعد. التشابه اقتراح فقط: افتح المنتجات وتأكد أنها نفس المنتج قبل الربط.</p>
        @forelse($suggestions as $suggestion)
            <form method="post" action="{{ route('admin.products.groups.store') }}" class="card mb-3">@csrf
                <div class="card-header d-flex flex-wrap justify-content-between gap-2 align-items-center">
                    <strong>{{ \Illuminate\Support\Str::limit(strip_tags($suggestion['name']), 90) }}</strong>
                    <span class="badge bg-info text-dark">{{ $suggestion['match'] }} · {{ $suggestion['products']->count() }} منتجات</span>
                </div>
                <div class="table-responsive"><table class="table mb-0"><thead><tr><th>ربط</th><th>المنتج</th><th>التاجر</th><th>السعر</th></tr></thead><tbody>
                    {{-- A group holds one product per vendor: only the first product of each vendor starts checked. --}}
                    @php($groupSellers = [])
                    @foreach($suggestion['products'] as $product)
                        @php($sameSeller = in_array((int) $product->user_id, $groupSellers, true))
                        @php($groupSellers[] = (int) $product->user_id)
                        <tr @if($sameSeller) class="text-muted" @endif><td><input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(!$sameSeller) aria-label="ربط المنتج {{ $product->id }}">@if($sameSeller)<small class="d-block">نفس التاجر</small>@endif</td>
                            <td><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $product->id]) }}" target="_blank" rel="noopener">#{{ $product->id }} — {{ \Illuminate\Support\Str::limit(strip_tags($product->name), 60) }}</a></td>
                            <td>{{ \App\Services\AdministrativeReferenceService::format('seller', (int) $product->user_id) }}</td><td>{{ number_format((float) $product->unit_price, 2) }} ج.م</td></tr>
                    @endforeach
                </tbody></table></div>
                <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                    <label class="flex-grow-1">اسم المجموعة<input class="form-control" name="name" maxlength="255" value="{{ \Illuminate\Support\Str::limit(strip_tags($suggestion['name']), 120, '') }}" required></label>
                    <button class="btn btn-primary">تأكيد الربط في مجموعة</button>
                    @if(collect($groupSellers)->duplicates()->isNotEmpty())<p class="w-100 mb-0 small text-muted">المجموعة بتاخد منتج واحد بس من كل تاجر. اختار المنتج اللي يمثّل التاجر لو عنده أكتر من منتج.</p>@endif
                </div>
            </form>
        @empty
            <div class="alert alert-light border">لا توجد اقتراحات حاليًا.</div>
        @endforelse
    @else
        <form method="get" class="d-flex gap-2 mb-3"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="ابحث باسم المجموعة"><button class="btn btn-outline-primary">بحث</button></form>
        <div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
            <thead><tr><th>المجموعة</th><th>عدد التجار</th><th>الإعلان الظاهر</th><th>سبب الاختيار</th><th></th></tr></thead><tbody>
            @forelse($groups as $group)
                <tr>
                    <td><a class="fw-bold" href="{{ route('admin.products.groups.show', $group->id) }}">{{ \Illuminate\Support\Str::limit($group->name, 70) }}</a></td>
                    <td>{{ $group->members_count }}</td>
                    <td>@if($group->leader_product_id)#{{ $group->leader_product_id }} · M{{ $group->leader_seller_id }}@else — @endif</td>
                    <td>@if($group->needs_admin_decision)<span class="badge bg-warning text-dark">مطلوب قرار الإدارة</span>@else{{ $group->leader_reason }}@endif</td>
                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.products.groups.show', $group->id) }}">إدارة</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center p-4">لا توجد مجموعات بعد. ابدأ من «اقتراحات الربط».</td></tr>
            @endforelse
            </tbody></table></div></div>
        <div class="mt-3">{{ $groups->links() }}</div>
    @endif
    @endif
</div>
@endsection
