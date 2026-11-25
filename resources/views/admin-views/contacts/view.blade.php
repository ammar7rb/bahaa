@extends('layouts.admin.app')

@section('title', translate('contact_View'))

@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $thread = \Illuminate\Support\Facades\DB::table('contact_conversation_messages')->where('contact_id', $contact->id)->orderBy('id')->get();
    $isVendor = in_array($contact->sender_type, ['vendor', 'seller'], true) || str_contains((string) $contact->subject, 'تاجر');
    $isPassword = str_contains((string) $contact->subject, 'كلمة المرور') || str_contains((string) $contact->subject, 'كلمة السر');
    $identity = $contact->mobile_number ?: $contact->email;
    $legacyReply = $contact->reply ? json_decode($contact->reply, true) : null;
    $mail = getWebConfig(name: 'mail_config');
    if (($mail['status'] ?? 0) == 0) $mail = getWebConfig(name: 'mail_config_sendgrid');
@endphp
<div class="content container-fluid sp-page" dir="rtl" id="contact-view">
    <div class="sp-head">
        <div>
            <h1>{{ $contact->subject ?: 'رسالة تواصل' }}</h1>
            <p><span class="sp-badge {{ $isVendor ? 'is-express' : 'is-info' }}">{{ $isVendor ? 'تاجر' : 'عميل' }}</span> {{ $contact->name ?: 'بدون اسم' }} · محادثة رقم {{ $contact->id }}</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.workspace.communication') }}">كل الرسائل</a>
    </div>

    <div class="cv-grid">
        <section class="sp-surface cv-chat" aria-labelledby="cv-chat-title">
            <header><div><h2 id="cv-chat-title">المحادثة</h2></div></header>
            <div class="cv-thread" aria-live="polite">
                @if($thread->where('sender', 'requester')->isEmpty() && $contact->message)
                    <div class="cv-msg"><span class="cv-name">{{ $contact->name ?: 'صاحب الطلب' }}</span><p>{{ $contact->message }}</p><time>{{ optional($contact->created_at)->format('Y-m-d H:i') }}</time></div>
                @endif
                @foreach($thread as $message)
                    @php $fromAdmin = in_array($message->sender, ['admin', 'admin_password', 'admin_temp_password'], true); @endphp
                    <div class="cv-msg {{ $fromAdmin ? 'is-admin' : '' }}">
                        <span class="cv-name">{{ $fromAdmin ? 'الإدارة' : ($contact->name ?: 'صاحب الطلب') }}</span>
                        <p>{{ \App\Services\ContactPasswordResetService::displayBody($message) }}</p>
                        @foreach(json_decode($message->attachments ?? '[]', true) ?: [] as $attachment)
                            <a class="btn btn-sm btn-light mt-1" target="_blank" rel="noopener" href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($attachment['path']) }}">{{ $attachment['name'] }}</a>
                        @endforeach
                        <time>{{ \Illuminate\Support\Carbon::parse($message->created_at)->format('Y-m-d H:i') }}</time>
                    </div>
                @endforeach
                @if($legacyReply && !$thread->contains(fn ($m) => $m->sender === 'admin'))
                    <div class="cv-msg is-admin"><span class="cv-name">الإدارة</span><p>{{ $legacyReply['body'] ?? '' }}</p></div>
                @endif
            </div>
            <form class="cv-compose" action="{{ route('admin.contact.send-mail', $contact->id) }}" method="post">
                @csrf
                <label for="cv-reply" class="cv-label">ردّك</label>
                <textarea id="cv-reply" class="form-control" name="mail_body" rows="4" maxlength="5000" placeholder="اكتب ردّك هنا…" required></textarea>
                <div class="cv-compose-foot">
                    <small class="text-muted">@if(($mail['status'] ?? 0) == 1)الرد بيظهر في المحادثة وبيتبعت على الإيميل كمان.@else الرد بيظهر لصاحب الطلب في صفحة المحادثة.@endif</small>
                    <button type="submit" class="btn btn-primary"><i class="fi fi-rr-paper-plane" aria-hidden="true"></i> إرسال</button>
                </div>
            </form>
        </section>

        <aside class="cv-side">
            <section class="sp-surface" aria-labelledby="cv-who-title">
                <header><div><h2 id="cv-who-title">صاحب الطلب</h2></div></header>
                <dl class="cv-facts">
                    <dt>الاسم</dt><dd>{{ $contact->name ?: '—' }}</dd>
                    <dt>الموبايل</dt><dd><bdi>{{ $contact->mobile_number ?: '—' }}</bdi></dd>
                    <dt>الإيميل</dt><dd><bdi>{{ $contact->email ?: '—' }}</bdi></dd>
                    <dt>نوع الحساب</dt><dd>{{ $isVendor ? 'تاجر' : 'عميل' }}</dd>
                </dl>
            </section>
            @if($identity && \App\Utils\Helpers::module_permission_check('people'))
                <section class="sp-surface" aria-labelledby="cv-pass-title">
                    <header><div><h2 id="cv-pass-title">كلمة السر</h2><p>{{ $isPassword ? 'اتأكد إنه صاحب الحساب، وبعدين غيّر له كلمة السر وابعتها له هنا في المحادثة.' : 'لو محتاج تغيّر كلمة سر الحساب ده.' }}</p></div></header>
                    <div class="sp-body d-grid gap-2">
                        <a class="btn btn-primary" href="{{ route('admin.customer.password-recovery.index', ['type' => 'customer', 'q' => $identity]) }}#account-search-title"><i class="fi fi-rr-key" aria-hidden="true"></i> غيّر كلمة سر حساب عميل</a>
                        <a class="btn btn-outline-primary" href="{{ route('admin.customer.password-recovery.index', ['type' => 'vendor', 'q' => $identity]) }}#account-search-title"><i class="fi fi-rr-key" aria-hidden="true"></i> غيّر كلمة سر حساب تاجر</a>
                    </div>
                </section>
            @endif
        </aside>
    </div>
