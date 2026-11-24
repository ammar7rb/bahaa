@extends('layouts.admin.app')
@section('title','كلمات السر واستعادة الحسابات')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $type = $type ?? 'customer';
    $term = $term ?? '';
    $results = $results ?? collect();
    $conversations = $conversations ?? $requests;
    $requestStatus = ['pending' => ['مستني التحقق', 'is-warn'], 'verified' => ['اتحقق، مستني الإصدار', 'is-info'], 'issued' => ['اتبعتت كلمة مؤقتة', 'is-info'], 'completed' => ['اتغيّرت', 'is-ok'], 'expired' => ['انتهت صلاحيتها', 'is-bad']];
@endphp
<div class="content container-fluid sp-page" id="recovery-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1>كلمات السر واستعادة الحسابات</h1>
            <p>دوّر على حساب عميل أو تاجر بالموبايل أو الإيميل أو رقم الحساب، وغيّر كلمة السر بنفسك. وتحت، آخر محادثات الدعم الخاصة بنسيان كلمة السر.</p>
        </div>
        <div class="sp-facts"><span class="sp-fact is-warn"><strong>{{ $pendingCount ?? 0 }}</strong> طلب عميل مستني</span></div>
    </div>

    @if(session('recovery_message'))<div role="status" class="alert alert-success">{{ session('recovery_message') }}</div>@endif
    @if($errors->any())<div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @if($canReset ?? false)
    <section class="sp-surface" aria-labelledby="account-search-title">
        <header><div><h2 id="account-search-title">تغيير كلمة سر حساب</h2><p>اتأكد إنك بتكلم صاحب الحساب الحقيقي قبل ما تغيّر.</p></div></header>
        <form method="get" action="{{ route('admin.customer.password-recovery.index') }}" class="sp-body">
            <div class="d-flex flex-wrap align-items-end gap-3">
                <div class="sp-field">نوع الحساب
                    <div class="sp-seg" role="radiogroup" aria-label="نوع الحساب">
                        <label><input type="radio" name="type" value="customer" @checked($type === 'customer') @disabled(!$canResetCustomer)><span>عميل</span></label>
                        <label><input type="radio" name="type" value="vendor" @checked($type === 'vendor') @disabled(!$canResetVendor)><span>تاجر</span></label>
                    </div>
                </div>
                <label class="sp-field flex-grow-1" style="min-width:240px">رقم الموبايل أو الإيميل أو رقم الحساب
                    <input class="form-control" type="search" name="q" value="{{ $term }}" maxlength="191" placeholder="مثال: 01012345678 أو name@mail.com أو 1520" required autofocus>
                </label>
                <button class="btn btn-primary" type="submit" style="min-height:42px"><i class="fi fi-rr-search" aria-hidden="true"></i> بحث</button>
            </div>
        </form>

        @if($term !== '')
            <div class="sp-body">
                @forelse($results as $account)
                    @php
                        $name = trim(($account->f_name ?? '').' '.($account->l_name ?? '')) ?: ($type === 'vendor' ? 'تاجر' : 'عميل');
                        $active = $type === 'vendor' ? ($account->status === 'approved') : ((bool) $account->is_active && !$account->account_deleted_at);
                    @endphp
                    <details class="sp-surface sp-disclose mb-2" @if($results->count() === 1) open @endif>
                        <summary>
                            <span>
                                {{ $name }}@if($type === 'vendor' && $account->shop) · {{ $account->shop->name }}@endif
                                <small><bdi>{{ $account->phone ?: '—' }}</bdi> · {{ $account->email ?: 'بدون إيميل' }} · رقم الحساب {{ $account->id }}</small>
                            </span>
                            <span class="sp-badge {{ $active ? 'is-ok' : 'is-bad' }} ms-auto">{{ $active ? 'شغّال' : ($type === 'vendor' ? 'مش متفعّل' : 'موقوف') }}</span>
                        </summary>
                        @if(\App\Utils\Helpers::module_permission_check($type === 'vendor' ? 'vendor_password_reset' : 'customer_password_reset'))
                        <form method="post" action="{{ route('admin.customer.password-recovery.reset') }}" class="sp-body" data-reset-form>
                            @csrf
                            <input type="hidden" name="type" value="{{ $type }}">
                            <input type="hidden" name="account_id" value="{{ $account->id }}">
                            <div class="sp-fields">
                                <label class="sp-field">كلمة السر الجديدة
                                    <input class="form-control" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required data-password>
                                    <small>8 حروف على الأقل.</small>
                                </label>
                                <label class="sp-field">اكتبها تاني
                                    <input class="form-control" type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required data-password-confirm>
                                </label>
                            </div>
                            <div class="sp-actions">
                                <button type="button" class="btn btn-outline-primary btn-sm" data-generate><i class="fi fi-rr-shuffle" aria-hidden="true"></i> اعمل كلمة سر عشوائية</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-toggle-visibility>إظهار</button>
                                @if($type === 'customer')
                                    <label class="sp-chip"><input type="checkbox" name="must_change" value="1" checked>يغيّرها بنفسه أول ما يدخل</label>
                                @endif
                            </div>
                            <p class="sp-hint mt-2">بعد الحفظ، أي جهاز داخل على الحساب هيتعمل له خروج. ابعت الكلمة الجديدة لصاحب الحساب في محادثة الدعم.</p>
                            <div class="sp-actions"><button class="btn btn-primary" type="submit">تغيير كلمة سر {{ $name }}</button></div>
                        </form>
                        @else
                        <p class="sp-body sp-hint m-0">مش معاك صلاحية تغيير كلمة سر {{ $type === 'vendor' ? 'التجار' : 'العملاء' }}.</p>
                        @endif
                    </details>
                @empty
                    <div class="sp-empty"><i class="fi fi-rr-user-slash" aria-hidden="true"></i>مفيش {{ $type === 'vendor' ? 'تاجر' : 'عميل' }} بالبيانات دي. جرّب رقم الموبايل كامل أو الإيميل، أو غيّر نوع الحساب.</div>
                @endforelse
            </div>
        @endif
    </section>

    @endif

    <section class="sp-surface" aria-labelledby="recovery-chats-title">
        <header><div><h2 id="recovery-chats-title">آخر محادثات نسيان كلمة السر</h2><p>طلبات العملاء والتجار من شاشة «نسيت كلمة السر» في الموقع والتطبيق.</p></div></header>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>صاحب الطلب</th><th>الحساب</th><th>الحالة</th><th>آخر تحديث</th><th>المطلوب</th></tr></thead>
                <tbody>
                @forelse($conversations as $chat)
                    @php
                        $isRequest = isset($chat->identity) && !isset($chat->subject);
                        $req = $isRequest ? $chat : (($requests instanceof \Illuminate\Support\Collection) ? $requests->get($chat->id) : null);
                        $contactId = $isRequest ? $chat->contact_id : $chat->id;
                        $isVendor = !$isRequest && in_array($chat->sender_type, ['vendor', 'seller'], true);
                        $status = $req ? ($requestStatus[$req->status] ?? [$req->status, '']) : (!$isRequest && $chat->seen ? ['اتقرت', ''] : ['جديدة', 'is-warn']);
                    @endphp
                    <tr>
                        <td style="min-width:180px">
                            <span class="sp-badge {{ $isVendor ? 'is-express' : 'is-info' }} mb-1">{{ $isVendor ? 'تاجر' : 'عميل' }}</span>
                            <div class="sp-cell-title">{{ $isRequest ? ($chat->f_name ?: 'عميل') : ($chat->name ?: 'بدون اسم') }}</div>
                            <div class="sp-cell-sub"><bdi>{{ $isRequest ? $chat->identity : ($chat->mobile_number ?: $chat->email) }}</bdi></div>
                        </td>
                        <td style="min-width:160px">
                            @if($req && $req->customer_id)
                                <div class="sp-cell-title">{{ trim(($req->f_name ?? '').' '.($req->l_name ?? '')) ?: 'عميل' }}</div>
                                <div class="sp-cell-sub"><bdi>{{ $req->phone }}</bdi> · رقم {{ $req->customer_id }}</div>
                            @elseif($req)
                                <span class="sp-cell-sub">البيانات ماطابقتش أي حساب شغّال</span>
                            @else
                                <span class="sp-cell-sub">{{ $isVendor ? 'دوّر على التاجر فوق وغيّر له' : '—' }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="sp-badge {{ $status[1] }}">{{ $status[0] }}</span>
                            @if($req && $req->verification_note)<div class="sp-cell-sub mt-1" style="max-width:260px">{{ $req->verification_note }}</div>@endif
                        </td>
                        <td class="text-nowrap"><bdi>{{ \Illuminate\Support\Carbon::parse($isRequest ? $chat->created_at : ($chat->updated_at ?? $chat->created_at))->format('Y-m-d H:i') }}</bdi></td>
                        <td style="min-width:260px">
                            <a href="{{ route('admin.contact.view', $contactId) }}" class="btn btn-sm btn-outline-primary mb-2"><i class="fi fi-rr-comment" aria-hidden="true"></i> فتح المحادثة</a>
                            @if($req && $req->customer_id && $req->status === 'pending')
                                <details class="mt-1">
                                    <summary class="sp-cell-sub" style="cursor:pointer">تسجيل التحقق وإرسال كلمة مؤقتة</summary>
                                    <form method="post" action="{{ route('admin.customer.password-recovery.verify', $req->id) }}" class="d-grid gap-2 mt-2">
                                        @csrf
                                        <label class="sp-field" for="verify-note-{{ $req->id }}">اتحققت إزاي إنه صاحب الحساب؟</label>
                                        <textarea id="verify-note-{{ $req->id }}" name="verification_note" class="form-control form-control-sm" rows="2" minlength="10" maxlength="2000" required></textarea>
                                        <label class="sp-chip"><input type="checkbox" name="identity_verified" value="1" required>اتأكدت إنه صاحب الحساب</label>
                                        <button class="btn btn-sm btn-primary">تسجيل التحقق</button>
                                    </form>
                                </details>
                            @elseif($req && $req->customer_id && $req->status === 'verified')
                                <form method="post" action="{{ route('admin.customer.password-recovery.issue', $req->id) }}">@csrf<button class="btn btn-sm btn-primary">إصدار وإرسال كلمة مؤقتة في الشات</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="sp-empty"><i class="fi fi-rr-lock" aria-hidden="true"></i>مفيش محادثات عن كلمة السر لسه.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($conversations->hasPages())<div class="sp-body">{{ $conversations->links() }}</div>@endif
    </section>
</div>
@endsection
@push('script')
<script>
(function () {
    var page = document.getElementById('recovery-page');
    if (!page) return;
    var alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    page.querySelectorAll('[data-reset-form]').forEach(function (form) {
        var pass = form.querySelector('[data-password]'), confirm = form.querySelector('[data-password-confirm]');
        form.querySelector('[data-generate]').addEventListener('click', function () {
            var bytes = new Uint32Array(12), out = '';
            window.crypto.getRandomValues(bytes);
            bytes.forEach(function (b) { out += alphabet[b % alphabet.length]; });
            pass.value = confirm.value = out;
            pass.type = confirm.type = 'text';
            pass.select();
        });
        form.querySelector('[data-toggle-visibility]').addEventListener('click', function (e) {
            var show = pass.type === 'password';
            pass.type = confirm.type = show ? 'text' : 'password';
            e.currentTarget.textContent = show ? 'إخفاء' : 'إظهار';
        });
        form.addEventListener('submit', function (e) {
            if (pass.value !== confirm.value) { e.preventDefault(); confirm.setCustomValidity('الكلمتين مش زي بعض'); confirm.reportValidity(); }
        });
        confirm.addEventListener('input', function () { confirm.setCustomValidity(''); });
    });
})();
</script>
@endpush
