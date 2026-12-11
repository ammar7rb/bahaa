<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\SupportTicketRequest;
use App\Http\Requests\API\v1\UpdateProfileApiRequest;
use App\Models\BusinessSetting;
use App\Models\DeliveryCountryCode;
use App\Models\DeliveryZipCode;
use App\Models\GuestUser;
use App\Models\Order;
use App\Models\OrderRefundLedger;
use App\Models\CustomerPurchaseBalance;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingAddress;
use App\Services\GoogleMapsShippingLocationService;
use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use App\Models\Wishlist;
use App\Traits\CommonTrait;
use App\Traits\PdfGenerator;
use App\Traits\FileManagerTrait;
use App\Models\User;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Services\CustomerActivationService;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class CustomerController extends Controller
{
    use CommonTrait, PdfGenerator, FileManagerTrait;

    public function info(Request $request, CustomerActivationService $activationService):JsonResponse
    {
        $user = $request->user();
        $getUser = User::where(['id' => $user->id])->first();
        $referralUserCount = User::where('referred_by', $user->id)->count();
        $user->referral_user_count = $referralUserCount;
        $user->orders_count = User::withCount('orders')->find($user->id)->orders_count;
        $user->is_phone_verified = $getUser->is_phone_verified;
        $user->email_verification_token = $getUser->email_verification_token;
        $user->email_verified_at = $getUser->email_verified_at;
        $user->activation = $activationService->payload($getUser);
        if (app(\App\Services\CustomerPurchaseEligibilityService::class)->enabled()) $user->purchase_eligibility = app(\App\Services\CustomerPurchaseEligibilityService::class)->status($getUser);
        // Suppress the retired notice for older app versions as well.
        $user->insurance_available_balance = 0;
        $user->insurance_enabled = false;
        $user->insurance_balance_notice = ['visible' => false, 'dismissible' => false, 'message' => ''];
        return response()->json($user, 200);
    }

    public function activationStatus(Request $request, CustomerActivationService $activationService): JsonResponse
    {
        return response()->json($activationService->payload($request->user()));
    }

    public function activationTicket(Request $request, CustomerActivationService $activationService): JsonResponse
    {
        abort(410);
    }

    public function create_support_ticket(SupportTicketRequest $request)
    {
        if ($request->input('type') === 'account_activation') {
            abort(410);
        }
        $images = [];
        if ($request->file('image')) {
            foreach ($request->image as $key => $value) {
                $image_name = $this->upload('support-ticket/', 'webp', $value);
                $images[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        $request['customer_id'] = $request->user()->id;
        $request['status'] = 'pending';
        $request['attachment'] = $images;

        try {
            CustomerManager::create_support_ticket($request);
        } catch (\Exception $e) {
            return response()->json([
                'errors' => [
                    'code' => 'failed',
                    'message' => 'Something went wrong',
                ],
            ], 422);
        }
        return response()->json(['message' => 'Support ticket created successfully.'], 200);
    }

    public function account_delete(Request $request, $id): JsonResponse
    {
        abort(405, 'استخدم خطوات حذف الحساب الآمنة.');
    }

    public function reply_support_ticket(Request $request, $ticket_id)
    {
        $ticket = SupportTicket::query()->visibleToSubject()
            ->where('id', $ticket_id)->where('customer_id', $request->user()->id)->first();
        if (! $ticket) {
            return response()->json(['message' => 'Ticket not found'], 404);
        }
        $request->validate([
            'message' => ['nullable', 'string', 'max:5000', 'required_without:image'],
            'image' => ['nullable', 'array', 'max:10'],
            'image.*' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,webp,pdf,doc,docx', 'max:6000'],
        ]);
        if (trim((string) $request->input('message')) === '' && !$request->hasFile('image')) {
            return response()->json(['message' => translate('type_something')], 422);
        }
        DB::table('support_tickets')->where(['id' => $ticket_id])->update([
            'status' => 'open',
            'updated_at' => now(),
        ]);

        $images = [];
        if ($request->file('image')) {
            foreach ($request->image as $key => $value) {
                $extension = strtolower($value->getClientOriginalExtension());
                if (in_array($extension, ['pdf', 'doc', 'docx'], true)) {
                    $image_name = \Illuminate\Support\Str::uuid()->toString().'.'.$extension;
                    $value->storeAs('support-ticket', $image_name, 'public');
                } else {
                    $image_name = $this->upload('support-ticket/', 'webp', $value);
                }
                $images[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        $support = new SupportTicketConv();
        $support->support_ticket_id = $ticket_id;
        $support->attachment = $images;
        $support->admin_id = 0;
        $support->customer_message = $request['message'];
        $support->save();
        return response()->json(['message' => 'Support ticket reply sent.'], 200);
    }

    public function get_support_tickets(Request $request)
    {
        return response()->json(SupportTicket::visibleToSubject()->where('customer_id', $request->user()->id)->latestActivity()->get(), 200);
    }

    public function get_support_ticket_conv(Request $request, $ticket_id)
    {
        $support_ticket = SupportTicket::query()->visibleToSubject()
            ->where('id', $ticket_id)->where('customer_id', $request->user()->id)->first();
        if (! $support_ticket) {
            return response()->json(['message' => 'Ticket not found'], 404);
        }
        $conversations = SupportTicketConv::where('support_ticket_id', $ticket_id)->orderBy('id')->get();

        $conversations = $conversations->toArray();

        if ($support_ticket) {
            $description = array(
                'support_ticket_id' => $ticket_id,
                'admin_id' => null,
                'customer_message' => $support_ticket->description,
                'admin_message' => null,
                'attachment' => $support_ticket->attachment,
                'attachment_full_url' => $support_ticket->attachment_full_url,
                'position' => 0,
                'created_at' => $support_ticket->created_at,
                'updated_at' => $support_ticket->updated_at,
            );
            array_unshift($conversations, $description);
        }
        return response()->json($conversations, 200);
    }

    public function support_ticket_close(Request $request, $id)
    {
        $ticket = SupportTicket::query()->visibleToSubject()
            ->where('id', $id)->where('customer_id', $request->user()->id)->first();
        if ($ticket) {
            $ticket->status = 'close';
            $ticket->updated_at = now();
            $ticket->save();
            return response()->json(['message' => 'Successfully close the ticket'], 200);
        }
        return response()->json(['message' => 'Ticket not found'], 403);
    }

    public function add_to_wishlist(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $wishlist = Wishlist::where('customer_id', $request->user()->id)->where('product_id', $request->product_id)->first();

        if (empty($wishlist)) {
            $wishlist = new Wishlist;
            $wishlist->customer_id = $request->user()->id;
            $wishlist->product_id = $request->product_id;
            $wishlist->save();
            return response()->json(['message' => 'successfully added!'], 200);
        }

        return response()->json(['message' => 'Already in your wishlist'], 409);
    }

    public function remove_from_wishlist(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $wishlist = Wishlist::where('customer_id', $request->user()->id)->where('product_id', $request->product_id)->first();

        if (!empty($wishlist)) {
            Wishlist::where(['customer_id' => $request->user()->id, 'product_id' => $request->product_id])->delete();
            return response()->json(['message' => translate('successfully removed!')], 200);

        }
        return response()->json(['message' => translate('No such data found!')], 404);
    }

    public function wish_list(Request $request):JsonResponse
    {
        $wishlist = Wishlist::whereHas('wishlistProduct', function ($query) use ($request) {
            return $query->when(isset($request['search']) && !empty($request['search']), function ($query) use ($request) {
                return $query->where('name', 'like', '%' . $request['search'] . '%');
            });
        })->with(['productFullInfo' => function ($query) {
            return $query->with(['reviews', 'rating', 'clearanceSale' => function ($query) {
                return $query->active();
            }])->withCount('reviews')->withAvg('reviews', 'rating');
        }])->where('customer_id', $request->user()->id)->get();

        $wishlist->map(function ($data) {
            $data['productFullInfo'] = Helpers::product_data_formatting(json_decode($data['productFullInfo'], true));
            return $data;
        });

        return response()->json($wishlist, 200);
    }

    public function get_address(Request $request, int $id): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);
        abort_if($user === 'offline', 401);
        $address = ShippingAddress::where('customer_id', $user->id)->where('is_guest', 0)->findOrFail($id);

        return response()->json($address);
    }

    public function address_list(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);
        if ($user == 'offline') {
            $data = ShippingAddress::where(['customer_id' => $request->guest_id, 'is_guest' => 1])->get();
        } else {
            $data = ShippingAddress::where(['customer_id' => $user->id, 'is_guest' => '0'])->get();
        }
        return response()->json($data, 200);
    }

    public function add_new_address(Request $request):JsonResponse
    {
        // Extra address details are optional (same as the website): fall back to the structured parts.
        if (trim((string) $request->input('address')) === '') {
            $request->merge(['address' => implode('، ', array_filter(array_map(fn ($f) => trim((string) $request->input($f)),
                ['street', 'building_number', 'area', 'district', 'city', 'state']))) ?: (string) $request->input('city')]);
        }
        $validator = Validator::make($request->all(), [
            'contact_person_name' => 'required',
            'address_type' => 'required',
            'address' => 'required',
            'city' => 'required',
            'state' => 'required',
            'district' => 'nullable|string|max:255',
            'area' => 'nullable|string|max:255',
            'street' => 'nullable|string|max:255',
            'building_number' => 'nullable|string|max:100',
            'landmark' => 'nullable|string|max:255',
            'zip' => 'nullable|string|max:20',
            'country' => 'required',
            'phone' => 'required',
            'is_billing' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');

        if ($country_restrict_status && !self::delivery_country_exist_check($request->input('country'))) {
            return response()->json(['message' => translate('Delivery_unavailable_for_this_country')], 403);

        } elseif ($zip_restrict_status && !self::delivery_zipcode_exist_check($request->input('zip'))) {
            return response()->json(['message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
        }

        $user = Helpers::getCustomerInformation($request);
        $locationService = app(GoogleMapsShippingLocationService::class);
        $resolution = $locationService->resolve($request->all());

        $address = array_merge([
            'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
            'is_guest' => $user == 'offline' ? 1 : 0,
            'contact_person_name' => $request->contact_person_name,
            'address_type' => $request->address_type,
            'address' => $request->address,
            'city' => $request->city,
            'zip' => $request->zip,
            'country' => 'Egypt',
            'phone' => $request->phone,
            'email' => $request->email,
            'is_billing' => $request->is_billing,
            'created_at' => now(),
            'updated_at' => now(),
        ], $locationService->persistedLocationFields($request->all(), $resolution));
        $addressId = ShippingAddress::create($address)->id;
        return response()->json([
            'message' => translate('successfully added!'),
            'address_id' => $addressId,
            'address_resolution' => $resolution,
        ], 200);
    }

    public function update_address(Request $request): JsonResponse
    {
        // Extra address details are optional (same as the website): fall back to the structured parts.
        if (trim((string) $request->input('address')) === '') {
            $request->merge(['address' => implode('، ', array_filter(array_map(fn ($f) => trim((string) $request->input($f)),
                ['street', 'building_number', 'area', 'district', 'city', 'state']))) ?: (string) $request->input('city')]);
        }
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'contact_person_name' => 'required',
            'address_type' => 'required',
            'address' => 'required',
            'city' => 'required',
            'state' => 'required',
            'district' => 'nullable|string|max:255',
            'area' => 'nullable|string|max:255',
            'street' => 'nullable|string|max:255',
            'building_number' => 'nullable|string|max:100',
            'landmark' => 'nullable|string|max:255',
            'zip' => 'nullable|string|max:20',
            'country' => 'required',
            'phone' => 'required',
            'is_billing' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        $shippingAddress = ShippingAddress::where([
            'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
            'is_guest' => $user == 'offline' ? 1 : 0,
            'id' => $request->id
        ])->first();

        if (!$shippingAddress) {
            return response()->json(['message' => translate('not_found')], 200);
        }

        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');

        if ($countryRestrictStatus && !self::delivery_country_exist_check($request->input('country'))) {
            return response()->json(['error_type' => 'address', 'message' => translate('Delivery_unavailable_for_this_country')], 403);
        } elseif ($zipRestrictStatus && !self::delivery_zipcode_exist_check($request->input('zip'))) {
            return response()->json(['error_type' => 'zip_code', 'message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
        }

        $locationService = app(GoogleMapsShippingLocationService::class);
        $resolution = $locationService->resolve($request->all());
        $shippingAddress->update(array_merge([
            'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
            'is_guest' => $user == 'offline' ? 1 : 0,
            'contact_person_name' => $request['contact_person_name'],
            'address_type' => $request['address_type'],
            'address' => $request['address'],
            'city' => $request['city'],
            'zip' => $request['zip'],
            'country' => 'Egypt',
            'phone' => $request['phone'],
            'is_billing' => $request['is_billing'],
            'updated_at' => now(),
        ], $locationService->persistedLocationFields($request->all(), $resolution)));

        return response()->json([
            'message' => translate('update_successful'),
            'address_resolution' => $resolution,
        ], 200);
    }

    public function delete_address(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'address_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        $shipping_address = ShippingAddress::where(['id' => $request['address_id']])
            ->when($user == 'offline', function ($query) use ($request) {
                $query->where(['customer_id' => $request->guest_id, 'is_guest' => 1]);
            })
            ->when($user != 'offline', function ($query) use ($user) {
                $query->where(['customer_id' => $user->id, 'is_guest' => '0']);
            })->first();

        if ($shipping_address && $shipping_address->delete()) {
            return response()->json(['message' => 'successfully removed!'], 200);
        }
        return response()->json(['message' => translate('No such data found!')], 404);
    }

    public function get_order_list(Request $request): JsonResponse
    {
        $status = array(
            'ongoing' => ['out_for_delivery', 'processing', 'confirmed', 'pending'],
            'canceled' => ['canceled', 'failed', 'returned'],
            'delivered' => ['delivered'],
        );

        $filtered = Order::query()
            ->where(['customer_id' => $request->user()->id, 'is_guest' => '0'])
            ->when($request->status && $request->status != 'all', function ($query) use ($request, $status) {
                if ($request->status === 'past') {
                    $query->whereNotIn('order_status', $status['ongoing']);
                } else {
                    $query->whereIn('order_status', $status[$request->status] ?? []);
                }
                $query->when($request->type == 'reorder', fn ($orders) => $orders->where('order_type', 'default_type'));
            });
        // One checkout split between vendors is one customer order in the app too.
        $groups = app(\App\Services\CustomerOrderGroupService::class);
        $page = $groups->paginate($filtered, (int) $request->user()->id, 'desc', max(1, (int) ($request['limit'] ?: 10)),
            ['details.product', 'deliveryMan', 'seller.shop', 'deliveryManReview', 'offlinePayments'], max(1, (int) ($request['offset'] ?: 1)));

        $items = collect($page->items())->map(function ($group) use ($groups) {
            $group->orders->each(function (Order $part) {
                $part->details->map(function ($query) {
                    $query['product'] = Helpers::product_data_formatting(json_decode($query['product'], true));
                    return $query;
                });
            });
            $data = $groups->presentAsOne($group->lead, $group->orders);
            $data->setAttribute('order_details_count', (int) $data->details->sum('qty'));
            $this->attachRefundSummary($data);
            \App\Support\CustomerOrderStage::attach($data);
            return $data;
        })->values();

        $orders = [
            'total_size' => $page->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'orders' => $items->all(),
        ];
        return response()->json($orders, 200);
    }

    public function get_order_details(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        $detailsList = OrderDetail::with(['productAllStatus', 'order.offlinePayments', 'order.deliveryMan', 'order.deliveryManReview', 'verificationImages', 'seller.shop', 'latestEditHistory'])
            ->whereHas('order', function ($query) use ($request, $user) {
                $query->where([
                    'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
                    'is_guest' => $user == 'offline' ? 1 : '0'
                ]);
            })
            ->whereIn('order_id', $this->checkoutOrderIds($request, $user))
            ->get();
        app(\App\Services\CustomerStatusOverrideService::class)->apply(collect($detailsList->pluck('order')->filter()->all()));
        $detailsList->pluck('order')->filter()->unique('id')->each(fn ($order) => \App\Support\CustomerOrderStage::attach($order));

        $reviews = $user === 'offline' ? collect() : Review::query()
            ->where('customer_id', $user->id)->whereNull('delivery_man_id')
            ->whereIn('order_id', $detailsList->pluck('order_id')->unique())
            ->whereIn('product_id', $detailsList->pluck('product_id')->unique())
            ->orderBy('id')->get()
            ->keyBy(fn (Review $review) => $review->order_id.':'.$review->product_id);

        return response()->json($detailsList->map(
            fn (OrderDetail $detail) => $this->customerOrderLine($detail, $reviews->get($detail->order_id.':'.$detail->product_id))
        ), 200);
    }

    private function customerOrderLine(OrderDetail $detail, ?Review $review): array
    {
        // The model stores a JSON string. Only the response presents it as an object.
        $row = $detail->toArray();
        $product = json_decode($row['product_details'] ?? '', true);
        if (is_array($product)) {
            $product['thumbnail_full_url'] = $detail->productAllStatus?->thumbnail_full_url;
            if (($product['product_type'] ?? null) === 'digital'
                && ($product['digital_product_type'] ?? null) === 'ready_product' && !empty($product['digital_file_ready'])) {
                $product['digital_file_ready_full_url'] = storageLink(
                    'product/digital-product', $product['digital_file_ready'], $product['storage_path'] ?? 'public'
                );
            }
        }
        $row['product_details'] = Helpers::product_data_formatting_for_json_data(is_array($product) ? $product : null);
        $row['reviewData'] = $review;

        return $row;
    }

    public function getOrderInvoice(Request $request):JsonResponse
    {
        $order = Order::with('seller')->with('shipping')->where('id', $request['order_id'])->first();
        $invoiceSettings = json_decode(BusinessSetting::where(['type' => 'invoice_settings'])->first()?->value, true);
        $mpdf_view = \View::make(VIEW_FILE_NAMES['order_invoice'], compact('order', 'invoiceSettings'));
        $mpdf = new \Mpdf\Mpdf(['default_font' => 'FreeSerif', 'mode' => 'utf-8', 'format' => [190, 250], 'autoLangToFont' => true]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        if ($pdfType = 'invoice') {
            $footerHtml = $this->footerHtml(requestFrom: 'web');
            $mpdf->SetHTMLFooter($footerHtml);
        }
        $mpdf_view = $mpdf_view->render();
        $mpdf->WriteHTML($mpdf_view);
        $pdfContentStr = $mpdf->Output('', 'S');
        $pdfContentBytes = $pdfContentStr;
        $byteArray = array_values(unpack('C*', $pdfContentBytes));
        return response()->json($byteArray);
    }

    public function getOrderById(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = Order::withCount('orderDetails')->with(['deliveryMan', 'offlinePayments', 'verificationImages', 'latestEditHistory', 'orderEditHistory'])->where(['id' => $request['order_id']])->first();
        if ($order) {
            $this->attachRefundSummary($order);
            // Totals, status and line count describe the whole checkout, as the order list does.
            $parts = app(\App\Services\CustomerOrderGroupService::class)->forCustomer(app(\App\Services\CustomerOrderGroupService::class)->siblings($order)
                ->map(fn (Order $part) => (int) $part->id === (int) $order->id ? $order : $part->loadCount('orderDetails')));
            // Snapshot shipment rows before the lead order is mutated with checkout totals and status.
            $shipments = $this->customerShipments($parts);
            $order->loadMissing('details.refundRequest');
            $payment = app(\App\Services\OrderPaymentSummaryService::class)->forCustomerDetails($order);
            $order->setAttribute('customer_payment_status_label', orderUiLabel('states', $payment['status']));
            $order->setAttribute('customer_payment_method_label', customerOrderPaymentMethod($order));
            $order->unsetRelation('details');
            app(\App\Services\CustomerOrderGroupService::class)->presentAsOne($order, $parts);
            $order->setAttribute('order_details_count', (int) $parts->sum('order_details_count'));
            \App\Support\CustomerOrderStage::attach($order);
            $order->setAttribute('shipments', $shipments);
        }
        if (isset($order['offlinePayments'])) {
            $order['offlinePayments']->payment_info = $order->offlinePayments->payment_info;
        }
        $order = json_decode(json_encode($order), true);
        return response()->json($order, 200);
    }

    public function postPaymentRefunds(Request $request): JsonResponse
    {
        if (! Schema::hasTable('order_refund_ledgers')) {
            return response()->json([
                'purchase_balance' => ['available_amount' => 0, 'held_amount' => 0],
                'refunds' => [],
            ]);
        }

        $customerId = (int) $request->user()->id;
        $refunds = OrderRefundLedger::query()
            ->where('customer_id', $customerId)
            ->latest('id')
            ->paginate(max(1, min(100, (int) $request->input('limit', 20))));
        $purchaseBalance = CustomerPurchaseBalance::query()->where('customer_id', $customerId)->first();

        return response()->json([
            'purchase_balance' => [
                'available_amount' => (float) ($purchaseBalance?->available_amount ?? 0),
                'held_amount' => (float) ($purchaseBalance?->held_amount ?? 0),
            ],
            'total_size' => $refunds->total(),
            'limit' => $refunds->perPage(),
            'offset' => $refunds->currentPage(),
            'refunds' => $refunds->items(),
        ]);
    }

    /** The requested order plus the other vendor parts of the same checkout (same owner only). */
    private function checkoutOrderIds(Request $request, mixed $user): array
    {
        $order = Order::where('id', $request['order_id'])->where([
            'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
            'is_guest' => $user == 'offline' ? 1 : 0,
        ])->first();
        if (!$order) return [(int) $request['order_id']];
        return app(\App\Services\CustomerOrderGroupService::class)->siblings($order)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * «شحنات الطلب» as the website's order page lists them (_care-overview): one row per vendor shipment the
     * customer sees, each opening its own order details by id. Never names the vendor.
     */
    private function customerShipments(\Illuminate\Support\Collection $parts): array
    {
        $shipments = app(\App\Services\CustomerOrderGroupService::class)->customerShipments($parts)->values();

        $shipments->each(fn (Order $part) => $part->loadMissing('details.productAllStatus'));

        return $shipments->map(function (Order $part, int $index) {
            $status = \App\Support\CustomerOrderStage::ofGroup([$part], $part->order_status);

            return [
                'order_id' => (int) $part->id,
                'number' => $index + 1,
                'customer_status' => $status['stage'],
                'customer_status_label' => $status['label'],
                'tracking_steps' => $status['steps'],
                'items' => $part->details->map(fn ($line) => [
                    'name' => $line->productAllStatus?->name ?? (json_decode($line->product_details ?? '{}', true)['name'] ?? 'منتج'),
                    'qty' => (int) $line->qty,
                ])->values()->all(),
            ];
        })->all();
    }

    private function attachRefundSummary(Order $order): void
    {
        $order->setAttribute('purchase_eligibility', app(\App\Services\CustomerPurchaseEligibilityService::class)->orderPayload($order));
        if (! Schema::hasTable('order_refund_ledgers')) {
            $order->setAttribute('refund_summary', null);
            return;
        }

        $ledgers = $order->refundLedgers()->latest('id')->get();
        if ($ledgers->isEmpty()) {
            $order->setAttribute('refund_summary', null);
            return;
        }

        $latest = $ledgers->first();
        $order->setAttribute('refund_summary', [
            'status' => $latest->status,
            'reason' => $latest->reason,
            'purchase_amount' => (float) $ledgers->sum('purchase_amount'),
            'insurance_amount' => (float) $ledgers->sum('insurance_amount'),
            'purchase_available_at' => $latest->purchase_available_at?->toIso8601String(),
            'insurance_available_at' => $latest->insurance_available_at?->toIso8601String(),
            'withdrawable' => false,
        ]);
    }

    public function update_profile(UpdateProfileApiRequest $request):JsonResponse
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
        $user = User::lockForUpdate()->findOrFail($request->user()->id);
        $password = app(\App\Services\CustomerPasswordChangeService::class)->password($user,$request);
        $imageName = $user->image;
        if ($request->has('image')) {
            $imageName = $this->update('profile/', $user->image, 'webp', $request->file('image'));
        }


        $phones = app(\App\Services\EgyptPhoneService::class);
        $effectivePhone = $phones->normalizeLocal($request['phone']);
        $phoneChanged = $effectivePhone !== $phones->normalizeLocal($user['phone']);
        $user->update([
            'f_name' => $request->exists('f_name') ? (string) $request->input('f_name') : $user->getAttribute('f_name'),
            'l_name' => $request->exists('l_name') ? (string) $request->input('l_name') : $user->getAttribute('l_name'),
            'image' => $imageName,
            'organization_name' => $request->input('organization_name', $user->organization_name),
            'phone' => $effectivePhone,
            'email' => $request->input('email', $user->email),
            'is_phone_verified' => $phoneChanged ? 0 : $user['is_phone_verified'],
            'is_email_verified' => $request->input('email', $user->email) == $user['email'] ? $user['is_email_verified'] : 0,
            'email_verified_at' => $request->input('email', $user->email) == $user['email'] ? $user['email_verified_at'] : null,
            'password' => $password,
            'updated_at' => now(),
        ]);
        return response()->json(['message' => translate('successfully updated!')], 200);
        });
    }

    public function update_cm_firebase_token(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cm_firebase_token' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        if ($user == 'offline') {
            $guest = GuestUser::find($request->guest_id);
            $guest->fcm_token = $request['cm_firebase_token'];
            $guest->save();
        } else {
            DB::table('users')->where('id', $user->id)->update([
                'cm_firebase_token' => $request['cm_firebase_token'],
            ]);
        }

        return response()->json(['message' => translate('successfully updated!')], 200);
    }

    public function get_restricted_country_list(Request $request)
    {
        $stored_countries = DeliveryCountryCode::orderBy('country_code', 'ASC')->pluck('country_code')->toArray();
        $country_list = COUNTRIES;

        $countries = array();

        foreach ($country_list as $country) {
            if (in_array($country['code'], $stored_countries)) {
                $countries [] = $country['name'];
            }
        }

        if ($request->search) {
            $countries = array_values(preg_grep('~' . $request->search . '~i', $countries));
        }

        return response()->json($countries, 200);
    }

    public function get_restricted_zip_list(Request $request)
    {
        $zipcodes = DeliveryZipCode::orderBy('zipcode', 'ASC')
            ->when($request->search, function ($query) use ($request) {
                $query->where('zipcode', 'like', "%{$request->search}%");
            })
            ->get();

        return response()->json($zipcodes, 200);
    }

    public function language_change(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);

        if ($user != 'offline') {
            $user->app_language = $request->current_language;
            $user->save();
        }

        return response()->json(['message' => 'Successfully change'], 200);
    }
}
