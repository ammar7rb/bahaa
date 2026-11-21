@extends(in_array(theme_root_path(), ['theme_sigma_care', 'theme_aster'], true) ? 'theme-views.layouts.app' : 'layouts.front-end.app')
@section('title', 'إنشاء حساب لإتمام الشراء | '.$web_config['company_name'])
@section('content')
<main class="main-content py-4" dir="rtl">
    <section class="container" aria-labelledby="checkout-register-title">
        <div class="row justify-content-center"><div class="col-md-8 col-lg-6">
            <a class="btn-link d-inline-flex align-items-center gap-2 mb-3" href="{{ route('shop-cart') }}"><i class="bi bi-arrow-right" aria-hidden="true"></i>العودة إلى السلة</a>
            <div class="card"><div class="card-body p-4">
                <h1 class="h3 mb-2" id="checkout-register-title">أنشئ حسابك، وأكمل طلبك</h1>
                <p class="text-muted mb-4">المنتجات التي اخترتها محفوظة في سلتك.</p>
                @if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                @include('customer-checkout._register-form', ['rid' => 'customer'])
            </div></div>
        </div></div>
    </section>
</main>
<style>.checkout-login-link{color:#0b6bcb;font-weight:700;text-decoration:underline;text-underline-offset:3px}.checkout-login-link:hover{color:#084f99}</style>
@endsection
@push('script')<script src="{{ asset('assets/front-end/js/checkout-onboarding.js') }}" defer></script>@endpush
