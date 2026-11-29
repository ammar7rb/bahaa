<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\CompanyMedicalDevice;
use App\Models\MedicalDeviceInquiry;
use App\Models\MedicalDeviceReportPurchase;
use App\Models\User;
use App\Services\MedicalDeviceCartService;
use App\Services\MedicalDeviceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The company's medical devices for the customer app, with the same steps as the website page
 * (resources/views/medical-devices/show.blade.php): pay the inspection from the wallet, get the
 * technical report in the messages, then add the device to the cart.
 */
class MedicalDeviceApiController extends Controller
{
    private const PURCHASE_MESSAGE = 'تم استلام طلبكم وسيتم التواصل معكم في أقرب وقت.';

    public function index(): JsonResponse
    {
        $devices = CompanyMedicalDevice::published()->paginate(20);
        $devices->setCollection($devices->getCollection()->map(fn (CompanyMedicalDevice $device) => $this->present($device)));

        return response()->json($devices);
    }

    public function show(int $device, MedicalDeviceCartService $carts): JsonResponse
    {
        $record = CompanyMedicalDevice::published()->findOrFail($device);
        $customer = $this->customer();
        $purchase = $customer
            ? MedicalDeviceReportPurchase::where('device_id', $device)->where('customer_id', $customer->id)->first()
            : null;
        $cart = $purchase ? $carts->state($record, (int) $customer->id) : ['state' => 'unavailable', 'product' => null];

        return response()->json([
            'device' => $this->present($record),
            'signed_in' => (bool) $customer,
            'wallet_balance' => $customer ? round((float) $customer->wallet_balance, 2) : null,
            'request' => $purchase ? $this->progress($purchase, $cart['state']) : null,
            'cart_state' => $cart['state'],
            'can_request_purchase' => (bool) ($purchase?->report_sent_at && !$purchase->report_hidden_at),
            'purchase_message' => self::PURCHASE_MESSAGE,
        ]);
    }

    public function payReport(Request $request, int $device, MedicalDeviceReportService $service): JsonResponse
    {
        CompanyMedicalDevice::published()->findOrFail($device);
        $this->denyInactive($request);
        $data = $request->validate(['report_price' => 'required|numeric|gt:0']);
        $purchase = $service->pay($device, (int) $request->user()->id, (float) $data['report_price']);

        return response()->json([
            'message' => 'تم استلام طلب الفحص وخصم الرسوم من محفظتك. هيوصلك التقرير الفني في الرسائل.',
            'conversation_id' => $this->conversationId($purchase),
        ], 201);
    }

    public function addToCart(Request $request, int $device, MedicalDeviceCartService $carts): JsonResponse
    {
        CompanyMedicalDevice::published()->findOrFail($device);
        $this->denyInactive($request);
        $carts->addToCart($device, (int) $request->user()->id);

        return response()->json(['message' => 'الجهاز اتضاف لسلة المشتريات. كمّل الدفع من السلة.']);
    }

    public function purchase(Request $request, int $device, MedicalDeviceReportService $service): JsonResponse
    {
        CompanyMedicalDevice::published()->findOrFail($device);
        $this->denyInactive($request);
        $service->requestPurchase($device, (int) $request->user()->id);

        return response()->json(['message' => self::PURCHASE_MESSAGE]);
    }

    /** Only what the app shows; internal columns stay on the server. */
    private function present(CompanyMedicalDevice $device): array
    {
        $origin = $device->origin_country
            ? (collect(COUNTRIES)->firstWhere('code', $device->origin_country)['name'] ?? $device->origin_country)
            : null;
        $specs = collect(preg_split('/\r\n|\r|\n/', (string) $device->specifications))
            ->map(fn ($line) => trim($line))->filter()->values()->all();

        return [
            'id' => $device->id,
            'name' => $device->name,
            'description' => $device->description,
            'specifications' => $specs,
            'price' => $device->price === null ? null : round((float) $device->price, 2),
            'report_price' => round((float) $device->report_price, 2),
            'condition' => $device->device_condition,
            'origin' => $origin,
            'image_url' => $device->image_url,
            'images' => collect($device->images ?? [])->map(fn ($path) => Storage::disk('public')->url($path))->values()->all(),
        ];
    }

    /** The same four steps the website shows for the customer's inspection request. */
    private function progress(MedicalDeviceReportPurchase $purchase, string $cartState): array
    {
        $viaCart = in_array($cartState, ['available', 'in_cart', 'ordered', 'sold_out'], true);
        $reportReady = $purchase->report_sent_at && !$purchase->report_hidden_at;
        $step = $viaCart ? ($cartState === 'ordered' ? 5 : 4)
            : ($purchase->purchase_requested_at ? 4 : ($reportReady ? 3 : ($purchase->confirmed_at ? 2 : 1)));
        if (!$reportReady && $viaCart) $step = $purchase->confirmed_at ? 2 : 1;

        return [
            'step' => $step,
            'via_cart' => $viaCart,
            'steps' => ['يتم مراجعة طلبك', 'جاري إعداد التقرير الفني', 'التقرير الفني وصلك في الرسائل',
                $viaCart ? 'إضافة الجهاز للسلة والدفع' : 'طلب الشراء اتبعت'],
            'conversation_id' => $this->conversationId($purchase),
        ];
    }

    private function conversationId(MedicalDeviceReportPurchase $purchase): ?int
    {
        $ticket = MedicalDeviceInquiry::query()->whereKey($purchase->inquiry_id)->value('support_ticket_id');

        return $ticket ? (int) $ticket : null;
    }

    /** The device pages are public, so the customer is read from the token when one is sent. */
    private function customer(): ?User
    {
        $user = rescue(fn () => auth('api')->user(), null, false);

        return $user instanceof User ? $user : null;
    }

    private function denyInactive(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && !$user->account_deleted_at, 403, 'الحساب موقوف. تواصل مع الإدارة.');
    }
}
