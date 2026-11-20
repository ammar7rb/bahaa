@extends('layouts.admin.app')
@section('title', translate('inbox_title'))
@section('content')
<div class="admin-dashboard">
 <div class="admin-page-heading"><h1>{{ translate('inbox_title') }}</h1><p>{{ orderUiText('inbox_window', ['days'=>\App\Services\AdminNotificationInbox::WINDOW_DAYS, 'count'=>$items->total()]) }}</p></div>
 <form method="get" action="{{ route('admin.workspace.notifications') }}" class="admin-inbox-filter"><label for="notification-category">{{ translate('inbox_filter') }}</label><select id="notification-category" name="category" class="form-control"><option value="">{{ translate('all') }}</option>@foreach(array_keys(\App\Services\AdminNotificationInbox::CHANNELS) as $channel)<option value="{{ $channel }}" @selected($category === $channel)>{{ translate('inbox_channel_'.$channel) }}</option>@endforeach @foreach(\App\Services\AdminNotificationInbox::CATEGORIES as $filter)<option value="{{ $filter }}" @selected($category === $filter)>{{ translate('inbox_'.$filter) }}</option>@endforeach</select><button class="btn btn-primary">{{ translate('filter') }}</button></form>
 <p data-inbox-status role="status" hidden></p>
 <div class="card">
 @forelse($items as $item)
 <div class="admin-notification-row">
 @include('layouts.admin.partials.v2._notification-item', ['item'=>$item, 'kind'=>'inbox'])
 <button type="button" class="btn btn-sm btn-outline-primary" data-notice-toggle="{{ $item['key'] }}" data-unread="{{ $item['unread'] ? '0' : '1' }}">{{ translate($item['unread'] ? 'inbox_mark_read' : 'inbox_mark_unread') }}</button>
 </div>
 @empty
 <p class="admin-empty">{{ translate('inbox_empty') }}</p>
 @endforelse
 </div>
 {{ $items->links() }}
</div>
@endsection
