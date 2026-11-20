@extends('layouts.admin.app')
@section('title', $thread->subject)
@section('content')
<div class="content container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" style="max-width:920px;margin-inline:auto">
        <a href="{{ route('admin.vendor-support.index') }}">← {{ translate('vendor_support_conversations') }}</a>
        <form method="post" action="{{ route('admin.vendor-support.status', $thread) }}">@csrf<input type="hidden" name="status" value="{{ $thread->status === 'open' ? 'closed' : 'open' }}"><button class="btn btn-sm btn-outline-secondary">{{ translate($thread->status === 'open' ? 'vendor_close_conversation' : 'vendor_reopen_conversation') }}</button></form>
    </div>
    @if($errors->any())<div class="alert alert-danger" style="max-width:920px;margin-inline:auto">{{ $errors->first() }}</div>@endif
    @php($vendorName = trim(($thread->seller?->shop?->name ?: trim(($thread->seller?->f_name ?? '').' '.($thread->seller?->l_name ?? '')))) ?: ('#'.$thread->seller_id))
    @include('shared.sigma-chat', [
        'title' => $thread->subject,
        'subtitle' => $vendorName.' · '.($thread->seller?->administrative_reference ?? ('M'.$thread->seller_id)),
        'avatar' => mb_substr($vendorName, 0, 1),
        'status' => $thread->status,
        'feed' => route('admin.vendor-support.show', $thread),
        'action' => route('admin.vendor-support.reply', $thread),
        'field' => 'body',
        'me' => 'admin',
        'mineLabel' => 'الإدارة',
        'theirsLabel' => $vendorName,
        'maxlength' => 10000,
        'initial' => $chat['messages'],
        'placeholder' => 'اكتب ردك للتاجر…',
        'closedText' => 'المحادثة مغلقة. أعد فتحها لإرسال رسالة جديدة.',
    ])
</div>
@endsection
