<?php

use App\Enums\ViewPaths\Web\ProductCompare;
use App\Enums\ViewPaths\Web\ShopFollower;
use App\Http\Controllers\Customer\Auth\CustomerAuthController;
use App\Http\Controllers\Customer\Auth\ForgotPasswordController;
use App\Http\Controllers\Customer\Auth\LoginController;
use App\Http\Controllers\Customer\Auth\RegisterController;
use App\Http\Controllers\Customer\Auth\SocialAuthController;
use App\Http\Controllers\Customer\CustomerPurchasePackageController;
use App\Http\Controllers\Customer\PaymentController;
use App\Http\Controllers\Customer\PostPurchaseInvoiceController;
use App\Http\Controllers\Customer\RewardPointController;
use App\Http\Controllers\Customer\SystemController;
use App\Http\Controllers\Payment_Methods\BkashPaymentController;
use App\Http\Controllers\Payment_Methods\FlutterwaveV3Controller;
use App\Http\Controllers\Payment_Methods\LiqPayController;
use App\Http\Controllers\Payment_Methods\MercadoPagoController;
use App\Http\Controllers\Payment_Methods\PaymobController;
use App\Http\Controllers\Payment_Methods\PaypalPaymentController;
use App\Http\Controllers\Payment_Methods\PaystackController;
use App\Http\Controllers\Payment_Methods\PaytabsController;
use App\Http\Controllers\Payment_Methods\PaytmController;
use App\Http\Controllers\Payment_Methods\RazorPayController;
use App\Http\Controllers\Payment_Methods\SenangPayController;
use App\Http\Controllers\Payment_Methods\SslCommerzPaymentController;
use App\Http\Controllers\Payment_Methods\StripePaymentController;
use App\Http\Controllers\Web\CartController;
use App\Http\Controllers\Web\ChattingController;
use App\Http\Controllers\Web\CouponController;
use App\Http\Controllers\Web\CurrencyController;
use App\Http\Controllers\Web\DigitalProductDownloadController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\PageController;
use App\Http\Controllers\Web\ProductCompareController;
use App\Http\Controllers\Web\ProductDetailsController;
use App\Http\Controllers\Web\ProductListController;
use App\Http\Controllers\Web\ReviewController;
use App\Http\Controllers\Web\Shop\ShopFollowerController;
use App\Http\Controllers\Web\ShopViewController;
use App\Http\Controllers\Web\UserLoyaltyController;
use App\Http\Controllers\Web\UserProfileController;
use App\Http\Controllers\Web\UserWalletController;
use App\Http\Controllers\Web\WebController;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/
Route::get('medical-devices', [\App\Http\Controllers\Web\MedicalDeviceController::class, 'index'])->name('medical-devices.index');
Route::get('medical-devices/{device}', [\App\Http\Controllers\Web\MedicalDeviceController::class, 'show'])->whereNumber('device')->name('medical-devices.show');
Route::post('medical-devices/{device}/inquire', [\App\Http\Controllers\Web\MedicalDeviceController::class, 'inquire'])->whereNumber('device')->middleware('throttle:20,1')->name('medical-devices.inquire');
Route::post('medical-devices/{device}/purchase-request', [\App\Http\Controllers\Web\MedicalDeviceController::class, 'purchaseRequest'])->whereNumber('device')->middleware(['customer', 'throttle:20,1'])->name('medical-devices.purchase-request');
Route::get('/image-proxy', function () {
    $url = request('url');
    if (!$url) {
        abort(400, 'Missing url parameter');
    }
    $response = Http::withHeaders(['User-Agent' => 'Laravel-Image-Proxy'])->get($url);
    return response($response->body(), $response->status())
        ->header('Content-Type', $response->header('Content-Type'))
        ->header('Access-Control-Allow-Origin', '*');
});

Route::controller(WebController::class)->group(function () {
    Route::get('maintenance-mode', 'maintenance_mode')->name('maintenance-mode');
});

Route::controller(\App\Http\Controllers\Customer\PasswordRecoveryController::class)->prefix('customer/password-recovery')->name('customer.password-recovery.')->group(function(){
    Route::get('/', 'form')->name('form');
    Route::post('request','request')->middleware('throttle:5,1,customer-recovery:')->name('request');
    Route::get('change','changeForm')->middleware('customer')->name('change-form');
    Route::post('change','change')->middleware(['customer','throttle:5,1,customer-recovery-change:'])->name('change');
});
Route::group(['namespace' => 'Web', 'middleware' => ['maintenance_mode', 'guestCheck']], function () {
    Route::group(['prefix' => 'product-compare', 'as' => 'product-compare.'], function () {
        Route::controller(ProductCompareController::class)->group(function () {
            Route::get(ProductCompare::INDEX[URI], 'index')->name('index')->middleware('customer');
            Route::post(ProductCompare::INDEX[URI], 'add');
            Route::get(ProductCompare::DELETE[URI], 'delete')->name('delete');
            Route::get(ProductCompare::DELETE_ALL[URI], 'deleteAllCompareProduct')->name('delete-all');
        });
    });
    Route::post(ShopFollower::SHOP_FOLLOW[URI], [ShopFollowerController::class, 'followOrUnfollowShop'])->name('shop-follow');
});

