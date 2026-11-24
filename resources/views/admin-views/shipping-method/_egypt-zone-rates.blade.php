@php
    $activeRates = $egyptZoneRates->where('status', true)->count();
    $sigmaModes = ['x3' => '<bdi dir="ltr">3×</bdi>', 'x5' => '<bdi dir="ltr">5×</bdi>', 'manual' => 'يدوي'];
    $normalDays = getWebConfig(name: 'shipping_promise_normal_min_days') ?? 10;
    $sigmaDays = getWebConfig(name: 'shipping_promise_sigma_min_days') ?? 6;
@endphp

<div class="sp-head">
    <div>
        <h1>أسعار الشحن</h1>
        <p>سعر الشحن العادي لكل محافظة، وسعر سيجما (الشحن السريع) محسوب منه بالطريقة اللي تختارها: 3 أضعاف، 5 أضعاف، أو سعر تكتبه بنفسك.</p>
    </div>
    <div class="sp-facts">
        <span class="sp-fact is-ok"><strong>{{ $activeRates }}</strong> منطقة شغّالة</span>
        <span class="sp-fact"><strong>{{ $normalDays }}</strong> يوم للعادي</span>
        <span class="sp-fact"><strong>{{ $sigmaDays }}</strong> يوم لسيجما</span>
    </div>
</div>

@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<section class="sp-surface" aria-labelledby="zone-rates-title">
    <header>
        <div>
            <h2 id="zone-rates-title">جدول الأسعار</h2>
            <p>غيّر أي رقم في الجدول، وبعدين اضغط «حفظ التغييرات» مرة واحدة تحت.</p>
        </div>
        <label class="m-0" style="min-width:220px">
            <span class="visually-hidden">ابحث عن محافظة</span>
            <input type="search" class="form-control" placeholder="ابحث عن محافظة أو منطقة" data-rate-filter>
        </label>
    </header>

    <form method="post" action="{{ route('admin.business-settings.shipping-method.egypt-zone-rates.bulk-update') }}" id="zone-rates-bulk" data-rates-form>
        @csrf
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead>
                <tr>
                    <th>المكان</th>
                    <th>الشحن العادي</th>
                    <th>طريقة حساب سيجما</th>
                    <th>سعر سيجما</th>
                    <th>متاح للعميل</th>
                    <th><span class="visually-hidden">حذف</span></th>
                </tr>
                </thead>
                <tbody>
                @forelse($egyptZoneRates as $rate)
                    @php
                        $mode = $rate->sigmaPricing();
                        $normal = $rate->normal_cost !== null ? round(usdToDefaultCurrency($rate->normal_cost), 2) : 80;
                        $sigma = $rate->sigma_cost !== null ? round(usdToDefaultCurrency($rate->sigma_cost), 2) : $normal * 3;
                        $place = collect([$rate->district, $rate->area])->filter()->implode(' · ');
                    @endphp
                    <tr data-rate-row data-search="{{ $rate->governorate }} {{ $place }}" class="{{ $rate->status ? '' : 'is-off' }}">
                        <td style="min-width:170px">
                            <div class="sp-cell-title">{{ $rate->governorate ?: 'بدون محافظة' }}</div>
                            <div class="sp-cell-sub">{{ $place ?: 'المحافظة كلها' }}</div>
                        </td>
                        <td style="min-width:140px">
                            <label class="sp-unit m-0">
                                <span class="visually-hidden">سعر الشحن العادي لـ {{ $rate->governorate }}</span>
                                <input class="form-control" type="number" min="0" max="999999" step="0.01" name="rates[{{ $rate->id }}][normal_cost]" value="{{ $normal }}" data-normal required>
                                <span aria-hidden="true">ج.م</span>
                            </label>
                        </td>
                        <td>
                            <div class="sp-seg" role="radiogroup" aria-label="طريقة حساب سيجما لـ {{ $rate->governorate }}">
                                @foreach($sigmaModes as $value => $label)
                                    <label><input type="radio" name="rates[{{ $rate->id }}][sigma_pricing]" value="{{ $value }}" @checked($mode === $value) data-sigma-mode><span>{!! $label !!}</span></label>
                                @endforeach
                            </div>
                        </td>
                        <td style="min-width:140px">
                            <label class="sp-unit m-0">
                                <span class="visually-hidden">سعر سيجما لـ {{ $rate->governorate }}</span>
                                <input class="form-control" type="number" min="0" max="999999" step="0.01" name="rates[{{ $rate->id }}][sigma_cost]" value="{{ $sigma }}" data-sigma @readonly($mode !== 'manual')>
                                <span aria-hidden="true">ج.م</span>
                            </label>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <input type="hidden" name="rates[{{ $rate->id }}][normal_available]" value="0">
                                <label class="sp-chip"><input type="checkbox" name="rates[{{ $rate->id }}][normal_available]" value="1" @checked($rate->normal_available)>عادي</label>
                                <input type="hidden" name="rates[{{ $rate->id }}][sigma_available]" value="0">
                                <label class="sp-chip is-express"><input type="checkbox" name="rates[{{ $rate->id }}][sigma_available]" value="1" @checked($rate->sigma_available)>سيجما</label>
                                <input type="hidden" name="rates[{{ $rate->id }}][status]" value="0">
                                <label class="sp-chip"><input type="checkbox" name="rates[{{ $rate->id }}][status]" value="1" @checked($rate->status) data-rate-status>المنطقة شغّالة</label>
                            </div>
                        </td>
                        <td class="text-end">
                            <button type="submit" form="delete-rate-{{ $rate->id }}" class="btn btn-sm btn-outline-danger" title="حذف {{ $rate->governorate }}" aria-label="حذف {{ $rate->governorate }} {{ $place }}">
                                <i class="fi fi-rr-trash" aria-hidden="true"></i>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="sp-empty"><i class="fi fi-rr-truck-side" aria-hidden="true"></i>مفيش أسعار شحن لسه. ضيف أول محافظة من «إضافة منطقة» تحت.</td></tr>
                @endforelse
                <tr data-rate-empty hidden><td colspan="6" class="sp-empty">مفيش منطقة بالاسم ده.</td></tr>
                </tbody>
            </table>
        </div>
    </form>

    @foreach($egyptZoneRates as $rate)
        <form id="delete-rate-{{ $rate->id }}" method="post" action="{{ route('admin.business-settings.shipping-method.egypt-zone-rates.delete', $rate->id) }}" data-confirm="تحذف سعر {{ $rate->governorate }}{{ $rate->district ? ' - '.$rate->district : '' }}؟ العملاء في المنطقة دي مش هيلاقوا سعر شحن.">@csrf @method('DELETE')</form>
    @endforeach
