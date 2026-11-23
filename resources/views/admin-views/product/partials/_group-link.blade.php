{{-- Link a vendor product to a group (the same product at several vendors) while reviewing it, so the order
     reassignment page can route its orders to the other vendors of the group. --}}
@php($groupContext = app(\App\Services\ProductGroupService::class)->reviewContext((int) $product->id, (int) $product->user_id, (string) ($product->getRawOriginal('name') ?? $product->name)))
@if($groupContext['ready'])
<section class="spr-group mt-3" dir="rtl" aria-labelledby="spr-group-title">
    <h4 id="spr-group-title" class="spr-subtitle"><i class="fi fi-rr-layers" aria-hidden="true"></i> مجموعة المنتج <small class="text-muted fw-normal">نفس المنتج عند تجار مختلفين</small></h4>
    @if($errors->has('group'))<div class="alert alert-danger py-2" role="alert">{{ $errors->first('group') }}</div>@endif

    @if($groupContext['group'])
        <div class="spr-group-current">
            <span>المنتج ضمن مجموعة <a class="fw-bold" href="{{ route('admin.products.groups.show', $groupContext['group']->id) }}" target="_blank" rel="noopener">«{{ $groupContext['group']->name }}»</a> · {{ $groupContext['group']->members }} تجار</span>
            <form method="post" action="{{ route('admin.products.groups.remove', $groupContext['group']->id) }}" data-confirm-title="إخراج من المجموعة" data-confirm-message="المنتج هيظهر بشكل مستقل، ومش هيتعرض كبديل في إعادة توجيه الطلبات. متأكد؟" data-confirm-ok="إخراج">
                @csrf<input type="hidden" name="return" value="back"><input type="hidden" name="product_id" value="{{ $product->id }}">
                <button class="btn btn-sm btn-outline-secondary">إخراج من المجموعة</button>
            </form>
        </div>
    @else
        <p class="small text-muted mb-2">ربط المنتج بمجموعة بيخلّي الإدارة تقدر تحوّل طلباته لأي تاجر تاني في نفس المجموعة من صفحة إعادة توجيه المنتج.</p>
        <div class="spr-group-grid">
            @if($groupContext['suggested']->isNotEmpty() || $groupContext['groups']->isNotEmpty())
            <form method="post" action="" class="spr-group-box" data-group-add data-confirm-title="إضافة للمجموعة" data-confirm-message="هيتضاف المنتج للمجموعة المختارة. متأكد؟" data-confirm-ok="إضافة">
                @csrf<input type="hidden" name="product_id" value="{{ $product->id }}">
                <label class="form-label fw-semibold" for="spr-group-select">إضافة لمجموعة موجودة</label>
                <select id="spr-group-select" class="form-control" required onchange="this.form.action = this.value">
                    <option value="">اختر مجموعة</option>
                    @if($groupContext['suggested']->isNotEmpty())
                        <optgroup label="مقترحة: نفس اسم المنتج">
                            @foreach($groupContext['suggested'] as $group)<option value="{{ route('admin.products.groups.add', $group->id) }}">{{ $group->name }} · {{ $group->members }} تجار</option>@endforeach
                        </optgroup>
                    @endif
                    @if($groupContext['groups']->isNotEmpty())
                        <optgroup label="كل المجموعات">
                            @foreach($groupContext['groups'] as $group)<option value="{{ route('admin.products.groups.add', $group->id) }}">{{ $group->name }} · {{ $group->members }} تجار</option>@endforeach
                        </optgroup>
                    @endif
                </select>
                <button class="btn btn-outline-primary btn-sm mt-2">إضافة للمجموعة</button>
            </form>
            @endif

            <form method="post" action="{{ route('admin.products.groups.store') }}" class="spr-group-box" data-confirm-title="مجموعة جديدة" data-confirm-message="هيتربط المنتج ده مع المنتجات المختارة في مجموعة واحدة. متأكد؟" data-confirm-ok="إنشاء">
                @csrf<input type="hidden" name="return" value="back"><input type="hidden" name="product_ids[]" value="{{ $product->id }}">
                <label class="form-label fw-semibold" for="spr-group-name">مجموعة جديدة مع تجار تانيين</label>
                <input id="spr-group-name" class="form-control" name="name" value="{{ old('name', $product->getRawOriginal('name') ?? $product->name) }}" maxlength="255" required>
                @if($groupContext['similar']->isNotEmpty())
                    <span class="small text-muted d-block mt-2">نفس المنتج عند تجار تانيين (اختار واحد أو أكتر):</span>
                    <ul class="spr-group-similar">
                        @foreach($groupContext['similar'] as $similar)
                            <li><label><input type="checkbox" name="product_ids[]" value="{{ $similar->id }}">
                                <a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $similar->id]) }}" target="_blank" rel="noopener">{{ $similar->name }}</a>
                                <small class="text-muted">· {{ $similar->shop_name ?? 'تاجر #'.$similar->user_id }} · {{ webCurrencyConverter((float) $similar->unit_price) }}</small></label></li>
                        @endforeach
                    </ul>
                @else
                    <span class="small text-muted d-block mt-2">مفيش منتج بنفس الاسم عند تاجر تاني لسه.</span>
                @endif
                <label class="form-label small mt-2" for="spr-group-extra">أو رقم منتج تاجر تاني (#)</label>
                <input id="spr-group-extra" class="form-control form-control-sm" type="number" min="1" name="product_ids[]" placeholder="مثال: 78">
                <button class="btn btn-primary btn-sm mt-2">إنشاء المجموعة</button>
            </form>
        </div>
    @endif
</section>
<style>
.spr-group-current{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:10px 14px;border-radius:12px;background:rgba(22,163,74,.08)}
.spr-group-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
.spr-group-box{padding:12px 14px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:12px}
.spr-group-similar{list-style:none;margin:6px 0 0;padding:0;max-height:220px;overflow:auto}
.spr-group-similar li{padding:4px 0;border-bottom:1px solid var(--bs-border-color,#eef2f7)}
.spr-group-similar label{display:flex;flex-wrap:wrap;gap:6px;align-items:baseline;cursor:pointer}
</style>
@endif
