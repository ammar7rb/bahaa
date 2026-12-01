@if((float)$totalTax['item_tax'] > 0)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 fs-16" data-checkout-product-tax><div class="opacity-75">{{ orderUiText('customer.product_tax') }}</div><div class="fw-semibold">{{ webCurrencyConverter((float)$totalTax['item_tax']) }}</div></div>
@endif
