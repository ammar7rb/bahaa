@php($inlineRegistration = $inlineRegistration ?? false)
@if($inlineRegistration)
    <div class="sa-page">
        @component('customer-account.auth._frame', ['active' => 'register', 'context' => 'page'])
            @include('customer-account.auth._register-form', ['mode' => 'page'])
        @endcomponent
    </div>
@else
    <div class="modal fade max-z-index-for-auth-modal sa-modal" id="registerModal" tabindex="-1" aria-label="حساب جديد" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                @component('customer-account.auth._frame', ['active' => 'register', 'context' => 'modal'])
                    @include('customer-account.auth._register-form', ['mode' => 'modal'])
                @endcomponent
            </div>
        </div>
    </div>
@endif
