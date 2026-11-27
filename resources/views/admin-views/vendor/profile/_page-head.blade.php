{{-- Shared head of the vendor profile tab pages: name, account number and the tab bar. --}}
@push('css_or_js')
<link rel="stylesheet" href="{{ dynamicAsset(path:'public/assets/back-end/css/admin-account-directory.css') }}?v=3">
<style>
.vendor-profile-page .vp-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:8px 16px;margin-bottom:14px}
.vendor-profile-page .vp-head h1{margin:0;font-size:24px;font-weight:800;color:var(--v2-fg,#172942)}
.vendor-profile-page .vp-head p{margin:2px 0 0;color:var(--v2-fg-dim,#5a6b82)}
.vendor-profile-page .vp-tabs{margin-bottom:18px}
.vendor-profile-page .vp-summary{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.vendor-profile-page .vp-summary a{display:flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid var(--v2-border,#dbe4f0);border-radius:50px;background:var(--v2-surface,#fff);color:var(--v2-fg,#33475f);font-weight:600;text-decoration:none}
.vendor-profile-page .vp-summary a strong{min-width:24px;padding:1px 7px;border-radius:50px;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#172942);font-size:12px;text-align:center}
.vendor-profile-page .vp-summary a.is-active{background:var(--v2-primary,#1a428a);border-color:var(--v2-primary,#1a428a);color:#fff!important}
.vendor-profile-page .vp-summary a.is-active strong{background:var(--v2-surface,#fff);color:var(--v2-primary,#1a428a)}
.vendor-profile-page .vp-search{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.vendor-profile-page .vp-search{flex-direction:row;flex-wrap:nowrap}.vendor-profile-page .vp-search .form-control,.vendor-profile-page .vp-search .form-select{width:auto;min-height:40px}.vendor-profile-page .vp-search input[type=search]{min-width:240px}@media(max-width:700px){.vendor-profile-page .vp-search{flex-wrap:wrap}.vendor-profile-page .vp-search input[type=search]{min-width:0;flex:1 1 100%}}
.vendor-profile-page .vp-chip{display:inline-flex;align-items:center;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#33475f);white-space:nowrap}
.vendor-profile-page .vp-chip.is-good{background:#e1f4e8;color:#14603a}
.vendor-profile-page .vp-chip.is-warn{background:#fff3dd;color:#7a4b00}
.vendor-profile-page .vp-chip.is-bad{background:#fdeceb;color:#a4231a}
.vendor-profile-page .vp-chip.is-info{background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a)}
.vendor-profile-page .vp-muted{font-size:12px;color:var(--v2-fg-dim,#5a6b82)}
.vendor-profile-page .directory-table td{vertical-align:middle}
.vendor-profile-page .vp-product{display:flex;align-items:center;gap:12px;min-width:220px}
.vendor-profile-page .vp-product img{width:48px;height:48px;object-fit:contain;border:1px solid var(--v2-border,#dbe4f0);border-radius:10px;background:var(--v2-surface,#fff)}
.vendor-profile-page .vp-product a{font-weight:700;color:var(--v2-fg,#172942)}
.vendor-profile-page .vp-amount{font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
</style>
@endpush
<header class="vp-head">
    <div>
        <h1>{{ $seller?->shop?->name ?: trim($seller->f_name.' '.$seller->l_name) }}</h1>
        <p>ملف التاجر · <bdi>{{ \App\Services\AdministrativeReferenceService::format('vendor', (int) $seller->id) }}</bdi></p>
    </div>
</header>
<div class="vp-tabs">@include('admin-views.vendor.profile._tabs', ['seller' => $seller, 'vendorTabActive' => $vendorTabActive])</div>