Route::group(['namespace' => 'Web', 'middleware' => ['maintenance_mode', 'guestCheck']], function () {

    Route::controller(HomeController::class)->group(function () {
        Route::get('/', 'index')->name('home');
    });

    Route::controller(WebController::class)->group(function () {
        Route::get('quick-view', 'getQuickView')->name('quick-view');
        Route::get('searched-products', 'getSearchedProducts')->name('searched-products');
    });

    Route::group(['middleware' => ['customer']], function () {
        Route::controller(ReviewController::class)->group(function () {
            Route::post('review', 'add')->name('review.store');
            Route::post('submit-deliveryman-review', 'addDeliveryManReview')->name('submit-deliveryman-review');
            Route::post('review-delete-image', 'deleteReviewImage')->name('delete-review-image');
        });
    });

    Route::controller(WebController::class)->group(function () {
        Route::get('checkout-details', 'checkout_details')->name('checkout-details');
        Route::get('checkout-payment', 'checkout_payment')->name('checkout-payment');
        Route::get('checkout-review', 'checkout_payment')->name('checkout-review');
        Route::get('checkout-complete', 'getCashOnDeliveryCheckoutComplete')->name('checkout-complete');
        Route::post('offline-payment-checkout-complete', 'getOfflinePaymentCheckoutComplete')->name('offline-payment-checkout-complete');
        Route::get('order-placed', 'order_placed')->name('order-placed');
        Route::get('order-placed-success', 'getOrderPlaceView')->name('order-placed-success');
        Route::get('shop-cart', 'shop_cart')->name('shop-cart');
        Route::post('order_note', 'order_note')->name('order_note');
        Route::get('digital-product-download/{id}', 'getDigitalProductDownload')->name('digital-product-download');
        Route::post('digital-product-download-otp-verify', 'getDigitalProductDownloadOtpVerify')->name('digital-product-download-otp-verify');
        Route::post('digital-product-download-otp-reset', 'getDigitalProductDownloadOtpReset')->name('digital-product-download-otp-reset');
        Route::get('pay-offline-method-list', 'pay_offline_method_list')->name('pay-offline-method-list')->middleware('guestCheck');
        Route::get('checkout-complete-wallet', 'checkout_complete_wallet')->name('checkout-complete-wallet');

        Route::post('subscription', 'subscription')->name('subscription');
        // Seller discovery is intentionally unavailable to customers on this platform.
        Route::get('search-shop', 'search_shop')->middleware('hide_public_seller_information')->name('search-shop');

        Route::get('categories', 'getAllCategoriesView')->name('categories');
        Route::get('category-ajax/{id}', 'categories_by_category')->name('category-ajax');

        Route::get('brands', 'getAllBrandsView')->name('brands');
        Route::get('vendors', 'getAllVendorsView')->middleware('hide_public_seller_information')->name('vendors');
        Route::get('seller-profile/{id}', 'seller_profile')->middleware('hide_public_seller_information')->name('seller-profile');
    });

    Route::controller(PageController::class)->group(function () {
        Route::get('buy-now-pay-later', 'getPageView')->defaults('slug', 'buy-now-pay-later')->name('buy-now-pay-later');
        Route::get('medical-devices-accessories', 'getPageView')->defaults('slug', 'medical-devices-accessories')->name('medical-devices-accessories');
        Route::get('buy-now-pay-later/products', [\App\Http\Controllers\Web\ProductCreditRequestController::class, 'index'])->name('credit-products');
        Route::post('credit-requests/{product}', [\App\Http\Controllers\Web\ProductCreditRequestController::class, 'store'])->middleware(['customer', 'throttle:credit-requests'])->name('credit-requests.store');
        Route::post('buy-now-pay-later/request', [\App\Http\Controllers\Web\CreditRequestController::class, 'store'])->middleware('throttle:credit-requests')->name('credit-request.store');
        Route::get('business-page/{slug}', 'getPageView')->name('business-page.view');
        Route::get('contacts', 'getContactView')->name('contacts');
        Route::get('helpTopic', 'getHelpTopicView')->name('helpTopic');
    });

    Route::controller(ProductDetailsController::class)->group(function () {
        Route::get('/product/{slug}', 'index')->name('product');
    });

    Route::controller(ProductListController::class)->group(function () {
        Route::get('products', 'products')->name('products');
        Route::get('flash-deals/{id}', 'getFlashDealsView')->name('flash-deals');
        Route::post('flash-deals/{id}', 'getFlashDealsProducts');

        Route::get('brand/{slug}', 'getBrandProductsView')->name('brand-products');
        Route::get('category/{slug}', 'getCategoryProductsView')->name('category-products');
        Route::get('featured-products', 'getFeaturedProductsView')->name('featured-products');
        Route::get('featured-deal-products', 'getFeaturedDealProductsView')->name('featured-deal-products');
        Route::get('latest-products', 'getLatestProductsView')->name('latest-products');
        Route::get('best-selling-products', 'getBestSellingProductsView')->name('best-selling-products');
        Route::get('top-rated-products', 'getTopRatedProductsView')->name('top-rated-products');
        Route::get('most-favorite-products', 'getMostFavoriteProductsView')->name('most-favorite-products');
        Route::get('discounted-products', 'getDiscountedProductsView')->name('discounted-products');
        Route::get('clearance-sale-products', 'getClearanceSaleProductsView')->name('clearance-sale-products');
    });

    Route::controller(ShopViewController::class)->group(function () {
        Route::post('ajax-filter-products', 'filterProductsAjaxResponse')->name('ajax-filter-products');
    });

    Route::controller(WebController::class)->group(function () {
        Route::post('/products-view-style', 'product_view_style')->name('product_view_style');
        Route::post('review-list-product', 'review_list_product')->name('review-list-product');
        Route::post('review-list-shop', 'getShopReviewList')->middleware('hide_public_seller_information')->name('review-list-shop');
        Route::get('wishlists', 'viewWishlist')->name('wishlists')->middleware('customer');
        Route::post('store-wishlist', 'storeWishlist')->name('store-wishlist');
        Route::post('delete-wishlist', 'deleteWishlist')->name('delete-wishlist');
        Route::get('delete-wishlist-all', 'deleteAllWishListItems')->name('delete-wishlist-all')->middleware('customer');
        Route::get('searched-products-for-compare', 'getSearchedProductsForCompareList')->name('searched-products-compare'); // theme fashion compare list
    });

    Route::controller(CurrencyController::class)->group(function () {
        Route::post('/currency', 'changeCurrency')->name('currency.change');
    });

    Route::controller(UserProfileController::class)->group(function () {
        Route::group(['prefix' => 'support-ticket', 'as' => 'support-ticket.', 'middleware' => 'customer'], function () {
            Route::get('activation-status', 'activationStatus')->name('activation-status');
            Route::get('{id}', [\App\Http\Controllers\Customer\SupportConversationController::class, 'show'])->name('index');
            Route::get('{id}/messages', 'ticketMessages')->name('messages');
            Route::get('{id}/attachments/{message}/{index}/download', [\App\Http\Controllers\ChatAttachmentController::class, 'customer'])->whereNumber('index')->name('attachments.download');
            Route::post('{id}', 'comment_submit')->name('comment');
            Route::post('{id}/close', 'support_ticket_close')->whereNumber('id')->middleware('throttle:20,1')->name('close');
        });
    });

    Route::controller(UserProfileController::class)->group(function () {
        Route::group(['prefix' => 'track-order', 'as' => 'track-order.'], function () {
            Route::get('', 'track_order')->name('index');
            Route::get('result-view', 'track_order_result')->middleware(\App\Http\Middleware\CustomerOrderTrackingBoundary::class)->name('result-view');
            Route::get('last', 'track_last_order')->name('last');
            Route::any('result', 'track_order_result')->middleware(\App\Http\Middleware\CustomerOrderTrackingBoundary::class)->name('result');
            Route::get('order-wise-result-view', 'track_order_wise_result')->name('order-wise-result-view');
        });
    });

    Route::controller(UserProfileController::class)->group(function () {
        Route::get('user-profile', 'user_profile')->name('user-profile')->middleware('customer'); //theme_aster
        Route::get('user-account', 'user_account')->name('user-account')->middleware('customer');
        Route::post('user-account-update', 'getUserProfileUpdate')->name('user-update')->middleware('customer');
        Route::post('user-account-picture', [\App\Http\Controllers\Customer\ProfileImageController::class, 'update'])->middleware('customer')->name('user-picture');
        Route::get('account-address-add', 'account_address_add')->name('account-address-add');
        Route::get('account-address', 'account_address')->name('account-address');
        Route::post('account-address-store', 'address_store')->name('address-store');
        Route::get('account-address-delete', 'address_delete')->name('address-delete');
        ROute::get('account-address-edit/{id}', 'address_edit')->name('address-edit');
        Route::post('account-address-update', 'address_update')->name('address-update');
        Route::get('account-payment', 'account_payment')->name('account-payment');
        // Corrected URL; the route name stays `account-oder` so existing route() calls keep working.
        Route::get('account-order', 'account_order')->name('account-oder')->middleware('customer');
        Route::get('account-oder', fn (\Illuminate\Http\Request $request) => redirect('/account-order'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301));
        Route::get('account-order-details', 'account_order_details')->name('account-order-details')->middleware('customer');
        Route::post('account-order-confirm-receipt/{id}', function (\Illuminate\Http\Request $request, int $id) {
            $customerId = (int) auth('customer')->id();
            $order = \App\Models\Order::where('customer_id', $customerId)->where('is_guest', false)->findOrFail($id);
            try {
                app(\App\Services\OrderLogisticsService::class)->confirmCustomerReceipt($order, $customerId);
            } catch (\DomainException $exception) {
                return redirect()->route('account-order-details', ['id' => $id])->withErrors(['receipt' => $exception->getMessage()]);
            }
            return redirect()->route('account-order-details', ['id' => $id])->with('success', 'تم تأكيد استلام الطلب.');
        })->whereNumber('id')->name('account-order-confirm-receipt')->middleware('customer');
        Route::get('account-order-details-vendor-info', 'account_order_details_seller_info')->name('account-order-details-vendor-info')->middleware(['customer', 'hide_public_seller_information']);
        Route::get('account-order-details-delivery-man-info', 'account_order_details_delivery_man_info')->name('account-order-details-delivery-man-info')->middleware('customer');
        Route::get('account-order-details-reviews', 'getAccountOrderDetailsReviewsView')->name('account-order-details-reviews')->middleware('customer');
        Route::get('generate-invoice/{id}', 'generate_invoice')->name('generate-invoice');
        Route::get('account-wishlist', 'account_wishlist')->name('account-wishlist'); //add to card not work
        Route::get('refund-request/{id}', 'refund_request')->whereNumber('id')->middleware('customer')->name('refund-request');
        Route::get('refund-details/{id}', 'refund_details')->whereNumber('id')->middleware('customer')->name('refund-details');
        Route::post('refund-store', 'store_refund')->middleware('customer')->name('refund-store');
        Route::get('account-tickets', [\App\Http\Controllers\Customer\SupportConversationController::class, 'index'])->middleware('customer')->name('account-tickets');
        Route::get('account-notifications', [\App\Http\Controllers\Customer\NotificationCenterController::class, 'index'])->middleware('customer')->name('customer.notifications.index');
        Route::get('account-order-tracking', [\App\Http\Controllers\Customer\OrderTrackingController::class, 'index'])->middleware('customer')->name('customer.tracking.index');
        Route::get('account-messages', [\App\Http\Controllers\Customer\SupportConversationController::class, 'index'])->middleware('customer')->name('customer.messages.index');
        Route::get('order-cancel/{id}', fn (int $id) => redirect()->route('account-order-details', ['id' => $id]))
            ->middleware('customer')->name('order-cancel');
        Route::post('ticket-submit', 'submitSupportTicket')->name('ticket-submit');
        Route::redirect('account-delete/{id}', '/account-settings')->middleware('customer')->name('account-delete');
        Route::get('refer-earn', 'refer_earn')->name('refer-earn')->middleware('customer');
        Route::get('user-coupons', 'user_coupons')->name('user-coupons')->middleware('customer');
        Route::get('user-restock-requests', 'restockRequestsView')->name('user-restock-requests')->middleware('customer');
        Route::get('user-restock-request-delete', 'deleteRestockRequest')->name('user-restock-request-delete')->middleware('customer');
    });

    // Customer-to-seller/delivery chat is intentionally unavailable. Customers
    // use the support-ticket center for administration communication.

    Route::post('customer/orders/{id}/cancellation', [\App\Http\Controllers\Customer\OrderCancellationRequestController::class, 'store'])
        ->middleware(['customer', 'throttle:10,1'])->name('customer.order.cancellation');
    Route::post('customer/order/{order}/package-cancellation', [\App\Http\Controllers\Customer\PackageOrderCancellationController::class, 'request'])->middleware(['customer', 'throttle:10,1'])->name('customer.order.package-cancellation');
    Route::post('customer/order/{order}/paid-cancellation', [\App\Http\Controllers\Customer\PaidOrderCancellationController::class, 'request'])->middleware(['customer', 'throttle:10,1'])->name('customer.order.paid-cancellation');
    Route::get('customer/communication', [\App\Http\Controllers\Customer\CommunicationController::class, 'index'])->middleware(['customer', 'throttle:60,1'])->name('customer.communication.index');
    Route::post('customer/contact-phones', [\App\Http\Controllers\Customer\ContactPhoneController::class, 'update'])->middleware(['customer','throttle:10,1'])->name('customer.contact-phones.update');
    Route::post('customer/support/reports', [\App\Http\Controllers\Customer\SupportConversationController::class, 'report'])->middleware(['customer', 'throttle:10,1,customer-support-report:'])->name('customer.support.report');
    Route::get('customer/purchasing-limit', [\App\Http\Controllers\Customer\PurchasingLimitController::class, 'show'])->name('customer.purchasing-limit');
    Route::post('customer/profile-image', [\App\Http\Controllers\Customer\ProfileImageController::class, 'update'])->middleware(['customer', 'throttle:10,1,customer-profile-image:'])->name('customer.profile-image');
    Route::get('account-photos/{kind}/{id}', [\App\Http\Controllers\Customer\AccountPhotoController::class, '__invoke'])
        ->withoutMiddleware(\App\Http\Middleware\GuestMiddleware::class)
        ->whereIn('kind', ['customer', 'seller'])->whereNumber('id')->name('account-photos.show');

    Route::get('wallet/withdrawals', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'index'])->middleware('customer')->name('customer.withdrawals.index');
    Route::post('wallet/withdrawals', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'store'])->middleware(['customer', 'throttle:5,1'])->name('customer.withdrawals.store');

    Route::view('account-settings', 'customer-account.settings')->middleware('customer')->name('customer.settings');
    Route::post('account-settings/password', [\App\Http\Controllers\Customer\AccountSettingsController::class, 'password'])
        ->middleware(['customer', 'throttle:5,1'])->name('customer.settings.password');

    Route::prefix('customer/account-deletion')->name('customer.deletion.')->middleware('customer')->controller('\App\Http\Controllers\Customer\AccountDeletionController')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('begin', 'begin')->middleware('throttle:5,1,customer-deletion-password:')->name('begin');
        Route::post('reason', 'reason')->middleware('throttle:10,1,customer-deletion-reason:')->name('reason');
        Route::post('finish', 'finish')->middleware('throttle:5,1,customer-deletion-password:')->name('finish');
    });
    Route::prefix('customer/subscription')->name('customer.subscription.')->middleware('customer')->controller('\App\Http\Controllers\Customer\MonthlySubscriptionController')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{payment}/cancel', 'cancel')->middleware('throttle:10,1,customer-package-cancel:')->name('cancel');
        Route::post('checkout', 'checkout')->middleware('throttle:10,1,customer-package-quote:')->name('checkout');
        Route::post('auto-renew', 'enableAutoRenew')->middleware('throttle:5,1')->name('auto-renew');
        Route::post('transact','transact')->middleware('throttle:10,1,customer-package-transaction:')->name('transact');
        Route::post('{payment}/wallet', 'wallet')->middleware('throttle:10,1,customer-package-wallet:')->name('wallet');
        Route::post('{payment}/offline', 'offline')->middleware('throttle:10,1,customer-package-transfer:')->name('offline');
    });

    Route::post('customer/orders/{order}/payment-proof/retry', [\App\Http\Controllers\Customer\OrderPaymentRetryController::class, 'submit'])->middleware(['customer', 'throttle:10,1'])->name('customer.order.payment-retry');

    Route::controller(UserWalletController::class)->group(function () {
        Route::get('customer-balances', 'balances')->name('customer-balances')->middleware('customer');
        Route::post('customer-balances/offline', [\App\Http\Controllers\Customer\CustomerBalanceDepositController::class, 'store'])->name('customer-balances.offline')->middleware(['customer', 'throttle:10,1']);
        Route::get('customer-balances/{deposit}/proof', [\App\Http\Controllers\Customer\CustomerBalanceDepositController::class, 'proof'])->name('customer-balances.proof')->middleware('customer');
        Route::get('wallet-account', 'myWalletAccount')->name('wallet-account'); //theme fashion
        Route::get('wallet', 'index')->name('wallet')->middleware('customer');
    });

    // Commerce contract v3: this second invoice is reached after the
    // merchandise payment and before an order can be released to its seller.
    Route::group(['prefix' => 'post-purchase-invoices', 'as' => 'post-purchase-invoices.', 'middleware' => 'customer'], function () {
        Route::get('/', [PostPurchaseInvoiceController::class, 'index'])->name('index');
        Route::get('{invoice}', [PostPurchaseInvoiceController::class, 'show'])->name('show');
        Route::get('{invoice}/state', [PostPurchaseInvoiceController::class, 'state'])->name('state');
        Route::post('{invoice}/pay-digital', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke'])->name('pay-digital');
        Route::post('{invoice}/use-insurance-balance', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke'])->name('use-insurance-balance');
        Route::post('{invoice}/offline-payment', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke'])->name('offline-payment');
    });

    Route::controller(UserLoyaltyController::class)->group(function () {
        Route::get('loyalty', 'index')->name('loyalty')->middleware('customer');
        Route::post('loyalty-exchange-currency', 'getLoyaltyExchangeCurrency')->name('loyalty-exchange-currency');
        Route::get('ajax-loyalty-currency-amount', 'getLoyaltyCurrencyAmount')->name('ajax-loyalty-currency-amount');
    });

    Route::controller(DigitalProductDownloadController::class)->group(function () {
        Route::group(['prefix' => 'digital-product-download-pos', 'as' => 'digital-product-download-pos.'], function () {
            Route::get('/', 'index')->name('index');
        });
    });

    Route::controller(ShopViewController::class)->group(function () {
        Route::get('vendor-shop/{slug}', 'seller_shop')->middleware('hide_public_seller_information')->name('vendor-shop');
        Route::get('ajax-shop-vacation-check', 'ajax_shop_vacation_check')->name('ajax-shop-vacation-check');
    });

    Route::controller(WebController::class)->group(function () {
        Route::post('vendor-shop/{id}', 'seller_shop_product')->middleware('hide_public_seller_information');
        Route::get('top-rated', [\App\Http\Controllers\Web\ProductListController::class, 'getTopRatedProductsView'])->name('topRated');
        Route::get('best-sell', [\App\Http\Controllers\Web\ProductListController::class, 'getBestSellingProductsView'])->name('bestSell');
        Route::get('new-product', [\App\Http\Controllers\Web\ProductListController::class, 'getLatestProductsView'])->name('newProduct');
    });

    Route::group(['prefix' => 'contact', 'as' => 'contact.'], function () {
        Route::get('conversation/{contact}', [\App\Http\Controllers\Web\ContactConversationController::class, 'show'])->name('conversation');
        Route::post('conversation/{contact}', [\App\Http\Controllers\Web\ContactConversationController::class, 'reply'])->middleware('throttle:15,1')->name('conversation.reply');
        Route::controller(WebController::class)->group(function () {
            Route::post('store', 'contact_store')->name('store');
            Route::get('/code/captcha/{tmp}', 'captcha')->name('default-captcha');
        });
    });
});

Route::group(['prefix' => 'cart', 'as' => 'cart.', 'namespace' => 'Web'], function () {
    Route::controller(CartController::class)->group(function () {
        Route::post('variant_price', 'getVariantPrice')->name('variant_price');
        Route::post('add', 'addToCart')->name('add');
        Route::post('add-all-to-cart', 'addAllToCartFromWishtList')->name('add-all-to-cart');
        Route::post('update-variation', 'update_variation')->name('update-variation'); //theme fashion
        Route::post('remove', 'removeFromCart')->name('remove');
        Route::get('remove-all', 'remove_all_cart')->name('remove-all'); //theme fashion
        Route::post('nav-cart-items', 'updateNavCart')->name('nav-cart');
        Route::post('floating-nav-cart-items', 'update_floating_nav')->name('floating-nav-cart-items'); // theme fashion floating nav
        Route::post('updateQuantity', 'updateQuantity')->name('updateQuantity');
        Route::post('updateQuantity-guest', 'updateQuantity_guest')->name('updateQuantity.guest');
        Route::post('order-again', 'orderAgain')->name('order-again')->middleware('customer');
        Route::post('select-cart-items', 'updateCheckedCartItems')->name('select-cart-items');
        Route::post('product-restock-request', 'addProductRestockRequest')->name('product-restock-request');
    });
});

Route::group(['prefix' => 'coupon', 'as' => 'coupon.', 'namespace' => 'Web'], function () {
    Route::controller(CouponController::class)->group(function () {
        Route::post('apply', 'apply')->name('apply');
        Route::get('remove', 'removeCoupon')->name('remove');
    });
});

Route::get('authentication-failed', function () {
    $errors = [];
    array_push($errors, ['code' => 'auth-001', 'message' => 'Unauthorized.']);
    return response()->json([
        'errors' => $errors
    ], 401);
})->name('authentication-failed');

Route::group(['namespace' => 'Customer', 'prefix' => 'customer', 'as' => 'customer.'], function () {

    Route::group(['namespace' => 'Auth', 'prefix' => 'auth', 'as' => 'auth.'], function () {

        Route::controller(CustomerAuthController::class)->group(function () {
            Route::get('login', 'loginView')->name('login');
            Route::post('login', 'loginSubmit')->middleware('throttle:10,1,customer-web-login:');
            Route::get('login/verify-account', 'loginVerifyPhone')->name('login.verify-account');
            Route::post('login/verify-account/submit', 'verifyAccount')->middleware('throttle:10,1,customer-web-otp:')->name('login.verify-account.submit');
            Route::get('login/update-info', 'updateInfo')->name('login.update-info');
            Route::post('login/update-info', 'updateInfoSubmit');
            Route::post('login/resend-otp-code', 'resendOTPCode')->middleware('throttle:5,1,customer-web-otp-send:')->name('resend-otp-code');
        });

        Route::controller(LoginController::class)->group(function () {
            Route::get('logout', 'logout')->name('logout');
            Route::get('get-login-modal-data', 'getLoginModalView')->name('get-login-modal-data');
        });

        Route::controller(RegisterController::class)->group(function () {
            Route::get('checkout-register', [\App\Http\Controllers\Customer\Auth\CheckoutRegistrationController::class, 'show'])->name('checkout-register');
            Route::post('checkout-register', [\App\Http\Controllers\Customer\Auth\CheckoutRegistrationController::class, 'store'])->middleware('throttle:5,1');
            Route::get('sign-up', 'getRegisterView')->name('sign-up');
            Route::post('sign-up', 'submitRegisterData')->middleware('throttle:5,1,customer-web-register:');
            Route::get('check-verification', 'verificationCheckView')->name('check-verification');
            Route::post('verify', 'verifyRegistration')->middleware('throttle:10,1,customer-web-otp:')->name('verify');
            Route::post('ajax-verify', 'ajax_verify')->middleware('throttle:10,1,customer-web-otp:')->name('ajax_verify');
            Route::post('resend-otp', 'resendOTPToCustomer')->middleware('throttle:5,1,customer-web-otp-send:')->name('resend_otp');
        });

        Route::controller(SocialAuthController::class)->group(function () {
            Route::get('login/{service}', 'redirectToProvider')->name('service-login');
            Route::get('login/{service}/callback', 'handleProviderCallback')->name('service-callback');
            Route::get('login/social/confirmation', 'socialLoginConfirmation')->name('social-login-confirmation');
            Route::post('login/social/confirmation/update', 'updateSocialLoginConfirmation')->name('social-login-confirmation.update');
            Route::post('login/social/verify-account', 'verifyAccount')->middleware('throttle:10,1,customer-web-otp:')->name('login.social.verify-account');
        });

        Route::controller(ForgotPasswordController::class)->group(function () {
            Route::get('recover-password', 'reset_password')->name('recover-password');
            Route::post('forgot-password', 'resetPasswordRequest')->middleware('throttle:5,1,customer-recovery:')->name('forgot-password');
            Route::post('verify-recover-password', 'verifyRecoverPassword')->middleware('throttle:10,1,customer-web-recovery-verify:')->name('verify-recover-password');
            Route::get('otp-verification', 'otp_verification')->name('otp-verification');
            Route::post('otp-verification', 'otp_verification_submit')->middleware('throttle:10,1,customer-web-recovery-verify:');
            Route::get('reset-password', 'resetPasswordView')->name('reset-password');
            Route::post('reset-password', 'resetPasswordSubmit')->middleware('throttle:5,1,customer-web-recovery-reset:')->name('password-recovery');
            Route::post('resend-otp-reset-password', 'resendPhoneOTPRequest')->middleware('throttle:5,1,customer-recovery:')->name('resend-otp-reset-password');
        });
    });

    Route::controller(SystemController::class)->group(function () {
        Route::get('set-payment-method/{name}', 'setPaymentMethod')->name('set-payment-method');
        Route::get('set-shipping-method', 'setShippingMethod')->name('set-shipping-method');
        Route::post('choose-shipping-address', 'getChooseShippingAddress')->name('choose-shipping-address');
        Route::post('choose-shipping-address-other', 'getChooseShippingAddressOther')->name('choose-shipping-address-other');
        Route::post('choose-billing-address', 'getChooseShippingAddress')->name('choose-billing-address');
    });

    // Customer purchase packages are suspended. Historical data stays in the database.

    Route::group(['prefix' => 'reward-points', 'as' => 'reward-points.', 'middleware' => ['auth:customer']], function () {
        Route::get('convert', [RewardPointController::class, 'convert'])->name('convert');
    });
});

Route::group(['namespace' => 'Customer', 'prefix' => 'customer', 'as' => 'customer.'], function () {
    Route::controller(PaymentController::class)->group(function () {
        Route::post('web-payment-request', 'payment')->name('web-payment-request');
        Route::post('customer-add-fund-request', 'customer_add_to_fund_request')->name('add-fund-request');
        Route::post('customer-order-edit-pay-amount', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke'])->name('customer-order-edit-pay-amount');
    });
});

Route::controller(PaymentController::class)->group(function () {
    Route::get('web-payment', 'web_payment_success')->name('web-payment-success');
    Route::get('payment-success', 'success')->name('payment-success');
    Route::get('payment-fail', 'fail')->name('payment-fail');
});

$isGatewayPublished = 0;
try {
    if (file_exists(base_path('Modules/Gateways/Addon/info.php'))) {
        $gatewayInfoData = include(base_path('Modules/Gateways/Addon/info.php'));
        $isGatewayPublished = $gatewayInfoData['is_published'] == 1 ? 1 : 0;
    }
} catch (Exception $exception) {
}

if (!$isGatewayPublished) {
    Route::group(['prefix' => 'payment'], function () {

        //SSLCOMMERZ
        Route::group(['prefix' => 'sslcommerz', 'as' => 'sslcommerz.'], function () {
            Route::get('pay', [SslCommerzPaymentController::class, 'index'])->name('pay');
            Route::post('success', [SslCommerzPaymentController::class, 'success'])
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::post('failed', [SslCommerzPaymentController::class, 'failed'])
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::post('canceled', [SslCommerzPaymentController::class, 'canceled'])
                ->withoutMiddleware([VerifyCsrfToken::class]);
        });

        //STRIPE
        Route::group(['prefix' => 'stripe', 'as' => 'stripe.'], function () {
            Route::get('pay', [StripePaymentController::class, 'index'])->name('pay');
            Route::get('token', [StripePaymentController::class, 'payment_process_3d'])->name('token');
            Route::get('success', [StripePaymentController::class, 'success'])->name('success');
        });

        //RAZOR-PAY
        Route::group(['prefix' => 'razor-pay', 'as' => 'razor-pay.'], function () {
            Route::get('pay', [RazorPayController::class, 'index']);
            Route::post('payment', [RazorPayController::class, 'payment'])->name('payment')
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::post('callback', [RazorPayController::class, 'callback'])->name('callback')
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('cancel', [RazorPayController::class, 'cancel'])->name('cancel')
                ->withoutMiddleware([VerifyCsrfToken::class]);

            Route::any('create-order', [RazorPayController::class, 'createOrder'])->name('create-order')
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('verify-payment', [RazorPayController::class, 'verifyPayment'])->name('verify-payment')
                ->withoutMiddleware([VerifyCsrfToken::class]);
        });

        //PAYPAL
        Route::group(['prefix' => 'paypal', 'as' => 'paypal.'], function () {
            Route::get('pay', [PaypalPaymentController::class, 'payment']);
            Route::any('success', [PaypalPaymentController::class, 'success'])->name('success')
                ->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('cancel', [PaypalPaymentController::class, 'cancel'])->name('cancel')
                ->withoutMiddleware([VerifyCsrfToken::class]);
        });

        //SENANG-PAY
        Route::group(['prefix' => 'senang-pay', 'as' => 'senang-pay.'], function () {
            Route::get('pay', [SenangPayController::class, 'index']);
            Route::any('callback', [SenangPayController::class, 'return_senang_pay']);
        });

        //PAYTM
        Route::group(['prefix' => 'paytm', 'as' => 'paytm.'], function () {
            Route::get('pay', [PaytmController::class, 'payment']);
            Route::any('response', [PaytmController::class, 'callback'])->name('response')
                ->withoutMiddleware([VerifyCsrfToken::class]);
        });

        //FLUTTERWAVE
        Route::group(['prefix' => 'flutterwave-v3', 'as' => 'flutterwave-v3.'], function () {
            Route::get('pay', [FlutterwaveV3Controller::class, 'initialize'])->name('pay');
            Route::get('callback', [FlutterwaveV3Controller::class, 'callback'])->name('callback');
        });

        //PAYSTACK
        Route::group(['prefix' => 'paystack', 'as' => 'paystack.'], function () {
            Route::get('pay', [PaystackController::class, 'index'])->name('pay');
            Route::get('callback', [PaystackController::class, 'handleGatewayCallback'])->name('callback');
            Route::get('cancel', [PaystackController::class, 'cancel'])->name('cancel');
        });

        //BKASH
        Route::group(['prefix' => 'bkash', 'as' => 'bkash.'], function () {
            // Payment Routes for bKash
            Route::get('make-payment', [BkashPaymentController::class, 'make_tokenize_payment'])->name('make-payment');
            Route::any('callback', [BkashPaymentController::class, 'callback'])->name('callback');
        });

        //Liqpay
        Route::group(['prefix' => 'liqpay', 'as' => 'liqpay.'], function () {
            Route::get('payment', [LiqPayController::class, 'payment'])->name('payment');
            Route::any('callback', [LiqPayController::class, 'callback'])->name('callback');
        });

        //MERCADOPAGO
        Route::group(['prefix' => 'mercadopago', 'as' => 'mercadopago.'], function () {
            Route::get('pay', [MercadoPagoController::class, 'index'])->name('index');
            Route::post('make-payment', [MercadoPagoController::class, 'make_payment'])->name('make_payment');
            Route::any('callback', [MercadoPagoController::class, 'callback'])->name('callback');
        });

        //PAYMOB
        Route::group(['prefix' => 'paymob', 'as' => 'paymob.'], function () {
            Route::any('pay', [PaymobController::class, 'credit'])->name('pay');
            Route::any('callback', [PaymobController::class, 'callback'])->name('callback');
        });

        //PAYTABS
        Route::group(['prefix' => 'paytabs', 'as' => 'paytabs.'], function () {
            Route::any('pay', [PaytabsController::class, 'payment'])->name('pay');
            Route::any('callback', [PaytabsController::class, 'callback'])->name('callback');
            Route::any('response', [PaytabsController::class, 'response'])->name('response');
        });
    });
}

// TEMPORARY diagnostics (admin only) — remove after the order-details 500 is fixed.
// diag: temporary, remove after order-details 500 fix (redeploy 3: render)
Route::get('_diag/errors', function (\Illuminate\Http\Request $request) {
    abort_unless(auth('admin')->check(), 404);
    $files = glob(storage_path('logs/laravel*.log')) ?: [];
    usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    $out = '';
    foreach (glob(storage_path('logs/*')) ?: [] as $lf) { $out .= basename($lf).' '.filesize($lf).' '.date('Y-m-d H:i:s', filemtime($lf))."\n"; }
    foreach (array_slice($files, 0, 2) as $file) {
        $out .= "\nRAW TAIL ".basename($file)."\n".mb_substr(file_get_contents($file, false, null, max(0, filesize($file) - 3500)), 0, 3500)."\n";
        $size = filesize($file);
        $chunk = file_get_contents($file, false, null, max(0, $size - 600000));
        preg_match_all('/^\[\d{4}-\d\d-\d\d[^\]]*\] \S+\.ERROR: .*$/m', $chunk, $m);
        $out .= basename($file)."\n".implode("\n", array_map(fn ($l) => mb_substr($l, 0, 700), array_slice($m[0], -15)))."\n\n";
    }
    if ($orderId = (int) $request->query('order')) {
        $row = \Illuminate\Support\Facades\DB::table('orders')->where('id', $orderId)->first();
        $keys = ['id','order_status','payment_status','payment_method','seller_id','seller_is','shipping_fulfillment_mode','shipping_responsibility','shipping_responsible_party','shipping_workflow_status','shipping_assignment_status','shipping_operational_status','seller_shipping_response_status','commerce_flow_version','commerce_flow_status','delivery_type','customer_delivery_confirmation_status'];
        $out .= "ORDER\n".json_encode(array_intersect_key((array) $row, array_flip($keys)), JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
        foreach (['vendor_fulfillment_requests' => 'order_id', 'order_shipping_proofs' => 'order_id', 'order_status_histories' => 'order_id', 'order_logistics_events' => 'order_id'] as $table => $col) {
            try { $out .= "\n$table: ".json_encode(\Illuminate\Support\Facades\DB::table($table)->where($col, $orderId)->get()->map(fn ($r) => array_intersect_key((array) $r, array_flip(['id','status','shipping_status','event_type','event_key','user_type','created_at'])))->all(), JSON_UNESCAPED_UNICODE); } catch (\Throwable $e) { $out .= "\n$table: ".$e->getMessage(); }
        }
    }
    if ($wsId = (int) $request->query('ws')) {
        $w = \Illuminate\Support\Facades\DB::table('vendor_product_workspaces')->where('product_id', $wsId)->first();
        $pr = \Illuminate\Support\Facades\DB::table('products')->where('id', $wsId)->first(['id','user_id','added_by','status','request_status','seller_review_status','thumbnail','images','unit_price']);
        $sc = $w ? json_decode($w->seller_content ?? '{}', true) : [];
        $out .= "\nWS product $wsId\nPRODUCT ".json_encode($pr, JSON_UNESCAPED_UNICODE)."\nWORKSPACE ".json_encode($w ? ['id'=>$w->id,'seller_id'=>$w->seller_id,'private_reference'=>$w->private_reference,'review_state'=>$w->review_state,'publication_suspended'=>$w->publication_suspended,'legacy_exempt'=>$w->legacy_exempt,'revision'=>$w->revision] : null)."\nSELLER_CONTENT thumbnail=".json_encode($sc['thumbnail'] ?? null)." images=".json_encode($sc['images'] ?? null, JSON_UNESCAPED_UNICODE)." name=".json_encode($sc['name'] ?? null, JSON_UNESCAPED_UNICODE)."\n";
        $out .= "SLOTS ".json_encode(\Illuminate\Support\Facades\DB::table('vendor_advertising_slots')->where('seller_id', $pr->user_id ?? 0)->get(['id','product_id','seller_package_subscription_id','starts_at','expires_at'])->all())."\n";
        $out .= "SUBS ".json_encode(\Illuminate\Support\Facades\DB::table('seller_package_subscriptions')->where('seller_id', $pr->user_id ?? 0)->orderByDesc('id')->limit(3)->get(['id','status','payment_status','starts_at','expires_at'])->all())."\n";
    }
    if (($path = (string) $request->query('http')) !== '') {
        [$guard, $uid] = array_pad(explode(':', (string) $request->query('as', '')), 2, null);
        if ($guard && $uid) auth($guard)->onceUsingId((int) $uid);
        $sub = \Illuminate\Http\Request::create($path, 'GET');
        $sub->setLaravelSession(app('session')->driver());
        try {
            $resp = app('router')->dispatch($sub);
            $out .= "\nHTTP $path as $guard:$uid -> ".$resp->getStatusCode()."\n";
            $ex = $resp->exception ?? null;
            if ($ex) {
                $out .= get_class($ex).': '.$ex->getMessage()."\nAT ".$ex->getFile().':'.$ex->getLine()."\n";
                $p = $ex->getPrevious(); while ($p) { $out .= 'PREV '.get_class($p).': '.$p->getMessage().' AT '.$p->getFile().':'.$p->getLine()."\n"; $p = $p->getPrevious(); }
                $out .= mb_substr($ex->getTraceAsString(), 0, 2500)."\n";
            } elseif ($resp->isRedirection()) { $out .= 'REDIRECT '.$resp->headers->get('Location')."\n"; }
        } catch (\Throwable $e) {
            $out .= 'THROWN '.get_class($e).': '.$e->getMessage()."\nAT ".$e->getFile().':'.$e->getLine()."\n".mb_substr($e->getTraceAsString(), 0, 2500)."\n";
        }
    }
    if ($renderId = (int) $request->query('render')) {
        $ord = \App\Models\Order::find($renderId);
        $out .= "\nRENDER customer-order-details #$renderId customer=".($ord->customer_id ?? 'null')." guest=".($ord->is_guest ?? 'null')."\n";
        try {
            auth('customer')->onceUsingId($ord->customer_id);
            $sub = \Illuminate\Http\Request::create('/account-order-details', 'GET', ['id' => $renderId]);
            app()->instance('request', $sub);
            $res = app(\App\Http\Controllers\Web\UserProfileController::class)->account_order_details($sub);
            $html = $res instanceof \Illuminate\View\View ? $res->render() : get_class($res);
            $out .= "OK rendered ".strlen((string) $html)." bytes\n";
        } catch (\Throwable $e) {
            $out .= get_class($e).': '.$e->getMessage()."\nAT ".$e->getFile().':'.$e->getLine()."\n";
            $p = $e->getPrevious(); while ($p) { $out .= 'PREV '.get_class($p).': '.$p->getMessage().' AT '.$p->getFile().':'.$p->getLine()."\n"; $p = $p->getPrevious(); }
            $out .= mb_substr($e->getTraceAsString(), 0, 3000)."\n";
        }
    }
    return response($out, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
});
