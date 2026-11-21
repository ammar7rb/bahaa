@extends('theme-views.layouts.app')
@section('title', translate('my_Profile').' | '.$web_config['company_name'].' '.translate('ecommerce'))
@section('content')
    @php
        $phoneCheck = $customer_detail['phone'] && getLoginConfig(key: 'phone_verification');
        $emailCheck = $customer_detail['email'] && getLoginConfig(key: 'email_verification');
    @endphp
    <main class="main-content d-flex flex-column gap-3 py-3 mb-4">
        <div class="container">
            <div class="row g-3">
                @include('theme-views.partials._profile-aside')
                <div class="col-lg-9">
                    <header class="cd-page-head">
                        <div class="cd-page-head__text">
                            <h1>الملف الشخصي</h1>
                            <p>بياناتك وباقتك ورصيدك وعناوين التوصيل في مكان واحد.</p>
                        </div>
                    </header>

                    <section class="cd-section">
                        @include('customer-subscription.profile-overview')
                    </section>

                    <section class="cd-section" aria-labelledby="cd-personal-title">
                        <div class="cd-section__head">
                            <h2 id="cd-personal-title"><i class="bi bi-person-vcard" aria-hidden="true"></i>البيانات الشخصية</h2>
                            <a href="{{ route('user-account') }}" class="cd-btn-soft"><i class="bi bi-pencil-square" aria-hidden="true"></i>تعديل البيانات</a>
                        </div>
                        <dl class="cd-fields">
                            <div class="cd-field cd-field--wide">
                                <i class="bi bi-person-badge" aria-hidden="true"></i>
                                <div><dt>رقم حسابك</dt><dd><bdi dir="ltr">{{ $customer_detail->administrative_reference }}</bdi></dd></div>
                            </div>
                            <div class="cd-field">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <div><dt>الاسم الأول</dt><dd>{{ $customer_detail['f_name'] ?: '—' }}</dd></div>
                            </div>
                            <div class="cd-field">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <div><dt>الاسم الأخير</dt><dd>{{ $customer_detail['l_name'] ?: '—' }}</dd></div>
                            </div>
                            <div class="cd-field">
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                                <div><dt>رقم الهاتف</dt><dd>
                                    @if($customer_detail['phone'])
                                        <a href="tel:{{ $customer_detail['phone'] }}"><bdi dir="ltr">{{ $customer_detail['phone'] }}</bdi></a>
                                        @if($phoneCheck)
                                            <span class="cd-tag {{ $customer_detail['is_phone_verified'] ? '' : 'cd-tag--muted' }}">{{ $customer_detail['is_phone_verified'] ? 'موثق' : 'غير موثق' }}</span>
                                        @endif
                                    @else
                                        <span class="cd-empty-value">غير مضاف</span>
                                    @endif
                                </dd></div>
                            </div>
                            <div class="cd-field">
                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                <div><dt>البريد الإلكتروني</dt><dd>
                                    @if($customer_detail['email'])
                                        <a href="mailto:{{ $customer_detail['email'] }}"><bdi dir="ltr">{{ $customer_detail['email'] }}</bdi></a>
                                        @if($emailCheck)
                                            <span class="cd-tag {{ $customer_detail['is_email_verified'] ? '' : 'cd-tag--muted' }}">{{ $customer_detail['is_email_verified'] ? 'موثق' : 'غير موثق' }}</span>
                                        @endif
                                    @else
                                        <span class="cd-empty-value">غير مضاف</span>
                                    @endif
                                </dd></div>
                            </div>
                            @if(!empty($customer_detail['organization_name']))
                                <div class="cd-field">
                                    <i class="bi bi-building" aria-hidden="true"></i>
                                    <div><dt>اسم المؤسسة</dt><dd>{{ $customer_detail['organization_name'] }}</dd></div>
                                </div>
                            @endif
                        </dl>
                    </section>

                    <section class="cd-section" aria-labelledby="cd-address-title">
                        <div class="cd-section__head">
                            <h2 id="cd-address-title"><i class="bi bi-geo-alt" aria-hidden="true"></i>عناويني</h2>
                            <a href="{{ route('account-address-add') }}" class="cd-btn-soft"><i class="bi bi-plus-lg" aria-hidden="true"></i>إضافة عنوان</a>
                        </div>
                        @if(count($addresses) > 0)
                            <div class="cd-addresses">
                                @foreach($addresses as $address)
                                    <article class="cd-address">
                                        <div class="cd-address__top">
                                            <div class="cd-address__tags">
                                                <span class="cd-tag"><i class="bi {{ $address['address_type'] === 'office' ? 'bi-building' : 'bi-house' }}" aria-hidden="true"></i>{{ translate($address['address_type']) }}</span>
                                                <span class="cd-tag cd-tag--muted">{{ $address['is_billing'] == 1 ? 'عنوان الفاتورة' : 'عنوان الشحن' }}</span>
                                            </div>
                                            <div class="cd-address__actions">
                                                <a href="{{ route('address-edit', $address->id) }}" class="cd-icon-btn" aria-label="تعديل العنوان" title="تعديل"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                                                <a href="javascript:" data-action="{{ route('address-delete', ['id' => $address->id]) }}" data-message="{{ translate('want_to_delete_this_address').'?' }}" class="cd-icon-btn cd-icon-btn--danger delete-action" aria-label="حذف العنوان" title="حذف"><i class="bi bi-trash3" aria-hidden="true"></i></a>
                                            </div>
                                        </div>
                                        <address class="cd-address__rows">
                                            <div><i class="bi bi-person" aria-hidden="true"></i><span>{{ $address['contact_person_name'] }}</span></div>
                                            <div><i class="bi bi-telephone" aria-hidden="true"></i><bdi dir="ltr">{{ $address['phone'] }}</bdi></div>
                                            <div><i class="bi bi-geo" aria-hidden="true"></i><span>{{ $address['address'] }}</span></div>
                                        </address>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="cd-empty">
                                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                <h3>لا توجد عناوين بعد</h3>
                                <p>أضف عنوان التوصيل مرة واحدة واستخدمه في كل طلباتك.</p>
                                <a href="{{ route('account-address-add') }}" class="btn btn-primary mt-1">إضافة عنوان</a>
                            </div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </main>
@endsection

@push('css_or_js')
<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-profile-overview.css') }}?v=20261013.3">
@endpush
