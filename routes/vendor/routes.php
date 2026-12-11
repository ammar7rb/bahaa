<?php

use App\Enums\ViewPaths\Vendor\Chatting;
use App\Enums\ViewPaths\Vendor\Coupon;
use App\Enums\ViewPaths\Vendor\POS;
use App\Enums\ViewPaths\Vendor\POSOrder;
use App\Enums\ViewPaths\Vendor\Refund;
use App\Enums\ViewPaths\Vendor\Review;
use App\Http\Controllers\Vendor\Auth\ForgotPasswordController;
use App\Http\Controllers\Vendor\Auth\LoginController;
use App\Http\Controllers\Vendor\Auth\RegisterController;
use App\Http\Controllers\Vendor\DashboardController;
use App\Http\Controllers\Vendor\ChattingController;
use App\Http\Controllers\Vendor\Coupon\CouponController;
use App\Http\Controllers\Vendor\CustomerController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWalletController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWithdrawController;
use App\Http\Controllers\Vendor\DeliveryMan\EmergencyContactController;
use App\Http\Controllers\Vendor\NotificationController;
use App\Http\Controllers\Vendor\Order\OrderEditController;
use App\Http\Controllers\Vendor\POS\CartController;
use App\Http\Controllers\Vendor\POS\POSController;
use App\Http\Controllers\Vendor\POS\POSOrderController;
use App\Http\Controllers\Vendor\Product\ProductController;
use App\Http\Controllers\Vendor\ProfileController;
use App\Http\Controllers\Vendor\Promotion\ClearanceSaleController;
use App\Http\Controllers\Vendor\RefundController;
use App\Http\Controllers\Vendor\ReviewController;
use App\Http\Controllers\Vendor\Shipping\CategoryShippingCostController;
use App\Http\Controllers\Vendor\Shipping\ShippingMethodController;
use App\Http\Controllers\Vendor\Shipping\ShippingTypeController;
use App\Http\Controllers\Vendor\ShopController;
use App\Http\Controllers\Vendor\SellerInsuranceController;
use App\Http\Controllers\Vendor\SellerHomepagePromotionController;
use App\Http\Controllers\Vendor\SellerBalanceController;
use App\Http\Controllers\Vendor\SellerPackageController;
use App\Http\Controllers\Vendor\SellerSearchPromotionController;
use App\Http\Controllers\Vendor\SystemController;
use App\Http\Controllers\Vendor\WithdrawController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Vendor\Order\OrderController;
use App\Http\Controllers\Vendor\Order\SellerOrderInsuranceWebController;
use App\Http\Controllers\Vendor\Order\ShippingProofController;
use App\Http\Controllers\Vendor\TransactionReportController;
use App\Http\Controllers\Vendor\ProductReportController;
use App\Http\Controllers\Vendor\OrderReportController;
use App\Http\Controllers\Vendor\VendorPaymentInfoController;

