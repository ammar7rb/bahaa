@extends('layouts.front-end.app')
@section('title','الإشعارات')
@push('css_or_js')<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-communication.css') }}?v=20261125">@endpush
@section('content')
<main class="container customer-communication-page" dir="rtl"><div class="row g-4">
    @includeFirst(['theme-views.partials._profile-aside','web-views.partials._profile-aside'])
    <section class="col-lg-9"><header class="customer-communication-heading"><h1>الإشعارات</h1><p>تحديثات الإدارة المتعلقة بحسابك وطلباتك وباقتك.</p></header>
        <div class="customer-communication-list" data-communication-list="notifications">
        @forelse($notifications as $notice)<article class="customer-communication-item {{ !empty($notice['is_new']) ? 'is-new' : '' }}"><span class="customer-communication-icon" aria-hidden="true">@include('customer-subscription.icon',['name'=>'bell'])</span><div><h2>@if(!empty($notice['open_url']))<a href="{{ $notice['open_url'] }}">{{ $notice['title'] }}</a>@else{{ $notice['title'] }}@endif @if(!empty($notice['is_new']))<span class="customer-notice-new">جديد</span>@endif</h2><p>{{ $notice['description'] }}</p>
        @if(!empty($notice['actions']))<p class="customer-notice-actions">@foreach($notice['actions'] as $action)<a class="customer-notice-action is-{{ $action['style'] }}" href="{{ $action['url'] }}">{{ $action['label'] }}</a>@endforeach</p>
        @elseif(data_get($notice, 'target.type') === 'order')<p><a href="{{ $notice['url'] }}">{{ translate('order_details') }}</a></p>@endif
        @if($notice['created_at'])<time datetime="{{ $notice['created_at'] }}">{{ \Carbon\Carbon::parse($notice['created_at'])->format('Y/m/d · H:i') }}</time>@endif</div></article>
        @empty<div class="customer-communication-empty"><h2>لا توجد إشعارات حاليًا</h2><p>ستظهر هنا الإشعارات التي ترسلها الإدارة إليك.</p></div>@endforelse
        </div><nav class="mt-4" data-communication-pagination aria-label="صفحات الإشعارات">{{ $notifications->links() }}</nav>
    </section>
</div></main>
@endsection
