@extends('layouts.admin.app')

@section('title', 'تعديل جهة الاستلام')

@section('content')
    @include('admin-views.third-party.offline-payment-method._simple-form', ['method' => $method, 'action' => route('admin.third-party.offline-payment-method.update', [$method['id']])])
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/third-party/offline-payment.js') }}"></script>
    <script>
    (function () {
        var rows = document.querySelector('[data-receiving-rows]');
        var template = document.getElementById('ss-receiving-row');
        document.querySelector('[data-receiving-add]').addEventListener('click', function () { rows.appendChild(template.content.cloneNode(true)); });
        rows.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-row-remove]');
            if (remove && rows.children.length > 1) remove.closest('.ss-row').remove();
        });
    })();
    </script>
@endpush
