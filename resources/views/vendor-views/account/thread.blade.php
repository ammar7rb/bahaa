@extends('layouts.vendor.app')
@section('title', $data['subject'])
@section('content')
<div class="content container-fluid vendor-conversation-page">
    <a class="vendor-text-link d-inline-block mb-3" href="{{ route('vendor.messages') }}">{{ translate('vendor_back_to_conversations') }}</a>
    @include('shared.sigma-chat', [
        'title' => $data['subject'],
        'subtitle' => 'الدعم الفني لسيجما · الردود تظهر هنا تلقائيًا',
        'avatar' => 'S',
        'status' => $data['status'] ?? 'open',
        'feed' => route('vendor.messages.thread', $data['id']),
        'action' => route('vendor.messages.reply', $data['id']),
        'field' => 'body',
        'me' => 'seller',
        'mineLabel' => 'أنت',
        'theirsLabel' => 'الدعم الفني',
        'maxlength' => 10000,
        'initial' => $data['messages'],
        'placeholder' => 'اكتب رسالتك للدعم الفني…',
        'closedText' => 'تم إغلاق هذه المحادثة. لأي استفسار جديد ابدأ محادثة مع الدعم الفني.',
    ])
    <p class="vendor-conversation-note mt-3">{{ translate('vendor_conversation_review_hint') }}</p>
</div>
@endsection
