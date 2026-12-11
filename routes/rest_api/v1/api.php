<?php

use App\Http\Controllers\RestAPI\v1\AttributeController;
use App\Http\Controllers\RestAPI\v1\auth\CustomerAPIAuthController;
use App\Http\Controllers\RestAPI\v1\auth\EmailVerificationController;
use App\Http\Controllers\RestAPI\v1\auth\ForgotPasswordController;
use App\Http\Controllers\RestAPI\v1\auth\PassportAuthController;
use App\Http\Controllers\RestAPI\v1\auth\PhoneVerificationController;
use App\Http\Controllers\RestAPI\v1\auth\SocialAuthController;
use App\Http\Controllers\RestAPI\v1\BannerController;
use App\Http\Controllers\RestAPI\v1\BrandController;
use App\Http\Controllers\RestAPI\v1\CartController;
use App\Http\Controllers\RestAPI\v1\CategoryController;
use App\Http\Controllers\RestAPI\v1\ChatController;
use App\Http\Controllers\RestAPI\v1\CompareController;
use App\Http\Controllers\RestAPI\v1\ConfigController;
use App\Http\Controllers\RestAPI\v1\CouponController;
use App\Http\Controllers\RestAPI\v1\CustomerController;
use App\Http\Controllers\RestAPI\v1\CustomerPurchasePackageController;
use App\Http\Controllers\RestAPI\v1\CustomerRestockRequestController;
use App\Http\Controllers\RestAPI\v1\DealController;
use App\Http\Controllers\RestAPI\v1\DealOfTheDayController;
use App\Http\Controllers\RestAPI\v1\FlashDealController;
use App\Http\Controllers\RestAPI\v1\GeneralController;
use App\Http\Controllers\RestAPI\v1\MapApiController;
use App\Http\Controllers\RestAPI\v1\NotificationController;
use App\Http\Controllers\RestAPI\v1\OrderController;
use App\Http\Controllers\RestAPI\v1\OrderEditController;
use App\Http\Controllers\RestAPI\v1\PostPurchaseInvoiceController;
use App\Http\Controllers\RestAPI\v1\ProductController;
use App\Http\Controllers\RestAPI\v1\ReviewController;
use App\Http\Controllers\RestAPI\v1\SellerController;
use App\Http\Controllers\RestAPI\v1\ShippingMethodController;
use App\Http\Controllers\RestAPI\v1\UserLoyaltyController;
use App\Http\Controllers\RestAPI\v1\UserWalletController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Customer\PaymentController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
 */