</div>
<style>
    #contact-view .cv-grid { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 18px; align-items: start; }
    #contact-view .cv-thread { display: flex; flex-direction: column; gap: 10px; padding: 18px; max-height: 60vh; overflow-y: auto; background: var(--sp-soft); }
    #contact-view .cv-msg { max-width: 80%; align-self: flex-start; padding: 10px 14px; border-radius: 14px; background: var(--sp-surface); border: 1px solid var(--sp-line); color: var(--sp-ink); }
    #contact-view .cv-msg.is-admin { align-self: flex-end; background: var(--sp-primary); border-color: var(--sp-primary); color: #fff; }
    #contact-view .cv-msg p { margin: 2px 0 4px; white-space: pre-wrap; overflow-wrap: anywhere; }
    #contact-view .cv-name { display: block; font-size: 12px; font-weight: 700; opacity: .85; }
    #contact-view .cv-msg time { display: block; font-size: 11px; opacity: .7; }
    #contact-view .cv-compose { padding: 16px 18px; border-top: 1px solid var(--sp-line); }
    #contact-view .cv-label { display: block; margin-bottom: 6px; font-weight: 600; }
    #contact-view .cv-compose textarea { min-height: 110px; color: var(--sp-ink); background: var(--sp-surface); }
    #contact-view .cv-compose-foot { display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; margin-top: 10px; }
    #contact-view .cv-side { display: grid; gap: 18px; }
    #contact-view .cv-facts { display: grid; grid-template-columns: auto 1fr; gap: 8px 14px; margin: 0; padding: 16px 18px; }
    #contact-view .cv-facts dt { color: var(--sp-muted); font-weight: 500; }
    #contact-view .cv-facts dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
    @media (max-width: 991px) { #contact-view .cv-grid { grid-template-columns: 1fr; } }
</style>
@endsection
