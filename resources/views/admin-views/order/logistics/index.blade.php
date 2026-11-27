@extends('layouts.admin.app')

@section('title', 'تتبع طلبات الشحن')

@section('content')
<?php
    $steps = array_keys($statuses);
    $realLabels = $statuses + ['canceled' => 'ملغي', 'returned' => 'مرتجع', 'failed' => 'تعذّر التسليم'];
    $tabs = ['' => ['كل الطلبات', $counts['all']]];
    foreach ($statuses as $value => $label) $tabs[$value] = [$label, $counts[$value]];
    $tabs['closed'] = ['ملغي / مرتجع', $counts['closed']];
    $activeTab = (string) request('status');
?>
<div class="content container-fluid shipment-board" dir="rtl">
    <header class="sb-head">
        <div>
            <h2 class="h1 mb-1">تتبع طلبات الشحن</h2>
            <p class="text-muted mb-0">حالة كل طلب، واللي العميل شايفه، وتقدر تغيّرها ويوصله إشعار.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('admin.orders.list', ['all']) }}">{{ translate('all_Orders') }}</a>
    </header>

    <nav class="sb-tabs" aria-label="تصفية حسب الحالة الظاهرة للعميل">
        @foreach($tabs as $value => [$label, $total])
            <a href="{{ route('admin.orders.logistics.index', array_filter(['status' => $value, 'q' => request('q'), 'forced' => request('forced')])) }}"
               @class(['sb-tab', 'is-active' => $activeTab === (string) $value]) @if($activeTab === (string) $value) aria-current="page" @endif>
                <span>{{ $label }}</span><strong>{{ $total }}</strong>
            </a>
        @endforeach
    </nav>

    <form class="sb-filters" method="get" action="{{ route('admin.orders.logistics.index') }}">
        @if($activeTab !== '')<input type="hidden" name="status" value="{{ $activeTab }}">@endif
        <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="رقم الطلب، اسم العميل أو موبايله، رقم الشحنة" aria-label="بحث في الشحنات">
        <label class="sb-check"><input type="checkbox" name="forced" value="1" @checked(request()->boolean('forced'))> المثبتة يدويًا بس ({{ $forcedCount }})</label>
        <button class="btn btn-primary" type="submit">بحث</button>
        @if(request('q') || request('forced'))<a class="btn btn-outline-secondary" href="{{ route('admin.orders.logistics.index', array_filter(['status' => $activeTab])) }}">مسح</a>@endif
    </form>

    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="sb-table" role="table" aria-label="طلبات الشحن">
        <div class="sb-row sb-row--head" role="row">
            <span role="columnheader">الطلب والعميل</span>
            <span role="columnheader">المنتجات والتنفيذ الفعلي</span>
            <span role="columnheader">العميل شايف</span>
            <span role="columnheader">تغيير الحالة</span>
        </div>
        @forelse($shipments as $shipment)
            <?php
                $lead = $shipment->lead;
                $shown = $shipment->shownStatus;
                $position = array_search($shown, $steps, true);
                $customerName = trim(($lead->customer?->f_name ?? '').' '.($lead->customer?->l_name ?? '')) ?: 'زائر';
            ?>
            <div class="sb-row" role="row">
                <div role="cell" class="sb-order">
                    <a href="{{ route('admin.orders.details', $lead->id) }}">طلب <bdi dir="ltr">#{{ $lead->id }}</bdi></a>
                    <time datetime="{{ $lead->created_at?->toIso8601String() }}">{{ $lead->created_at?->format('Y/m/d · H:i') }}</time>
                    <strong>{{ $customerName }}</strong>
                    @if($lead->customer?->phone)<bdi dir="ltr">{{ $lead->customer->phone }}</bdi>@endif
                </div>
                <ul role="cell" class="sb-parts">
                    @foreach($shipment->parts as $part)
                        <?php
                            $real = $shipment->realStatuses[(int) $part->id] ?? $part->order_status;
                            $names = $part->details->map(fn ($line) => data_get(json_decode($line->getRawOriginal('product_details') ?: '{}', true), 'name', 'منتج'));
                        ?>
                        <li>
                            <div>
                                <span class="sb-products" title="{{ $names->implode('، ') }}">{{ $names->take(2)->implode('، ') ?: 'منتجات الطلب' }}@if($names->count() > 2) و{{ $names->count() - 2 }} غيرها@endif</span>
                                <small>{{ $part->seller_is === 'seller' ? ($part->seller?->shop?->name ?: trim(($part->seller?->f_name ?? '').' '.($part->seller?->l_name ?? '')) ?: 'تاجر') : 'سيجما' }} · <a href="{{ route('admin.orders.details', $part->id) }}"><bdi dir="ltr">#{{ $part->id }}</bdi></a></small>
                            </div>
                            <span class="sb-chip sb-chip--{{ $real }}">{{ $realLabels[$real] ?? $real }}</span>
                        </li>
                    @endforeach
                </ul>
                <div role="cell" class="sb-shown">
                    <span class="sb-badge sb-chip--{{ $shown }}">{{ $realLabels[$shown] ?? $shown }}</span>
                    @if($position !== false)
                        <ol class="sb-steps" aria-hidden="true">@foreach($steps as $index => $step)<li @class(['is-done' => $index <= $position])></li>@endforeach</ol>
                    @endif
                    @if($shipment->isForced)
                        <small class="sb-forced">مثبتة يدويًا · {{ \Illuminate\Support\Carbon::parse($shipment->forcedAt)->format('m/d H:i') }}</small>
                    @else
                        <small>تلقائي حسب التنفيذ</small>
                    @endif
                </div>
                <div role="cell">
                    @if($shipment->canChange)
                        <form class="sb-change" method="post" action="{{ route('admin.orders.logistics.customer-status', $lead->id) }}" data-order="{{ $lead->id }}">
                            @csrf
                            <select class="form-control" name="status" required aria-label="الحالة الجديدة للطلب {{ $lead->id }}">
                                <option value="">اختر الحالة</option>
                                @foreach($statuses as $value => $label)
                                    <option value="{{ $value }}" @disabled($value === $shown)>{{ $label }}</option>
                                @endforeach
                                @if($shipment->isForced)<option value="auto">رجّعها تلقائية حسب التنفيذ</option>@endif
                            </select>
                            <button class="btn btn-primary" type="submit">تحديث وإشعار</button>
                            <input class="form-control sb-note" name="note" maxlength="1000" placeholder="ملاحظة داخلية (اختياري)" aria-label="ملاحظة داخلية">
                        </form>
                    @else
                        <p class="sb-closed">الطلب اتقفل، مفيش تغيير للحالة.</p>
                    @endif
                </div>
            </div>
        @empty
            <div class="sb-empty">مفيش طلبات مطابقة.</div>
        @endforelse
    </div>
    @if($shipments->hasPages())<div class="mt-3">{{ $shipments->links() }}</div>@endif

    <p class="sb-help">التغيير من هنا بيغيّر اللي العميل شايفه بس، من غير أي تأثير على تنفيذ التاجر أو المخزون أو الحسابات. الحالة المثبتة بتفضل لحد ما ترجّعها تلقائية، أو لحد ما الطلب يتسلّم أو يتلغى فعليًا.</p>