</section>

<div class="row g-3 align-items-stretch">
    <div class="col-lg-7">
        <details class="sp-surface sp-disclose h-100 mb-0" @if($egyptZoneRates->isEmpty() || $errors->has('governorate')) open @endif>
            <summary><span>إضافة منطقة<small>محافظة جديدة، أو سعر مختلف لمدينة أو حي جوه محافظة.</small></span></summary>
            <form method="post" action="{{ route('admin.business-settings.shipping-method.egypt-zone-rates.store') }}" class="sp-body" data-rate-add>
                @csrf
                <div class="sp-fields">
                    <label class="sp-field">المحافظة
                        <select class="form-select" name="governorate" required>
                            <option value="" selected disabled>اختار</option>
                            @foreach(config('egypt.governorates', []) as $governorate)<option value="{{ $governorate }}" @selected(old('governorate') === $governorate)>{{ $governorate }}</option>@endforeach
                        </select>
                    </label>
                    <label class="sp-field">المدينة أو الحي <small>اختياري</small><input class="form-control" name="district" value="{{ old('district') }}"></label>
                    <label class="sp-field">المنطقة <small>اختياري</small><input class="form-control" name="area" value="{{ old('area') }}"></label>
                </div>
                <div class="sp-fields mt-3">
                    <label class="sp-field">الشحن العادي
                        <span class="sp-unit"><input class="form-control" type="number" min="0" step="0.01" name="normal_cost" value="{{ old('normal_cost', 80) }}" data-normal required><span aria-hidden="true">ج.م</span></span>
                    </label>
                    <div class="sp-field">طريقة حساب سيجما
                        <div class="sp-seg" role="radiogroup" aria-label="طريقة حساب سيجما">
                            @foreach($sigmaModes as $value => $label)
                                <label><input type="radio" name="sigma_pricing" value="{{ $value }}" @checked(old('sigma_pricing', 'x3') === $value) data-sigma-mode><span>{!! $label !!}</span></label>
                            @endforeach
                        </div>
                    </div>
                    <label class="sp-field">سعر سيجما
                        <span class="sp-unit"><input class="form-control" type="number" min="0" step="0.01" name="sigma_cost" value="{{ old('sigma_cost', 240) }}" data-sigma readonly><span aria-hidden="true">ج.م</span></span>
                    </label>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <label class="sp-chip"><input type="checkbox" name="normal_available" value="1" checked>عادي متاح</label>
                    <label class="sp-chip is-express"><input type="checkbox" name="sigma_available" value="1" checked>سيجما متاح</label>
                    <label class="sp-chip"><input type="checkbox" name="status" value="1" checked>المنطقة شغّالة</label>
                </div>
                <div class="sp-actions"><button class="btn btn-primary" type="submit">إضافة المنطقة</button></div>
            </form>
        </details>
    </div>
    <div class="col-lg-5">
        <section class="sp-surface h-100 mb-0">
            <header><div><h2>مدة التوصيل</h2><p>اللي العميل بيشوفه جنب السعر في الموقع والتطبيق.</p></div></header>
            <form method="post" action="{{ route('admin.business-settings.shipping-method.egypt-zone-rates.delivery-promises.update') }}" class="sp-body">
                @csrf
                <div class="sp-fields">
                    <label class="sp-field">العادي
                        <span class="sp-unit"><input class="form-control" type="number" min="1" max="60" name="normal_delivery_days" value="{{ $normalDays }}" required><span aria-hidden="true">يوم عمل</span></span>
                    </label>
                    <label class="sp-field">سيجما
                        <span class="sp-unit"><input class="form-control" type="number" min="1" max="60" name="sigma_delivery_days" value="{{ $sigmaDays }}" required><span aria-hidden="true">يوم عمل</span></span>
                    </label>
                </div>
                <p class="sp-hint mt-2">سيجما لازم تكون نفس مدة العادي أو أقل.</p>
                <div class="sp-actions"><button class="btn btn-primary" type="submit">حفظ مدة التوصيل</button></div>
            </form>
        </section>
    </div>
