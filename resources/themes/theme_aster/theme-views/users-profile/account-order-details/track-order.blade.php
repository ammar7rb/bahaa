@php use function App\Utils\order_status_history; @endphp
@extends('theme-views.layouts.app')

@section('title', translate('order_details').' | '.$web_config['company_name'].' '.translate('ecommerce'))

@section('content')
    <main class="main-content d-flex flex-column gap-3 py-3 mb-sm-4">
        <div class="container">
            <div class="row g-3">
                @include('theme-views.partials._profile-aside')
                <div class="col-lg-9">
                    <div class="card h-100">
                        <div class="card-body p-lg-4">
                            @include('theme-views.users-profile.account-order-details._order-details-head', ['order'=>$orderDetails])
                            @include('theme-views.users-profile.account-order-details._vendor-tracking', ['order' => $orderDetails])
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection

