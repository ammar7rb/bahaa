                @php
                    // messages: conversation threads; orders: order alerts only; notifications: everything else.
                    $previewItems = $channel === 'messages'
                        ? $vendorInbox['threads']
                        : array_values(array_filter($vendorInbox['notifications'], fn ($item) => (($item['kind'] ?? '') === 'order_alert') === ($channel === 'orders')));
                @endphp
                @forelse(array_slice($previewItems, 0, 8) as $preview)
                    <a class="vendor-preview-row {{ ($preview['unread_count'] ?? ($preview['unread'] ?? false)) ? 'is-unread' : '' }}" href="{{ $preview['action_url'] ?? route('vendor.notifications') }}">
                        <span class="vendor-preview-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>$channel === 'messages' ? 'messages' : (($preview['kind'] ?? '') === 'order_alert' ? 'orders' : 'notifications')])</span>
                        <span class="vendor-preview-copy"><strong>{{ $preview['title'] }}</strong><span>{{ \Illuminate\Support\Str::limit($preview['body'], 85) }}</span>@if(!empty($preview['order_reference']))<span>{{ translate('order_id') }}: <bdi>{{ $preview['order_reference'] }}</bdi></span>@endif<time>{{ $preview['created_at'] ? \Carbon\Carbon::parse($preview['created_at'])->diffForHumans() : '' }}</time></span>
                        @if(($preview['unread_count'] ?? 0) > 0)<span class="vendor-count is-green">+{{ $preview['unread_count'] }}</span>@endif
                    </a>
                @empty
                    <div class="vendor-popover-empty">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>$channel === 'orders' ? 'orders' : $channel])<p>{{ $channel === 'orders' ? 'لا توجد طلبات جديدة.' : translate($channel === 'messages' ? 'vendor_no_conversations' : 'vendor_no_notifications') }}</p></div>
                @endforelse
