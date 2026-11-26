<div class="page-header border-0 mb-4">
    <div class="position-relative nav--tab-wrapper">
        @include('admin-views.vendor.profile._tabs', ['seller' => $seller, 'vendorTabActive' => 'overview'])
        <div class="nav--tab__prev"><button type="button" class="btn btn-circle border-0 bg-white text-primary"><i class="fi fi-sr-angle-left"></i></button></div>
        <div class="nav--tab__next"><button type="button" class="btn btn-circle border-0 bg-white text-primary"><i class="fi fi-sr-angle-right"></i></button></div>
    </div>
</div>
