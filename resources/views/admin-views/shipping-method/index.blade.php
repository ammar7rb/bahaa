@extends('layouts.admin.app')

@section('title', 'أسعار الشحن')

@section('content')
    @include('admin-views.partials._sigma-pages-style')
    <div class="content container-fluid sp-page" id="shipping-page" dir="rtl">
        @include('admin-views.shipping-method._egypt-zone-rates')

    </div>

@endsection
