@extends('layouts.admin.app')

@section('title', 'تعديل باقة التاجر')

@section('content')
    <div class="content container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="h1 mb-1 text-capitalize">{{ 'تعديل باقة التاجر' }}</h2>
                @if($package->subscriptions_count > 0)
                    <p class="mb-0 text-muted fs-12">{{ 'التعديل بيسري على الاشتراكات الجديدة بس، والاشتراكات الحالية مش بتتغير' }}.</p>
                @endif
            </div>
            <a href="{{ route('admin.vendors.packages.index') }}" class="btn btn-secondary">{{ 'رجوع' }}</a>
        </div>

        <div class="card">
            <div class="card-body">
                <form action="{{ route('admin.vendors.packages.update', ['id' => $package->id]) }}" method="post">
                    @csrf
                    @include('admin-views.vendor.package.partials.form-fields', ['package' => $package])
                    <div class="d-flex justify-content-end gap-3 mt-4">
                        <a href="{{ route('admin.vendors.packages.index') }}" class="btn btn-secondary">{{ 'إلغاء' }}</a>
                        <button type="submit" class="btn btn-primary"><i class="fi fi-sr-disk"></i> {{ 'حفظ التعديلات' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
