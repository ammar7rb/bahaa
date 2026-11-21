@once
@push('css_or_js')
<style>
.sigma-products-nav{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1.25rem}.sigma-products-nav a{display:inline-flex;align-items:center;gap:.5rem;min-height:42px;padding:.6rem 1rem;border:1px solid var(--bs-border-color,#e5e7eb);border-radius:12px;text-decoration:none;color:inherit;transition:background-color .15s,border-color .15s}.sigma-products-nav a[aria-current=page]{color:var(--bs-primary,#0b7e84);border-color:currentColor;background:var(--bs-primary-bg-subtle,rgba(11,126,132,.08))}.sigma-products-nav a:hover{border-color:var(--bs-primary,#0b7e84)}.sigma-products-nav a:focus-visible{outline:2px solid currentColor;outline-offset:3px}@media(max-width:575px){.sigma-products-nav a{flex:1 1 45%;font-size:12px;justify-content:center}}
/* One look for every product-management page. */
.content:has(>.sigma-products-nav) h1.h2{display:flex;align-items:center;gap:8px;font-size:22px;font-weight:800}
.content:has(>.sigma-products-nav)>p.text-muted,.content:has(>.sigma-products-nav) section>p.text-muted{font-size:13px;max-width:900px}
.content:has(>.sigma-products-nav) .card{border-radius:16px;overflow:hidden}
.content:has(>.sigma-products-nav) .table th{font-size:12px;font-weight:700;white-space:nowrap;color:var(--bs-secondary-color,#5b6b80)}
.content:has(>.sigma-products-nav) .table td{font-size:13px;vertical-align:middle}
.content:has(>.sigma-products-nav) .table td img{width:48px;height:48px;object-fit:contain!important;border-radius:12px!important;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff}
.content:has(>.sigma-products-nav) form.d-flex .form-control,.content:has(>.sigma-products-nav) select.form-control{border-radius:12px;min-height:42px}
.content:has(>.sigma-products-nav) .btn{border-radius:12px}
.sigma-products-nav a[aria-current=page]{background:#2563eb;border-color:#2563eb;color:#fff}
</style>
@endpush
@endonce
<nav class="sigma-products-nav" aria-label="إدارة المنتجات">
@foreach([
 ['admin.products.all','fi-rr-box-open','كل المنتجات'],
 ['admin.products.order','fi-rr-sort-amount-down','ترتيب الظهور'],
 ['admin.products.credit-listings','fi-rr-credit-card','منتجات الائتمان'],
 ['admin.products.credit-requests','fi-rr-comment-alt','طلبات الائتمان']
] as [$route,$icon,$label])
<a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif><i class="fi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
@endforeach
</nav>
