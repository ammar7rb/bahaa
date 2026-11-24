@extends('layouts.admin.app')
@section('title', 'مركز الدعم والتواصل')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $kinds = [
        'ticket' => ['تذاكر دعم العملاء', 'fi-rr-ticket', 'is-info'],
        'chat' => ['شات العملاء', 'fi-rr-comment', 'is-info'],
        'vendor' => ['محادثات التجار', 'fi-rr-shop', 'is-express'],
        'contact' => ['رسائل نموذج التواصل', 'fi-rr-envelope', ''],
    ];
    $kind = request('kind');
    $onlyUnread = request()->boolean('unread');
@endphp
<div class="content container-fluid sp-page" id="support-center-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1>مركز الدعم والتواصل</h1>
            <p>كل رسائل العملاء والتجار في مكان واحد: تذاكر الدعم، الشات، محادثات التجار، ورسائل نموذج «تواصل معنا» (ومنها طلبات نسيان كلمة السر).</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="sp-fact is-warn"><strong>{{ $unread }}</strong> رسالة مش مقروءة</span>
            <a class="btn btn-outline-primary" href="{{ route('admin.vendor-support.index') }}"><i class="fi fi-rr-plus" aria-hidden="true"></i> محادثة جديدة مع تاجر</a>
        </div>
    </div>

    <nav class="hc-filters" aria-label="نوع الرسائل">
        <a href="{{ route('admin.workspace.communication', array_filter(['q' => request('q'), 'unread' => $onlyUnread ?: null])) }}" class="{{ !$kind ? 'is-active' : '' }}" @if(!$kind) aria-current="page" @endif>
            <i class="fi fi-rr-apps" aria-hidden="true"></i><span>الكل</span><b>{{ (int) $kindCounts->sum('total') }}</b>
        </a>
        @foreach($kinds as $key => [$label, $icon])
            <a href="{{ route('admin.workspace.communication', array_filter(['kind' => $key, 'q' => request('q'), 'unread' => $onlyUnread ?: null])) }}" class="{{ $kind === $key ? 'is-active' : '' }}" @if($kind === $key) aria-current="page" @endif>
                <i class="fi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span><b>{{ (int) ($kindCounts[$key]->total ?? 0) }}</b>
                @if(($kindCounts[$key]->unread ?? 0) > 0)<em>{{ (int) $kindCounts[$key]->unread }} جديد</em>@endif
            </a>
        @endforeach
    </nav>

    <section class="sp-surface">
        <header>
            <form method="get" class="d-flex flex-wrap gap-2 align-items-center flex-grow-1">
                @if($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
                <label class="flex-grow-1 m-0" style="min-width:220px"><span class="visually-hidden">بحث</span>
                    <input type="search" class="form-control" name="q" value="{{ request('q') }}" maxlength="100" placeholder="ابحث بالاسم أو الموضوع">
                </label>
                <label class="sp-chip"><input type="checkbox" name="unread" value="1" @checked($onlyUnread) onchange="this.form.submit()">غير المقروء بس</label>
                <button class="btn btn-primary">بحث</button>
            </form>
        </header>
        <ul class="hc-list">
            @forelse($conversations as $conversation)
                @php
                    [$kindLabel, $kindIcon, $kindTone] = $kinds[$conversation->kind] ?? [$conversation->kind, 'fi-rr-comment', ''];
                    $subject = \App\Models\Contact::humanize($conversation->subject) ?: $kindLabel;
                @endphp
                <li class="{{ $conversation->unread ? 'is-unread' : '' }}">
                    <span class="hc-icon" aria-hidden="true"><i class="fi {{ $kindIcon }}"></i></span>
                    <a class="hc-main" href="{{ $workspace->conversationUrl($conversation) }}">
                        <span class="hc-top">
                            <strong>{{ $subject }}</strong>
                            @if($conversation->unread)<span class="sp-badge is-warn">{{ $conversation->unread }} جديد</span>@endif
                        </span>
                        <span class="hc-meta">{{ $conversation->sender ?: '#'.$conversation->id }} · <span class="sp-badge {{ $conversation->audience === 'vendor' ? 'is-express' : 'is-info' }}">{{ $conversation->audience === 'vendor' ? 'تاجر' : 'عميل' }}</span> · {{ $kindLabel }}</span>
                        <span class="hc-preview">{{ \Illuminate\Support\Str::limit(strip_tags((string) \App\Models\Contact::humanize($conversation->preview)), 160) }}</span>
                    </a>
                    <div class="hc-side">
                        <time datetime="{{ $conversation->updated_at }}">{{ \Carbon\Carbon::parse($conversation->updated_at)->diffForHumans() }}</time>
                        @if($conversation->unread && in_array($conversation->kind, ['contact', 'ticket'], true))
                            <form action="{{ route('admin.workspace.read') }}" method="post">@csrf<input type="hidden" name="kind" value="{{ $conversation->kind }}"><input type="hidden" name="id" value="{{ $conversation->id }}"><button class="btn btn-sm btn-outline-secondary">اتقرت</button></form>
                        @endif
                    </div>
                </li>
            @empty
                <li class="sp-empty d-block"><i class="fi fi-rr-inbox" aria-hidden="true"></i>مفيش رسائل {{ $onlyUnread ? 'جديدة' : '' }} هنا.</li>
            @endforelse
        </ul>
        @if($conversations->hasPages())<div class="sp-body">{{ $conversations->links() }}</div>@endif
    </section>

    <style>
        #support-center-page .hc-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 20px; }
        #support-center-page .hc-filters a { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 4px 10px; padding: 14px 16px; border-radius: 14px; border: 1px solid var(--sp-line); background: var(--sp-surface); color: var(--sp-ink); text-decoration: none; }
        #support-center-page .hc-filters a i { color: var(--sp-primary); font-size: 18px; line-height: 1; }
        #support-center-page .hc-filters a span { font-weight: 700; font-size: 14px; }
        #support-center-page .hc-filters a b { font-size: 18px; font-weight: 800; }
        #support-center-page .hc-filters a em { grid-column: 2 / 4; font-style: normal; font-size: 12px; font-weight: 700; color: var(--sp-warn); }
        #support-center-page .hc-filters a.is-active { border-color: var(--sp-primary); box-shadow: inset 0 0 0 1px var(--sp-primary); }
        #support-center-page .hc-filters a:focus-visible { outline: 2px solid var(--sp-primary); outline-offset: 2px; }
        #support-center-page .hc-list { list-style: none; margin: 0; padding: 0; }
        #support-center-page .hc-list > li { display: grid; grid-template-columns: 40px 1fr auto; gap: 14px; align-items: start; padding: 14px 20px; border-bottom: 1px solid var(--sp-line); }
        #support-center-page .hc-list > li:last-child { border-bottom: 0; }
        #support-center-page .hc-list > li.is-unread { background: color-mix(in srgb, var(--sp-warn-soft) 45%, transparent); }
        #support-center-page .hc-icon { width: 40px; height: 40px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; background: var(--sp-soft); color: var(--sp-primary); }
        #support-center-page .hc-icon i { line-height: 1; }
        #support-center-page .hc-main { display: grid; gap: 4px; min-width: 0; color: inherit; text-decoration: none; }
        #support-center-page .hc-main:hover strong { color: var(--sp-primary); }
        #support-center-page .hc-main:focus-visible { outline: 2px solid var(--sp-primary); outline-offset: 4px; border-radius: 8px; }
        #support-center-page .hc-top { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        #support-center-page .hc-top strong { font-size: 15px; }
        #support-center-page .hc-meta { font-size: 12px; color: var(--sp-muted); }
        #support-center-page .hc-preview { font-size: 13px; color: var(--sp-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #support-center-page .hc-side { display: grid; gap: 6px; justify-items: end; font-size: 12px; color: var(--sp-muted); white-space: nowrap; }
        @media (max-width: 575.98px) { #support-center-page .hc-list > li { grid-template-columns: 1fr; } #support-center-page .hc-icon { display: none; } #support-center-page .hc-side { justify-items: start; } }
    </style>
</div>
@endsection
