{{--
    Shared live chat. Params:
      title, subtitle?, avatar? (1-2 letters), status ('open'|'closed'), feed (JSON URL), action (POST URL),
      field (textarea name), me ('admin'|'seller'|'customer'), mineLabel, theirsLabel, maxlength?, initial (array of messages),
      hidden? (array name=>value), closedText?, placeholder?
--}}
@php
    $chatClosed = in_array($status ?? 'open', ['closed', 'archived'], true);
    $chatId = 'sigma-chat-'.\Illuminate\Support\Str::random(6);
    $chatInitial = ['messages' => array_values($initial ?? []), 'status' => $status ?? 'open'];
@endphp
@once
    @push('css_or_js')<link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/shared/sigma-chat.css') }}?v={{ filemtime(public_path('assets/shared/sigma-chat.css')) }}">@endpush
    @push('script')<script src="{{ dynamicAsset(path: 'public/assets/shared/sigma-chat.js') }}?v={{ filemtime(public_path('assets/shared/sigma-chat.js')) }}" defer></script>@endpush
@endonce
<section class="sigma-chat" data-sigma-chat data-feed="{{ $feed }}" data-me="{{ $me }}" data-mine-label="{{ $mineLabel }}" data-theirs-label="{{ $theirsLabel }}" data-poll="{{ $poll ?? 4000 }}" aria-labelledby="{{ $chatId }}-title">
    <header class="sigma-chat__head">
        <span class="sigma-chat__avatar" aria-hidden="true">{{ $avatar ?? 'S' }}</span>
        <div class="sigma-chat__title"><h1 id="{{ $chatId }}-title">{{ $title }}</h1>@if(!empty($subtitle))<small>{{ $subtitle }}</small>@endif</div>
        <span class="sigma-chat__live" data-chat-live aria-live="polite">متصل الآن</span>
        <span class="sigma-chat__pill {{ $chatClosed ? 'is-closed' : '' }}">{{ $chatClosed ? 'مغلقة' : 'مفتوحة' }}</span>
    </header>
    <div class="sigma-chat__log" data-chat-log role="log" aria-live="polite" aria-relevant="additions" tabindex="0">
        <p class="sigma-chat__empty">لا توجد رسائل بعد. اكتب رسالتك وستظهر الردود هنا تلقائيًا دون تحديث الصفحة.</p>
    </div>
    <button type="button" class="sigma-chat__jump" data-chat-jump hidden>رسائل جديدة ↓</button>
    <script type="application/json" data-chat-initial>@json($chatInitial)</script>
    <div class="sigma-chat__error" role="alert" data-chat-error hidden></div>
    <form class="sigma-chat__composer" method="post" action="{{ $action }}" data-chat-form @if($chatClosed) hidden @endif>
        @csrf
        @foreach(($hidden ?? []) as $hiddenName => $hiddenValue)<input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenValue }}">@endforeach
        <label class="visually-hidden sr-only" for="{{ $chatId }}-input">رسالتك</label>
        @if(!empty($files))
            <label class="sigma-chat__attach" title="إرفاق صور"><input type="file" name="{{ $files }}" multiple accept="image/jpeg,image/png,image/webp,image/gif" data-chat-files hidden><span aria-hidden="true">📎</span><span class="sr-only visually-hidden">إرفاق صور</span><b data-chat-files-count hidden></b></label>
        @endif
        <textarea id="{{ $chatId }}-input" name="{{ $field }}" rows="1" maxlength="{{ $maxlength ?? 5000 }}" placeholder="{{ $placeholder ?? 'اكتب رسالتك…' }}" @if(empty($files)) required @endif></textarea>
        <button class="sigma-chat__send" type="submit">إرسال</button>
    </form>
    <div class="sigma-chat__hint" @if($chatClosed) hidden @endif><span>Enter للإرسال · Shift+Enter لسطر جديد</span><span data-chat-count></span></div>
    <div class="sigma-chat__closed" data-chat-closed @if(!$chatClosed) hidden @endif>{{ $closedText ?? 'تم إغلاق هذه المحادثة.' }}</div>
</section>
