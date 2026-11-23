@extends('layouts.admin.app')

@section('title', 'مركز الطلبات')
@push('css_or_js')
<link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/orders-workspace.css') }}">
@endpush

@section('content')
@php
    $queues = \App\Support\OrderCenterFilters::OPTIONS;
    $stageLabels = ['awaiting_admin' => 'بانتظار مراجعة الإدارة', 'sent_to_vendor' => 'مرسل للتاجر', 'overdue' => 'معلق', 'completed' => 'مكتمل', 'stopped' => 'ملغي'];
    $stageTone = ['awaiting_admin' => 'info', 'sent_to_vendor' => 'warn', 'overdue' => 'bad', 'completed' => 'good', 'stopped' => 'bad', 'active' => 'info'];
    $stopLabels = ['rejected' => 'رفضه التاجر', 'canceled' => 'ملغي', 'returned' => 'مرتجع', 'failed' => 'تعذّر التسليم'];
    // The extra column follows the selected filter; everything else stays the same.
    $extra = [
        'sent_to_vendor' => 'المنتجات والتجار', 'accepted' => 'قرار التجار',
        'overdue' => 'قرار التجار', 'canceled' => 'مين ألغى', 'completed' => 'تاريخ الاكتمال',
    ][$queue] ?? 'التجار';
    // Which product states make a row "full" or "partial" for the selected filter.
    $scope = ['sent_to_vendor' => [['sent_to_vendor'], 'إرسال'], 'accepted' => [['accepted'], 'قبول'],
        'overdue' => [['overdue'], 'تعليق'], 'canceled' => [['canceled', 'rejected'], 'إلغاء']][$queue] ?? null;
@endphp
<div class="content container-fluid orders-workspace oc-page" dir="rtl">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div><h1 class="page-header-title mb-1">{{ $queues[$queue][0] ?? 'مركز الطلبات' }}</h1><p class="text-muted mb-0">كل صف طلب عميل واحد بكل منتجاته، حتى لو اتجهز من أكثر من تاجر.</p></div>
    </div>

    @if($errors->has('order'))<div class="alert alert-danger" role="alert">{{ $errors->first('order') }}</div>@endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif

    <nav class="oc-tabs" aria-label="فلاتر الطلبات">
        @foreach($queues as $key => [$label, $icon])
            <a href="{{ route('admin.orders.center', array_filter(['queue' => $key, 'q' => request('q'), 'seller_id' => request('seller_id'), 'from' => request('from'), 'to' => request('to')])) }}" @class(['oc-tab', 'is-active' => $queue === $key]) @if($queue === $key) aria-current="page" @endif>
                <i class="fi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span><b>{{ $counts[$key] ?? 0 }}</b>
            </a>
        @endforeach
    </nav>

    <form method="get" class="card card-body oc-filters mb-3">
        <input type="hidden" name="queue" value="{{ $queue }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label" for="oc-q">بحث</label><input id="oc-q" name="q" value="{{ request('q') }}" class="form-control" placeholder="رقم الطلب، المنتج، العميل أو التاجر"></div>
            <div class="col-md-2"><label class="form-label" for="oc-seller">رقم التاجر</label><input id="oc-seller" name="seller_id" value="{{ request('seller_id') }}" type="number" min="1" class="form-control"></div>
            <div class="col-md-2"><label class="form-label" for="oc-from">من تاريخ</label><input id="oc-from" name="from" value="{{ request('from') }}" type="date" class="form-control"></div>
            <div class="col-md-2"><label class="form-label" for="oc-to">إلى تاريخ</label><input id="oc-to" name="to" value="{{ request('to') }}" type="date" class="form-control"></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1">بحث</button><a class="btn btn-outline-secondary" href="{{ route('admin.orders.center', ['queue' => $queue]) }}">مسح</a></div>
        </div>
    </form>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">الطلبات</h2><span class="badge bg-primary">{{ $orders->total() }} طلب</span></div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 oc-table">
            <thead><tr><th>الطلب</th><th>المنتجات</th><th>العميل</th><th>{{ $extra }}</th><th>الإجمالي والدفع</th><th>الحالة</th><th class="text-center">فتح</th></tr></thead>
            <tbody>
            @forelse($orders as $row)
                @php
                    $lead = $row->lead;
                    $customer = $lead->customer;
                    $stageLabel = $row->stage === 'active' ? orderUiLabel('states', $row->order_status) : ($row->stage === 'stopped' ? ($stopLabels[$row->stop_reason] ?? 'متوقف') : $stageLabels[$row->stage]);
                    $url = route('admin.orders.details', $lead->id);
                @endphp
                <tr>
                    <td>
                        <a class="fw-bold" href="{{ $url }}">#{{ $lead->id }}</a>
                        <div class="small text-muted"><bdi>{{ $lead->created_at?->format('Y-m-d H:i') }}</bdi></div>
                        <div class="oc-tags">
                            @if($row->vendors->count() > 1)<span class="co-tag is-info">مجمّع · {{ $row->vendors->count() }} تجار</span>@endif
                            @if($row->guest)<span class="co-tag is-guest">زائر</span>@endif
                        </div>
                    </td>
                    <td>
                        <div class="oc-products">
                            @foreach($row->lines->take(3) as $line)
                                @php($name = $line->productAllStatus?->name ?? (json_decode($line->getRawOriginal('product_details') ?? '{}', true)['name'] ?? 'منتج #'.$line->product_id))
                                <div class="oc-product">
                                    <img src="{{ getStorageImages(path: $line->productAllStatus?->thumbnail_full_url, type: 'product') }}" alt="" width="36" height="36" loading="lazy">
                                    <span><span class="oc-product-name">{{ $name }}</span><small class="text-muted">@if($row->codes?->get($line->id))<bdi class="oc-code">{{ $row->codes->get($line->id) }}</bdi> · @endif× {{ $line->qty }}</small></span>
                                </div>
                            @endforeach
                            @if($row->lines->count() > 3)<small class="text-muted">و{{ $row->lines->count() - 3 }} منتجات أخرى</small>@endif
                        </div>
                    </td>
                    <td>
                        @if($customer)
                            <div class="fw-semibold">{{ trim($customer->f_name.' '.$customer->l_name) ?: 'عميل #'.$customer->id }}</div>
                            <small class="text-muted"><bdi>{{ $customer->phone }}</bdi></small>
                        @else
                            <span class="text-muted">زائر</span>
                        @endif
                    </td>
                    <td>
                        @if($scope)
                            @php($hits = $row->decisions->filter(fn ($d) => in_array($d->state, $scope[0], true))->count())
                            @php($total = $row->decisions->count())
                            @if($total > 1)
                                <span class="co-tag {{ $hits === $total ? 'is-info' : 'is-warn' }} mb-1">{{ $scope[1] }} {{ $hits === $total ? 'كلي' : 'جزئي · '.$hits.' من '.$total }}</span>
                            @endif
                            @if($queue === 'sent_to_vendor' && $row->due)<div class="small text-muted mb-1">آخر موعد لرد التاجر <bdi>{{ $row->due->format('Y-m-d H:i') }}</bdi></div>@endif
                            <ul class="oc-decisions">
                                @foreach($row->decisions as $decision)
                                    <li class="{{ in_array($decision->state, $scope[0], true) ? 'is-hit' : '' }}">
                                        <span class="oc-decision-name">@if($decision->code ?? null)<bdi class="oc-code">{{ $decision->code }}</bdi> @endif{{ $decision->name }}</span>
                                        <small>
                                            @if($decision->vendor_id)<a href="{{ route('admin.vendors.view', ['id' => $decision->vendor_id]) }}">{{ $decision->vendor }}</a>@else{{ $decision->vendor }}@endif
                                            · <b class="oc-state is-{{ $decision->state }}">{{ $decision->label }}</b>
                                        </small>
                                        @if($queue !== 'canceled' && ($decision->can_reassign || $decision->can_cancel))
                                            <span class="oc-actions">
                                                @if($decision->can_reassign)<a href="{{ route('admin.orders.reassignment.show', $decision->id) }}">تعيين لتاجر آخر</a>@endif
                                                @if($decision->can_cancel)
                                                    <form method="post" action="{{ route('admin.orders.cancel-part', $decision->part_id) }}" data-confirm-title="إلغاء المنتج"
                                                        data-confirm-message="{{ $decision->part_lines > 1 ? 'هيتلغي جزء التاجر ده كله ('.$decision->part_lines.' منتجات) من الطلب.' : 'هيتلغي المنتج ده من الطلب.' }} الجزء المدفوع هيظهر في رد المبلغ للعميل. متأكد؟" data-confirm-ok="إلغاء">
                                                        @csrf
                                                        <button type="submit" class="oc-link-danger">إلغاء</button>
                                                    </form>
                                                @endif
                                            </span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @elseif($queue === 'completed')
                            <bdi>{{ $row->completed_at ? \Carbon\Carbon::parse($row->completed_at)->format('Y-m-d') : '—' }}</bdi>
                        @else
                            @forelse($row->vendors as $vendor)
                                <div><a href="{{ route('admin.vendors.view', ['id' => $vendor->id]) }}">{{ $vendor->shop?->name ?? 'تاجر #'.$vendor->id }}</a></div>
                            @empty
                                <span class="text-muted">{{ translate('inhouse') }}</span>
                            @endforelse
                        @endif
                    </td>
                    <td>
                        <div class="fw-bold"><bdi>{{ webCurrencyConverter($row->total) }}</bdi></div>
                        <small class="text-muted d-block">شامل شحن <bdi>{{ webCurrencyConverter($row->shipping) }}</bdi></small>
                        @if($row->paid)<span class="co-tag is-good">مدفوع</span>@elseif($row->payment_rejected)<span class="co-tag is-bad">الإثبات مرفوض</span>@else<span class="co-tag is-warn">الدفع قيد المراجعة</span>@endif
                    </td>
                    <td><span class="co-tag is-{{ $stageTone[$row->stage] ?? 'info' }}">{{ $stageLabel }}</span></td>
                    <td class="text-center">
                        <a class="oc-open" href="{{ $url }}" title="{{ $row->stage === 'awaiting_admin' ? 'مراجعة وإرسال' : 'فتح الطلب' }}" aria-label="فتح الطلب {{ $lead->id }}"><i class="fi fi-rr-{{ $row->stage === 'awaiting_admin' ? 'paper-plane' : 'eye' }}" aria-hidden="true"></i></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center p-5 text-muted">لا توجد طلبات في هذه القائمة.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="card-footer">{{ $orders->links() }}</div>
    </div>
    @include('admin-views.order.partials._order-services')
