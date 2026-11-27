{{-- A suspended customer keeps browsing; this says why buying and account actions are closed. --}}
@if(\App\Http\Middleware\RestrictSuspendedAccounts::customerIsSuspended(auth('customer')->user()))
<div class="sigma-suspended-banner" role="status" dir="rtl">
    <span>{{ \App\Http\Middleware\RestrictSuspendedAccounts::CUSTOMER_MESSAGE }}</span>
    <a href="{{ route('account-tickets') }}">راسل الإدارة</a>
</div>
<style>
.sigma-suspended-banner{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 16px;padding:10px 16px;background:#fff4e0;border-bottom:1px solid #f2d6a2;color:#7a4b00;font-size:14px;font-weight:600;text-align:center}
.sigma-suspended-banner a{padding:4px 12px;border-radius:8px;background:#7a4b00;color:#fff;text-decoration:none;font-weight:700}
.sigma-suspended-banner a:focus-visible{outline:2px solid #7a4b00;outline-offset:2px}
.sigma-suspended-banner.is-flash{animation:sigma-suspended-flash .6s ease 2}
@keyframes sigma-suspended-flash{50%{background:#ffe2ad}}
@media(prefers-reduced-motion:reduce){.sigma-suspended-banner.is-flash{animation:none}}
</style>
<script>
(function () {
    var message = @json(\App\Http\Middleware\RestrictSuspendedAccounts::CUSTOMER_MESSAGE);
    function tell() {
        var banner = document.querySelector('.sigma-suspended-banner');
        if (window.toastr) window.toastr.error(message);
        if (banner) { banner.classList.remove('is-flash'); void banner.offsetWidth; banner.classList.add('is-flash'); banner.scrollIntoView({block: 'nearest'}); }
    }
    function isSuspended(status, body) {
        return status === 403 && body && (body.code === 'account_suspended' || body.account_suspended === true);
    }
    // jQuery requests (add to cart, wishlist, reviews...) answered with the suspension message.
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery) window.jQuery(document).ajaxError(function (event, xhr) {
            if (isSuspended(xhr.status, xhr.responseJSON)) tell();
        });
    });
    // fetch() requests too.
    if (window.fetch) {
        var original = window.fetch;
        window.fetch = function () {
            return original.apply(this, arguments).then(function (response) {
                if (response.status === 403) response.clone().json().then(function (body) { if (isSuspended(403, body)) tell(); }).catch(function () {});
                return response;
            });
        };
    }
})();
</script>
@endif
