@extends('theme-views.layouts.app')

@section('title', translate('sign_up'))

@section('content')
    <main aria-label="{{ translate('sign_up') }}">
        @include('theme-views.layouts.partials.modal._register', ['inlineRegistration' => true])
    </main>
@endsection