Route::group(['prefix' => 'v1', 'middleware' => ['api_lang', 'strip_vendor_customer_api']], function () {
    Route::controller(\App\Http\Controllers\Customer\PasswordRecoveryController::class)->prefix('customer/password-recovery')->group(function(){
        Route::post('request','request')->middleware('throttle:5,1,customer-recovery:');
        Route::get('conversation','conversation')->middleware('throttle:30,1,customer-recovery-chat:');
        Route::post('conversation','reply')->middleware('throttle:10,1,customer-recovery-chat-reply:');
        Route::get('status','status')->middleware('auth:api');
        Route::post('change','change')->middleware(['auth:api','throttle:5,1,customer-recovery-change:']);
    });
    Route::post('customer/account-settings/password', [\App\Http\Controllers\Customer\AccountSettingsController::class, 'password'])
        ->middleware(['auth:api', 'throttle:5,1,customer-settings-password:']);
    Route::get('customer/communication', [\App\Http\Controllers\Customer\CommunicationController::class, 'index'])->middleware(['auth:api', 'throttle:60,1']);
    Route::get('medical-devices', [\App\Http\Controllers\RestAPI\v1\MedicalDeviceApiController::class, 'index']);
    Route::get('medical-devices/{device}', [\App\Http\Controllers\RestAPI\v1\MedicalDeviceApiController::class, 'show'])->whereNumber('device');
    Route::post('medical-devices/{device}/report-payment', [\App\Http\Controllers\RestAPI\v1\MedicalDeviceApiController::class, 'payReport'])->whereNumber('device')->middleware(['auth:api', 'throttle:10,1']);
    Route::post('medical-devices/{device}/add-to-cart', [\App\Http\Controllers\RestAPI\v1\MedicalDeviceApiController::class, 'addToCart'])->whereNumber('device')->middleware(['auth:api', 'throttle:20,1']);
    Route::post('medical-devices/{device}/purchase-request',[\App\Http\Controllers\RestAPI\v1\MedicalDeviceApiController::class, 'purchase'])->whereNumber('device')->middleware(['auth:api', 'throttle:10,1']);
    Route::get('credit-products', [\App\Http\Controllers\RestAPI\v1\CreditProductApiController::class, 'index']);
    Route::get('credit-products/my-requests', [\App\Http\Controllers\RestAPI\v1\CreditProductApiController::class, 'mine'])->middleware(['auth:api', 'throttle:60,1']);
    Route::post('credit-limit-request', [\App\Http\Controllers\RestAPI\v1\CreditProductApiController::class, 'limitRequest'])->middleware(['auth:api', 'throttle:10,1']);
    Route::post('credit-products/{product}/request', [\App\Http\Controllers\RestAPI\v1\CreditProductApiController::class, 'store'])->whereNumber('product')->middleware(['auth:api', 'throttle:10,1']);
    Route::get('customer/contact-phones', [\App\Http\Controllers\Customer\ContactPhoneController::class, 'index'])->middleware('auth:api');
    Route::put('customer/contact-phones', [\App\Http\Controllers\Customer\ContactPhoneController::class, 'update'])->middleware(['auth:api','throttle:10,1']);
    Route::post('customer/support/reports', [\App\Http\Controllers\Customer\SupportConversationController::class, 'report'])->middleware(['auth:api', 'throttle:10,1,customer-support-report:']);
    Route::get('customer/purchasing-limit', [\App\Http\Controllers\Customer\PurchasingLimitController::class, 'show']);
    Route::post('customer/profile-image', [\App\Http\Controllers\Customer\ProfileImageController::class, 'update'])->middleware(['auth:api', 'throttle:10,1,customer-profile-image:']);
    Route::get('customer/wallet/withdrawals', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'index'])->middleware('auth:api');
    Route::post('customer/wallet/withdrawals', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'store'])->middleware(['auth:api', 'throttle:5,1']);
    Route::post('customer/wallet/payout-methods', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'storeMethod'])->middleware(['auth:api', 'throttle:10,1']);
    Route::delete('customer/wallet/payout-methods/{method}', [\App\Http\Controllers\Customer\WalletWithdrawalController::class, 'destroyMethod'])->whereNumber('method')->middleware('auth:api');

    Route::prefix('customer/account-deletion')->middleware('auth:api')->controller('\App\Http\Controllers\Customer\AccountDeletionController')->group(function () {
        Route::post('confirm', 'confirm')->middleware('throttle:5,1,customer-deletion-confirm:');
        Route::post('begin', 'begin')->middleware('throttle:5,1,customer-deletion-password:');
        Route::post('reason', 'reason')->middleware('throttle:10,1,customer-deletion-reason:');
        Route::post('finish', 'finish')->middleware('throttle:5,1,customer-deletion-password:');
    });
    Route::post('customer/order/{order}/package-cancellation', [\App\Http\Controllers\Customer\PackageOrderCancellationController::class, 'request'])->middleware(['auth:api', 'throttle:10,1']);
    Route::post('customer/order/{order}/payment-proof/retry', [\App\Http\Controllers\Customer\OrderPaymentRetryController::class, 'submit'])->middleware(['auth:api','throttle:10,1']);
    Route::prefix('customer/subscription')->middleware('auth:api')->controller('\App\Http\Controllers\Customer\MonthlySubscriptionController')->group(function () {
        Route::get('/', 'index');
        Route::post('{payment}/cancel', 'cancel')->middleware('throttle:10,1,customer-package-cancel:');
        Route::post('checkout', 'checkout')->middleware('throttle:10,1,customer-package-quote:');
        Route::post('auto-renew', 'enableAutoRenew')->middleware('throttle:5,1');
        Route::post('transact','transact')->middleware('throttle:10,1,customer-package-transaction:');
        Route::post('{payment}/wallet', 'wallet')->middleware('throttle:10,1,customer-package-wallet:');
        Route::post('{payment}/offline', 'offline')->middleware('throttle:10,1,customer-package-transfer:');
    });
    Route::get('customer/post-payment-refunds', [CustomerController::class, 'postPaymentRefunds'])
        ->middleware('auth:api');

    Route::group(['prefix' => 'customer/post-purchase-invoices', 'middleware' => 'auth:api'], function () {
        Route::controller(PostPurchaseInvoiceController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('{invoice}', 'show');
            Route::post('{invoice}/use-insurance-balance', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
        });
    });

    Route::group(['prefix' => 'customer/order-insurance', 'middleware' => 'auth:api'], function () {
        Route::controller(PostPurchaseInvoiceController::class)->group(function () {
            Route::get('{order}', 'mobileClaim');
            Route::post('{order}/pay', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
            Route::post('{order}/offline', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
            Route::post('{order}/support', 'mobileSupport');
            Route::post('{order}/decline', 'mobileDecline');
        });
    });

    Route::controller(ConfigController::class)->group(function () {
        Route::get('config', 'configuration');
        Route::get('business-pages', 'getBusinessPagesList');
    });

    Route::group(['prefix' => 'auth'], function () {
        Route::post('checkout-register', [\App\Http\Controllers\Customer\Auth\CheckoutRegistrationController::class, 'apiStore'])->middleware('throttle:5,1');
        Route::controller(PassportAuthController::class)->group(function () {
            Route::get('logout', 'logout')->middleware('auth:api');
        });

        Route::controller(CustomerAPIAuthController::class)->group(function () {
            Route::post('register', 'register')->middleware('throttle:5,1,customer-register:');
            Route::get('registration-policies', 'registrationPolicies');
            Route::post('login', 'login')->middleware('throttle:10,1,customer-login:');
            Route::post('check-email', 'checkEmail')->middleware('throttle:5,1,customer-email-otp-send:');
            Route::post('check-phone', 'checkPhone')->middleware('throttle:5,1,customer-sms-otp-send:');
            Route::post('firebase-auth-verify', 'firebaseAuthVerify')->middleware('throttle:10,1,customer-firebase-verify:');
            Route::post('firebase-auth-token-store', 'firebaseAuthTokenStore');
            Route::post('verify-otp', 'verifyOTP')->middleware('throttle:10,1,customer-otp-verify:');
            Route::post('verify-email', 'verifyEmail')->middleware('throttle:10,1,customer-email-verify:');
            Route::post('verify-phone', 'verifyPhone')->middleware('throttle:10,1,customer-phone-verify:');
            Route::post('registration-with-otp', 'registrationWithOTP')->middleware('throttle:5,1,customer-otp-register:');
            Route::post('existing-account-check', 'existingAccountCheck')->middleware('throttle:5,1,customer-identity-check:');
            Route::post('registration-with-social-media', 'registrationWithSocialMedia')->middleware('throttle:5,1,customer-social-register:');
            Route::post('forgot-password', 'passwordResetRequest')->middleware('throttle:5,1,customer-recovery:');
        });

        Route::group(['middleware' => 'apiGuestCheck'], function () {
            Route::controller(CustomerAPIAuthController::class)->group(function () {
                Route::post('verify-profile-info', 'verifyProfileInfo');
            });
        });

        Route::controller(PhoneVerificationController::class)->group(function () {
            Route::post('resend-otp-check-phone', 'resend_otp_check_phone')->middleware('throttle:5,1,customer-sms-otp-resend:');
        });
        Route::controller(EmailVerificationController::class)->group(function () {
            Route::post('resend-otp-check-email', 'resend_otp_check_email')->middleware('throttle:5,1,customer-email-otp-resend:');
        });
        Route::controller(ForgotPasswordController::class)->group(function () {
            Route::post('verify-token', 'tokenVerificationSubmit')->middleware('throttle:10,1,customer-recovery-verify:');
            Route::put('reset-password', 'reset_password_submit')->middleware('throttle:5,1,customer-recovery-reset:');
        });
        Route::controller(SocialAuthController::class)->group(function () {
            Route::post('social-login', 'social_login')->middleware('throttle:10,1,customer-social-login:');
            Route::post('update-phone', 'update_phone')->middleware('throttle:5,1,customer-social-phone:');
            Route::post('social-customer-login', 'customerSocialLogin')->middleware('throttle:10,1,customer-social-login:');
            Route::post('existing-account-check', 'existingAccountCheck')->middleware('throttle:5,1,customer-identity-check:');
            Route::post('registration-with-social-media', 'registrationWithSocialMedia')->middleware('throttle:5,1,customer-social-register:');
        });
    });

    Route::group(['prefix' => 'shipping-method', 'middleware' => 'apiGuestCheck'], function () {
        Route::controller(ShippingMethodController::class)->group(function () {
            Route::get('detail/{id}', 'get_shipping_method_info');
            Route::get('by-seller/{id}/{seller_is}', 'shipping_methods_by_seller');
                    Route::post('choose-for-order', 'choose_for_order')->middleware('apiGuestCheck:owned');
                    Route::post('quote-for-address', 'quote_for_address')->middleware('apiGuestCheck:owned');
                    Route::post('select-quote-for-address', 'select_quote_for_address')->middleware('apiGuestCheck:owned');
            Route::get('chosen', 'chosen_shipping_methods')->middleware('apiGuestCheck:owned');
            Route::get('three-step-options', 'three_step_options');
            Route::get('check-shipping-type', 'check_shipping_type');
        });
    });

    Route::group(['prefix' => 'cart', 'middleware' => 'apiGuestCheck:owned'], function () {
        Route::controller(CartController::class)->group(function () {
            Route::get('/', 'getCartList');
            Route::post('add', 'addToCart');
            Route::put('update', 'update_cart');
            Route::delete('remove', 'remove_from_cart');
            Route::delete('remove-all', 'remove_all_from_cart');
            Route::post('select-cart-items', 'updateCheckedCartItems');
            Route::post('product-restock-request', 'addProductRestockRequest');
            Route::post('get-referral-discount-redeem', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            Route::post('get-merge-guest-cart', 'getMergeGuestCart');
        });
    });

    Route::group(['prefix' => 'customer/order', 'middleware' => 'apiGuestCheck'], function () {
        Route::controller(CustomerController::class)->group(function () {
            Route::get('get-order-by-id', 'getOrderById')->middleware(\App\Http\Middleware\CustomerOrderTrackingBoundary::class);
        });
    });

    Route::group(['prefix' => 'notifications'], function () {
        Route::controller(NotificationController::class)->group(function () {
            Route::get('/', 'list');
            Route::get('/seen', 'notification_seen')->middleware('auth:api');
        });
    });

    Route::group(['prefix' => 'attributes'], function () {
        Route::controller(AttributeController::class)->group(function () {
            Route::get('/', 'get_attributes');
        });
    });

    Route::group(['prefix' => 'flash-deals'], function () {
        Route::controller(FlashDealController::class)->group(function () {
            Route::get('/', 'getFlashDeal');
            Route::get('products/{deal_id}', 'getFlashDealProducts');
        });
    });

    Route::group(['prefix' => 'deals'], function () {
        Route::controller(DealController::class)->group(function () {
            Route::get('featured', 'getFeaturedDealProducts');
        });
    });

    Route::group(['prefix' => 'dealsoftheday'], function () {
        Route::controller(DealOfTheDayController::class)->group(function () {
            Route::get('deal-of-the-day', 'getDealOfTheDayProduct');
        });
    });

    Route::group(['prefix' => 'products'], function () {
        Route::controller(ProductController::class)->group(function () {
            Route::get('reviews/{slug}', 'get_product_reviews');
            Route::get('rating/{product_id}', 'get_product_rating');
            Route::get('counter/{slug}', 'counter');
            Route::get('shipping-methods', 'get_shipping_methods');
            Route::get('social-share-link/{product_id}', 'socialShareLink');
            Route::post('reviews/submit', 'submit_product_review')->middleware('auth:api');
            Route::put('review/update', 'updateProductReview')->middleware('auth:api');
            Route::get('review/{product_id}/{order_id}', 'getProductReviewByOrder')->middleware('auth:api');
            Route::delete('review/delete-image', 'deleteReviewImage')->middleware('auth:api');
        });
    });

    Route::group(['middleware' => 'apiGuestCheck'], function () {
        Route::group(['prefix' => 'products'], function () {
            Route::controller(ProductController::class)->group(function () {
                Route::get('latest', 'get_latest_products');
                Route::get('new-arrival', 'getNewArrivalProducts');
                Route::get('featured', 'getFeaturedProductsList');
                Route::get('homepage-featured-offers', 'getHomepageFeaturedOffers');
                Route::get('top-rated', 'getTopRatedProducts');
                Route::any('search', 'get_searched_products');
                Route::post('filter', 'getProductsFilter');
                Route::any('suggestion-product', 'get_suggestion_product');
                Route::get('details/{slug}', 'getProductDetails');
                Route::get('related-products/{slug}', 'get_related_products');
                Route::get('best-sellings', 'getBestSellingProducts');
                Route::get('home-categories', 'get_home_categories');
                Route::get('discounted-product', 'get_discounted_product');
                Route::get('most-demanded-product', 'get_most_demanded_product');
                Route::get('shop-again-product', 'getShopAgainProduct')->middleware('auth:api');
                Route::get('just-for-you', 'just_for_you');
                Route::get('most-searching', 'getMostSearchingProductsList');
                Route::get('digital-author-list', 'getDigitalProductsAuthorList');
                Route::get('digital-publishing-house-list', 'getDigitalPublishingHouseList');
                Route::get('clearance-sale', 'getClearanceSale');
            });
        });

        Route::group(['prefix' => 'customer'], function () {
            Route::put('language-change', [CustomerController::class, 'language_change']);
        });

        Route::group(['prefix' => 'seller', 'middleware' => ['hide_public_seller_information']], function () {
            // Public shops are removed (owner, 2026-11-29).
            foreach (['{slug}/products', '{slug}/seller-best-selling-products', '{slug}/seller-featured-product', '{slug}/seller-recommended-products'] as $retired) {
                Route::get($retired, \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            }
        });

        Route::group(['prefix' => 'categories'], function () {
            Route::controller(CategoryController::class)->group(function () {
                Route::get('/', 'get_categories');
                Route::get('products/{category_id}', 'get_products');
                Route::get('/find-what-you-need', 'find_what_you_need');
            });
        });

        Route::group(['prefix' => 'brands'], function () {
            Route::controller(BrandController::class)->group(function () {
                Route::get('/', 'get_brands');
                Route::get('products/{brand_id}', 'get_products');
            });
        });

        Route::group(['prefix' => 'customer'], function () {
            Route::controller(CustomerController::class)->group(function () {
                Route::put('cm-firebase-token', 'update_cm_firebase_token');
                Route::get('get-restricted-country-list', 'get_restricted_country_list');
                Route::get('get-restricted-zip-list', 'get_restricted_zip_list');
            });

            Route::group(['prefix' => 'address', 'middleware' => 'apiGuestCheck:owned'], function () {
                Route::controller(CustomerController::class)->group(function () {
                    Route::post('add', 'add_new_address');
                    Route::get('list', 'address_list');
                    Route::delete('/', 'delete_address');
                    Route::post('update', 'update_address');
                });
            });

            Route::group(['prefix' => 'order'], function () {
                Route::controller(OrderController::class)->group(function () {
                    Route::get('insurance-quote', 'insuranceQuote');
                    Route::match(['get', 'post'], 'place', 'place_order')->middleware('apiGuestCheck:owned');
                    Route::get('offline-payment-method-list', 'offline_payment_method_list');
                    Route::post('place-by-offline-payment', 'placeOrderByOfflinePayment')->middleware('apiGuestCheck:owned');
                });
                Route::controller(CustomerController::class)->group(function () {
                    Route::get('details', 'get_order_details')->middleware(\App\Http\Middleware\CustomerOrderTrackingBoundary::class);
                    Route::get('generate-invoice', 'getOrderInvoice')->middleware(\App\Http\Middleware\CustomerOrderTrackingBoundary::class);
                });
                Route::group(['prefix' => 'deliveryman-review'], function () {
                    Route::controller(ReviewController::class)->group(function () {
                        Route::get('', 'getReview');
                        Route::post('update', 'updateDeliveryManReview');
                    });
                });
            });
        });
    });

    Route::group(['prefix' => 'customer', 'middleware' => 'auth:api'], function () {
        Route::controller(CustomerController::class)->group(function () {
            Route::get('info', 'info');
            Route::put('update-profile', 'update_profile');
        });

        Route::group(['prefix' => 'address'], function () {
            Route::controller(CustomerController::class)->group(function () {
                Route::get('get/{id}', 'get_address');
            });
        });

        Route::group(['prefix' => 'support-ticket'], function () {
            Route::get('{id}/attachments/{message}/{index}/download', [\App\Http\Controllers\ChatAttachmentController::class, 'customerApi'])->whereNumber('id')->whereNumber('index')->middleware('throttle:30,1');
            Route::controller(CustomerController::class)->group(function () {
                Route::post('create', 'create_support_ticket');
                Route::get('get', 'get_support_tickets');
                Route::get('conv/{ticket_id}', 'get_support_ticket_conv');
                Route::post('reply/{ticket_id}', 'reply_support_ticket');
                Route::post('close/{id}', 'support_ticket_close')->whereNumber('id');
                Route::post('close-ticket/{id}', 'support_ticket_close')->whereNumber('id');
                Route::get('activation/status', 'activationStatus');
            });
        });

        Route::group(['prefix' => 'compare'], function () {
            // Product compare is removed (owner, 2026-11-29).
            Route::get('list', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            Route::post('product-store', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            Route::delete('clear-all', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            Route::get('product-replace', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
        });

        Route::group(['prefix' => 'wish-list'], function () {
            Route::controller(CustomerController::class)->group(function () {
                Route::get('/', 'wish_list');
                Route::post('add', 'add_to_wishlist');
                Route::delete('remove', 'remove_from_wishlist');
            });
        });

        Route::group(['prefix' => 'restock-requests'], function () {
            Route::controller(CustomerRestockRequestController::class)->group(function () {
                Route::get('list', 'restockRequestsList');
                Route::post('delete', 'deleteRestockRequests');
            });
        });

        Route::group(['prefix' => 'order'], function () {
            Route::controller(OrderController::class)->group(function () {
                Route::get('place-by-wallet', 'placeOrderByWallet');
                Route::get('refund', 'refund_request');
                Route::post('refund-store', 'store_refund');
                Route::get('refund-details', 'refund_details');
                Route::post('again', 'order_again');
                Route::post('confirm-receipt/{id}', 'confirmReceipt')->middleware('auth:api');
            });

            Route::controller(CustomerController::class)->group(function () {
                Route::get('list', 'get_order_list');
            });

            Route::controller(ProductController::class)->group(function () {
                Route::post('deliveryman-reviews/submit', 'submit_deliveryman_review')->middleware('auth:api');
            });
        });

        // Direct customer-to-seller chat is disabled. Use support tickets.

        //wallet
        Route::group(['prefix' => 'wallet'], function () {
            Route::post('deposits', [\App\Http\Controllers\Customer\CustomerBalanceDepositController::class, 'store']);
            Route::controller(UserWalletController::class)->group(function () {
                Route::get('overview', 'overview');
                Route::get('list', 'list');
                Route::get('bonus-list', 'bonus_list');
            });
        });

        //loyalty
        Route::group(['prefix' => 'loyalty'], function () {
            // Loyalty points are removed (owner, 2026-11-29).
            Route::get('list', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
            Route::post('loyalty-exchange-currency', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
        });

    });

    Route::group(['prefix' => 'customer', 'middleware' => 'apiGuestCheck'], function () {
        Route::group(['prefix' => 'order'], function () {
            Route::controller(OrderController::class)->group(function () {
                Route::get('digital-product-download/{id}', 'digital_product_download');
                Route::get('digital-product-download-otp-verify', 'digital_product_download_otp_verify');
                Route::post('digital-product-download-otp-resend', 'digital_product_download_otp_resend');
            });
        });
    });

    Route::group(['prefix' => 'digital-payment', 'middleware' => 'apiGuestCheck:owned'], function () {
        Route::post('/', [PaymentController::class, 'payment']);
    });

    Route::group(['prefix' => 'add-to-fund', 'middleware' => 'auth:api'], function () {
        Route::post('/', [PaymentController::class, 'customer_add_to_fund_request']);
    });

    Route::post('order/cancel-order', [\App\Http\Controllers\Customer\OrderCancellationRequestController::class, 'store'])
        ->middleware(['auth:api', 'throttle:10,1']);

    Route::post('order/customer-status', [OrderController::class, 'trackCustomerStatus'])
        ->middleware(['throttle:10,1,customer-order-status:', \App\Http\Middleware\CustomerOrderTrackingBoundary::class]);
    Route::group(['prefix' => 'order', 'middleware' => [\App\Http\Middleware\CustomerOrderTrackingBoundary::class]], function () {
        Route::controller(OrderController::class)->group(function () {
            Route::get('track', 'track_by_order_id');
            Route::get('track-order-details', 'track_order_details_history');

            Route::post('track-order', 'track_order');
        });
    });

    Route::group(['prefix' => 'edit-order', 'middleware' => 'apiGuestCheck'], function () {
        Route::controller(OrderEditController::class)->group(function () {
            Route::post('due-payment-by-offline-payment', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
            Route::post('due-payment-by-wallet', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
            Route::post('due-payment-by-cod', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
            Route::post('due-payment-by-digital-payment', [\App\Http\Controllers\Customer\RetiredAdditionalOrderPaymentController::class, '__invoke']);
        });
    });

    Route::group(['prefix' => 'banners'], function () {
        Route::controller(BannerController::class)->group(function () {
            Route::get('/', 'getBannerList');
            Route::get('homepage-layout', 'getHomepageLayout');
        });
    });

    Route::group(['prefix' => 'seller', 'middleware' => ['hide_public_seller_information']], function () {
        // Public shops are removed (owner, 2026-11-29).
        Route::get('/', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
        Route::get('list/{type}', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
        Route::get('more', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
    });

    Route::group(['prefix' => 'coupon', 'middleware' => 'auth:api'], function () {
        Route::get('apply', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);
    });


    // Coupons are removed (owner, 2026-11-29).
    Route::get('coupon/list', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class)->middleware('auth:api');
    Route::get('coupon/applicable-list', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class)->middleware('auth:api');
    Route::get('coupons/{slug}/seller-wise-coupons', \App\Http\Controllers\RestAPI\v1\RetiredFeatureController::class);

    //map api
    Route::group(['prefix' => 'mapapi'], function () {
        Route::controller(MapApiController::class)->group(function () {
            Route::get('shipping-governorates', 'shippingGovernorates');
            Route::post('resolve-shipping-address', 'resolveShippingAddress')->middleware('throttle:10,1');
            Route::get('place-api-autocomplete', 'placeApiAutocomplete');
            Route::get('distance-api', 'distanceApi');
            Route::get('place-api-details', 'placeApiDetails');
            Route::get('geocode-api', 'geocode_api');
        });
    });

    Route::controller(GeneralController::class)->group(function () {
        Route::get('faq', 'faq');
        Route::get('get-guest-id', 'get_guest_id');
        Route::post('contact-us', 'contact_store');
    });
});
