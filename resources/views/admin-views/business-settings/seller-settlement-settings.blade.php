@extends('layouts.admin.app')

@section('title', 'مدد تسوية مستحقات التجار')

@section('content')
    <div class="content container-fluid" dir="rtl">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
            <div>
                <h1 class="h2 mb-1 d-flex align-items-center gap-2"><i class="fi fi-rr-calendar-clock" aria-hidden="true"></i> مدد تسوية مستحقات التجار</h1>
                <p class="text-muted mb-0">بعد التسليم، مستحق التاجر بيفضل معلّق المدة دي (أيام عمل) قبل ما يبقى متاح للسحب. التاجر بيشوف تاريخ الاستحقاق بس.</p>
            </div>
        </div>
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form action="{{ route('admin.business-settings.vendor-settings.update-vendor-settings') }}" method="post">
            @csrf
            <input type="hidden" name="section" value="settlement">
            @include('admin-views.business-settings._seller-settlement-card')
            <div class="d-flex justify-content-end mt-3">
                <button type="submit" class="btn btn-primary px-4"><i class="fi fi-sr-disk" aria-hidden="true"></i> {{ translate('save_information') }}</button>
            </div>
        </form>
    </div>
@endsection
