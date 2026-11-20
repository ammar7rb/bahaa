@extends('aster-order::account-order-summary')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/care-order-summary.css') }}?v=1">
@endpush

@section('order-summary-panel')
    @include('theme-views.users-profile.account-order-details._care-overview')
@endsection
