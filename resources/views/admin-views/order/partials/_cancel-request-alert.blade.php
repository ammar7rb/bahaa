    @if($order->customer_cancel_request_status === 'pending')
        @php
            $cancelGroup = app(\App\Services\CustomerOrderGroupService::class)->siblings($order, ['details', 'seller.shop']);
            $cancelLead = $cancelGroup->first() ?? $order;
        @endphp
        <section class="alert alert-warning mx-3 my-3 admin-cancel-request" aria-labelledby="admin-cancel-request-title">
            <h3 class="fs-16 fw-bold mb-1" id="admin-cancel-request-title">العميل طلب إلغاء الطلب #{{ $cancelLead->id }} بالكامل</h3>
            <p class="mb-2">الموافقة تلغي كل منتجات الطلب{{ $cancelGroup->count() > 1 ? ' في كل الشحنات ('.$cancelGroup->count().')' : '' }} مرة واحدة.</p>
            @if($errors->has('order'))<div class="alert alert-danger py-2" role="alert">{{ $errors->first('order') }}</div>@endif
            <div class="table-responsive mb-3">
                <table class="table table-sm bg-white mb-0">
                    <thead><tr><th>المنتج</th><th>الكمية</th><th>الشحنة</th><th>التاجر</th><th>الحالة</th></tr></thead>
                    <tbody>
                    @foreach($cancelGroup as $part)
                        @foreach($part->details as $line)
                            @php $lineProduct = json_decode($line->product_details ?? '{}', true) ?: []; @endphp
                            <tr>
                                <td>{{ $lineProduct['name'] ?? ('#'.$line->product_id) }}</td>
                                <td>{{ $line->qty }}</td>
                                <td><a href="{{ route('admin.orders.details', $part->id) }}">#{{ $part->id }}</a></td>
                                <td>{{ $part->seller_is === 'admin' ? translate('inhouse') : ($part->seller?->shop?->name ?? '—') }}</td>
                                <td>{{ translate($part->order_status) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap gap-3 align-items-end">
                <form method="post" action="{{ route('admin.orders.approve-cancellation', $order->id) }}" data-confirm-title="إلغاء الطلب" data-confirm-message="هيتلغي الطلب #{{ $cancelLead->id }} بكل منتجاته. متأكد؟" data-confirm-ok="إلغاء الطلب" data-confirm-danger="1">
                    @csrf
                    <button class="btn btn-danger" type="submit">الموافقة وإلغاء الطلب بالكامل</button>
                </form>
                <form method="post" action="{{ route('admin.orders.reject-cancellation', $order->id) }}" class="d-flex flex-wrap gap-2 align-items-end flex-grow-1">
                    @csrf
                    <div class="flex-grow-1">
                        <label for="cancel-reject-reason" class="form-label mb-1">سبب رفض الإلغاء</label>
                        <input class="form-control" id="cancel-reject-reason" name="reason" required maxlength="1000">
                    </div>
                    <button class="btn btn-outline-danger" type="submit">رفض طلب الإلغاء</button>
                </form>
            </div>
        </section>
    @endif