</div>
@endsection

@push('css_or_js')
<style>
.oc-page .oc-tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
.oc-page .oc-tab{display:inline-flex;align-items:center;gap:6px;min-height:38px;padding:0 12px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:50px;color:inherit;font-size:13px;font-weight:600;text-decoration:none}
.oc-page .oc-tab b{min-width:22px;padding:0 6px;border-radius:50px;background:rgba(100,116,139,.16);font-size:11px;text-align:center}
.oc-page .oc-tab:hover{border-color:#2563eb;color:#2563eb}
.oc-page .oc-tab.is-active{background:#2563eb;border-color:#2563eb;color:#fff}
.oc-page .oc-tab.is-active b{background:rgba(255,255,255,.25)}
.oc-page .oc-table th{font-size:12px;font-weight:700;white-space:nowrap}
.oc-page .oc-table td{font-size:13px;vertical-align:top}
.oc-page .oc-tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
.oc-page .oc-products{display:flex;flex-direction:column;gap:6px;min-width:200px}
.oc-page .oc-product{display:flex;align-items:center;gap:8px}
.oc-page .oc-product img{width:36px;height:36px;object-fit:contain;border-radius:8px;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff;flex-shrink:0}
.oc-page .oc-product>span{display:flex;flex-direction:column;min-width:0}
.oc-page .oc-product-name{font-weight:600;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}
.oc-page .oc-open{display:inline-grid;place-items:center;width:36px;height:36px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;color:inherit}
.oc-page .oc-open:hover{border-color:#2563eb;color:#2563eb}
.oc-page .oc-decisions{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px;min-width:220px}
.oc-page .oc-decisions li{display:flex;flex-direction:column;gap:1px;padding-inline-start:8px;border-inline-start:3px solid var(--bs-border-color,#e3eaf4)}
.oc-page .oc-decisions li.is-hit{border-inline-start-color:#2563eb}
.oc-page .oc-decision-name{font-weight:600;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}
.oc-page .oc-code{font-family:ui-monospace,Consolas,monospace;font-weight:700;color:#2563eb;direction:ltr;unicode-bidi:isolate}
.oc-page .oc-decisions small{color:var(--bs-secondary-color,#5b6b80)}
.oc-page .oc-state.is-accepted,.oc-page .oc-state.is-completed{color:#16a34a}
.oc-page .oc-state.is-overdue{color:#b98500}
.oc-page .oc-state.is-canceled,.oc-page .oc-state.is-rejected{color:#dc2626}
.oc-page .oc-actions{display:flex;flex-wrap:wrap;gap:10px;font-size:12px;font-weight:600}
.oc-page .oc-actions form{margin:0}
.oc-page .oc-link-danger{border:0;background:none;padding:0;color:#dc2626;font-weight:600;cursor:pointer}
.oc-page .oc-link-danger:hover{text-decoration:underline}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);color:inherit;white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-warn{background:rgba(234,179,8,.16);color:#b98500}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}.co-tag.is-info{background:rgba(37,99,235,.14);color:#3b82f6}.co-tag.is-guest{background:rgba(234,179,8,.16);color:#b98500}
</style>
@endpush
