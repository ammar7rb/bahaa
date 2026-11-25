@extends('layouts.front-end.app')
@section('title', $item['title'])
@push('css_or_js')<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-communication.css') }}?v=20261125">@endpush
@section('content')
<main class="container customer-communication-page" dir="rtl"><div class="row g-4">
    @includeFirst(['theme-views.partials._profile-aside','web-views.partials._profile-aside'])
    <section class="col-lg-9">
        <article class="customer-notice-full" aria-labelledby="notice-title">
            <h1 id="notice-title">{{ $item['title'] }}</h1>
            @if($item['created_at'])<time datetime="{{ $item['created_at'] }}">{{ \Carbon\Carbon::parse($item['created_at'])->format('Y/m/d · H:i') }}</time>@endif
            <p class="customer-notice-body">{{ $item['description'] }}</p>
            <footer>
                @foreach($item['actions'] ?? [] as $action)
                    <a class="btn {{ ($action['style'] ?? '') === 'primary' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ $action['url'] }}">{{ $action['label'] }}</a>
                @endforeach
                @if(empty($item['actions']) && !empty($item['url']))
                    <a class="btn btn-primary" href="{{ $item['url'] }}">{{ ['order' => 'فتح الطلب', 'message' => 'فتح المحادثة', 'subscription' => 'الباقات'][data_get($item, 'target.type')] ?? 'فتح' }}</a>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('customer.notifications.index') }}">كل الإشعارات</a>
            </footer>
        </article>
    </section>
</div></main>
@endsection
