{{-- One tab bar for every vendor profile page. Clearance sale, reviews, settings and package/commission are not part of the profile. --}}
@php
    $vendorTabActive = $vendorTabActive ?? 'overview';
    $vendorTabs = ['overview' => ['الملف', route('admin.vendors.view', $seller->id)]];
    if ($seller->status !== 'pending') {
        $vendorTabs += [
            'order' => ['الطلبات', route('admin.vendors.view', ['id' => $seller->id, 'tab' => 'order'])],
            'product' => ['المنتجات', route('admin.vendors.view', ['id' => $seller->id, 'tab' => 'product'])],
            'transaction' => ['المعاملات', route('admin.vendors.view', ['id' => $seller->id, 'tab' => 'transaction'])],
            'accounts' => ['المحفظة والمديونيات', route('admin.vendors.accounts.index', ['page' => 'list', 'seller_id' => $seller->id])],
        ];
    }
@endphp
<ul class="nav nav-pills nav--tab vendor-tabs">
    @foreach($vendorTabs as $key => [$label, $url])
        <li class="nav-item"><a @class(['nav-link', 'active' => $vendorTabActive === $key]) @if($vendorTabActive === $key) aria-current="page" @endif href="{{ $url }}">{{ $label }}</a></li>
    @endforeach
</ul>
@once
<style>
.nav--tab-wrapper:has(.vendor-tabs) .nav--tab__prev,.nav--tab-wrapper:has(.vendor-tabs) .nav--tab__next{display:none!important}
.vendor-tabs{display:flex;flex-wrap:wrap;gap:6px;padding:6px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff)}
.vendor-tabs .nav-link{min-height:40px;display:flex;align-items:center;padding:8px 16px;border-radius:10px;color:var(--v2-fg,#33475f);font-weight:600}
.vendor-tabs .nav-link:hover{background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a)}
.vendor-tabs .nav-link.active,.vendor-tabs .nav-link.active:hover{background:var(--v2-primary,#1a428a);color:#fff!important}
</style>
@endonce