Route::group(['middleware' => ['maintenance_mode', 'actch:admin_panel']], function () {

    Route::group(['prefix' => 'vendor', 'as' => 'vendor.'], function () {
        Route::group(['prefix' => 'auth', 'as' => 'auth.'], function () {
            Route::controller(LoginController::class)->group(function () {
                Route::get('login', 'getLoginView');
                Route::post('login', 'login')->middleware('throttle:10,1,seller-web-login:')->name('login');
                Route::get('logout', 'logout')->name('logout');
                Route::get('vendor.auth.login', fn () => redirect()->route('vendor.auth.logout'));
            });
            Route::group(['prefix' => 'forgot-password', 'as' => 'forgot-password.'], function () {
                Route::controller(ForgotPasswordController::class)->group(function () {
                    Route::get('index', 'index')->name('index');
                    Route::post('index', 'getPasswordResetRequest')->middleware('throttle:5,1,seller-web-recovery:');
                    Route::get('otp-verification', 'getOTPVerificationView')->name('otp-verification');
                    Route::post('otp-verification', 'submitOTPVerificationCode')->middleware('throttle:10,1,seller-web-recovery-verify:');
                    Route::get('reset-password', 'getPasswordResetView')->name('reset-password');
                    Route::post('reset-password', 'resetPassword')->middleware('throttle:5,1,seller-web-recovery-reset:');
                });
            });
            Route::group(['prefix' => 'registration', 'as' => 'registration.'], function () {
                Route::controller(RegisterController::class)->group(function () {
                    Route::get('index', 'index')->name('index');
                    Route::get('check-availability', 'checkAvailability')->middleware('throttle:5,1,seller-web-registration-check:')->name('check-availability');
                    Route::post('add', 'add')->middleware('throttle:5,1,seller-web-register:')->name('add');
                    Route::get('verify-phone', 'getPhoneVerificationView')->name('verify-phone');
                    Route::post('verify-phone', 'verifyPhone')->middleware('throttle:10,1,seller-web-otp:')->name('verify-phone.submit');
                    Route::post('resend-otp', 'resendOtp')->middleware('throttle:5,1,seller-web-otp-send:')->name('resend-otp');
                });
            });
        });

        Route::group(['middleware' => ['seller']], function () {
            Route::prefix('fulfillment-requests')->name('fulfillment.')->controller(\App\Http\Controllers\Vendor\VendorFulfillmentController::class)->group(function () {
                Route::get('{id}/unlock-quote','quote')->whereNumber('id')->name('quote')->middleware('throttle:30,1');
                Route::post('{id}/unlock','unlock')->whereNumber('id')->name('unlock')->middleware('throttle:10,1');
                Route::post('{id}/decision','decide')->whereNumber('id')->name('decide')->middleware('throttle:20,1');
                Route::post('{id}/delivery-proof','deliveryProof')->whereNumber('id')->name('proof')->middleware('throttle:10,1');
            });
            Route::get('account', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'show'])->name('account');
            Route::post('account', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'update'])->name('account.update');
            Route::post('account/image', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'updateImage'])->middleware('throttle:10,1')->name('account.image');
            Route::post('account/password', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'password'])->middleware('throttle:6,1')->name('account.password');
            Route::post('account/closure-request', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'requestClosure'])->middleware('throttle:6,1')->name('account.closure-request');
            Route::get('account/document/{kind}', [\App\Http\Controllers\Vendor\VendorAccountController::class, 'document'])->name('account.document');
            Route::get('messages', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'index'])->name('messages');
            Route::get('support', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'support'])->name('support');
            Route::get('account-suspended', [\App\Http\Controllers\SuspendedAccountController::class, 'vendor'])->name('suspended');
            Route::get('messages/{thread}', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'thread'])->whereNumber('thread')->name('messages.thread');
            Route::post('messages/{thread}/reply', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'reply'])->whereNumber('thread')->name('messages.reply');
            Route::get('notifications', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'index'])->name('notifications');
            Route::post('inbox/read', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'read'])->name('inbox.read');
            Route::get('inbox/counts', [\App\Http\Controllers\Vendor\VendorInboxController::class, 'counts'])->name('inbox.counts');
            Route::controller('\\App\\Http\\Controllers\\Vendor\\VendorFinanceWorkspaceController')->group(function () {
                Route::get('invoices', 'invoices')->name('invoices');
                Route::get('invoices/preview', 'invoicePreview')->name('invoices.preview');
                Route::get('balance/transfer-quote', static fn () => abort(410))->middleware('throttle:30,1')->name('balance.transfer-quote');
                Route::post('balance/transfer', static fn () => abort(410))->middleware('throttle:10,1')->name('balance.transfer');
                Route::get('account/withdrawal-methods', 'methods')->name('account.withdrawal-methods');
                Route::get('balance/withdrawals/{withdrawal}/proof', 'withdrawalProof')->whereNumber('withdrawal')->name('balance.withdrawal-proof');
                Route::post('account/withdrawal-methods', 'saveMethod')->name('account.withdrawal-methods.save');
                Route::post('account/withdrawal-methods/{method}/disable', 'disableMethod')->name('account.withdrawal-methods.disable');
                Route::post('balance/withdraw', 'withdraw')->name('balance.withdraw');
                Route::post('balance/operating-refund', 'operatingRefund')->middleware('throttle:6,1')->name('balance.operating-refund');
            });
            Route::group(['prefix' => 'balance', 'as' => 'balance.'], function () {
                Route::controller(SellerBalanceController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('insurance', 'insurance')->name('insurance');
                    Route::get('payments', 'payments')->name('payments');
                    Route::post('pay', 'pay')->name('pay');
                    Route::post('funding-intents/{intent}/retry','retryFundingIntent')->name('funding-intents.retry');
                    Route::post('offline-payment', 'submitOfflinePayment')->name('offline-payment');
                });
            });

            Route::group(['prefix' => 'packages', 'as' => 'packages.'], function () {
                Route::controller(SellerPackageController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('slots', 'slots')->name('slots');
                    Route::post('auto-renewal', [\App\Http\Controllers\Vendor\VendorAutoRenewalController::class, 'enable'])->middleware('throttle:10,1')->name('auto-renewal.enable');
                    Route::post('slots/{slot}/create', 'openSlot')->block(10, 10)->name('slots.open');
                    Route::post('slots/{slot}/reserve', 'reserveSlot')->block(10, 10)->name('slots.reserve');
                    Route::post('slots/{slot}/cancel-reservation', 'cancelSlotReservation')->block(10, 10)->name('slots.cancel-reservation');
                    Route::get('performance/{subscription}', 'performance')->name('performance');
                    Route::post('extra-ads', [\App\Http\Controllers\Vendor\VendorExtraAdController::class, 'store'])->name('extra-ads.store');
                    Route::post('slots/{slot}', 'assignSlot')->name('slots.update');
                    Route::post('cancel/{subscription}', 'cancel')->name('cancel');
                    Route::post('pay', 'pay')->name('pay');
                    Route::post('offline-payment', 'submitOfflinePayment')->name('offline-payment');
                });
            });

            Route::group(['prefix' => 'insurance', 'as' => 'insurance.'], function () {
                Route::controller(SellerInsuranceController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('pay', static fn () => abort(410))->name('pay');
                    Route::post('offline-payment', static fn () => abort(410))->name('offline-payment');
                });
            });

            Route::group(['prefix' => 'promotions/search', 'as' => 'promotions.search.'], function () {
                Route::controller(SellerSearchPromotionController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('activate', 'activate')->name('activate');
                });
            });

            Route::group(['prefix' => 'promotions/homepage', 'as' => 'promotions.homepage.'], function () {
                Route::controller(SellerHomepagePromotionController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('activate', 'activate')->name('activate');
                });
            });

            // V2 sidebar pin shortcuts (server-side persistence, per-seller)
            Route::group(['prefix' => 'v2/sidebar-pins', 'as' => 'v2.sidebar-pins.'], function () {
                Route::get('/', [\App\Http\Controllers\Vendor\V2SidebarPinController::class, 'index'])->name('index');
                Route::post('toggle',  [\App\Http\Controllers\Vendor\V2SidebarPinController::class, 'toggle'])->name('toggle');
                Route::post('replace', [\App\Http\Controllers\Vendor\V2SidebarPinController::class, 'replace'])->name('replace');
            });

            Route::group(['prefix' => 'dashboard', 'as' => 'dashboard.'], function () {
                Route::controller(DashboardController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('order-status/{type}', 'getOrderStatus')->name('order-status');
                    Route::get('earning-statistics', 'getEarningStatistics')->name('earning-statistics');
                    Route::post('withdraw-request', 'getWithdrawRequest')->name('withdraw-request');
                    Route::get('withdraw-request', 'getMethodList')->name('method-list');
                    Route::post('withdraw-request-update', 'updateWithdrawRequest')->name('withdraw-request-update');
                    Route::get('real-time-activities', 'getRealTimeActivities')->name('real-time-activities');
                });
            });
            Route::group(['prefix' => 'pos', 'as' => 'pos.'], function () {
                Route::controller(POSController::class)->group(function () {
                    Route::get(POS::INDEX[URI], 'index')->name('index');
                    Route::any(POS::CHANGE_CUSTOMER[URI], 'changeCustomer')->name('change-customer');
                    Route::post(POS::UPDATE_DISCOUNT[URI], 'updateDiscount')->name('update-discount');
                    Route::post(POS::COUPON_DISCOUNT[URI], 'getCouponDiscount')->name('coupon-discount');
                    Route::get(POS::QUICK_VIEW[URI], 'getQuickView')->name('quick-view');
                    Route::get(POS::SEARCH[URI], 'getSearchedProductsView')->name('search-product');
                });
                Route::controller(CartController::class)->group(function () {
                    Route::post('get-variant-price', 'getVariantPrice')->name('get-variant-price');
                    Route::post('quantity-update', 'updateQuantity')->name('quantity-update');
                    Route::get('get-cart-ids', 'getCartIds')->name('get-cart-ids');
                    Route::get('clear-cart-ids', 'clearSessionCartIds')->name('clear-cart-ids');
                    Route::post('add-to-cart', 'addToCart')->name('add-to-cart');
                    Route::post('cart-remove', 'removeCart')->name('cart-remove');
                    Route::any('cart-empty', 'emptyCart')->name('cart-empty');
                    Route::any('change-cart', 'changeCart')->name('change-cart');
                    Route::get('new-cart-id', 'addNewCartId')->name('new-cart-id');
                });
                Route::controller(POSOrderController::class)->group(function () {
                    Route::post(POSOrder::ORDER_DETAILS[URI] . '/{id}', 'index')->name('order-details');
                    Route::post(POSOrder::ORDER_PLACE[URI], 'placeOrder')->name('order-place');
                    Route::any(POSOrder::CANCEL_ORDER[URI], 'cancelOrder')->name('cancel-order');
                    Route::any(POSOrder::HOLD_ORDERS[URI], 'getAllHoldOrdersView')->name('view-hold-orders');
                });
            });
            Route::group(['prefix' => 'refund', 'as' => 'refund.'], function () {
                Route::controller(RefundController::class)->group(function () {
                    Route::get('index/{status}', 'index')->name('index');
                    Route::get('details/{id}', 'getDetailsView')->name('details');
                    Route::post('update-status', 'updateStatus')->name('update-status');
                    Route::get('export/{status}', 'exportList')->name('export');
                    Route::post('refund-status-update', 'updateStatus')->name('refund-status-update');
                });
            });

            Route::group(['prefix' => 'products', 'as' => 'products.'], function () {
                Route::controller(ProductController::class)->group(function () {
                    Route::get('list/{type}', 'index')->name('list');
                    Route::get('add', 'getAddView')->block(10, 10)->name('add');
                    Route::post('add', 'add');
                    Route::get('get-categories', 'getCategories')->name('get-categories');
                    Route::post('sku-combination', 'getSkuCombinationView')->name('sku-combination');
                    Route::post('digital-variation-combination', 'getDigitalVariationCombinationView')->name('digital-variation-combination');
                    Route::post('digital-variation-file-delete', 'deleteDigitalVariationFile')->name('digital-variation-file-delete');
                    Route::get('export-excel/{type}', 'exportList')->name('export-excel');
                    Route::get('view/{id}', 'getView')->name('view');
                    Route::get('barcode/{id}', 'getBarcodeView')->name('barcode');
                    Route::delete('delete/{id}', 'delete')->name('delete');
                    Route::get('stock-limit-list', 'getStockLimitListView')->name('stock-limit-list');
                    Route::get('stock-violations', 'getStockViolationsView')->name('stock-violations');
                    Route::post('update-quantity', 'updateQuantity')->name('update-quantity');
                    Route::get('update/{id}', 'getUpdateView')->name('update');
                    Route::post('update/{id}', 'update');
                    Route::post('update-product-images/{id}', 'updateProductImages')->name('update-product-images');
                    Route::post('delete-image', 'deleteImage')->name('delete-image');
                    Route::get('get-variations', 'getVariations')->name('get-variations');
                    Route::get('bulk-import', 'getBulkImportView')->name('bulk-import');
                    Route::post('bulk-import', 'importBulkProduct');
                    Route::get('search', 'getSearchedProductsView')->name('search-product');
                    Route::get('product-gallery', 'getProductGalleryView')->name('product-gallery');
                    Route::get('stock-limit-status', 'getStockLimitStatus')->name('stock-limit-status');
                    Route::post('delete-preview-file', 'deletePreviewFile')->name('delete-preview-file');
                    Route::get('request-restock-list', 'getRequestRestockListView')->name('request-restock-list');
                    Route::get('export-restock', 'exportRestockList')->name('restock-export');
                    Route::delete('delete-restock/{id}', 'deleteRestock')->name('restock-delete');

                    Route::post('load-more-brands', 'loadMoreBrands')->name('load-more-brands');
                });
            });

            Route::group(['prefix' => 'orders', 'as' => 'orders.'], function () {
                Route::get('insurance-pending', [SellerOrderInsuranceWebController::class, 'pending'])->name('insurance-pending');
                Route::post('seller-order-insurance/{reference}/pay', [SellerOrderInsuranceWebController::class, 'pay'])->name('seller-order-insurance.pay');
                Route::post('seller-order-insurance/{reference}/offline-payment', [SellerOrderInsuranceWebController::class, 'offline'])->name('seller-order-insurance.offline-payment');
                Route::post('{order}/shipping-response', [\App\Http\Controllers\Vendor\Order\SellerShippingResponseController::class, 'store'])->name('shipping-response.store');
                Route::controller(OrderController::class)->group(function () {
                    Route::get('list/{status}', 'index')->name('list');
                    Route::get('customers', 'getCustomers')->name('customers');
                    Route::get('export-excel/{status}', 'exportList')->name('export-excel');
                    Route::get('generate-invoice/{id}', 'generateInvoice')->name('generate-invoice');
                    Route::get('details/{id}', 'getView')->name('details');
                    Route::post('address-update', 'updateAddress')->name('address-update');// update address from order details
                    Route::post('payment-status', 'updatePaymentStatus')->name('payment-status');
                    Route::post('update-deliver-info', 'updateDeliverInfo')->name('update-deliver-info');
                    // Delivery assignment is owned by admin shipping and is hidden from the vendor portal.
                    Route::get('add-delivery-man/{order_id}/{d_man_id}', 'addDeliveryMan')->middleware('vendor_hidden_feature')->name('add-delivery-man');
                    Route::post('amount-date-update', 'updateAmountDate')->name('amount-date-update');
                    Route::post('digital-file-upload-after-sell', 'uploadDigitalFileAfterSell')->name('digital-file-upload-after-sell');
                    Route::post('status', 'updateStatus')->name('status');
                    Route::post('customer-return-amount', 'orderReturnAmountToCustomer')->name('customer-return-amount');
                    Route::post('customer-due-amount', 'orderDueAmountSwitchToCOD')->name('customer-due-amount');
                    Route::post('customer-due-amount-mark-as-paid', 'orderDueAmountMarkAsPaid')->name('customer-due-amount-mark-as-paid');
                });
                Route::post('{order}/shipping-proof', [ShippingProofController::class, 'store'])->name('shipping-proof.store');
                Route::controller(OrderEditController::class)->group(function () {
                    Route::get('search-for-edit-order-product', 'getSearchEditOrderProductsView')->name('search-for-edit-order-product');
                    Route::post('edit-order-product-modal-view', 'getEditOrderProductModalView')->name('edit-order-product-modal-view');
                    Route::post('edit-order-product-add', 'addEditOrderProduct')->name('edit-order-product-add');
                    Route::post('edit-order-product-variant-price', 'checkProductVariantPrice')->name('edit-order-product-variant-price');
                    Route::post('edit-order-product-list-update', 'updateEditOrderProductList')->name('edit-order-product-list-update');
                    Route::post('edit-order-product-remove', 'removeEditOrderProduct')->name('edit-order-product-remove');
                    Route::post('edit-order-generate', 'generateEditOrderByProductList')->name('edit-order-generate');
                });
            });

            Route::group(['prefix' => 'customer', 'as' => 'customer.'], function () {
                Route::controller(CustomerController::class)->group(function () {
                    Route::get('list', 'getList')->name('list');
                    Route::post('add', 'add')->name('add');
                });
            });

            Route::group(['prefix' => 'reviews', 'as' => 'reviews.', 'middleware' => ['vendor_hidden_feature']], function () {
                Route::controller(ReviewController::class)->group(function () {
                    Route::get(Review::INDEX[URI], 'index')->name('index');
                    Route::get(Review::UPDATE_STATUS[URI] . '/{id}/{status}', 'updateStatus')->name('update-status');
                    Route::get(Review::EXPORT[URI], 'exportList')->name('export');
                    Route::post(Review::REVIEW_REPLY[URI], 'addReviewReply')->name('add-review-reply');
                });
            });

            Route::group(['prefix' => 'coupon', 'as' => 'coupon.', 'middleware' => \App\Http\Middleware\HideVendorLegacyFeaturesMiddleware::class], function () {
                Route::controller(CouponController::class)->group(function () {
                    Route::get(Coupon::INDEX[URI], 'index')->name('index');
                    Route::post(Coupon::ADD[URI], 'add')->name('add');
                    Route::get(Coupon::UPDATE[URI] . '/{id}', 'getUpdateView')->name('update');
                    Route::post(Coupon::UPDATE[URI] . '/{id}', 'update');
                    Route::get(Coupon::UPDATE_STATUS[URI] . '/{id}/{status}', 'updateStatus')->name('update-status');
                    Route::delete(Coupon::DELETE[URI] . '/{id}', 'delete')->name('delete');
                    Route::get(Coupon::QUICK_VIEW[URI], 'getQuickView')->name('quick-view');
                    Route::get(Coupon::EXPORT[URI], 'exportList')->name('export');
                });
            });

            Route::group(['prefix' => 'clearance-sale', 'as' => 'clearance-sale.'], function () {
                Route::controller(ClearanceSaleController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('status-update', 'updateStatus')->name('status-update');
                    Route::post('update-config', 'updateClearanceConfig')->name('update-config');
                    Route::post('update-seo-meta', 'updateClearanceSeoConfig')->name('update-seo-meta');
                    Route::get('search', 'getSearchedProductsView')->name('search-product-for-clearance');
                    Route::get('multiple-product-details', 'getMultipleProductDetailsView')->name('multiple-clearance-product-details');
                    Route::post('add-clearance-product', 'addClearanceProduct')->name('add-product');
                    Route::post('clearance-product-status-update', 'updateProductStatus')->name('product-status-update');
                    Route::delete('clearance-delete' . '/{product_id}', 'deleteClearanceProduct')->name('clearance-delete');
                    Route::delete('clearance-products-delete', 'deleteClearanceAllProduct')->name('clearance-delete-all-product');
                    Route::post('update-discount', 'updateDiscountAmount')->name('update-discount');
                });
            });

            // Seller-to-customer/delivery chat is intentionally unavailable;
            // seller activation and support use the administration center.

            Route::group(['prefix' => 'notification', 'as' => 'notification.'], function () {
                Route::post('index', [NotificationController::class, 'getNotificationModalView'])->name('index');
            });

            /* DeliveryMan */
            Route::group(['prefix' => 'delivery-man', 'as' => 'delivery-man.', 'middleware' => ['vendor_hidden_feature']], function () {
                Route::controller(DeliveryManController::class)->group(function () {
                    Route::get('index', 'index')->name('index');
                    Route::post('index', 'add');
                    Route::get('list', 'getListView')->name('list');
                    Route::get('export', 'exportList')->name('export');
                    Route::get('update/{id}', 'getUpdateView')->name('update');
                    Route::post('update/{id}', 'update');
                    Route::post('update-status/{id}', 'updateStatus')->name('update-status');
                    Route::delete('delete/{id}', 'delete')->name('delete');
                    Route::get('rating/{id}', 'getRatingView')->name('rating');
                });

                Route::group(['prefix' => 'wallet', 'as' => 'wallet.'], function () {
                    Route::controller(DeliveryManWalletController::class)->group(function () {
                        Route::get('index/{id}', 'index')->name('index');
                        Route::get('order-history/{id}', 'getOrderHistory')->name('order-history');
                        Route::get('order-history-status/{order}', 'getOrderStatusHistory')->name('order-status-history');
                        Route::get('earning/{id}', 'getEarningListView')->name('earning');
                        Route::get('cash-collect/{id}', 'getCashCollectView')->name('cash-collect');
                        Route::post('cash-collect/{id}', 'collectCash');
                    });
                });

                Route::group(['prefix' => 'withdraw', 'as' => 'withdraw.'], function () {
                    Route::controller(DeliveryManWithdrawController::class)->group(function () {
                        Route::get('index', 'index')->name('index');
                        Route::post('index', 'getFiltered');
                        Route::get('details/{withdrawId}', 'getDetails')->name('details');
                        Route::post('update-status/{withdrawId}', 'updateStatus')->name('update-status');
                        Route::any('export', 'exportList')->name('export');
                    });
                });

                Route::group(['prefix' => 'emergency-contact', 'as' => 'emergency-contact.'], function () {
                    Route::controller(EmergencyContactController::class)->group(function () {
                        Route::get('index', 'index')->name('index');
                        Route::post('index', 'add');
                        Route::get('update/{id}', 'getUpdateView')->name('update');
                        Route::post('update/{id}', 'update');
                        Route::patch('index', 'updateStatus');
                        Route::delete('index', 'delete');
                    });
                });
            });

            Route::group(['prefix' => 'profile', 'as' => 'profile.'], function () {
                Route::controller(ProfileController::class)->group(function () {
                    Route::get('index', 'index')->name('index');
                    Route::get('update/{id}', 'getUpdateView')->name('update');

                    Route::get('update-bank-info/{id}', 'getBankInfoUpdateView')->name('update-bank-info');
                    Route::post('update-bank-info/{id}', 'updateBankInfo');
                });
            });

            Route::group(['prefix' => 'shop', 'as' => 'shop.'], function () {
                Route::controller(ShopController::class)->group(function () {
                    Route::get('index', 'index')->name('index');
                    Route::get('update/{id}', 'getUpdateView')->name('update');
                    Route::post('update/{id}', 'update');
                    Route::post('add-vacation', 'updateVacation')->name('update-vacation');
                    Route::post('close-shop-temporary', 'closeShopTemporary')->name('close-shop-temporary');
                    Route::post('update-other-settings', 'updateOtherSettings')->name('update-other-settings');

                    Route::get('other-setup', 'getOtherSetupView')->name('other-setup');
                });

                Route::group(['prefix' => 'payment-information', 'as' => 'payment-information.'], function () {
                    Route::controller(VendorPaymentInfoController::class)->group(function () {
                        Route::get('', 'index')->name('index');
                        Route::post('add', 'add')->name('add');
                        Route::post('update', 'update')->name('update');
                        Route::get('edit/{id?}', 'getUpdateView')->name('update-view');
                        Route::get('delete/{id?}', 'delete')->name('delete');
                        Route::post('default', 'updateDefault')->name('default');
                        Route::post('status', 'updateStatus')->name('update-status');
                        Route::get('dynamic-fields', 'getDynamicPaymentInformationView')->name('dynamic-fields');
                    });
                });
            });

            Route::group(['prefix' => 'business-settings', 'as' => 'business-settings.'], function () {
                // Legacy seller-managed shipping stays in the database but is unavailable on the vendor website.
                Route::group(['prefix' => 'shipping-method', 'as' => 'shipping-method.', 'middleware' => ['vendor_hidden_feature']], function () {
                    Route::controller(ShippingMethodController::class)->group(function () {
                        Route::get('index', 'index')->name('index');
                        Route::post('index', 'add');
                        Route::get('update/{id}', 'getUpdateView')->name('update');
                        Route::post('update/{id}', 'update');
                        Route::post('update-status', 'updateStatus')->name('update-status');
                        Route::post('delete', 'delete')->name('delete');
                    });
                });

                Route::group(['prefix' => 'shipping-type', 'as' => 'shipping-type.', 'middleware' => ['vendor_hidden_feature']], function () {
                    Route::post('index', [ShippingTypeController::class, 'addOrUpdate'])->name('index');
                });

                Route::group(['prefix' => 'category-wise-shipping-cost', 'as' => 'category-wise-shipping-cost.', 'middleware' => ['vendor_hidden_feature']], function () {
                    Route::post('index', [CategoryShippingCostController::class, 'index'])->name('index');
                });

                Route::group(['prefix' => 'withdraw', 'as' => 'withdraw.'], function () {
                    Route::controller(WithdrawController::class)->group(function () {
                        Route::get('index', 'index')->name('index');
                        Route::post('index', 'getListByStatus');
                        Route::post('close/{id}', 'closeWithdrawRequest')->name('close');
                        Route::get('export', 'exportList')->name('export-withdraw-list');
                        Route::post('render-withdraw-method-infos', 'renderInfosView')->name('render-withdraw-method-infos');
                    });
                });
            });

            Route::controller(SystemController::class)->group(function () {
                Route::get('/get-order-data', 'getOrderData')->name('get-order-data');
            });

            Route::group(['prefix' => 'report', 'as' => 'report.'], function () {
                Route::controller(ProductReportController::class)->group(function () {
                    Route::get('all-product', 'all_product')->name('all-product');
                    Route::get('all-product-excel', 'allProductExportExcel')->name('all-product-excel');

                    Route::get('stock-product-report', 'stock_product_report')->name('stock-product-report');
                    Route::get('product-stock-export', 'productStockExport')->name('product-stock-export');
                });

                Route::controller(OrderReportController::class)->group(function () {
                    Route::get('order-report', 'order_report')->name('order-report');
                    Route::get('order-report-excel', 'orderReportExportExcel')->name('order-report-excel');
                    Route::get('order-report-pdf', 'exportOrderReportInPDF')->name('order-report-pdf');
                });
            });

            Route::group(['prefix' => 'transaction', 'as' => 'transaction.'], function () {
                Route::controller(TransactionReportController::class)->group(function () {
                    Route::get('order-list', 'order_transaction_list')->name('order-list');
                    Route::get('pdf-order-wise-transaction', 'pdf_order_wise_transaction')->name('pdf-order-wise-transaction');
                    Route::get('order-transaction-export-excel', 'orderTransactionExportExcel')->name('order-transaction-export-excel');
                    Route::get('order-transaction-summary-pdf', 'order_transaction_summary_pdf')->name('order-transaction-summary-pdf');
                    Route::get('expense-list', 'getExpenseTransactionList')->name('expense-list');
                    Route::get('pdf-order-wise-expense-transaction', 'pdf_order_wise_expense_transaction')->name('pdf-order-wise-expense-transaction');
                    Route::get('expense-transaction-summary-pdf', 'expense_transaction_summary_pdf')->name('expense-transaction-summary-pdf');
                    Route::get('expense-transaction-export-excel', 'expenseTransactionExportExcel')->name('expense-transaction-export-excel');
                });
            });
        });
    });

});
