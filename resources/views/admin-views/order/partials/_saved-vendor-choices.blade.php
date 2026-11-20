@if($order->admin_order_review_status !== 'approved')
    <?php $pendingVendorChoices = app(\App\Services\OrderItemReassignmentService::class)->savedChoices($order); ?>
    @if($pendingVendorChoices->isNotEmpty())
        <div class="alert alert-info" dir="rtl">
            <strong>اختيار الإدارة للتاجر قبل الإرسال</strong>
            <ul class="mb-0">
                @foreach($pendingVendorChoices as $choice)
                    <li>بند #{{ $choice->order_detail_id }} · {{ data_get($choice->snapshot, 'seller_name') }} · المنتج #{{ data_get($choice->snapshot, 'target_product_id') }}</li>
                @endforeach
            </ul>
        </div>
    @endif
@endif
