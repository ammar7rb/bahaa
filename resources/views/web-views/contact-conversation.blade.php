@extends('layouts.front-end.app')
@section('title', translate('support_conversation'))
@section('content')
<link rel="stylesheet" href="{{ asset('assets/front-end/css/sigma-account-help.css') }}?v=20261125">
@php
    $requesterName = $contact->name ?: 'أنت';
@endphp
<div class="ah-chat" dir="rtl">
    <header class="ah-chat-head">
        <h1>{{ $contact->subject ?: translate('support_conversation') }}</h1>
        <p>محادثة رقم {{ $contact->id }} مع دعم سيجما. خلّي الصفحة دي مفتوحة، والرد هيظهر هنا.</p>
    </header>
    @if(session('conversation_notice'))<p class="ah-alert ah-alert-ok" role="status">{{ session('conversation_notice') }}</p>@endif
    @if($errors->any())<p class="ah-alert ah-alert-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="ah-thread" id="contact-message-list" aria-live="polite">
        {{-- Older contact-form requests keep their first message on the contact itself. --}}
        @if($contact->message && $messages->where('sender', 'requester')->isEmpty())
            <div class="ah-msg"><span class="ah-msg-name">{{ $requesterName }}</span><p>{{ $contact->message }}</p></div>
        @endif
        @if($contact->reply && !$messages->contains('sender', 'admin'))
            <div class="ah-msg ah-msg-admin"><span class="ah-msg-name">الدعم</span><p>{{ data_get(json_decode($contact->reply, true), 'body') }}</p></div>
        @endif
        @foreach($messages as $message)
            <div class="ah-msg {{ $message->sender === 'admin' ? 'ah-msg-admin' : '' }}" data-message-id="{{ $message->id }}">
                <span class="ah-msg-name">{{ $message->sender === 'admin' ? 'الدعم' : $requesterName }}</span>
                <p>{{ $message->body }}</p>
            </div>
        @endforeach
    </div>

    <form class="ah-reply" method="post" action="{{ route('contact.conversation.reply', $contact->id) }}">
        @csrf
        <label for="contact-reply" class="visually-hidden sr-only">اكتب رسالتك</label>
        <textarea id="contact-reply" class="ah-input" name="message" rows="2" maxlength="5000" placeholder="اكتب رسالتك…" required>{{ old('message') }}</textarea>
        <button class="ah-send" type="submit" aria-label="إرسال">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/></svg>
        </button>
    </form>
</div>
@endsection
@push('script')
<script>
(() => {
    const list = document.getElementById('contact-message-list');
    const labels = {admin: 'الدعم', requester: @json($requesterName)};
    async function refresh() {
        try {
            if (document.hidden) return;
            const response = await fetch(@json(route('contact.conversation', $contact->id)), {headers: {'Accept':'application/json'}, cache:'no-store'});
            if (!response.ok) return;
            const data = await response.json();
            for (const message of data.messages) {
                if (list.querySelector('[data-message-id="' + Number(message.id) + '"]')) continue;
                const box = document.createElement('div');
                box.className = 'ah-msg' + (message.sender === 'admin' ? ' ah-msg-admin' : ''); box.dataset.messageId = message.id;
                const label = document.createElement('span'); label.className = 'ah-msg-name'; label.textContent = labels[message.sender] || labels.requester;
                const body = document.createElement('p'); body.textContent = message.body;
                box.append(label, body); list.append(box);
            }
        } catch (_) {} finally { window.setTimeout(refresh, 12000); }
    }
    window.setTimeout(refresh, 12000);
})();
</script>
@endpush