</div>

<div class="sp-savebar" data-savebar hidden>
    <div role="status" aria-live="polite">
        <span data-savebar-text>فيه تغييرات مش محفوظة</span>
        <button type="button" class="btn btn-light btn-sm" data-savebar-reset>تراجع</button>
        <button type="submit" form="zone-rates-bulk" class="btn btn-primary btn-sm">حفظ التغييرات</button>
    </div>
</div>

@push('script')
<script>
(function () {
    var page = document.getElementById('shipping-page');
    if (!page || page.dataset.ratesReady) return;
    page.dataset.ratesReady = '1';
    var multipliers = {x3: 3, x5: 5};

    // Keeps the Sigma price in step with the chosen rule inside one row or the add form.
    function syncSigma(scope) {
        var checked = scope.querySelector('[data-sigma-mode]:checked');
        var normal = scope.querySelector('[data-normal]');
        var sigma = scope.querySelector('[data-sigma]');
        if (!checked || !normal || !sigma) return;
        var mode = checked.value;
        sigma.readOnly = mode !== 'manual';
        if (mode !== 'manual') sigma.value = ((parseFloat(normal.value) || 0) * multipliers[mode]).toFixed(2).replace(/\.00$/, '');
    }
    function scopeOf(el) { return el.closest('[data-rate-row]') || el.closest('[data-rate-add]'); }

    var form = page.querySelector('[data-rates-form]');
    var bar = page.querySelector('[data-savebar]');
    var barText = page.querySelector('[data-savebar-text]');
    var initial = new Map();
    function snapshot(row) {
        return Array.from(row.querySelectorAll('input')).map(function (i) { return i.type === 'checkbox' || i.type === 'radio' ? i.checked : i.value; }).join('|');
    }
    page.querySelectorAll('[data-rate-row]').forEach(function (row) { initial.set(row, snapshot(row)); });
    function refreshDirty() {
        var count = 0;
        initial.forEach(function (value, row) {
            var dirty = snapshot(row) !== value;
            row.classList.toggle('is-dirty', dirty);
            var status = row.querySelector('[data-rate-status]');
            row.classList.toggle('is-off', status && !status.checked);
            if (dirty) count++;
        });
        bar.hidden = count === 0;
        barText.textContent = count === 1 ? 'تعديل في منطقة واحدة مش محفوظ' : 'تعديلات في ' + count + ' مناطق مش محفوظة';
    }

    page.addEventListener('input', function (e) {
        var scope = scopeOf(e.target);
        if (scope && (e.target.matches('[data-normal]') || e.target.matches('[data-sigma-mode]'))) syncSigma(scope);
        if (form && form.contains(e.target)) refreshDirty();
    });
    page.addEventListener('change', function (e) {
        var scope = scopeOf(e.target);
        if (scope && e.target.matches('[data-sigma-mode]')) {
            syncSigma(scope);
            if (e.target.value === 'manual') scope.querySelector('[data-sigma]').focus();
        }
        if (form && form.contains(e.target)) refreshDirty();
    });
    page.querySelector('[data-savebar-reset]').addEventListener('click', function () { form.reset(); page.querySelectorAll('[data-rate-row]').forEach(syncSigma); refreshDirty(); });

    var add = page.querySelector('[data-rate-add]');
    if (add) syncSigma(add);

    var filter = page.querySelector('[data-rate-filter]');
    if (filter) filter.addEventListener('input', function () {
        var term = filter.value.trim();
        var shown = 0;
        page.querySelectorAll('[data-rate-row]').forEach(function (row) {
            var match = !term || row.dataset.search.indexOf(term) !== -1;
            row.hidden = !match;
            if (match) shown++;
        });
        page.querySelector('[data-rate-empty]').hidden = shown !== 0;
    });

    page.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
    });
})();
</script>
@endpush
