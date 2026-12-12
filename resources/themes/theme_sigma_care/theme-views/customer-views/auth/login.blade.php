@extends('theme-views.layouts.app')
@section('title', translate('login').' | '.$web_config['company_name'])
@section('content')
<main class="main-content sa-page" id="main">
    @if(($web_config['customer_login_options']['otp_login'] ?? 0))
        <div class="container"><div class="row justify-content-center"><div class="col-md-7 col-lg-5"><div class="card"><div class="card-body text-center py-5">
            <h1 class="h3 mb-4">{{ translate('login') }}</h1>
            <div class="d-flex flex-column gap-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#loginModal">{{ translate('login') }}</button><button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#registerModal">{{ translate('register') }}</button></div>
        </div></div></div></div></div>
    @else
        @component('customer-account.auth._frame', ['active' => 'login', 'context' => 'page'])
            @include('customer-account.auth._login-form', ['context' => 'page'])
        @endcomponent
    @endif
</main>
@endsection
@push('script')
@if(($web_config['customer_login_options']['otp_login'] ?? 0))
<script>document.addEventListener('DOMContentLoaded',function(){const element=document.getElementById('loginModal');if(element)new bootstrap.Modal(element).show();});</script>
@endif
@endpush
