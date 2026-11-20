@php
    $checkoutAction = $purchaseState['next_action'] ?? null;
    $checkoutActionUrl = null;
    $checkoutActionLabel = null;
    if ($checkoutAction === 'choose_package') {
        $checkoutActionUrl = route('customer.subscription.index');
        $checkoutActionLabel = orderUiText('choose_package');
    } elseif ($checkoutAction === 'contact_support') {
        $checkoutActionUrl = route('account-tickets');
        $checkoutActionLabel = orderUiText('contact_support');
    }
@endphp
@if($checkoutActionUrl)<a class="{{ $actionClass ?? 'btn btn-outline-primary btn-sm' }}" href="{{ $checkoutActionUrl }}">{{ $checkoutActionLabel }}</a>@endif
