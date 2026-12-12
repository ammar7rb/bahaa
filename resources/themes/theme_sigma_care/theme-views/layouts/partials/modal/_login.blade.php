@if(($web_config['customer_login_options']['otp_login'] ?? 0))
    {{-- One-time-code sign-in keeps its original dialog. --}}
    @include('theme-views.layouts.partials.modal._login-legacy')
@else
<div class="modal fade max-z-index-for-auth-modal sa-modal" id="loginModal" tabindex="-1" aria-label="تسجيل الدخول" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            @component('customer-account.auth._frame', ['active' => 'login', 'context' => 'modal'])
                @include('customer-account.auth._login-form', ['context' => 'modal'])
            @endcomponent
        </div>
    </div>
</div>
@endif
