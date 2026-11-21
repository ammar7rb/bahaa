@php
    $careFooterPages = $web_config['business_pages']->reject(fn ($page) => in_array($page['slug'], ['buy-now-pay-later', 'medical-devices-accessories', 'terms-and-conditions', 'privacy-policy']));
    $careFooterArabic = getLanguageCode(country_code: getDefaultLanguage()) === 'ar';
    $careFooterAddress = getWebConfig(name: 'shop_address');
@endphp
<footer class="footer care-footer">
    <div class="container">
        <div class="care-footer-grid">
            <section class="care-footer-brand" aria-label="{{ $web_config['company_name'] ?: 'SIGMA' }}">
                <img width="180" height="68" loading="lazy" alt="{{ $web_config['company_name'] ?: 'SIGMA' }}" class="ba-platform-logo" src="{{ getStorageImages(path: $web_config['footer_logo'], type:'logo') }}">
                <ul class="care-footer-contact">
                    @if($careFooterAddress)<li><i class="bi bi-geo-alt" aria-hidden="true"></i><span>{{ $careFooterAddress }}</span></li>@endif
                    @if($web_config['email'])<li><i class="bi bi-envelope" aria-hidden="true"></i><a href="mailto:{{ $web_config['email'] }}" translate="no">{{ $web_config['email'] }}</a></li>@endif
                </ul>
                @if((isset($web_config['android']['status']) && $web_config['android']['status']) || (isset($web_config['ios']['status']) && $web_config['ios']['status']))
                    <div class="care-footer-apps">
                        @if(isset($web_config['android']['status']) && $web_config['android']['status'])
                            <a href="{{ $web_config['android']['link'] }}"><img src="{{ theme_asset('assets/img/media/google-play.png') }}" loading="lazy" alt="Google Play" width="150" height="46"></a>
                        @endif
                        @if(isset($web_config['ios']['status']) && $web_config['ios']['status'])
                            <a href="{{ $web_config['ios']['link'] }}"><img src="{{ theme_asset('assets/img/media/app-store.png') }}" loading="lazy" alt="App Store" width="150" height="46"></a>
                        @endif
                    </div>
                @endif
            </section>
            <nav class="care-footer-column" aria-labelledby="care-footer-accounts">
                <h2 id="care-footer-accounts">{{ translate('accounts') }}</h2>
                <ul>
                    <li>
                        @if(auth('customer')->check())
                            <a href="{{ route('user-profile') }}">{{ translate('profile') }}</a>
                        @else
                            <button type="button" data-bs-toggle="modal" data-bs-target="#loginModal">{{ translate('profile') }}</button>
                        @endif
                    </li>
                    <li><a href="#careSupportPanel" data-bs-toggle="offcanvas" aria-controls="careSupportPanel">{{ $careFooterArabic ? 'المساعدة والدعم' : 'Help & Support' }}</a></li>
                </ul>
            </nav>
            <nav class="care-footer-column" aria-labelledby="care-footer-links">
                <h2 id="care-footer-links">{{ translate('quick_links') }}</h2>
                <ul>
                    @if($web_config['flash_deals'] && count($web_config['flash_deals_products']) > 0)
                        <li><a href="{{ route('flash-deals',['id' => $web_config['flash_deals']['id']]) }}">{{ translate('flash_deals') }}</a></li>
                    @endif
                    <li><a href="{{ route('featured-products') }}">{{ translate('featured_products') }}</a></li>
                    <li><a href="{{ route('latest-products') }}">{{ translate('latest_products') }}</a></li>
                    @if(Route::has('frontend.blog.index') && getWebConfig(name: 'blog_feature_active_status'))
                        <li><a href="{{ route('frontend.blog.index') }}">{{ translate('blogs') }}</a></li>
                    @endif
                </ul>
            </nav>
            @if(count($careFooterPages))
                <nav class="care-footer-column" aria-labelledby="care-footer-other">
                    <h2 id="care-footer-other">{{ translate('other') }}</h2>
                    <ul>
                        @foreach($careFooterPages->sortByDesc('default_status') as $businessPage)
                            <li><a href="{{ route('business-page.view', ['slug' => $businessPage['slug']]) }}">{{ $businessPage['slug'] === 'terms-and-conditions' ? $businessPage['title'] : Str::limit(translate($businessPage['title']), 25, '…') }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
        <form class="care-footer-newsletter" action="{{ route('subscription') }}" method="post">
            @csrf
            <div class="care-footer-newsletter-copy">
                <h2><i class="bi bi-send-fill" aria-hidden="true"></i> {{ translate('newsletter') }}</h2>
                <p>{{ translate('subscribe_our_newsletter_to_get_latest_updates') }}</p>
            </div>
            <div class="care-footer-newsletter-field">
                <label class="visually-hidden" for="care-footer-email">{{ translate('enter_your_email') }}</label>
                <input type="email" id="care-footer-email" name="subscription_email" class="form-control" placeholder="{{ translate('enter_your_email') }}…" autocomplete="email" spellcheck="false" required>
                <button type="submit" class="btn btn-primary">{{ translate('submit') }}</button>
            </div>
        </form>
    </div>
</footer>
