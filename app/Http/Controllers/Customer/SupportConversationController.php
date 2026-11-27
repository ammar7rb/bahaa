<?php
namespace App\Http\Controllers\Customer;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
class SupportConversationController extends Controller
{
    public function index() {
        abort_unless(auth('customer')->check(), 401);
        return view('customer-support.index', ['conversations' => app(\App\Services\CustomerCommunicationService::class)->messages((int) auth('customer')->id())->paginate(20)]);
    }
    public function report(Request $request) {
        // The app may not send a subject yet; the website form always does.
        $data = $request->validate(['message' => 'required|string|min:3|max:5000', 'subject' => 'nullable|string|max:100']);
        $id = $request->is('api/*') ? $request->user('api')->id : auth('customer')->id();
        $subject = trim((string) ($data['subject'] ?? '')) ?: mb_substr(trim($data['message']), 0, 100);
        $record = SupportTicket::create(['customer_id' => $id, 'subject' => $subject,
            'type' => 'problem_report', 'priority' => 'normal', 'description' => trim($data['message']), 'status' => 'open', 'attachment' => []]);
        return $request->is('api/*') ? response()->json(['conversation' => $record], 201) : redirect()->route('support-ticket.index', $record->id);
    }
    public function show(Request $request, int $id) {
        $conversation = SupportTicket::with(['conversations' => fn ($query) => $query->whereNull('customer_hidden_at')])
            ->visibleToSubject()->where('customer_id', auth('customer')->id())->findOrFail($id);
        // A medical device conversation whose report arrived offers adding the device to the cart.
        $deviceOffer = null;
        $inquiry = \Illuminate\Support\Facades\Schema::hasTable('medical_device_inquiries')
            ? \App\Models\MedicalDeviceInquiry::with('device')->where('support_ticket_id', $conversation->id)->where('customer_id', auth('customer')->id())->first() : null;
        if ($inquiry?->device && !$inquiry->device->trashed()) {
            $state = app(\App\Services\MedicalDeviceCartService::class)->state($inquiry->device, (int) auth('customer')->id());
            if ($state['state'] !== 'unavailable' && $state['state'] !== 'no_price') $deviceOffer = ['device' => $inquiry->device, 'state' => $state['state']];
        }
        return view('customer-support.conversation', compact('conversation', 'deviceOffer'));
    }
}
