@extends('layouts.admin.app')
@section('title', $group->name)
@section('content')
<div class="content container-fluid" dir="rtl">
    <a href="{{ route('admin.products.groups.index') }}">← المنتج الواحد عند أكثر من تاجر</a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 my-3">
        <div>
            <h1 class="h3 mb-1">{{ $group->name }}</h1>
            <p class="text-muted mb-0">الإعلان الظاهر للعملاء:
                @if($group->leader_product_id)<strong>المنتج #{{ $group->leader_product_id }}</strong> — {{ $group->leader_reason }}@else لا يوجد منتج منشور حاليًا @endif
                @if($group->admin_leader_product_id && $tiedTop->contains('product_id', (int) $group->admin_leader_product_id))<span class="badge bg-primary">اختيار الإدارة</span>@else<span class="badge bg-secondary">تلقائي: التاجر الأقدم ثم الباقة الأعلى</span>@endif
            </p>
        </div>
        <form method="post" action="{{ route('admin.products.groups.dissolve', $group->id) }}" onsubmit="return confirm('فك المجموعة؟ كل منتج سيظهر بشكل مستقل.');">@csrf<button class="btn btn-sm btn-outline-danger">فك المجموعة</button></form>
    </div>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @php $tiedTop = app(\App\Services\ProductGroupService::class)->tiedTop($members); @endphp
    @if($group->needs_admin_decision)
        <div class="alert alert-warning"><strong>مطلوب قرارك:</strong> أكتر من تاجر بنفس تاريخ الانضمام ونفس الباقة. اختار من الجدول مين يظهر إعلانه، أو وجّه الطلبات لأي تاجر تاني من صفحة الطلب.</div>
    @endif
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>الترتيب</th><th>التاجر</th><th>الباقة</th><th>تاريخ الانضمام</th><th>المنتج</th><th>السعر</th><th>المخزون</th><th>منتجاته المعروضة</th><th>الحالة</th><th></th></tr></thead><tbody>
        @foreach($members as $member)
            @php($isLeader = (int) $group->leader_product_id === (int) $member->product_id)
            <tr class="{{ $isLeader ? 'table-success' : '' }}">
                <td>{{ $loop->iteration }}</td>
                <td><a href="{{ route('admin.vendors.view', $member->seller_id) }}" target="_blank" rel="noopener">{{ $member->shop_name ?: trim($member->f_name.' '.$member->l_name) }}</a><br><small class="text-muted">{{ \App\Services\AdministrativeReferenceService::format('seller', (int) $member->seller_id) }}</small></td>
                <td>@if($member->has_package){{ $member->package_name ?: 'باقة' }} <small class="text-muted">(أولوية {{ $member->package_priority }})</small>@else<span class="text-muted">بدون باقة</span>@endif</td>
                <td>{{ $member->joined_at ? \Carbon\Carbon::parse($member->joined_at)->format('Y/m/d') : '—' }}</td>
                <td><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $member->product_id]) }}" target="_blank" rel="noopener">#{{ $member->product_id }}</a></td>
                <td>{{ number_format((float) $member->unit_price, 2) }} ج.م</td>
                <td>{{ (int) $member->current_stock }}</td>
                <td>{{ $member->vendor_products }}</td>
                <td>@if($isLeader)<span class="badge bg-success">إعلانه ظاهر</span>@elseif(!$member->publishable)<span class="badge bg-light text-dark">غير منشور</span>@else<span class="badge bg-light text-dark">مخفي (نفس المنتج)</span>@endif</td>
                <td class="d-flex gap-1 flex-wrap">
                    {{-- The shown ad is automatic; the administration picks only between vendors tied on join day and package. --}}
                    @if(!$isLeader && $tiedTop->contains('product_id', (int) $member->product_id))
                        <form method="post" action="{{ route('admin.products.groups.leader', $group->id) }}">@csrf<input type="hidden" name="product_id" value="{{ $member->product_id }}"><button class="btn btn-sm btn-primary">اختياره للظهور</button></form>
                    @endif
                    <form method="post" action="{{ route('admin.products.groups.remove', $group->id) }}" onsubmit="return confirm('إخراج المنتج من المجموعة؟');">@csrf<input type="hidden" name="product_id" value="{{ $member->product_id }}"><button class="btn btn-sm btn-outline-secondary">إخراج</button></form>
                </td>
            </tr>
        @endforeach
        </tbody></table></div></div>
    <div class="d-flex flex-wrap gap-3 mt-3 align-items-end">

        <form method="post" action="{{ route('admin.products.groups.add', $group->id) }}" class="d-flex gap-2 align-items-end">@csrf
            <label>إضافة منتج تاجر آخر (رقم المنتج)<input class="form-control" type="number" min="1" name="product_id" required></label>
            <button class="btn btn-outline-primary">إضافة للمجموعة</button>
        </form>
    </div>
    <p class="text-muted mt-3 small">الطلبات تصل على الإعلان الظاهر. لتوجيه أي طلب لتاجر آخر في المجموعة: مركز الطلبات ← «اختيار التاجر» أو «تعيين لتاجر آخر»؛ تجار المجموعة يظهرون أولًا بعلامة «نفس مجموعة المنتج».</p>
</div>
@endsection
