@extends('layouts.admin.app')
@section('title', 'اشتر الآن وادفع لاحقًا')
@section('content')
<div class="content container-fluid" dir="rtl">
    @include('admin-views.product.partials._management-nav')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h2 mb-0"><i class="fi fi-rr-credit-card me-2" aria-hidden="true"></i> منتجات الائتمان — اشتر الآن وادفع لاحقًا</h1><div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ route('admin.products.credit-requests') }}">طلبات الائتمان</a><a class="btn btn-primary" href="{{ route('admin.products.add', ['credit' => 1]) }}">إضافة منتج ائتمان</a></div></div>
    <p class="text-muted">أي منتج يُضاف من هنا بزر «إضافة منتج ائتمان» يظهر تلقائيًا في صفحة «اشتر الآن وادفع لاحقًا» للعملاء.</p>
    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    <form method="get" class="d-flex gap-2 mb-3"><input name="q" class="form-control" aria-label="بحث عن منتج" placeholder="بحث عن منتج" value="{{ request('q') }}"><button class="btn btn-outline-primary">بحث</button></form>
    <section class="mb-4"><h2 class="h4">منتجات الائتمان</h2><p class="text-muted">المنتجات المعروضة في صفحة اشتر الآن وادفع لاحقًا. لإدراج منتج من منتجات الشركة افتح «منتجات الشركة» وعدّل المنتج وفعّل خانة الائتمان.</p>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>الصورة</th><th>المنتج</th><th>الرمز</th><th>الظهور للعملاء</th><th>الإجراءات</th></tr></thead><tbody>
    @forelse($creditProducts as $product)
        <tr><td><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="48" height="48" class="rounded" style="object-fit:cover"></td><td>{{ $product->name }}</td><td><bdi dir="ltr">{{ $product->public_code ?: '—' }}</bdi></td><td>{{ (int)$product->status === 1 && (int)$product->request_status === 1 ? 'ظاهر في الصفحة' : 'غير ظاهر (المنتج غير مفعّل أو غير معتمد)' }}</td><td><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary btn-sm" href="{{ route('admin.products.update', $product->id) }}">تحرير</a><form method="post" action="{{ route('admin.products.credit-listings.toggle', $product->id) }}" onsubmit="return confirm('تأكيد إزالة المنتج من صفحة الائتمان؟')">@csrf<input type="hidden" name="enabled" value="0"><button class="btn btn-sm btn-outline-danger">إزالة من الصفحة</button></form></div></td></tr>
    @empty<tr><td colspan="5" class="text-center text-muted py-5">لا توجد منتجات ائتمان بعد. استخدم «إضافة منتج ائتمان».</td></tr>@endforelse
    </tbody></table></div></div><div class="mt-3" dir="ltr">{{ $creditProducts->links() }}</div></section>
</div>
@endsection
