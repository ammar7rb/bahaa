@if(config('vendor_product_workspace.enabled'))
    @php($workspaceService = app(\App\Services\VendorProductWorkspaceService::class))
    @php($vendorWorkspace = $workspaceService->state($product))
    @if($vendorWorkspace)
        @php($vendorShownActive = $workspaceService->vendorDisplayActive($vendorWorkspace))
        @php($vendorInSlot = $workspaceService->inAdvertisingSlot($vendorWorkspace))
        <div class="alert badge-soft-info mb-3" role="status">
            <strong dir="ltr">AD-{{ $vendorWorkspace->private_reference }}</strong>
            <p class="mb-0 mt-1">هذه بيانات إعلانك المحفوظة كما أرسلتها.</p>
            <span class="badge {{ $vendorShownActive ? 'badge-soft-success' : 'badge-soft-danger' }} mt-2">{{ $vendorShownActive ? 'نشط' : 'موقوف' }}</span>
            <span class="badge {{ $vendorInSlot ? 'badge-soft-success' : 'badge-soft-warning' }} mt-2">{{ $vendorInSlot ? 'داخل مساحة إعلانية' : 'خارج المساحة الإعلانية' }}</span>
            @unless($vendorInSlot)
                <p class="mb-0 mt-2">المنتج ظاهر للعملاء، لكن طلباته لن تظهر لك إلا بعد وضعه في مساحة إعلانية.
                    <a href="{{ route('vendor.products.list', ['type' => 'all', 'section' => 'slots']) }}">{{ translate('phase5_manage_spaces') }}</a></p>
            @endunless
            @if(!$vendorShownActive)
                <p class="mb-0 mt-2">أوقفت هذا الإعلان، ولن يظهر للعملاء حتى تعيد تفعيله.</p>
            @endif
            @if($vendorWorkspace->legacy_exempt)
                <p class="mb-0 mt-2">{{ translate('legacy_vendor_product_permanent_exemption') }}</p>
            @endif
        </div>
    @endif
@endif
