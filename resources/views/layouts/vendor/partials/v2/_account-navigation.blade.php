@php
    // Each header channel: [count key, label, icon, "view all" route].
    // Orders have their own button; the notifications list leaves them out.
    $vendorChannels = [
        'messages' => ['messages', translate('administration_messages'), 'messages', route('vendor.messages')],
        'orders' => ['order_notifications', 'طلبات', 'orders', route('vendor.orders.list', ['status' => 'all'])],
        'notifications' => ['general_notifications', translate('notifications'), 'notifications', route('vendor.notifications')],
    ];
@endphp
<nav class="vendor-global-links" aria-label="{{ translate('vendor_navigation') }}">
    @foreach($vendorChannels as $channel => [$countKey, $channelLabel, $channelIcon, $channelUrl])
        @php($channelCount = (int) ($vendorInboxCounts[$countKey] ?? 0))
        <div class="v2-dropdown vendor-inbox-dropdown is-{{ $channel }}">
            <button class="vendor-inbox-trigger" type="button" data-v2-dropdown-toggle aria-expanded="false" aria-controls="vendor-popover-{{ $channel }}" aria-label="{{ $channelLabel }}">
                @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>$channelIcon])<span class="vendor-inbox-label">{{ $channelLabel }}</span><span class="vendor-count {{ $channel === 'messages' ? 'is-green' : '' }}" data-inbox-count="{{ $countKey }}" {{ $channelCount ? '' : 'hidden' }}>{{ $channelCount }}</span>
            </button>
            <div class="v2-dropdown-menu vendor-inbox-popover" id="vendor-popover-{{ $channel }}" data-count-key="{{ $countKey }}">
                <div class="vendor-popover-heading"><strong>{{ $channelLabel }}</strong><span class="vendor-popover-total" data-unread-label="{{ translate('vendor_unread') }}">{{ $channelCount }} {{ translate('vendor_unread') }}</span></div>
                <div class="vendor-popover-list">
                @include('layouts.vendor.partials.v2._inbox-previews')
                </div>
                <a class="vendor-popover-footer" href="{{ $channelUrl }}">{{ translate('vendor_view_all') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow'])</a>
            </div>
        </div>
    @endforeach
    <a class="vendor-add-product" href="{{ route('vendor.products.add') }}">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'add'])<span>{{ translate('add_product') }}</span></a>
</nav>
<span hidden id="vendor-inbox-counts-url" data-url="{{ route('vendor.inbox.counts') }}"></span>
