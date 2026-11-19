@extends('layouts.admin.app')

@section('title', translate('Withdraw information View'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <img width="20" src="{{dynamicAsset(path: 'public/assets/back-end/img/withdraw-icon.png')}}" alt="">
                {{translate('withdraw')}}
            </h2>
        </div>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-body text-start">
                        <div class="text-capitalize d-flex align-items-center justify-content-between gap-2 border-bottom pb-2 mb-4">
                            <h3 class="text-capitalize">
                                {{translate('vendor_withdraw_information')}} <bdi>{{ $withdrawRequest->transaction_number }}</bdi>
                            </h3>
                            <i class="fi fi-rr-wallet fs-3"></i>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-2 mb-md-0">
                                <div class="d-flex gap-1 flex-wrap">
                                    <h5 class="text-capitalize">{{translate('amount').':'.' '}}</h5>
                                    <h5>
                                        {{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: $withdrawRequest->amount), currencyCode: getCurrencyCode(type: 'default')) }}
                                    </h5>
                                </div>
                                <div class="d-flex gap-1 flex-wrap">
                                    <h5 class="mb-0">{{translate('request_time').':'.' '}} </h5>
                                    <div class="fs-12">{{$withdrawRequest->created_at}}</div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-2 mb-md-0">
                                <div class="d-flex gap-1">
                                    <div class="text-dark">{{translate('note').':'.' '}}</div>
                                    <div>{{$withdrawRequest->transaction_note}}</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                @if ($withdrawRequest->approved == 0)
                                    <div class="d-flex flex-wrap gap-2 justify-content-md-end">
                                        @if(!$withdrawRequest->reviewed_at)
                                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#withdrawApproveModal">اعتماد الطلب</button>
                                        @endif
                                        @if(($withdrawRequest->source_bucket ?: 'available') !== 'operating' || $withdrawRequest->reviewed_at)
                                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#withdrawPayModal">تم التحويل</button>
                                        @endif
                                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#withdrawRejectModal">رفض الطلب</button>
                                    </div>
                                    @if($withdrawRequest->reviewed_at)
                                        <p class="text-muted fs-12 mt-2 mb-0 text-md-end">تم الاعتماد {{ $withdrawRequest->reviewed_at }} · موعد أقصى للتحويل {{ $withdrawRequest->payout_due_at }}</p>
                                    @endif
                                @else
                                    <div class="text-center float-end">
                                        <label class="badge badge-{{$withdrawRequest?->approved == 1 ? 'success' : 'danger'}} text-bg-{{$withdrawRequest?->approved == 1 ? 'success' : 'danger'}}">
                                            {{ $withdrawRequest?->approved == 1 ? 'تم التحويل' : 'مرفوض' }}
                                        </label>
                                        @if($withdrawRequest->payout_reference)
                                            <div class="fs-12 mt-1">مرجع التحويل: <bdi>{{ $withdrawRequest->payout_reference }}</bdi></div>
                                        @endif
                                        @if($withdrawRequest->has_payout_proof)
                                            <a class="btn btn-sm btn-outline-primary mt-2" target="_blank" rel="noopener" href="{{ route('admin.vendors.withdraw_proof', $withdrawRequest->id) }}">عرض إثبات التحويل</a>
                                        @endif
                                    </div>
                                @endif
                                @if($errors->any())
                                    <div class="alert alert-danger mt-2 mb-0">{{ $errors->first() }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @php
                $sellerId = (int) $withdrawRequest->seller_id;
                $ledgerSummary = app(\App\Services\SellerLedgerService::class)->summary($sellerId);
                $debtView = app(\App\Services\VendorDebtService::class)->presentation($sellerId);
                $usd = fn ($v) => setCurrencySymbol(amount: usdToDefaultCurrency(amount: (float) ($v ?? 0)), currencyCode: getCurrencyCode(type: 'default'));
                $debtKinds = ['cancellation_penalty' => 'رسوم إلغاء طلب بعد القبول', 'extra_ad' => 'مساحة إعلانية إضافية', 'administrative' => 'مديونية إدارية'];
            @endphp
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-body text-start">
                        <div class="d-flex align-items-center justify-content-between gap-2 border-bottom pb-2 mb-3">
                            <h3 class="mb-0">إجمالي حساب التاجر ومستحقاته</h3>
                            <i class="fi fi-rr-chart-pie fs-3"></i>
                        </div>
                        <div class="row g-3">
                            @foreach([
                                ['رصيد المبيعات المتاح للسحب', $ledgerSummary['available'] ?? 0],
                                ['مبيعات معلقة لم تستحق بعد', $ledgerSummary['pending'] ?? 0],
                                ['رصيد المدفوعات', $ledgerSummary['operating'] ?? 0],
                                ['طلبات سحب قيد التنفيذ', $ledgerSummary['pending_withdraw'] ?? 0],
                                ['إجمالي ما تم تحويله', $ledgerSummary['withdrawn'] ?? 0],
                            ] as [$label, $value])
                                <div class="col-sm-6 col-lg">
                                    <div class="border rounded p-3 h-100">
                                        <div class="text-muted fs-12">{{ $label }}</div>
                                        <div class="h4 mb-0 mt-1">{{ $usd($value) }}</div>
                                    </div>
                                </div>
                            @endforeach
                            <div class="col-sm-6 col-lg">
                                <div class="border border-danger rounded p-3 h-100">
                                    <div class="text-danger fs-12">إجمالي المديونيات المستحقة</div>
                                    <div class="h4 mb-0 mt-1 text-danger">{{ number_format((float) $debtView['outstanding_debt'], 2) }} ج.م</div>
                                </div>
                            </div>
                        </div>
                        @if(!empty($debtView['charges']))
                            <div class="table-responsive mt-3">
                                <table class="table table-sm align-middle mb-0">
                                    <thead><tr><th>المرجع</th><th>النوع</th><th>القيمة</th><th>المتبقي</th><th>التاريخ</th></tr></thead>
                                    <tbody>
                                    @foreach($debtView['charges'] as $charge)
                                        <tr>
                                            <td><bdi>{{ $charge['reference'] }}</bdi></td>
                                            <td>{{ $debtKinds[$charge['kind']] ?? $charge['kind'] }}</td>
                                            <td>{{ number_format((float) $charge['amount'], 2) }}</td>
                                            <td class="{{ (float) $charge['outstanding'] > 0 ? 'text-danger fw-semibold' : 'text-success' }}">{{ number_format((float) $charge['outstanding'], 2) }}</td>
                                            <td class="fs-12">{{ $charge['assessed_at'] }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            @if($withdrawalMethod)
                @php($withdrawalMethod = is_array($withdrawalMethod) ? $withdrawalMethod : (is_object($withdrawalMethod) ? (array) $withdrawalMethod : json_decode($withdrawalMethod, true)))
                <div class="col-md-4 mb-3">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="text-capitalize d-flex align-items-center justify-content-between gap-2 border-bottom pb-3 mb-4">
                                <h3 class="h3 mb-0">{{ $withdrawalMethod['method_name'].' '.' '.translate('info')}} </h3>
                                <i class="fi fi-rr-usd-circle fs-5"></i>
                            </div>
                            <div class="mt-2">
                                @foreach($withdrawalMethod as $key => $method)
                                    <div class="d-flex gap-1 align-items-center flex-wrap">
                                        <h5>{{ ucwords(str_replace('_',' ',$key)).' '.':' }}</h5>
                                        <h5>{{ $method }}</h5>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="col-md-4 mb-3">
                    <div class="card h-100">
                        <div class="card-body text-start">
                            <div class="text-capitalize d-flex align-items-center justify-content-between gap-2 border-bottom pb-3 mb-4">
                                <h3 class="h3 mb-0">{{translate('my_bank_info')}} </h3>
                                <i class="fi fi-rr-usd-circle fs-5"></i>
                            </div>

                            <div class="mt-2">
                                <div class="d-flex gap-1 align-items-center flex-wrap">
                                    <h5>{{translate('bank_name').' '.':'.' '}}</h5>
                                    <h5>{{$withdrawRequest?->seller->bank_name ?? translate('no_data_found')}}</h5>
                                </div>
                                <div class="d-flex gap-1 align-items-center flex-wrap">
                                    <h5>{{translate('branch').' '.':'.' '}}</h5>
                                    <h5>{{$withdrawRequest?->seller->branch ?? translate('no_data_found')}}</h5>
                                </div>
                                <div class="d-flex gap-1 align-items-center flex-wrap">
                                    <h5>{{translate('holder_name').' '.':'.' '}}</h5>
                                    <h5>{{$withdrawRequest?->seller->holder_name ?? translate('no_data_found')}}</h5>
                                </div>
                                <div class="d-flex gap-1 align-items-center flex-wrap">
                                    <h5>{{translate('account_no').' '.':'.' '}} </h5>
                                    <h5>{{$withdrawRequest?->seller->account_no ?? translate('no_data_found')}}</h5>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            @if($withdrawRequest->seller->shop)
                <div class="col-md-4 mb-3">
                    <div class="card h-100">
                        <div class="card-body text-start">

                            <div class="text-capitalize d-flex align-items-center justify-content-between gap-2 border-bottom pb-3 mb-4">
                                <h3 class="h3 mb-0">{{translate('shop_info')}} </h3>
                                <i class="fi fi-rr-shop fs-5"></i>
                            </div>

                            <div class="d-flex gap-1 align-items-center flex-wrap">
                                <h5>{{translate('vendor').' '.':'.' '}} </h5>
                                <h5>{{$withdrawRequest->seller->shop->name}}</h5>
                            </div>
                            <div class="d-flex gap-1 align-items-center flex-wrap">
                                <h5>{{translate('phone').' '.':'.' '}}</h5>
                                <h5>{{$withdrawRequest->seller->shop->contact}}</h5>
                            </div>
                            <div class="d-flex gap-1 align-items-center flex-wrap">
                                <h5>{{translate('address').' '.':'.' '}}</h5>
                                <h5>{{$withdrawRequest->seller->shop->address}}</h5>
                            </div>

                        </div>
                    </div>
                </div>
            @endif

            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-body text-start">
                        <div class="text-capitalize d-flex align-items-center justify-content-between gap-2 border-bottom pb-3 mb-4">
                            <h3 class="h3 mb-0">{{translate('vendor_info')}} </h3>
                            <i class="fi fi-sr-user fs-5"></i>
                        </div>
                        <div class="d-flex gap-1 align-items-center flex-wrap">
                            <h5>{{translate('name').' '.':'}}</h5>
                            <h5>{{$withdrawRequest->seller->f_name.' '.$withdrawRequest->seller->l_name}}</h5>
                        </div>
                        <div class="d-flex gap-1 align-items-center flex-wrap">
                            <h5>{{translate('email').' '.':'}}</h5>
                            <h5>{{$withdrawRequest->seller->email}}</h5>
                        </div>
                        <div class="d-flex gap-1 align-items-center flex-wrap">
                            <h5>{{translate('phone').' '.':'}}</h5>
                            <h5>{{$withdrawRequest->seller->phone}}</h5>
                        </div>
                    </div>
                </div>
            </div>


            @foreach([
                'withdrawApproveModal' => ['approve', 'اعتماد طلب السحب', 'سيصل للتاجر إشعار بأن الطلب معتمد وجارٍ التحويل.'],
                'withdrawPayModal' => ['pay', 'تسجيل التحويل', 'سيتم خصم المبلغ نهائيًا وإبلاغ التاجر بإتمام التحويل. المرجع وصورة التحويل اختياريان.'],
                'withdrawRejectModal' => ['reject', 'رفض طلب السحب', 'سيعود المبلغ كاملًا إلى رصيد التاجر ويصله إشعار بالرفض والسبب.'],
            ] as $modalId => [$decision, $modalTitle, $modalHint])
                <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h3 class="modal-title">{{ $modalTitle }}</h3>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <form action="{{ route('admin.vendors.withdraw_status', [$withdrawRequest['id']]) }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <input type="hidden" name="decision" value="{{ $decision }}">
                                <div class="modal-body">
                                    <p class="text-muted">{{ $modalHint }}</p>
                                    <p class="fw-semibold">المبلغ: {{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: $withdrawRequest->amount), currencyCode: getCurrencyCode(type: 'default')) }}</p>
                                    @if($decision === 'pay')
                                        <div class="form-group mb-3">
                                            @php($referenceRequired = ($withdrawRequest->source_bucket ?: 'available') === 'operating')
                                            <label class="form-label">مرجع التحويل {{ $referenceRequired ? '(مطلوب لاسترداد رصيد المدفوعات)' : '(اختياري)' }}</label>
                                            <input type="text" name="reference" maxlength="191" class="form-control" @required($referenceRequired)>
                                        </div>
                                        <div class="form-group mb-3">
                                            <label class="form-label">صورة إثبات التحويل (اختياري)</label>
                                            <input type="file" name="payout_proof" accept="image/jpeg,image/png,image/webp,application/pdf" class="form-control">
                                        </div>
                                    @endif
                                    <div class="form-group">
                                        <label class="form-label">{{ $decision === 'reject' ? 'سبب الرفض (مطلوب)' : 'ملاحظة (اختياري)' }}</label>
                                        <textarea class="form-control" name="note" maxlength="1000" @if($decision === 'reject') required @endif></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
                                    <button type="submit" class="btn {{ $decision === 'reject' ? 'btn-danger' : 'btn-primary' }}">تأكيد</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection
