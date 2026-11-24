@extends('layouts.admin.app')
@section('title', 'سجل تغييرات الإعدادات')
@section('content')
<main class="content container-fluid" dir="rtl">
    <div class="page-header mb-3"><h1 class="page-header-title">سجل تغييرات الإعدادات</h1></div>
    <form method="get" class="card mb-3"><div class="card-body d-flex gap-2"><select class="form-control" name="kind" aria-label="نوع التغيير"><option value="">كل الأنواع</option>@foreach(\App\Support\SettingsAuditPresenter::KINDS as $kind => $label)<option value="{{ $kind }}" @selected(request('kind')===$kind)>{{ $label }}</option>@endforeach</select><button class="btn btn-outline-primary">تصفية</button></div></form>
    @php $auditRows = $records; $auditAdmins = \App\Models\Admin::query()->whereIn('id', collect($records->items())->pluck('admin_id')->filter()->unique())->pluck('name', 'id'); @endphp
    <div class="card"><div class="card-body table-responsive"><table class="table table-sm align-middle"><thead><tr><th>الوقت</th><th>النوع</th><th>الإعداد</th><th>المسؤول</th><th>التغيير</th></tr></thead><tbody>@foreach($auditRows as $entry)<tr><td>{{ \Carbon\Carbon::parse($entry->created_at)->format('Y/m/d H:i') }}</td><td>{{ \App\Support\SettingsAuditPresenter::kind($entry->kind) }}</td><td>{{ \App\Support\SettingsAuditPresenter::subject($entry) }}</td><td>{{ $auditAdmins[$entry->admin_id] ?? 'مسؤول' }}</td><td>@foreach(\App\Support\SettingsAuditPresenter::changes($entry) as $change)<div>{{ $change }}</div>@endforeach</td></tr>@endforeach</tbody></table>{{ $records->links() }}</div></div>
</main>
@endsection
