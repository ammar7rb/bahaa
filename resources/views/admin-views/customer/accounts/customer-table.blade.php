@once
@push('css_or_js')<link rel="stylesheet" href="{{ dynamicAsset(path:'public/assets/back-end/css/admin-account-directory.css') }}?v=3">@endpush
@endonce
<section class="directory-panel ca-directory" aria-label="{{ $page==='list'?'قائمة العملاء':'اختر العميل' }}">
    <div class="directory-toolbar">
        <div class="directory-table-heading"><h2>{{ $page==='list'?'العملاء':'اختر العميل لإدارة معاملاته' }}</h2><span>{{ number_format($accounts->total()) }}</span></div>
    </div>
    <div class="directory-scroll" tabindex="0" role="region" aria-label="قائمة العملاء">
        <table class="directory-table">
            <thead><tr><th scope="col">#</th><th scope="col">المعرّف</th><th scope="col">العميل</th><th scope="col">بيانات التواصل</th><th scope="col">الباقة</th><th scope="col">إدارة الحساب</th></tr></thead>
            <tbody>
            @forelse($accounts as $account)
                @php
                    $state = $accountStates->get($account->id);
                    $name = trim($account->f_name.' '.$account->l_name) ?: 'عميل بدون اسم';
                    $closed = (bool) $state?->account_deleted_at;
                    $active = !$closed && $account->account_status === 'active';
                    $package = $packages->get($account->id)?->package_name;
                @endphp
                <tr @if($customer?->id===$account->id)aria-selected="true"@endif>
                    <td class="directory-row-number">{{ $accounts->firstItem()+$loop->index }}</td>
                    <td><a class="directory-reference" href="{{ $accountLink($account->id) }}"><bdi>{{ $identity($account) }}</bdi></a></td>
                    <td class="directory-person"><div class="directory-identity"><span class="directory-avatar" aria-hidden="true">{{ mb_substr($name,0,1) }}</span><div class="directory-name"><a href="{{ $accountLink($account->id) }}">{{ $name }}</a></div></div></td>
                    <td class="directory-contact"><div><i class="fi fi-rr-phone-call" aria-hidden="true"></i><bdi>{{ $account->phone ?: 'غير مسجل' }}</bdi></div><div><i class="fi fi-rr-envelope" aria-hidden="true"></i><bdi>{{ $account->email ?: 'غير مسجل' }}</bdi></div></td>
                    <td>@if($package)<span class="directory-type"><i class="fi fi-rr-box-open" aria-hidden="true"></i>{{ $package }}</span>@else<span class="text-muted">بدون باقة</span>@endif</td>
                    <td><div class="directory-management">
                        @unless($active)<span class="directory-status is-frozen">{{ $closed ? 'مغلق' : 'موقوف' }}</span>@endunless
                        <div class="directory-actions">
                            @if($page!=='list')
                                <a class="directory-button" href="{{ $accountLink($account->id) }}"><i class="fi fi-rr-check" aria-hidden="true"></i>اختيار</a>
                            @else
                                <a class="directory-button directory-icon-action" href="{{ $accountLink($account->id) }}" title="فتح الملف" aria-label="فتح ملف {{ $name }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></a>
                                @unless($closed)
                                    @php($statusAction = $active ? 'suspend' : 'reactivate')
                                    @if($can('account_manage'))<a class="directory-button directory-icon-action" data-ca-remote href="{{ $accountLink($account->id).'&focus_action='.$statusAction }}" title="{{ $active ? 'تعليق الحساب' : 'تنشيط الحساب' }}" aria-label="{{ $active ? 'تعليق' : 'تنشيط' }} حساب {{ $name }}"><i class="fi fi-rr-{{ $active ? 'lock' : 'unlock' }}" aria-hidden="true"></i></a>@endif
                                    @if($can('password_reset'))<a class="directory-button directory-icon-action" data-ca-remote href="{{ $accountLink($account->id).'&focus_action=password' }}" title="كلمة مرور جديدة" aria-label="كلمة مرور جديدة لـ {{ $name }}"><i class="fi fi-rr-key" aria-hidden="true"></i></a>@endif
                                    @if($can('account_close'))<a class="directory-button directory-icon-action is-danger" data-ca-remote href="{{ $accountLink($account->id).'&focus_action=close' }}" title="حذف الحساب" aria-label="حذف حساب {{ $name }}"><i class="fi fi-rr-trash" aria-hidden="true"></i></a>@endif
                                @endunless
                            @endif
                        </div>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="directory-empty"><i class="fi fi-rr-users" aria-hidden="true"></i><strong>مفيش عملاء مطابقين</strong><span>جرّب الاسم أو المعرّف (زي C000050) أو رقم الموبايل.</span></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="directory-pagination"><div class="directory-page-size"><span>{{ $accounts->firstItem() ?? 0 }}–{{ $accounts->lastItem() ?? 0 }} / {{ number_format($accounts->total()) }}</span></div>{{ $accounts->links() }}</div>
</section>
