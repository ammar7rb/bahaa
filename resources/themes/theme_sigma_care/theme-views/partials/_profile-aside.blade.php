@php
    $customer_info = auth('customer')->user();
    $asideMenu = [
        ['user-profile', 'user-profile|user-account|account-address*', 'bi-person', orderUiText('customer.account_profile')],
        ['account-oder', 'account-oder|account-order*|customer/tracking*', 'bi-box-seam', orderUiText('customer.account_orders')],
        ['wallet', 'wallet*', 'bi-wallet2', orderUiText('customer.account_wallet')],
        ['customer.subscription.index', 'customer/subscription*', 'bi-calendar-check', orderUiText('customer.account_subscriptions')],
        ['customer.settings', 'account-settings|customer/account-deletion*', 'bi-gear', orderUiText('customer.account_settings')],
        ['customer.messages.index', 'account-messages|account-tickets|support-ticket*', 'bi-headset', orderUiText('customer.account_support')],
    ];
@endphp
@once
    @push('css_or_js')<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-dashboard.css') }}?v=20261125">@endpush
@endonce
<div class="col-lg-3 cd-aside">
    <div class="card profile-sidebar-sticky cd-aside__card">
        <div class="cd-aside__head">
            <button type="button" class="d-lg-none cd-aside__toggle profile-menu-toggle" aria-label="القائمة"><i class="bi bi-list" aria-hidden="true"></i></button>
            {{-- Clicking the photo changes it. --}}
            <label class="cd-aside__avatar cd-avatar-change" title="تغيير الصورة" data-avatar-upload="{{ route('customer.profile-image') }}">
                <img class="img-fit dark-support" src="{{ getStorageImages(path: $customer_info->image_full_url, type:'avatar') }}" alt="صورتك الشخصية" data-avatar-image>
                <span class="cd-avatar-change__badge" aria-hidden="true"><i class="bi bi-camera"></i></span>
                <input type="file" class="visually-hidden" accept="image/jpeg,image/png,image/webp" aria-label="تغيير الصورة الشخصية" data-avatar-input>
            </label>
            <p class="cd-avatar-change__status" role="status" aria-live="polite" data-avatar-status hidden></p>
            <div class="cd-aside__who">
                <h5 class="cd-aside__name">{{ $customer_info->f_name }} {{ $customer_info->l_name }}</h5>
                <div class="cd-aside__tags">
                    <bdi class="cd-aside__ref" dir="ltr">{{ $customer_info->administrative_reference }}</bdi>
                    <span class="cd-aside__status" data-account-status="{{ $customer_info->is_active ? 'active' : 'suspended' }}">{{ $customer_info->is_active ? 'نشط' : 'معلق' }}</span>
                </div>
                <small class="cd-aside__joined">عضو منذ <bdi>{{ date('Y/m/d', strtotime($customer_info->created_at)) }}</bdi></small>
            </div>
        </div>
        <div class="profile-menu-aside cd-aside__menu">
            <div class="profile-menu-aside-close d-lg-none">
                <i class="bi bi-x-lg text-primary"></i>
            </div>
            <ul class="list-unstyled profile-menu mb-0">
                @foreach($asideMenu as [$menuRoute, $patterns, $icon, $label])
                    @php
                        $asideActive = request()->is(...explode('|', $patterns));
                    @endphp
                    <li @class(['active' => $asideActive])><a href="{{ route($menuRoute) }}" @if($asideActive) aria-current="page" @endif><i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a></li>
                @endforeach
                <li class="cd-aside__logout"><a href="{{ route('customer.auth.logout') }}"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>{{ orderUiText('customer.account_sign_out') }}</span></a></li>
            </ul>
        </div>
        <div class="aside-overlay"></div>
    </div>
</div>
@once
@push('script')
<script>
(() => {
    const box = document.querySelector('[data-avatar-upload]');
    if (!box) return;
    const input = box.querySelector('[data-avatar-input]'), image = box.querySelector('[data-avatar-image]');
    const status = document.querySelector('[data-avatar-status]');
    const say = (text, bad) => { status.hidden = !text; status.textContent = text; status.classList.toggle('is-error', !!bad); };
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return say('اختار صورة JPG أو PNG أو WEBP.', true);
        if (file.size > 5 * 1024 * 1024) return say('الصورة أكبر من 5 ميجا. اختار صورة أصغر.', true);
        const previous = image.src;
        image.src = URL.createObjectURL(file);
        box.classList.add('is-busy'); say('جاري حفظ الصورة…');
        const data = new FormData(); data.append('image', file);
        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('meta[name="_token"]')?.content || '';
            const response = await fetch(box.dataset.avatarUpload, {method: 'POST', body: data, credentials: 'same-origin', headers: {'X-CSRF-TOKEN': token, Accept: 'application/json'}});
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result?.errors?.image?.[0] || result?.message || 'تعذر حفظ الصورة. حاول تاني.');
            if (result.image_full_url?.path) image.src = result.image_full_url.path;
            say('اتغيّرت الصورة.');
            setTimeout(() => say(''), 2500);
        } catch (error) { image.src = previous; say(error.message, true); }
        finally { box.classList.remove('is-busy'); input.value = ''; }
    });
})();
</script>
@endpush
@endonce
