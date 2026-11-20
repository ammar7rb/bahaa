@extends('layouts.admin.app')

@section('title', translate('support_Ticket'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/owl-carousel/owl.carousel.min.css')}}"/>
    <style>
        /* Readable chat bubbles for customer tickets: own (admin) on one side, customer on the other. */
        .support-ticket-messages{height:clamp(320px,56vh,620px)!important;background:linear-gradient(#f8faff,#f4f7fc);gap:6px}
        .support-ticket-messages .outgoing_msg,.support-ticket-messages .incoming_msg{display:flex;margin-bottom:6px}
        .support-ticket-messages .outgoing_msg{justify-content:flex-start}
        .support-ticket-messages .incoming_msg{justify-content:flex-end}
        .support-ticket-messages .sent_msg,.support-ticket-messages .received_msg{width:auto!important;max-width:min(76%,560px)}
        .support-ticket-messages p{white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;unicode-bidi:plaintext;text-align:start;
            font-size:14px;line-height:1.75;border-radius:16px!important;padding:9px 14px!important;box-shadow:0 1px 2px rgba(23,41,66,.06)}
        .support-ticket-messages .outgoing_msg p{background:#1a428a!important;color:#fff!important;border-start-start-radius:5px!important}
        .support-ticket-messages .incoming_msg p{background:#fff!important;border:1px solid #dce4f0;border-start-end-radius:5px!important}
        .support-ticket-messages .time_date,.support-ticket-messages small{font-size:11px;color:#64748b}
        #msgInputValue{min-height:48px;max-height:160px;unicode-bidi:plaintext}
    </style>
@endpush

@section('content')
    @php($ticket = $supportTicket->first())
    <div class="content container-fluid">
        <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <img width="20" src="{{ dynamicAsset(path: 'public/assets/back-end/img/support_ticket.png') }}"
                    alt="">
                {{ translate('support_ticket') }}
            </h2>
            @if($ticket)
                <a class="btn btn-outline-secondary" target="_blank" href="{{ route('admin.support-ticket.print', $ticket->id) }}"><i class="fi fi-sr-print"></i> {{ translate('print_conversation') }}</a>
            @endif
        </div>

        @if(($ticket ?? null)?->purpose === \App\Services\CustomerActivationService::PURPOSE)
            <div class="card card-body mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="mb-1">{{ translate('customer_account_activation') }}</h5>
                        <div>{{ $ticket->customer?->administrative_reference }} — {{ $ticket->customer?->email }} — {{ $ticket->customer?->phone }}</div>
                    </div>
                    <span class="badge badge-soft-warning">{{ translate($ticket->review_status ?? 'pending') }}</span>
                </div>
                @if($ticket->review_status !== 'approved')
                    <form method="post" action="{{ route('admin.support-ticket.activation-decision', $ticket->id) }}">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3"><label class="form-label">{{ translate('decision') }}</label><select class="form-select" name="decision" required><option value="approve">{{ translate('approve') }}</option><option value="request_completion">{{ translate('request_completion') }}</option><option value="reject">{{ translate('reject') }}</option></select></div>
                            <div class="col-md-7"><label class="form-label">{{ translate('note') }}</label><input class="form-control" name="note" maxlength="1000" placeholder="{{ translate('required_for_rejection_or_completion') }}"></div>
                            <div class="col-md-2"><button class="btn btn--primary w-100">{{ translate('save_changes') }}</button></div>
                        </div>
                    </form>
                @endif
            </div>
        @endif

        @if($ticket)
        @php($ticketCustomer = $ticket->customer)
        @php($customerName = $ticketCustomer ? trim($ticketCustomer->f_name.' '.$ticketCustomer->l_name) : 'عميل')
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3" style="max-width:920px;margin-inline:auto">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge text-bg-info badge-info">{{ translate(str_replace('_', ' ', $ticket['type'])) }}</span>
                <span class="badge text-bg-light">{{ translate('priority') }}: {{ translate(str_replace('_', ' ', $ticket['priority'])) }}</span>
                @if($ticketCustomer)<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.customer.accounts.index', ['page' => 'list', 'customer_id' => $ticketCustomer->id]) }}">حساب العميل</a>@endif
            </div>
            <span class="text-muted fs-12">{{ $ticketCustomer?->phone }}</span>
        </div>
        @include('shared.sigma-chat', [
            'title' => $ticket->subject ?: 'محادثة الدعم',
            'subtitle' => $customerName.' · '.($ticketCustomer?->administrative_reference ?? ('C'.$ticket->customer_id)).($ticket->status === 'close' ? ' · التذكرة مغلقة، والرد يعيد فتحها' : ''),
            'avatar' => mb_substr($customerName, 0, 1),
            'status' => 'open',
            'feed' => route('admin.support-ticket.messages', $ticket->id),
            'action' => route('admin.support-ticket.replay', $ticket->id),
            'field' => 'replay',
            'me' => 'admin',
            'mineLabel' => 'الإدارة',
            'theirsLabel' => $customerName,
            'maxlength' => 189,
            'initial' => app(\App\Http\Controllers\Admin\HelpAndSupport\SupportTicketController::class)->chatPayload($ticket)['messages'],
            'hidden' => ['id' => $ticket->id, 'adminId' => auth('admin')->id()],
            'files' => 'media[]',
            'placeholder' => 'اكتب ردك للعميل… (حتى 189 حرفًا للرسالة)',
            'closedText' => 'التذكرة مغلقة. أي رد جديد يعيد فتحها.',
        ])
        @endif
    </div>
@endsection