</div>
@endsection

@push('css_or_js')
<style>
.shipment-board .sb-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}
.shipment-board .sb-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.shipment-board .sb-tab{display:flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid var(--v2-border,#dbe4f0);border-radius:50px;background:var(--v2-surface,#fff);color:var(--v2-fg,#33475f);font-weight:600;text-decoration:none}
.shipment-board .sb-tab strong{min-width:26px;padding:1px 7px;border-radius:50px;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#172942);text-align:center;font-size:12px}
.shipment-board .sb-tab:hover{border-color:var(--v2-primary,#1a428a)}
.shipment-board .sb-tab.is-active{background:var(--v2-primary,#1a428a);border-color:var(--v2-primary,#1a428a);color:#fff}
.shipment-board .sb-tab.is-active strong{background:var(--v2-surface,#fff);color:var(--v2-primary,#1a428a)}
.shipment-board .sb-filters{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:14px}
.shipment-board .sb-filters input[type=search]{flex:1 1 280px;max-width:460px}
.shipment-board .sb-check{display:flex;align-items:center;gap:6px;margin:0;font-weight:600;color:var(--v2-fg,#33475f)}
.shipment-board .sb-table{border:1px solid var(--v2-border,#dbe4f0);border-radius:16px;background:var(--v2-surface,#fff);overflow:hidden}
.shipment-board .sb-row{display:grid;grid-template-columns:minmax(140px,1fr) minmax(220px,2fr) minmax(150px,1fr) minmax(250px,1.5fr);gap:18px;align-items:center;padding:16px 18px;border-top:1px solid var(--v2-border,#dbe4f0)}
.shipment-board .sb-row:not(.sb-row--head):hover{background:var(--v2-primary-softer,#fafcff)}
.shipment-board .sb-row--head{border-top:0;padding-block:12px;background:var(--v2-primary-soft,#eef3fb);font-weight:700;color:var(--v2-fg,#172942)}
.shipment-board .sb-order,.shipment-board .sb-shown{display:flex;flex-direction:column;align-items:flex-start;gap:4px;min-width:0}
.shipment-board .sb-order>a{font-size:16px;font-weight:800;color:var(--v2-fg,#172942)}
.shipment-board .sb-order time,.shipment-board small{font-size:12px;color:var(--v2-fg-dim,#5a6b82)}
.shipment-board .sb-order bdi{color:var(--v2-fg,#33475f)}
.shipment-board .sb-parts{list-style:none;margin:0;padding:0;display:grid;gap:10px;min-width:0}
.shipment-board .sb-parts li{display:flex;justify-content:space-between;align-items:center;gap:10px}
.shipment-board .sb-parts li>div{display:flex;flex-direction:column;min-width:0}
.shipment-board .sb-products{font-weight:600;color:var(--v2-fg,#172942);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.shipment-board .sb-chip,.shipment-board .sb-badge{flex:none;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#33475f);white-space:nowrap}
.shipment-board .sb-badge{padding:6px 14px;font-size:14px}
.shipment-board .sb-chip--pending{background:#fff3dd;color:#7a4b00}
.shipment-board .sb-chip--confirmed{background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a)}
.shipment-board .sb-chip--processing{background:#ece9fd;color:#4a36a8}
.shipment-board .sb-chip--out_for_delivery{background:#ddf2f8;color:#075e75}
.shipment-board .sb-chip--delivered{background:#e1f4e8;color:#14603a}
.shipment-board .sb-chip--canceled,.shipment-board .sb-chip--failed,.shipment-board .sb-chip--returned{background:#fdeceb;color:#a4231a}
.shipment-board .sb-steps{display:flex;gap:4px;list-style:none;margin:2px 0;padding:0;width:100%;max-width:150px}
.shipment-board .sb-steps li{flex:1;height:5px;border-radius:5px;background:var(--v2-border,#dbe4f0)}
.shipment-board .sb-steps li.is-done{background:var(--v2-primary,#1a428a)}
.shipment-board .sb-forced{font-weight:700;color:#8a5300!important}
.shipment-board .sb-change{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;margin:0}
.shipment-board .sb-change .btn{white-space:nowrap}
.shipment-board .sb-note{grid-column:1/-1;height:34px;font-size:13px}
.shipment-board .sb-closed{margin:0;color:var(--v2-fg-dim,#5a6b82);font-size:13px}
.shipment-board .sb-empty{padding:48px;text-align:center;color:var(--v2-fg-dim,#5a6b82)}
.shipment-board .sb-help{margin:12px 4px 0;font-size:13px;color:var(--v2-fg-dim,#5a6b82)}
@media(max-width:1199px){.shipment-board .sb-row{grid-template-columns:1fr 1fr}.shipment-board .sb-row--head{display:none}.shipment-board .sb-row:nth-child(2){border-top:0}}
@media(max-width:700px){.shipment-board .sb-row{grid-template-columns:1fr}.shipment-board .sb-parts li{flex-wrap:wrap}}
</style>
@endpush

@push('script')
<script>
    document.querySelectorAll('.shipment-board .sb-change').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === '1') return;
            event.preventDefault();
            var option = form.querySelector('select').selectedOptions[0];
            var text = option.value === 'auto'
                ? 'الطلب #' + form.dataset.order + ' هيرجع يمشي على حالة التنفيذ الفعلية، والعميل هيوصله إشعار.'
                : 'العميل هيشوف الطلب #' + form.dataset.order + ' بحالة «' + option.text.trim() + '» وهيوصله إشعار.';
            var send = function () {
                form.dataset.confirmed = '1';
                form.querySelector('button').disabled = true;
                form.submit();
            };
            if (!window.Swal) { if (window.confirm(text)) send(); return; }
            Swal.fire({title: 'تأكيد تغيير الحالة', text: text, icon: 'question', showCancelButton: true,
                confirmButtonText: 'تأكيد', cancelButtonText: 'إلغاء'})
                .then(function (result) { if (result.isConfirmed || result.value) send(); });
        });
    });
</script>
@endpush
